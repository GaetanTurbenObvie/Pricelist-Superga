<?php

namespace App\Tests\Controller;

use App\Entity\{Client, Produit};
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
        foreach (['/', '/products', '/clients', '/configurations', '/prices', '/references', '/references/sites', '/references/palliers', '/references/type-vente', '/products/new', '/configurations/new', '/prices/new', '/clients/'.$this->data['client']->getId(), '/configurations/'.$this->data['configuration']->getId(), '/prices/configuration/'.$this->data['configuration']->getId(), '/prices/new?configuration='.$this->data['configuration']->getId()] as $url) {
            $browser->request('GET', $url); self::assertResponseIsSuccessful();
        }
        // Les référentiels supprimés n’existent plus.
        $browser->catchExceptions(true);
        foreach (['/references/type-cout', '/references/type-commande'] as $url) { $browser->request('GET', $url); self::assertResponseStatusCodeSame(404); }
        // Trois référentiels exactement, conformément au MCD validé.
        self::assertSame(['type-of', 'sites', 'palliers', 'type-vente'], array_keys(\App\Service\Catalog::REFERENCES));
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
        self::assertAnySelectorTextContains('h2', 'Amalgamé avec (1)'); self::assertSelectorTextContains('table', 'Shampoing démo');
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

    /** Sprint 5 : parcours complet par les écrans, client → produit → configuration → tarif → historique. */
    public function testFullJourneyFromClientToPriceHistory(): void
    {
        $browser = $this->createAuthenticatedBrowser(); $browser->catchExceptions(false); $this->prepareData();
        $suffix = bin2hex(random_bytes(4));
        $browser->request('GET', '/clients/new');
        $browser->submitForm('Enregistrer', ['client[nomClient]' => 'Client parcours '.$suffix, 'client[adresseSiegeClient]' => '1 rue de la Recette, Paris']);
        self::assertResponseRedirects();
        $client = $this->em->getRepository(Client::class)->findOneBy(['nomClient' => 'Client parcours '.$suffix]);
        self::assertNotNull($client);

        $browser->request('GET', '/products/new');
        $browser->submitForm('Enregistrer', ['produit[reference]' => 'PARC-'.$suffix, 'produit[designation]' => 'Produit parcours', 'produit[client]' => $client->getId(), 'produit[typeProduit]' => 'Soin', 'produit[typeBusiness]' => 'Full Service', 'produit[amalgamable]' => '0', 'produit[tolerancePlusMoins]' => '0.5']);
        self::assertMatchesRegularExpression('#^/products/\d+$#', $browser->getResponse()->headers->get('Location'));
        $product = $this->em->getRepository(Produit::class)->findOneBy(['reference' => 'PARC-'.$suffix]);

        $browser->request('GET', '/configurations/new');
        $browser->submitForm('Enregistrer', ['configuration_production[produit]' => $product->getId(), 'configuration_production[typeOf]' => $this->data['of']->getId(), 'configuration_production[pallierProduction]' => $this->data['pallier']->getId()]);
        self::assertResponseRedirects();
        $configuration = $this->em->getRepository(\App\Entity\ConfigurationProduction::class)->findOneBy(['produit' => $product]);
        self::assertNotNull($configuration);

        // La configuration propose de créer sa price list.
        $browser->request('GET', '/configurations/'.$configuration->getId());
        self::assertSelectorExists('a[href="/prices/new?configuration='.$configuration->getId().'"]');
        $browser->request('GET', '/prices/new?configuration='.$configuration->getId());
        $browser->submitForm('Enregistrer', ['price_list[dateDebutValidite]' => '2026-01-01', 'price_list[lines][0][type]' => $this->data['sale']->getId(), 'price_list[lines][0][montant]' => '0.75']);
        self::assertResponseRedirects('/prices/configuration/'.$configuration->getId()); $browser->followRedirect();
        self::assertSelectorTextContains('tfoot', '0,75 €');
        $browser->request('GET', '/prices?q=PARC-'.$suffix); self::assertCount(1, $browser->getCrawler()->filter('tbody tr')); self::assertSelectorTextContains('tbody', '0,75 €');

        // La price list montre le tarif en vigueur.
        $browser->request('GET', '/prices/configuration/'.$configuration->getId());
        self::assertSelectorTextContains('h2', 'Tarif en vigueur depuis le 01/01/2026'); self::assertSelectorTextContains('tfoot', '0,75 €');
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
        // Nouveau tarif : création de la price list d’une configuration, avec plusieurs éléments du prix.
        $configuration = $this->data['configuration']->getId();
        $other = (new \App\Entity\TypeVenteProduit())->setLibelle('Transport démo');
        $this->em->persist($other); $this->em->flush();
        $browser->request('GET', '/prices/new');
        self::assertSelectorExists('select[name="price_list[configuration]"] option[value="'.$configuration.'"]');
        $values = $browser->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues();
        $values['price_list']['configuration'] = $configuration; $values['price_list']['dateDebutValidite'] = '2026-09-01';
        $values['price_list']['lines'] = [['type' => $this->data['sale']->getId(), 'montant' => '1.428'], ['type' => $other->getId(), 'montant' => '0.066']];
        $browser->request('POST', '/prices/new', $values);
        // Après enregistrement : price list de la configuration, montants à 3 décimales, prix de vente unitaire.
        self::assertResponseRedirects('/prices/configuration/'.$configuration); $browser->followRedirect();
        self::assertSelectorTextContains('table', '1,428 €'); self::assertSelectorTextContains('tfoot', '1,494 €');
        $browser->request('GET', '/prices'); self::assertSelectorTextContains('table', '1,494 €');
        // Une seule price list par configuration : elle n’est plus proposée à la création, et une seconde est refusée.
        $browser->request('GET', '/prices/new');
        self::assertSelectorNotExists('select[name="price_list[configuration]"] option[value="'.$configuration.'"]');
        $browser->request('POST', '/prices/new', $values); self::assertResponseStatusCodeSame(422);

        // Programmer un tarif depuis la price list : configuration fixée, dernier tarif repris sans zéros inutiles.
        $url = '/prices/new?configuration='.$configuration;
        $browser->request('GET', $url);
        self::assertSelectorExists('select[name="price_list[configuration]"][disabled]');
        self::assertSelectorExists('input[name="price_list[lines][0][montant]"][value="1.428"]');
        self::assertSelectorExists('input[name="price_list[lines][1][montant]"][value="0.066"]');
        $values = $browser->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues();
        // Pas de date antérieure ou égale au tarif en vigueur.
        $values['price_list']['dateDebutValidite'] = '2026-09-01';
        $browser->request('POST', $url, $values); self::assertResponseStatusCodeSame(422); self::assertSelectorTextContains('body', 'Choisissez une date après le 01/09/2026');
        // Au plus 3 décimales.
        $values['price_list']['dateDebutValidite'] = '2099-01-01'; $values['price_list']['lines'][0]['montant'] = '1.4285';
        $browser->request('POST', $url, $values); self::assertResponseStatusCodeSame(422); self::assertSelectorTextContains('body', '3 décimales');
        // Deux fois le même type de vente : refusé.
        $values['price_list']['lines'][0]['montant'] = '1.5'; $values['price_list']['lines'][1]['type'] = $this->data['sale']->getId();
        $browser->request('POST', $url, $values); self::assertResponseStatusCodeSame(422); self::assertSelectorTextContains('body', 'figure déjà');
        // Nouveau tarif complet au 01/01/2099, sans le transport : programmé, le tarif en vigueur reste inchangé.
        unset($values['price_list']['lines'][1]);
        $browser->request('POST', $url, $values); self::assertResponseRedirects('/prices/configuration/'.$configuration); $browser->followRedirect();
        self::assertSelectorTextContains('body', 'Prochain tarif au 01/01/2099'); self::assertSelectorTextContains('body', '1,494 € → 1,50 €');
        // Ressaisi à la même date : le tarif à venir est remplacé.
        $values['price_list']['lines'][0]['montant'] = '1.6';
        $browser->request('POST', $url, $values); self::assertResponseRedirects(); $browser->followRedirect();
        self::assertSelectorTextContains('body', '1,494 € → 1,60 €'); self::assertSelectorTextNotContains('body', '1,50 €');
        // Corriger un tarif à venir : sa date et ses montants, depuis le bouton « Modifier » de la price list.
        $edit = '/prices/configuration/'.$configuration.'/upcoming/2099-01-01/edit';
        self::assertSelectorExists('a[href="'.$edit.'"]');
        $browser->request('GET', $edit);
        self::assertSelectorTextContains('h1', 'Modifier le tarif à venir');
        self::assertSelectorExists('input[name="price_list[dateDebutValidite]"][value="2099-01-01"]');
        $values = $browser->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues();
        $values['price_list']['dateDebutValidite'] = '2098-06-01'; $values['price_list']['lines'][0]['montant'] = '1.7';
        $browser->request('POST', $edit, $values); self::assertResponseRedirects('/prices/configuration/'.$configuration); $browser->followRedirect();
        self::assertSelectorTextContains('body', 'Prochain tarif au 01/06/2098'); self::assertSelectorTextContains('body', '1,494 € → 1,70 €');
        self::assertSelectorTextNotContains('body', '01/01/2099');
        // Le tarif en vigueur ne se corrige pas par ce chemin.
        $browser->request('GET', '/prices/configuration/'.$configuration.'/upcoming/2026-09-01/edit');
        self::assertResponseRedirects('/prices/configuration/'.$configuration);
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
        self::assertSelectorTextContains('table', 'Site démo · 1 000 UC · 250 L · 3 % pertes');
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
        // Modification (maquette 13) : informations du client et, à côté, ses produits associés, toujours sans bouton d’association.
        $browser->request('GET', '/clients/'.$client.'/edit');
        self::assertAnySelectorTextContains('h2', 'Informations du client');
        self::assertAnySelectorTextContains('h2', 'Produits associés (2)');
        self::assertSelectorNotExists('a[href^="/products/new"]');
    }
}
