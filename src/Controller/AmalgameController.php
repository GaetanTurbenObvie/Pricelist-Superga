<?php

namespace App\Controller;

use App\Entity\Produit;
use App\Form\AmalgameType;
use App\Repository\ProduitAmalgameRepository;
use App\Service\ProductAmalgameManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

/**
 * Onglet « Amalgames » de la fiche produit : cases à cocher parmi les produits du même client.
 * Le formulaire limite les choix ; le service et la base vérifient les invariants à l’écriture.
 */
class AmalgameController extends AbstractController
{
    #[Route('/products/{id}/amalgames', name: 'products_amalgames', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function index(Produit $product, Request $request, ProduitAmalgameRepository $relations, ProductAmalgameManager $manager, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(AmalgameType::class, ['produits' => $relations->amalgamatedWith($product)], ['products' => $relations->candidates($product)]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $selected = $form->get('produits')->getData();
            try {
                // Tout décocher après confirmation : le produit repasse à « Amalgamable : Non », dans les deux sens.
                if ($product->isAmalgamable() && 0 === count($selected) && $request->request->getBoolean('disable_amalgamable')) {
                    $manager->clear($product);
                    $product->setAmalgamable(false);
                    $em->flush();
                    $this->addFlash('info', sprintf('Le produit %s n’est plus amalgamable.', $product->getReference()));
                } elseif (!$product->isAmalgamable() && 0 === count($selected)) {
                    // Produit non amalgamable et rien de coché : rien à enregistrer.
                } else {
                    // Cocher au moins un produit depuis cet onglet rend le produit amalgamable.
                    if (!$product->isAmalgamable()) { $product->setAmalgamable(true); }
                    $manager->replace($product, $selected);
                }
                return $this->redirectToRoute('products_show', ['id' => $product->getId()]);
            } catch (\DomainException $e) { $form->addError(new FormError($e->getMessage())); }
            catch (UniqueConstraintViolationException) { $form->addError(new FormError('Ces produits sont déjà amalgamés.')); }
        }
        return $this->render('products/amalgames.html.twig', ['product' => $product, 'form' => $form], new Response(status: $form->isSubmitted() ? 422 : 200));
    }
}
