<?php

namespace App\Tests\Controller;

use App\Tests\Support\PostgresqlData;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;
use App\Tests\Support\AuthenticatedBrowser;

/**
 * Vérifie les parcours HTTP de l’application avec une session authentifiée de test.
 */
#[Group('postgresql')]
class ApplicationTest extends WebTestCase
{
    use PostgresqlData;
    use AuthenticatedBrowser;

    public function testScreensAndProductAmalgameWorkflow(): void
    {
        $browser = $this->createAuthenticatedBrowser(); $browser->catchExceptions(false); $this->prepareData();
        $price = $this->price('2026-09-01', '0.35'); $this->price('2026-11-01', '0.38');
        foreach (['/', '/products', '/clients', '/configurations', '/prices', '/references', '/references/palliers', '/references/type-vente', '/products/new', '/configurations/new', '/prices/new', '/clients/'.$this->data['client']->getId(), '/configurations/'.$this->data['configuration']->getId(), '/prices/'.$price->getId().'/history'] as $url) {
            $browser->request('GET', $url); self::assertResponseIsSuccessful();
        }
        // Les référentiels supprimés n’existent plus.
        $browser->catchExceptions(true);
        foreach (['/references/type-cout', '/references/type-commande'] as $url) { $browser->request('GET', $url); self::assertResponseStatusCodeSame(404); }
        // Trois référentiels exactement, conformément au MCD validé.
        self::assertSame(['type-of', 'palliers', 'type-vente'], array_keys(\App\Service\Catalog::REFERENCES));
        $browser->catchExceptions(false);
        $browser->request('GET', '/configurations'); self::assertSelectorTextContains('table', 'Site démo');

        $id = $this->data['a']->getId(); $other = $this->data['b']->getId();
        // Produit non amalgamable : l’onglet invite à passer « Amalgamable » à Oui.
        $browser->request('GET', '/products/'.$id.'/amalgames');
        self::assertSelectorTextContains('.tabs .selected', 'Amalgames');
        self::assertSelectorTextContains('.card', 'n’est pas amalgamable');
        // Passer à Oui sans amalgame renvoie vers l’onglet pour cocher au moins un produit.
        $browser->request('GET', '/products/'.$id.'/edit');
        $browser->submitForm('Enregistrer', ['produit[amalgamable]' => '1']);
        self::assertResponseRedirects('/products/'.$id.'/amalgames'); $browser->followRedirect();
        self::assertSelectorTextContains('table', 'Shampoing démo');
        // Enregistrer l’onglet ramène à la fiche produit en consultation, qui liste l’amalgame.
        $browser->submitForm('Enregistrer', ['amalgame[produits]' => [$other]]); self::assertResponseRedirects('/products/'.$id); $browser->followRedirect();
        self::assertSelectorTextContains('h2', 'Amalgamé avec (1)'); self::assertSelectorTextContains('table', 'Shampoing démo');
        self::assertSelectorExists('a[href="/products/'.$id.'/edit"]');
        $browser->request('GET', '/products/'.$id.'/amalgames');
        self::assertSelectorExists('input[name="amalgame[produits][]"][value="'.$other.'"]:checked');
        // Réciprocité : A est coché sur la fiche de B, devenu amalgamable automatiquement.
        $browser->request('GET', '/products/'.$other.'/amalgames');
        self::assertSelectorExists('input[name="amalgame[produits][]"][value="'.$id.'"]:checked');
        // Tout décocher alors que le produit est amalgamable est refusé (cardinalité 1,N).
        $form = $browser->getCrawler()->selectButton('Enregistrer')->form();
        foreach ($form['amalgame[produits]'] as $box) { $box->untick(); }
        $browser->submit($form); self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#amalgame-form', 'au moins un produit');
        // Après confirmation (champ renseigné par la fenêtre de confirmation) : B et A repassent à Non.
        $form = $browser->getCrawler()->selectButton('Enregistrer')->form();
        foreach ($form['amalgame[produits]'] as $box) { $box->untick(); }
        $form['disable_amalgamable']->setValue('1');
        $browser->submit($form); self::assertResponseRedirects('/products/'.$other); $browser->followRedirect();
        self::assertSelectorTextContains('.flash.info', 'n’est plus amalgamable');
        foreach ([$other, $id] as $product) { $browser->request('GET', '/products/'.$product.'/amalgames'); self::assertSelectorTextContains('.card', 'n’est pas amalgamable'); }
        // Repasser A à Non depuis ses informations retire aussi l’amalgame dans les deux sens.
        $browser->request('GET', '/products/'.$id.'/edit');
        $browser->submitForm('Enregistrer', ['produit[amalgamable]' => '1']); $browser->followRedirect();
        $browser->submitForm('Enregistrer', ['amalgame[produits]' => [$other]]); self::assertResponseRedirects('/products/'.$id);
        $browser->request('GET', '/products/'.$id.'/edit');
        $browser->submitForm('Enregistrer', ['produit[amalgamable]' => '0']); self::assertResponseRedirects('/products/'.$id);
        $browser->request('GET', '/products/'.$other.'/amalgames'); self::assertSelectorTextContains('.card', 'n’est pas amalgamable');
        // Depuis l’onglet, cocher un produit rend directement amalgamable un produit qui était sur Non.
        $browser->submitForm('Enregistrer', ['amalgame[produits]' => [$id]]); self::assertResponseRedirects('/products/'.$other);
        $browser->followRedirect(); self::assertSelectorTextContains('.details', 'Oui');
        $browser->request('GET', '/products/'.$id.'/amalgames');
        self::assertSelectorExists('input[name="amalgame[produits][]"][value="'.$other.'"]:checked');
    }

    public function testProductAndPriceFormsPersistAndRejectDuplicates(): void
    {
        $browser = $this->createAuthenticatedBrowser(); $browser->catchExceptions(false); $this->prepareData();
        $browser->request('GET', '/products/new');
        $reference = 'HTTP-'.bin2hex(random_bytes(4));
        $fields = ['produit[reference]' => $reference, 'produit[designation]' => 'Produit HTTP démo', 'produit[client]' => $this->data['client']->getId(), 'produit[typeProduit]' => 'Soin', 'produit[typeBusiness]' => 'Full Service', 'produit[amalgamable]' => '0', 'produit[tolerancePlusMoins]' => '0.5'];
        // Après création : fiche produit en consultation.
        $browser->submitForm('Enregistrer', $fields); self::assertTrue($browser->getResponse()->isRedirect()); self::assertMatchesRegularExpression('#^/products/\d+$#', $browser->getResponse()->headers->get('Location'));
        $browser->request('GET', '/products?q='.$reference); self::assertSelectorTextContains('table', $reference); self::assertCount(1, $browser->getCrawler()->filter('tbody tr'));
        self::assertSelectorTextContains('tbody tr td:last-child', 'Voir');
        self::assertSelectorNotExists('.flash.success');
        $browser->request('GET', '/products/new'); $browser->submitForm('Enregistrer', $fields); self::assertResponseStatusCodeSame(422);
        $browser->request('GET', '/prices/new');
        $fields = ['price_list[configurationProduction]' => $this->data['configuration']->getId(), 'price_list[typeVenteProduit]' => $this->data['sale']->getId(),'price_list[tarifUnitaire]' => '0.35', 'price_list[dateDebutValidite]' => '2026-09-01'];
        // Après enregistrement : retour à la liste des tarifs, montant à deux décimales.
        $browser->submitForm('Enregistrer', $fields); self::assertResponseRedirects('/prices'); $browser->followRedirect();
        self::assertSelectorTextContains('table', '0,35 €');
        $browser->request('GET', '/prices/new'); $browser->submitForm('Enregistrer', $fields); self::assertResponseStatusCodeSame(422);
        // L’historique d’une combinaison ne propose plus de bouton « Nouveau tarif ».
        $price = self::getContainer()->get(\App\Repository\PriceListRepository::class)->findOneBy(['configurationProduction' => $this->data['configuration']]);
        $browser->request('GET', '/prices/'.$price->getId().'/history');
        self::assertSelectorNotExists('a[href^="/prices/new"]');
    }

    public function testListsSortingGroupingAndNumberFormats(): void
    {
        $browser = $this->createAuthenticatedBrowser(); $browser->catchExceptions(false); $this->prepareData();
        $client = $this->data['client'];
        // Liste des produits : tableau simple, filtre client, recherche sur le nom du client ou la désignation.
        $crawler = $browser->request('GET', '/products?client='.$client->getId());
        $references = $crawler->filter('tbody tr td:first-child')->each(fn ($td) => trim($td->text()));
        sort($references);
        self::assertSame([$this->data['a']->getReference(), $this->data['b']->getReference()], $references);
        $crawler = $browser->request('GET', '/products?q=shampoing');
        self::assertSame([$this->data['b']->getReference()], $crawler->filter('tbody tr td:first-child')->each(fn ($td) => trim($td->text())));
        $crawler = $browser->request('GET', '/products?q='.urlencode($client->getNomClient()));
        self::assertCount(2, $crawler->filter('tbody tr'));
        // Fiche client : produits associés avec un bouton « Voir ».
        $browser->request('GET', '/clients/'.$client->getId().'/edit');
        self::assertSelectorTextContains('#client-products h2', 'Produits associés (2)');
        self::assertSelectorExists('#client-products a[href="/products/'.$this->data['a']->getId().'"]');
        // Fiche produit : tolérance à 0,1 près ; formulaire : boutons Oui / Non accolés.
        $browser->request('GET', '/products/'.$this->data['a']->getId());
        self::assertSelectorTextContains('.details', '0,5');
        $browser->request('GET', '/products/'.$this->data['a']->getId().'/edit');
        self::assertSelectorExists('#produit_amalgamable.segmented input[type=radio]');
        self::assertInputValueSame('produit[tolerancePlusMoins]', '0.5');
        // Pallier : nom explicite calculé, pertes à 0,1 près et volume sans zéros inutiles.
        $browser->request('GET', '/references/palliers');
        self::assertSelectorTextContains('table', 'Site démo · 1 000 UC · 250 L');
        self::assertSelectorTextContains('table', '3,0 %');
        self::assertSelectorTextNotContains('table', '250.0000');
        // Nouvelle configuration : produits regroupés par client et triés par référence.
        $crawler = $browser->request('GET', '/configurations/new');
        $options = $crawler->filter('select[name="configuration_production[produit]"] optgroup[label="'.$client->getNomClient().'"] option')->each(fn ($o) => $o->attr('value'));
        self::assertSame([(string) $this->data['a']->getId(), (string) $this->data['b']->getId()], $options);
    }

    public function testClientPageListsItsProductsWithCounter(): void
    {
        $browser = $this->createAuthenticatedBrowser(); $browser->catchExceptions(false); $this->prepareData();
        $client = $this->data['client']->getId();
        // Fiche en consultation : compteur et liste des produits, sans bouton d’association.
        $browser->request('GET', '/clients/'.$client);
        self::assertAnySelectorTextContains('h2', 'Produits associés (2)');
        self::assertAnySelectorTextContains('table', $this->data['a']->getReference());
        self::assertSelectorNotExists('a[href^="/products/new"]');
        // Modification : uniquement les informations du client.
        $browser->request('GET', '/clients/'.$client.'/edit');
        self::assertAnySelectorTextNotContains('h2', 'Produits associés');
        self::assertSelectorNotExists('table');
    }
}
