<?php

namespace App\Controller;

use App\Entity\{Client, PalierProduction, Site, TypeBusiness, TypeOf, TypeProduit};
use App\Service\PriceExport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{BinaryFileResponse, Request, Response, ResponseHeaderBag};
use Symfony\Component\Routing\Attribute\Route;

/**
 * Export Excel des tarifs, depuis la liste des tarifs (bouton « Exporter »).
 * Accès réservé au groupe Entra « PriceList - Export » (ROLE_EXPORT, voir security.yaml).
 */
class PriceExportController extends AbstractController
{
    #[Route('/prices/export', name: 'prices_export', methods: ['GET'])]
    public function index(Request $request, PriceExport $export, EntityManagerInterface $em): Response
    {
        [$filters, $statuses] = $this->criteria($request);
        $result = $export->rows($filters, $statuses);
        $columns = $export->columns($result['elements']);

        return $this->render('prices/export.html.twig', [
            'filters' => $filters, 'statuses' => $statuses, 'export' => $result,
            'facets' => $export->facets(),
            'columns' => $columns, 'selected' => $this->selected($request, $columns),
            'cells' => PriceExport::previewCells(\array_slice($result['rows'], 0, 20), $columns),
            'file_name' => $export->fileName($filters, $statuses)[0],
            'options' => [
                'client' => ['Client', $em->getRepository(Client::class)->findBy([], ['nomClient' => 'ASC'])],
                'type_produit' => ['Type de produit', $em->getRepository(TypeProduit::class)->findBy([], ['libelle' => 'ASC'])],
                'type_business' => ['Type de business', $em->getRepository(TypeBusiness::class)->findBy([], ['libelle' => 'ASC'])],
                'type_of' => ['Type d’OF', $em->getRepository(TypeOf::class)->findBy([], ['libelle' => 'ASC'])],
                'site' => ['Site', $em->getRepository(Site::class)->findBy([], ['libelle' => 'ASC'])],
                'palier' => ['Palier de production', $em->getRepository(PalierProduction::class)->findBy([], ['quantiteConditionnee' => 'ASC'])],
            ],
        ]);
    }

    #[Route('/prices/export/xlsx', name: 'prices_export_xlsx', methods: ['GET'])]
    public function xlsx(Request $request, PriceExport $export): Response
    {
        [$filters, $statuses] = $this->criteria($request);
        $result = $export->rows($filters, $statuses);
        $path = $export->xlsx($result, $filters, $statuses, $this->selected($request, $export->columns($result['elements'])));
        [$name, $fallback] = $export->fileName($filters, $statuses);
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name, $fallback);

        return $response->deleteFileAfterSend();
    }

    /**
     * Colonnes cochées : par défaut (colonnes du tableau, éléments du prix non vides), sauf celles décochées à la main
     * (« off »), plus les éléments vides cochés à la main (« on »). Changer de filtre garde ces choix ; un élément
     * qui devient vide se décoche, un élément qui se remplit se coche.
     */
    private function selected(Request $request, array $columns): array
    {
        $off = $request->query->all('off');
        $on = $request->query->all('on');
        $selected = array_values(array_filter(array_keys($columns), fn (string $key) => \in_array($key, PriceExport::defaultSelection($columns), true)
            ? !\in_array($key, $off, true) : \in_array($key, $on, true)));

        // Aucune colonne du tableau (adresse d'une version précédente, ou tout décoché) : on remet les colonnes du tableau.
        return array_intersect($selected, array_keys(PriceExport::BASE)) ? $selected : [...array_keys(PriceExport::BASE), ...$selected];
    }

    /**
     * Filtres, dates (« periode » : « depuis » par défaut ou « entre », dates « du » et « au ») et statuts cochés
     * (au moins un : « En vigueur » par défaut).
     *
     * @return array{array<string, string>, list<string>}
     */
    private function criteria(Request $request): array
    {
        $filters = [];
        foreach (array_keys(PriceExport::FILTERS) as $name) {
            $filters[$name] = $request->query->getString($name);
        }
        $period = $request->query->getString('periode');
        $filters['periode'] = isset(PriceExport::PERIODS[$period]) ? $period : 'depuis';
        foreach (['du', 'au'] as $name) {
            $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString($name), new \DateTimeZone('Europe/Paris'));
            $filters[$name] = $day ? $day->format('Y-m-d') : '';
        }
        $statuses = array_values(array_intersect(array_keys(PriceExport::STATUSES), $request->query->all('statuts')));

        return [$filters, $statuses ?: ['vigueur']];
    }
}
