<?php

namespace App\Controller;

use App\Entity\PriceList;
use App\Form\PriceListType;
use App\Repository\PriceListRepository;
use App\Service\{PriceResolver, PriceCatalog};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Form\FormError;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Liste les combinaisons tarifaires, crée des versions et affiche leur historique.
 * Une évolution de prix est enregistrée comme nouvelle version datée.
 */
class PriceController extends AbstractController
{
    #[Route('/prices', name: 'prices', methods: ['GET'])]
    public function index(Request $request, PriceCatalog $catalog): Response
    {
        return $this->render('prices/list.html.twig', $catalog->search($request->query->getString('q'), $request->query->getString('status'), $request->query->getInt('page', 1)));
    }

    #[Route('/prices/new', name: 'prices_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PriceListRepository $prices, EntityManagerInterface $em): Response
    {
        $price = new PriceList();
        if ($id = $request->query->getInt('combination')) {
            $source = $prices->find($id) ?? throw $this->createNotFoundException();
        // Reprendre uniquement les dimensions de la combinaison ; le montant et la date doivent être saisis.
            foreach (['configurationProduction', 'typeVenteProduit'] as $field) { $price->{'set'.ucfirst($field)}($source->{'get'.ucfirst($field)}()); }
        }
        $form = $this->createForm(PriceListType::class, $price);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $em->persist($price); $em->flush();
                return $this->redirectToRoute('prices');
            } catch (UniqueConstraintViolationException) { $form->addError(new FormError('Un tarif existe déjà pour cette combinaison à cette date.')); }
        }
        return $this->render('prices/form.html.twig', ['form' => $form], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/prices/{id}/history', name: 'prices_history', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function history(PriceList $price, PriceResolver $resolver): Response
    {
        $rows = [];
        foreach ($resolver->getHistory($price) as $version) { $rows[] = ['price' => $version, 'status' => $resolver->getStatus($version)]; }
        return $this->render('prices/history.html.twig', ['price' => $price, 'rows' => $rows]);
    }
}
