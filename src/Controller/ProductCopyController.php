<?php

namespace App\Controller;

use App\Entity\Produit;
use App\Form\ProductCopyType;
use App\Service\ProductCopier;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

/**
 * « Nouveau produit » à partir d’un produit existant : même produit sous une nouvelle référence,
 * avec ses configurations, tarifs et amalgames (voir ProductCopier).
 */
class ProductCopyController extends AbstractController
{
    /** Choix du produit d’origine depuis « Nouveau produit ». */
    #[Route('/products/new/from', name: 'products_new_from', methods: ['GET'], priority: 20)]
    public function from(Request $request): Response
    {
        $id = $request->query->getInt('produit');
        if ($id <= 0) {
            $this->addFlash('error', 'Choisissez le produit existant à reprendre.');
            return $this->redirectToRoute('products_new');
        }
        return $this->redirectToRoute('products_copy', ['id' => $id]);
    }

    #[Route('/products/{id}/copy', name: 'products_copy', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function copy(Produit $source, Request $request, ProductCopier $copier): Response
    {
        $copy = $copier->prepare($source);
        $form = $this->createForm(ProductCopyType::class, $copy);
        $form->handleRequest($request);
        $summary = $copier->summary($source);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $copier->copy($source, $copy);
                $this->addFlash('info', sprintf('Produit %s créé par copie de %s : %d configuration(s), %d tarif(s) et ses amalgames repris.', $copy->getReference(), $source->getReference(), count($summary['configurations']), $summary['tarifs']));
                return $this->redirectToRoute('products_show', ['id' => $copy->getId()]);
            } catch (UniqueConstraintViolationException) {
                $form->get('reference')->addError(new FormError('Cette référence existe déjà.'));
            }
        }
        return $this->render('products/copy.html.twig', ['source' => $source, 'form' => $form] + $summary, new Response(status: $form->isSubmitted() ? 422 : 200));
    }
}
