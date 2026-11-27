<?php

namespace App\Controller;

use App\Service\{Catalog, ReferenceManager};
use App\Entity\Produit;
use App\Repository\ProduitAmalgameRepository;
use App\Service\{ProductAmalgameManager, ProductDeletionManager};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

/**
 * Contrôleur CRUD partagé des clients, produits, configurations et référentiels.
 * Catalog fournit les définitions ; les services dédiés portent les règles de suppression.
 */
class CatalogController extends AbstractController
{
    public function __construct(private Catalog $catalog, private EntityManagerInterface $em, private ProductAmalgameManager $amalgames) {}

    #[Route('/products', name: 'products', defaults: ['kind' => 'products'], methods: ['GET'])]
    #[Route('/clients', name: 'clients', defaults: ['kind' => 'clients'], methods: ['GET'])]
    #[Route('/configurations', name: 'configurations', defaults: ['kind' => 'configurations'], methods: ['GET'])]
    #[Route('/references/{kind}', name: 'reference_list', defaults: ['kind' => 'type-of'], methods: ['GET'])]
    public function index(Request $request, string $kind): Response
    {
        $definition = $this->catalog->definition($kind);
        $filterOptions = $this->catalog->filters($kind);
        $filters = [];
        foreach ($filterOptions as $field => $options) {
            $value = $request->query->getString($field);
        // Accepter uniquement les choix proposés par le catalogue ; ignorer un filtre arbitraire.
            $allowed = array_map(fn ($choice) => (string) ($choice instanceof \BackedEnum ? $choice->value : (is_object($choice) ? $choice->getId() : $choice)), $options['choices']);
            // Un filtre peut viser une relation (ex. client d’une configuration, via son produit).
            $filters[$options['path'] ?? $field] = in_array($value, $allowed, true) ? $value : '';
        }
        $result = $this->catalog->repository($kind)->search($request->query->getString('q'), $definition['search'], $filters, $request->query->getInt('page', 1), sort: $definition['sort']);
        $counts = [];
        if ('clients' === $kind) { foreach ($result['items'] as $client) { $counts[$client->getId()] = $this->catalog->clientCounts($client); } }
        return $this->render('catalog/list.html.twig', $definition + $result + ['filterOptions' => $filterOptions, 'facets' => $this->catalog->facets($kind), 'counts' => $counts, 'tabs' => Catalog::REFERENCES]);
    }

    #[Route('/products/new', name: 'products_new', defaults: ['kind' => 'products'], methods: ['GET', 'POST'], priority: 10)]
    #[Route('/clients/new', name: 'clients_new', defaults: ['kind' => 'clients'], methods: ['GET', 'POST'], priority: 10)]
    #[Route('/configurations/new', name: 'configurations_new', defaults: ['kind' => 'configurations'], methods: ['GET', 'POST'], priority: 10)]
    #[Route('/references/{kind}/new', name: 'reference_new', methods: ['GET', 'POST'], priority: 10)]
    public function create(Request $request, string $kind): Response
    {
        $definition = $this->catalog->definition($kind);
        return $this->editForm($request, $definition, new ($definition['entity'])(), true);
    }

    #[Route('/products/{id}/edit', name: 'products_edit', defaults: ['kind' => 'products'], requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[Route('/clients/{id}/edit', name: 'clients_edit', defaults: ['kind' => 'clients'], requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[Route('/configurations/{id}/edit', name: 'configurations_edit', defaults: ['kind' => 'configurations'], requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[Route('/references/{kind}/{id}/edit', name: 'reference_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, string $kind, int $id): Response
    {
        $entity = $this->find($kind, $id);
        // Revue du sprint 3 : Fabrication (au palier) et Conditionnement (unitaire) sont figés par l’application.
        if ($entity instanceof \App\Entity\TypeVenteProduit && $entity->isFige()) {
            $this->addFlash('error', sprintf('« %s » est figé par l’application : il ne se modifie pas.', $entity));
            return $this->redirectToRoute('reference_list', ['kind' => $kind]);
        }
        return $this->editForm($request, $this->catalog->definition($kind), $entity, false);
    }

    private function editForm(Request $request, array $definition, object $entity, bool $new): Response
    {
        // Mémoriser le client avant soumission : un produit amalgamé ne peut pas changer de client.
        $originalClient = $entity instanceof Produit ? $entity->getClient() : null;
        $form = $this->createForm($definition['form'], $entity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $entity instanceof Produit && $originalClient !== $entity->getClient() && $this->amalgames->hasAmalgames($entity)) {
            $form->get('client')->addError(new FormError('Ce produit est amalgamé avec des produits de son client : retirez d’abord ses amalgames.'));
        }
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->em->persist($entity);
                $this->em->flush();
                if ($entity instanceof Produit) {
                    // « Non » retire les amalgames ; « Oui » sans amalgame renvoie vers l’onglet pour en cocher au moins un.
                    if (!$entity->isAmalgamable()) {
                        $this->amalgames->clear($entity);
                    } elseif (!$this->amalgames->hasAmalgames($entity)) {
                        $this->addFlash('info', 'Cochez au moins un produit du même client avec lequel ce produit peut être amalgamé.');
                        return $this->redirectToRoute('products_amalgames', ['id' => $entity->getId()]);
                    }
                    // Enregistré depuis le clic sur l’onglet « Amalgames » : ouvrir cet onglet.
                    if ('amalgames' === $request->request->getString('_next')) {
                        return $this->redirectToRoute('products_amalgames', ['id' => $entity->getId()]);
                    }
                    // Sinon, retour sur la fiche en consultation (maquette 04).
                    return $this->redirectToRoute('products_show', ['id' => $entity->getId()]);
                }
                return $this->redirectToRoute($definition['reference'] ? 'reference_list' : $definition['kind'], $definition['reference'] ? ['kind' => $definition['kind']] : []);
        // La validation préalable ne suffit pas sous concurrence : convertir aussi le doublon SQL en erreur de formulaire.
            } catch (UniqueConstraintViolationException) {
                $form->addError(new FormError('Cette référence existe déjà.'));
            }
        }
        $title = $new ? $definition['newLabel'] : match ($definition['kind']) {
            'products' => 'Produit '.$entity->getReference(),
            'clients' => 'Fiche client',
            'configurations' => 'Configuration de production',
            default => 'Modifier — '.$entity,
        };
        // Maquette 10 : la fiche client affiche ses produits associés à côté du formulaire.
        $products = $entity instanceof \App\Entity\Client && null !== $entity->getId() ? $this->catalog->repository('products')->findBy(['client' => $entity], ['reference' => 'ASC']) : [];
        // Maquette 07 : caractéristiques de chaque pallier, affichées en lecture une fois le pallier choisi.
        $palliers = [];
        if ($entity instanceof \App\Entity\ConfigurationProduction) {
            $number = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', ' '), '0'), ',');
            foreach ($this->em->getRepository(\App\Entity\PallierProduction::class)->findAll() as $p) {
                $palliers[$p->getId()] = ['site' => (string) $p->getSiteProduction(),'quantite' => $number($p->getQuantiteConditionnee()).' '.$p->getUniteConditionnement(),
                    'volume' => $number($p->getVolumeFabrique()).' '.$p->getUniteFabrication(), 'pertes' => number_format((float) $p->getPourcentageDePertes(), 1, ',', ' ').' %'];
            }
        }
        // Nouveau produit : produits existants, groupés par client, pour en créer un à partir de l’un d’eux (copie).
        $copySources = [];
        if ($entity instanceof Produit && null === $entity->getId()) {
            foreach ($this->em->createQuery('SELECT p, c FROM '.Produit::class.' p JOIN p.client c ORDER BY c.nomClient ASC, p.reference ASC')->getResult() as $source) {
                $copySources[(string) $source->getClient()][] = $source;
            }
        }
        return $this->render('catalog/form.html.twig', ['form' => $form, 'heading' => $title, 'copySources' => $copySources, 'item' => $entity, 'products' => $products, 'palliers' => $palliers, 'productTypes' => $this->em->getRepository(\App\Entity\TypeProduit::class)->findBy([], ['libelle' => 'ASC']), 'businessTypes' => $this->em->getRepository(\App\Entity\TypeBusiness::class)->findBy([], ['libelle' => 'ASC'])] + $definition, new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/products/{id}', name: 'products_show', defaults: ['kind' => 'products'], requirements: ['id' => '\d+'], methods: ['GET'])]
    #[Route('/clients/{id}', name: 'clients_show', defaults: ['kind' => 'clients'], requirements: ['id' => '\d+'], methods: ['GET'])]
    #[Route('/configurations/{id}', name: 'configurations_show', defaults: ['kind' => 'configurations'], requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(string $kind, int $id, ProduitAmalgameRepository $relations, \App\Service\PriceSheets $sheets): Response
    {
        $entity = $this->find($kind, $id);
        if ($entity instanceof Produit) {
            // Maquette 04 : consultation avec la liste des produits amalgamés, en lecture.
            return $this->render('products/show.html.twig', ['item' => $entity, 'amalgames' => $relations->amalgamatedWith($entity)]);
        }
        $products = 'clients' === $kind ? $this->catalog->repository('products')->findBy(['client' => $entity], ['reference' => 'ASC']) : [];
        // À partir du sprint 4 : la configuration affiche sa price list (point sprint 2 : « ils sont où mes prix ? »).
        $sheet = $entity instanceof \App\Entity\ConfigurationProduction ? $sheets->forConfiguration($entity) : null;
        return $this->render('catalog/show.html.twig', $this->catalog->definition($kind) + ['item' => $entity, 'products' => $products, 'sheet' => $sheet, 'heading' => 'configurations' === $kind ? 'Configuration de production' : (string) $entity]);
    }

    #[Route('/references/{kind}/{id}/delete', name: 'reference_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, string $kind, int $id, ReferenceManager $manager): Response
    {
        if (!$this->catalog->definition($kind)['reference']) { throw $this->createNotFoundException(); }
        if (!$this->isCsrfTokenValid('delete_'.$kind.'_'.$id, $request->request->getString('_token'))) { throw $this->createAccessDeniedException('Jeton CSRF invalide.'); }
        try { $manager->delete($this->find($kind, $id)); }
        catch (\DomainException $e) { $this->addFlash('error', $e->getMessage()); }
        return $this->redirectToRoute('reference_list', ['kind' => $kind]);
    }

    #[Route('/products/{id}/delete', name: 'products_delete', defaults: ['kind' => 'products'], requirements: ['id' => '\\d+'], methods: ['POST'])]
    #[Route('/configurations/{id}/delete', name: 'configurations_delete', defaults: ['kind' => 'configurations'], requirements: ['id' => '\\d+'], methods: ['POST'])]
    public function deleteBusinessItem(Request $request, string $kind, int $id, ProductDeletionManager $manager): Response
    {
        if (!in_array($kind, ['products', 'configurations'], true)) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('delete_'.$kind.'_'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if ('products' === $kind) {
            $manager->deleteProduct($this->find($kind, $id));
        } else {
            $manager->deleteConfiguration($this->find($kind, $id));
        }

        return $this->redirectToRoute($kind);
    }

    private function find(string $kind, int $id): object
    {
        return $this->catalog->repository($kind)->find($id) ?? throw $this->createNotFoundException();
    }
}
