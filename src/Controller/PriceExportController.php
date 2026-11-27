<?php

namespace App\Controller;

use App\Entity\{Client, PallierProduction, Site, TypeBusiness, TypeOf, TypeProduit};
use App\Service\{PriceExport, PriceResolver};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\{BinaryFileResponse, Request, Response, ResponseHeaderBag};
use Symfony\Component\Routing\Attribute\Route;

/**
 * Export Excel des tarifs, depuis la liste des tarifs (bouton « Exporter »).
 * APP_EXPORT=0 : l’export n’existe pas (bouton masqué, pages introuvables), pour la présentation.
 * Provisoire : APP_EXPORT disparaîtra quand le groupe Entra « Export » décidera seul de l’accès.
 */
class PriceExportController extends AbstractController
{
    public function __construct(#[Autowire('%env(bool:APP_EXPORT)%')] private bool $enabled, private PriceResolver $resolver) {}

    #[Route('/prices/export', name: 'prices_export', methods: ['GET'])]
    public function index(Request $request, PriceExport $export, EntityManagerInterface $em): Response
    {
        [$filters, $mode, $date] = $this->criteria($request);
        $result = $export->rows($filters, $mode, $date);

        return $this->render('prices/export.html.twig', [
            'filters' => $filters, 'mode' => $mode, 'date' => $date, 'modes' => PriceExport::MODES, 'export' => $result,
            'facets' => $export->facets(),
            'options' => [
                'client' => ['Client', $em->getRepository(Client::class)->findBy([], ['nomClient' => 'ASC'])],
                'type_produit' => ['Type de produit', $em->getRepository(TypeProduit::class)->findBy([], ['libelle' => 'ASC'])],
                'type_business' => ['Type de business', $em->getRepository(TypeBusiness::class)->findBy([], ['libelle' => 'ASC'])],
                'type_of' => ['Type d’OF', $em->getRepository(TypeOf::class)->findBy([], ['libelle' => 'ASC'])],
                'site' => ['Site', $em->getRepository(Site::class)->findBy([], ['libelle' => 'ASC'])],
                'palier' => ['Palier de production', $em->getRepository(PallierProduction::class)->findBy([], ['quantiteConditionnee' => 'ASC'])],
            ],
        ]);
    }

    #[Route('/prices/export/xlsx', name: 'prices_export_xlsx', methods: ['GET'])]
    public function xlsx(Request $request, PriceExport $export): Response
    {
        [$filters, $mode, $date] = $this->criteria($request);
        $path = $export->xlsx($export->rows($filters, $mode, $date), $filters, $mode, $date);
        [$name, $fallback] = $export->fileName($filters, $mode, $date);
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name, $fallback);

        return $response->deleteFileAfterSend();
    }

    /** @return array{array<string, string>, string, \DateTimeImmutable} */
    private function criteria(Request $request): array
    {
        if (!$this->enabled) {
            throw $this->createNotFoundException();
        }
        $filters = [];
        foreach (array_keys(PriceExport::FILTERS) as $name) {
            $filters[$name] = $request->query->getString($name);
        }
        $mode = $request->query->getString('mode', 'vigueur');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString('date'), new \DateTimeZone('Europe/Paris'))
            ?: $this->resolver->today();

        return [$filters, isset(PriceExport::MODES[$mode]) ? $mode : 'vigueur', $date];
    }
}
