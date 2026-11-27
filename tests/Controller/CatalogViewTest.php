<?php

namespace App\Tests\Controller;

use App\Entity\{Client, Produit, ConfigurationProduction, TypeOf, PallierProduction, Site};
use App\Repository\CatalogRepository;
use App\Service\Catalog;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Tests\Support\AuthenticatedBrowser;

/**
 * Vérifie les données et actions exposées par les vues de catalogue.
 */
class CatalogViewTest extends WebTestCase
{
    use AuthenticatedBrowser;

    public static function lists(): array
    {
        return [['products', '/products'], ['clients', '/clients'], ['configurations', '/configurations'], ['type-of', '/references'], ['sites', '/references/sites'], ['palliers', '/references/palliers'], ['type-vente', '/references/type-vente'], ['types-produit', '/references/types-produit'], ['types-business', '/references/types-business']];
    }

    #[DataProvider('lists')]
    public function testListRendersRealEntityFields(string $kind, string $url): void
    {
        $browser = $this->createAuthenticatedBrowser(); $browser->catchExceptions(false);
        $definition = (new Catalog(self::getContainer()->get('doctrine')->getManager()))->definition($kind);
        $entity = new ($definition['entity'])();
        $client = (new Client())->setNomClient('Client démo')->setAdresseSiegeClient('Paris');
        $product = (new Produit())->setReference('P-DEMO')->setDesignation('Gel douche')->setClient($client)->setTypeProduit((new \App\Entity\TypeProduit())->setLibelle('Soin'))->setTypeBusiness((new \App\Entity\TypeBusiness())->setLibelle('Full Service'));
        if ('products' === $kind) { $entity = $product; }
        elseif ('clients' === $kind) { $entity = $client; }
        elseif ('configurations' === $kind) { $entity = (new ConfigurationProduction())->setProduit($product)->setTypeOf((new TypeOf())->setLibelle('Conditionnement'))->setPallierProduction((new PallierProduction())->setSiteProduction((new Site())->setLibelle('Site démo'))->setQuantiteConditionnee(1000)->setUniteConditionnement('UC')->setUniteFabrication('L')); }
        elseif ('palliers' !== $kind) { $entity->setLibelle('Valeur démo'); }
        (new \ReflectionProperty($entity, 'id'))->setValue($entity, 1);
        $repo = $this->createMock(CatalogRepository::class);
        $repo->expects(self::once())->method('search')->willReturn(['items' => [$entity], 'total' => 1, 'page' => 1, 'pages' => 1]);
        $catalog = $this->createMock(Catalog::class);
        $catalog->method('definition')->willReturn($definition);
        $catalog->method('filters')->willReturn([]);
        $catalog->method('repository')->willReturn($repo);
        if ('clients' === $kind) { $catalog->expects(self::once())->method('clientCounts')->willReturn(['produits' => 1, 'configurations' => 1, 'tarifs' => 3]); }
        else { $catalog->expects(self::never())->method('clientCounts'); }
        self::getContainer()->set(Catalog::class, $catalog);
        $browser->request('GET', $url);
        self::assertResponseIsSuccessful(); self::assertSelectorExists('table tbody tr'); self::assertSelectorTextContains('h1', $definition['reference'] ? 'Référentiels' : $definition['title']);
        // Même comportement sur toutes les listes : recherche à la saisie, sans bouton « Rechercher » ni « Réinitialiser ».
        self::assertSelectorNotExists('.filters button:not([type="button"])'); self::assertSelectorExists('#list-results'); self::assertSelectorTextNotContains('.filters', 'Réinitialiser');
    }
}
