<?php

namespace App\Service;

use App\Entity\{ConfigurationProduction, PriceList, Produit};
use App\Repository\ProduitAmalgameRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Copie d’un produit (revue du sprint 3) : même produit sous une nouvelle référence, par exemple une couleur de capuchon
 * (P-2232 → P-2232-B). La copie reste chez le même client et reprend :
 * - toutes les informations du produit ;
 * - toutes ses configurations (type d’OF, pallier) ;
 * - pour chacune, le tarif en vigueur et les tarifs à venir avec leurs dates, pas l’historique (le produit n’existait pas) ;
 * - ses amalgames, et un amalgame avec le produit d’origine (c’est le même produit).
 */
class ProductCopier
{
    public function __construct(private EntityManagerInterface $em, private PriceSheets $sheets, private ProduitAmalgameRepository $relations, private ProductAmalgameManager $amalgames) {}

    /** Nouveau produit pré-rempli avec les informations de l’original ; seule la référence reste à saisir. */
    public function prepare(Produit $source): Produit
    {
        return (new Produit())->setClient($source->getClient())->setDesignation($source->getDesignation())
            ->setTypeProduit($source->getTypeProduit())->setTypeBusiness($source->getTypeBusiness())
            ->setTolerancePlusMoins($source->getTolerancePlusMoins())->setAmalgamable($source->isAmalgamable());
    }

    /**
     * Ce que la copie reprendra : configurations, tarifs (en vigueur et à venir) et amalgames.
     *
     * @return array{configurations: list<ConfigurationProduction>, tarifs: int, amalgames: list<Produit>}
     */
    public function summary(Produit $source): array
    {
        $configurations = $this->configurationsOf($source);
        $tarifs = 0;
        foreach ($configurations as $configuration) { $tarifs += count($this->versionsToCopy($configuration)); }
        return ['configurations' => $configurations, 'tarifs' => $tarifs, 'amalgames' => $this->relations->amalgamatedWith($source)];
    }

    /** Enregistre la copie préparée par prepare() et tout ce qu’elle reprend, en une transaction. */
    public function copy(Produit $source, Produit $copy): void
    {
        $this->em->wrapInTransaction(function () use ($source, $copy): void {
            $this->em->persist($copy);
            foreach ($this->configurationsOf($source) as $configuration) {
                $new = (new ConfigurationProduction())->setProduit($copy)->setTypeOf($configuration->getTypeOf())->setPallierProduction($configuration->getPallierProduction());
                $this->em->persist($new);
                foreach ($this->versionsToCopy($configuration) as $version) {
                    foreach ($version['prices'] as $price) {
                        // Saisie d’origine du nouveau produit : sans numéro de correction ni date de saisie (pas de « saisi en retard »).
                        $this->em->persist((new PriceList())->setConfigurationProduction($new)->setTypeVenteProduit($price->getTypeVenteProduit())
                            ->setTarifUnitaire($price->getTarifUnitaire())->setDateDebutValidite($price->getDateDebutValidite()));
                    }
                }
            }
            $this->em->flush();
            // Mêmes amalgames que l’original, et amalgamé avec lui : les deux se mélangent.
            foreach ([...$this->relations->amalgamatedWith($source), $source] as $partner) {
                $this->amalgames->add($copy, $partner);
            }
        });
    }

    /** @return list<ConfigurationProduction> */
    private function configurationsOf(Produit $source): array
    {
        return $this->em->getRepository(ConfigurationProduction::class)->findBy(['produit' => $source], ['id' => 'ASC']);
    }

    /** Tarif en vigueur et tarifs à venir de la configuration (sans les saisies corrigées ni l’historique). */
    private function versionsToCopy(ConfigurationProduction $configuration): array
    {
        $sheet = $this->sheets->forConfiguration($configuration);
        return array_values(array_filter([$sheet['current'], ...$sheet['upcoming']]));
    }
}
