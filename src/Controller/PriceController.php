<?php

namespace App\Controller;

use App\Entity\ConfigurationProduction;
use App\Form\Model\{PriceLineDraft, PriceListDraft};
use App\Form\PriceListType;
use App\Repository\PriceListRepository;
use App\Service\{PriceResolver, PriceSheets};
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

/**
 * Price lists : une par configuration de production, qui évolue par tarifs datés (versions complètes).
 * « Nouveau tarif » crée la price list d’une configuration qui n’en a pas ; un changement de prix se programme
 * depuis la price list. Revue du sprint 3 :
 * - « Programmer un tarif » : un nouveau tarif, à une date après le début du tarif en vigueur, future ou passée
 *   (tarif du 1er février oublié et saisi le 5) : le tarif en vigueur s’applique jusqu’à cette date ;
 * - « Corriger » : seul le tarif en vigueur se corrige, quand sa saisie est fausse (montants, date de début), à une date
 *   entre le lendemain du début du tarif précédent et aujourd’hui. Sa saisie est marquée « corrigée » et la correction
 *   s’applique à sa place. Rien n’est réécrit : des commandes ont pu être passées à l’ancien prix, il reste dans l’historique ;
 * - un tarif à venir se modifie ou se remplace : il n’a encore été appliqué à rien. « Modifier » peut avancer sa date,
 *   même avant aujourd’hui, mais après le début du tarif en vigueur : il devient alors le tarif en vigueur ;
 * - les tarifs passés ne se touchent jamais.
 */
class PriceController extends AbstractController
{
    /** Liste des tarifs : une ligne par configuration tarifée, avec son prix de vente actuel et son prochain tarif. */
    #[Route('/prices', name: 'prices', methods: ['GET'])]
    public function index(Request $request, PriceListRepository $prices, PriceSheets $sheets, PriceResolver $resolver): Response
    {
        $result = $prices->searchConfigurations($request->query->getString('q'), $request->query->getString('status'), $request->query->getString('client'), $request->query->getInt('page', 1), $resolver->today());
        return $this->render('prices/list.html.twig', $result + ['sheets' => $sheets->forConfigurations($result['items']), 'clients' => $prices->pricedClients()]);
    }

    /** Price list d’une configuration : tarif en vigueur, tarifs à venir, tarifs précédents. */
    #[Route('/prices/configuration/{id}', name: 'prices_configuration', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function configuration(ConfigurationProduction $configuration, PriceSheets $sheets): Response
    {
        return $this->render('prices/configuration.html.twig', ['sheet' => $sheets->forConfiguration($configuration)]);
    }

    /**
     * Sans configuration, ou pour une configuration sans tarif : création de sa price list.
     * Pour une configuration qui a déjà une price list : nouveau tarif à partir d’une date, prérempli avec le dernier tarif.
     * « corriger=1 » : correction du tarif en vigueur, préremplie avec ce tarif et sa date de début.
     */
    #[Route('/prices/new', name: 'prices_new', methods: ['GET', 'POST'])]
    public function create(Request $request, EntityManagerInterface $em, PriceListRepository $prices, PriceSheets $sheets, PriceResolver $resolver): Response
    {
        $draft = new PriceListDraft();
        $sheet = null;
        $correcting = false;
        if ($id = $request->query->getInt('configuration')) {
            $draft->configuration = $em->find(ConfigurationProduction::class, $id) ?? throw $this->createNotFoundException();
            $sheet = $sheets->forConfiguration($draft->configuration);
            $correcting = $request->query->getBoolean('corriger') && null !== $sheet['current'];
            // Tous les éléments du tarif repris (le dernier, ou le tarif en vigueur à corriger) : on modifie les montants, on ajoute ou on retire des éléments.
            foreach (($correcting ? $sheet['current'] : $sheet['latest'])['prices'] ?? [] as $price) {
                $draft->lines[] = PriceLineDraft::of($price->getTypeVenteProduit(), $price->getTarifUnitaire());
            }
            if ($correcting) { $draft->dateDebutValidite = $sheet['current']['date']; }
            if (!$sheet['latest']) { $sheet = null; }
        }
        if (!$draft->lines) { $draft->lines[] = new PriceLineDraft(); }

        $form = $this->createForm(PriceListType::class, $draft, ['locked' => null !== $sheet]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $replaces = false;
            if (null === $sheet && $prices->hasPrices($draft->configuration)) {
                // Une seule price list par configuration : la seconde se refuse, la modification passe par la price list.
                $form->get('configuration')->addError(new FormError('Cette configuration a déjà une price list : programmez le nouveau tarif depuis sa price list.'));
            } elseif ($sheet) {
                $date = $draft->dateDebutValidite->format('Y-m-d');
                $current = $sheet['current'];
                $today = $resolver->today();
                $field = $form->get('dateDebutValidite');
                if (!$correcting && $current && $date <= $current['date']->format('Y-m-d')) {
                    // Nouveau tarif : après le tarif en vigueur (lendemain au plus tôt), sans conflit avec lui ; le corriger passe par « Corriger ».
                    $field->addError(new FormError(sprintf('Choisissez une date après le %s, début du tarif en vigueur. Pour corriger le tarif en vigueur, utilisez « Corriger ».', $current['date']->format('d/m/Y'))));
                } elseif ($correcting && $sheet['before'] && $date <= $sheet['before']['date']->format('Y-m-d')) {
                    // Pas au-delà du tarif précédent : il ne se modifie pas (lendemain de son début au plus tôt).
                    $field->addError(new FormError(sprintf('Choisissez une date après le %s, début du tarif précédent : les tarifs précédents ne se modifient pas.', $sheet['before']['date']->format('d/m/Y'))));
                } elseif ($correcting && $date > $today->format('Y-m-d')) {
                    $field->addError(new FormError(sprintf('Une correction s’applique au plus tard aujourd’hui (%s) : pour une date future, utilisez « Programmer un tarif ».', $today->format('d/m/Y'))));
                } elseif ($correcting) {
                    // Saisie du tarif en vigueur erronée (montants, ou date de début plus tôt ou plus tard) : elle sera marquée corrigée,
                    // la correction prend sa place.
                    $draft->correction = $prices->nextCorrection($draft->configuration);
                }
                // Un tarif à venir déjà programmé à cette date est remplacé par la nouvelle saisie.
                $replaces = [] !== array_filter($sheet['upcoming'], fn (array $v) => $v['date']->format('Y-m-d') === $date);
            }
            if ($form->isValid()) {
                try {
                    $draft->saisiLe = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
                    $em->wrapInTransaction(function () use ($em, $prices, $draft, $replaces, $sheet) {
                        if ($replaces) { $prices->deleteVersion($draft->configuration, $draft->dateDebutValidite); }
                        if ($draft->correction > 0) { $prices->markCorrected($draft->configuration, $sheet['current']['date'], $draft->saisiLe); }
                        foreach ($draft->toPrices() as $price) { $em->persist($price); }
                    });
                    $this->addFlash('success', $draft->correction > 0
                        ? sprintf('Tarif en vigueur corrigé : la correction s’applique depuis le %s, l’ancienne saisie reste dans les tarifs précédents.', $draft->dateDebutValidite->format('d/m/Y'))
                        : sprintf('Tarif %s à partir du %s.', $replaces ? 'remplacé' : 'enregistré', $draft->dateDebutValidite->format('d/m/Y')));
                    return $this->redirectToRoute('prices_configuration', ['id' => $draft->configuration->getId()]);
                } catch (UniqueConstraintViolationException) {
                    $form->addError(new FormError('Un tarif existe déjà pour cette configuration à cette date.'));
                }
            }
        }
        return $this->render('prices/form.html.twig', ['form' => $form, 'configuration' => $draft->configuration, 'sheet' => $sheet, 'editing' => null, 'correcting' => $correcting,
            // Bornes du calendrier, jour de Paris déjà formaté (le filtre date de Twig convertirait le fuseau).
            'today' => $resolver->today()->format('Y-m-d'), 'tomorrow' => $resolver->today()->modify('+1 day')->format('Y-m-d'),
            // Borne basse : « Corriger » après le tarif précédent, « Programmer » après le tarif en vigueur.
            'correctFrom' => match (true) {
                $correcting => $sheet['before'] ? $sheet['before']['date']->modify('+1 day')->format('Y-m-d') : null,
                null !== $sheet && null !== $sheet['current'] => $sheet['current']['date']->modify('+1 day')->format('Y-m-d'),
                default => null,
            }], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    /**
     * Corriger un tarif à venir (date et montants), tant qu’il n’est pas entré en vigueur. Sa nouvelle date vient après le début
     * du tarif en vigueur (pas de conflit avec lui) ; si elle est déjà passée, le tarif devient le tarif en vigueur.
     * Le tarif est enregistré à sa nouvelle date à la place de l’ancien ; le tarif en vigueur et les tarifs passés ne changent pas.
     */
    #[Route('/prices/configuration/{id}/upcoming/{date}/edit', name: 'prices_upcoming_edit', requirements: ['id' => '\d+', 'date' => '\d{4}-\d{2}-\d{2}'], methods: ['GET', 'POST'])]
    public function editUpcoming(Request $request, ConfigurationProduction $configuration, string $date, EntityManagerInterface $em, PriceListRepository $prices, PriceSheets $sheets, PriceResolver $resolver): Response
    {
        $sheet = $sheets->forConfiguration($configuration);
        $version = array_values(array_filter($sheet['upcoming'], fn (array $v) => $v['date']->format('Y-m-d') === $date))[0] ?? null;
        if (null === $version) {
            // Entré en vigueur entre-temps, ou inexistant : il ne se modifie plus.
            $this->addFlash('error', 'Ce tarif n’est plus à venir : programmez un nouveau tarif.');
            return $this->redirectToRoute('prices_configuration', ['id' => $configuration->getId()]);
        }
        $draft = new PriceListDraft();
        $draft->configuration = $configuration;
        $draft->dateDebutValidite = $version['date'];
        foreach ($version['prices'] as $price) { $draft->lines[] = PriceLineDraft::of($price->getTypeVenteProduit(), $price->getTarifUnitaire()); }

        $form = $this->createForm(PriceListType::class, $draft, ['locked' => true]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $newDate = $draft->dateDebutValidite->format('Y-m-d');
            // Après le début du tarif en vigueur (lendemain au plus tôt) : il ne se chevauche pas avec lui. Une date passée le met en vigueur.
            if ($sheet['current'] && $newDate <= $sheet['current']['date']->format('Y-m-d')) {
                $form->get('dateDebutValidite')->addError(new FormError(sprintf('Choisissez une date après le %s, début du tarif en vigueur.', $sheet['current']['date']->format('d/m/Y'))));
            } elseif ($newDate !== $date && [] !== array_filter($sheet['versions'], fn (array $v) => $v['date']->format('Y-m-d') === $newDate)) {
                $form->get('dateDebutValidite')->addError(new FormError(sprintf('Un autre tarif est déjà programmé le %s.', $draft->dateDebutValidite->format('d/m/Y'))));
            }
            if ($form->isValid()) {
                $em->wrapInTransaction(function () use ($em, $prices, $draft, $configuration, $version) {
                    $prices->deleteVersion($configuration, $version['date']);
                    foreach ($draft->toPrices() as $price) { $em->persist($price); }
                });
                $this->addFlash('success', sprintf('Tarif à venir modifié : il s’applique à partir du %s.', $draft->dateDebutValidite->format('d/m/Y')));
                return $this->redirectToRoute('prices_configuration', ['id' => $configuration->getId()]);
            }
        }
        return $this->render('prices/form.html.twig', ['form' => $form, 'configuration' => $configuration, 'sheet' => $sheet, 'editing' => $version, 'correcting' => false,
            'today' => $resolver->today()->format('Y-m-d'), 'tomorrow' => $resolver->today()->modify('+1 day')->format('Y-m-d'),
            'correctFrom' => $sheet['current'] ? $sheet['current']['date']->modify('+1 day')->format('Y-m-d') : null], new Response(status: $form->isSubmitted() ? 422 : 200));
    }
}
