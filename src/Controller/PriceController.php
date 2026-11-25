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
 * depuis la price list, à partir d’une date, sans modifier les tarifs déjà en vigueur ou passés.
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
     */
    #[Route('/prices/new', name: 'prices_new', methods: ['GET', 'POST'])]
    public function create(Request $request, EntityManagerInterface $em, PriceListRepository $prices, PriceSheets $sheets): Response
    {
        $draft = new PriceListDraft();
        $sheet = null;
        if ($id = $request->query->getInt('configuration')) {
            $draft->configuration = $em->find(ConfigurationProduction::class, $id) ?? throw $this->createNotFoundException();
            $sheet = $sheets->forConfiguration($draft->configuration);
            // Tous les éléments du dernier tarif sont repris : on modifie les montants, on ajoute ou on retire des éléments.
            foreach ($sheet['latest']['prices'] ?? [] as $price) {
                $draft->lines[] = PriceLineDraft::of($price->getTypeVenteProduit(), $price->getTarifUnitaire());
            }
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
                $current = $sheet['current'];
                $date = $draft->dateDebutValidite->format('Y-m-d');
                // Le tarif en vigueur et les tarifs passés ne se réécrivent pas : la nouvelle date vient après le tarif en vigueur.
                if ($current && $date <= $current['date']->format('Y-m-d')) {
                    $form->get('dateDebutValidite')->addError(new FormError(sprintf('Choisissez une date après le %s, début du tarif en vigueur.', $current['date']->format('d/m/Y'))));
                }
                // Un tarif à venir déjà programmé à cette date est remplacé par la nouvelle saisie.
                $replaces = [] !== array_filter($sheet['upcoming'], fn (array $v) => $v['date']->format('Y-m-d') === $date);
            }
            if ($form->isValid()) {
                try {
                    $em->wrapInTransaction(function () use ($em, $prices, $draft, $replaces) {
                        if ($replaces) { $prices->deleteVersion($draft->configuration, $draft->dateDebutValidite); }
                        foreach ($draft->toPrices() as $price) { $em->persist($price); }
                    });
                    $this->addFlash('success', sprintf('Tarif %s à partir du %s.', $replaces ? 'remplacé' : 'enregistré', $draft->dateDebutValidite->format('d/m/Y')));
                    return $this->redirectToRoute('prices_configuration', ['id' => $draft->configuration->getId()]);
                } catch (UniqueConstraintViolationException) {
                    $form->addError(new FormError('Un tarif existe déjà pour cette configuration à cette date.'));
                }
            }
        }
        return $this->render('prices/form.html.twig', ['form' => $form, 'configuration' => $draft->configuration, 'sheet' => $sheet, 'editing' => null], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    /**
     * Corriger un tarif à venir (date et montants), tant qu’il n’est pas entré en vigueur.
     * Le tarif est enregistré à sa nouvelle date à la place de l’ancien ; le tarif en vigueur et les tarifs passés ne changent pas.
     */
    #[Route('/prices/configuration/{id}/upcoming/{date}/edit', name: 'prices_upcoming_edit', requirements: ['id' => '\d+', 'date' => '\d{4}-\d{2}-\d{2}'], methods: ['GET', 'POST'])]
    public function editUpcoming(Request $request, ConfigurationProduction $configuration, string $date, EntityManagerInterface $em, PriceListRepository $prices, PriceSheets $sheets): Response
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
        return $this->render('prices/form.html.twig', ['form' => $form, 'configuration' => $configuration, 'sheet' => $sheet, 'editing' => $version], new Response(status: $form->isSubmitted() ? 422 : 200));
    }
}
