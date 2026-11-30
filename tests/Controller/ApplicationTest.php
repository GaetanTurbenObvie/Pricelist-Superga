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
        $browser->request('GET', '/'); self::assertResponseRedirects('/products');
        foreach (['/products', '/clients', '/configurations', '/prices', '/references', '/references/sites', '/references/paliers', '/references/type-vente', '/references/types-produit', '/references/types-business', '/products/new', '/configurations/new', '/prices/new', '/clients/'.$this->data['client']->getId(), '/configurations/'.$this->data['configuration']->getId(), '/prices/configuration/'.$this->data['configuration']->getId(), '/prices/new?configuration='.$this->data['configuration']->getId()] as $url) {
            $browser->request('GET', $url); self::assertResponseIsSuccessful();
        }
        // Les référentiels supprimés n’existent plus.
        $browser->catchExceptions(true);
        foreach (['/references/type-cout', '/references/type-commande'] as $url) { $browser->request('GET', $url); self::assertResponseStatusCodeSame(404); }
        // Trois référentiels exactement, conformément au MCD validé.
        self::assertSame(['type-of', 'sites', 'paliers', 'type-vente', 'types-produit', 'types-business'], array_keys(\App\Service\Catalog::REFERENCES));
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
        $browser->submitForm('Enregistrer', ['produit[reference]' => 'PARC-'.$suffix, 'produit[designation]' => 'Produit parcours', 'produit[client]' => $client->getId(), 'produit[typeProduit]' => $this->data['typeProduit']->getId(), 'produit[typeBusiness]' => $this->data['typeBusiness']->getId(), 'produit[amalgamable]' => '0', 'produit[tolerancePlusMoins]' => '0.5']);
        self::assertMatchesRegularExpression('#^/products/\d+$#', $browser->getResponse()->headers->get('Location'));
        $product = $this->em->getRepository(Produit::class)->findOneBy(['reference' => 'PARC-'.$suffix]);

        $browser->request('GET', '/configurations/new');
        $browser->submitForm('Enregistrer', ['configuration_production[produit]' => $product->getId(), 'configuration_production[typeOf]' => $this->data['of']->getId(), 'configuration_production[palierProduction]' => $this->data['palier']->getId()]);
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
        $fields = ['produit[reference]' => $reference, 'produit[designation]' => 'Produit HTTP démo', 'produit[client]' => $this->data['client']->getId(), 'produit[typeProduit]' => $this->data['typeProduit']->getId(), 'produit[typeBusiness]' => $this->data['typeBusiness']->getId(), 'produit[amalgamable]' => '0', 'produit[tolerancePlusMoins]' => '0.5'];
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
        // Programmer : après le début du tarif en vigueur (lendemain au plus tôt) ; sa propre date renvoie vers « Corriger ».
        $tomorrow = (new \DateTimeImmutable('tomorrow', new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
        self::assertSelectorExists('input[name="price_list[dateDebutValidite]"][min="2026-09-02"]');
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
        // Un tarif à venir ne peut pas commencer le même jour que le tarif en vigueur, ni avant : lendemain au plus tôt.
        $edit = '/prices/configuration/'.$configuration.'/upcoming/2098-06-01/edit';
        $browser->request('GET', $edit);
        self::assertSelectorExists('input[name="price_list[dateDebutValidite]"][min="2026-09-02"]');
        $values = $browser->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues(); $values['price_list']['dateDebutValidite'] = '2026-09-01';
        $browser->request('POST', $edit, $values); self::assertResponseStatusCodeSame(422); self::assertSelectorTextContains('body', 'Choisissez une date après le 01/09/2026');
        // Le tarif en vigueur ne se corrige pas par ce chemin.
        $browser->request('GET', '/prices/configuration/'.$configuration.'/upcoming/2026-09-01/edit');
        self::assertResponseRedirects('/prices/configuration/'.$configuration);
        // « Corriger » le tarif en vigueur, à une date entre son début et aujourd’hui : prérempli avec ce tarif et sa date de début.
        $correct = '/prices/new?configuration='.$configuration.'&corriger=1';
        $browser->request('GET', '/prices/configuration/'.$configuration); self::assertSelectorExists('a[href="'.$correct.'"]');
        $browser->request('GET', $correct);
        $today = (new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
        // Premier tarif de la price list : pas de tarif précédent, donc pas de borne basse ; jamais après aujourd’hui.
        self::assertSelectorExists('input[name="price_list[dateDebutValidite]"][value="2026-09-01"][max="'.$today.'"]:not([min])');
        $values = $browser->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues();
        // Une date future n’est pas une correction : elle se programme.
        $values['price_list']['dateDebutValidite'] = $tomorrow;
        $browser->request('POST', $correct, $values); self::assertResponseStatusCodeSame(422); self::assertSelectorTextContains('body', 'utilisez « Programmer un tarif »');
        // Tarif oublié (prix du 01/10/2026 saisi plus tard) : « Programmer un tarif » à cette date passée ; il s’applique depuis
        // le 01/10, le tarif du 01/09 jusque-là, puis dans l’historique.
        $browser->request('GET', $url);
        $values = $browser->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues();
        $values['price_list']['dateDebutValidite'] = '2026-10-01'; $values['price_list']['lines'] = [['type' => $this->data['sale']->getId(), 'montant' => '1.45']];
        $browser->request('POST', $url, $values); self::assertResponseRedirects('/prices/configuration/'.$configuration); $browser->followRedirect();
        self::assertSelectorTextContains('h2', 'Tarif en vigueur depuis le 01/10/2026');
        self::assertSelectorTextContains('.price-history', 'Du 01/09/2026 au 30/09/2026');
        // Tarif saisi après sa date d’effet : le remplacement indique la date de saisie (aujourd’hui).
        $saisi = (new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris')))->format('d/m/Y');
        self::assertSelectorTextContains('.price-history', 'Remplacé le '.$saisi.' par le tarif du 01/10/2026, saisi en retard : ce prix est resté affiché jusqu’au '.$saisi);
        self::assertSelectorTextContains('.flash.info', 'Saisi en retard : saisi le '.$saisi.' avec effet au 01/10/2026');
        self::assertSelectorTextContains('.price-history', '1,494 €');
        // Nouvelle correction : le tarif en vigueur est maintenant celui du 01/10/2026.
        $browser->request('GET', $correct);
        self::assertSelectorTextContains('h1', 'Corriger le tarif en vigueur');
        self::assertSelectorExists('input[name="price_list[dateDebutValidite]"][value="2026-10-01"]');
        self::assertSelectorExists('input[name="price_list[lines][0][montant]"][value="1.45"]');
        $values = $browser->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues();
        // Seul le tarif en vigueur se corrige : pas au-delà du tarif précédent (01/09/2026), lendemain au plus tôt.
        self::assertSelectorExists('input[name="price_list[dateDebutValidite]"][min="2026-09-02"][max="'.$today.'"]');
        $values['price_list']['dateDebutValidite'] = '2026-09-01';
        $browser->request('POST', $correct, $values); self::assertResponseStatusCodeSame(422); self::assertSelectorTextContains('body', 'les tarifs précédents ne se modifient pas');
        // Correction depuis le début du tarif (même date) : elle s’applique, la saisie corrigée reste dans l’historique.
        $values['price_list']['dateDebutValidite'] = '2026-10-01';
        $values['price_list']['lines'][0]['montant'] = '1.48';
        $browser->request('POST', $correct, $values); self::assertResponseRedirects('/prices/configuration/'.$configuration); $browser->followRedirect();
        self::assertSelectorTextContains('h2', 'Tarif en vigueur depuis le 01/10/2026'); self::assertSelectorTextContains('tfoot', '1,48 €');
        self::assertSelectorTextContains('body', 'Tarif corrigé');
        self::assertSelectorTextContains('.price-history', 'Tarif du 01/10/2026Saisie erronée, affichée jusqu’à sa correction le'); self::assertSelectorTextContains('.price-history', '1,45 €');
        // Seconde correction : la plus récente s’applique, les deux précédentes restent consultables.
        $values['price_list']['lines'][0]['montant'] = '1.5';
        $browser->request('POST', $correct, $values); self::assertResponseRedirects(); $crawler = $browser->followRedirect();
        self::assertSelectorTextContains('tfoot', '1,50 €');
        self::assertCount(2, $crawler->filter('.price-history tbody tr')->reduce(fn ($tr) => str_contains($tr->text(), 'Tarif du 01/10/2026Saisie erronée, affichée jusqu’à sa correction le')));
        self::assertSelectorTextContains('.price-history', '1,48 €');
        // Erreur de date : le tarif aurait dû commencer le 15/09/2026. Il s’applique depuis cette date ; le tarif précédent,
        // inchangé, s’arrête le 15/09 ; la saisie du 01/10 reste dans l’historique.
        $values['price_list']['dateDebutValidite'] = '2026-09-15';
        $browser->request('POST', $correct, $values); self::assertResponseRedirects(); $crawler = $browser->followRedirect();
        self::assertSelectorTextContains('h2', 'Tarif en vigueur depuis le 15/09/2026'); self::assertSelectorTextContains('tfoot', '1,50 €');
        self::assertSelectorTextContains('body', 'Tarif corrigé');
        self::assertSelectorTextContains('.price-history', 'Du 01/09/2026 au 14/09/2026');
        self::assertCount(3, $crawler->filter('.price-history tbody tr')->reduce(fn ($tr) => str_contains($tr->text(), 'Tarif du 01/10/2026Saisie erronée, affichée jusqu’à sa correction le')));
        // « Modifier » le tarif à venir en avançant sa date avant aujourd’hui (01/11/2026, après le tarif en vigueur du 15/09) :
        // il entre en vigueur, le tarif du 15/09 s’applique jusqu’au 01/11.
        $edit = '/prices/configuration/'.$configuration.'/upcoming/2098-06-01/edit';
        $browser->request('GET', $edit); self::assertSelectorExists('input[name="price_list[dateDebutValidite]"][min="2026-09-16"]');
        $values = $browser->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues(); $values['price_list']['dateDebutValidite'] = '2026-11-01';
        $browser->request('POST', $edit, $values); self::assertResponseRedirects('/prices/configuration/'.$configuration); $browser->followRedirect();
        self::assertSelectorTextContains('h2', 'Tarif en vigueur depuis le 01/11/2026'); self::assertSelectorTextContains('tfoot', '1,70 €');
        self::assertSelectorTextContains('.price-history', 'Du 15/09/2026 au 31/10/2026');
        // Erreur de date dans l’autre sens : le tarif du 01/11 aurait dû commencer le 10/11. « Corriger » à une date plus tardive :
        // la saisie du 01/11 est corrigée, le tarif du 15/09 s’applique jusqu’au 10/11.
        $browser->request('GET', $correct);
        $values = $browser->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues(); $values['price_list']['dateDebutValidite'] = '2026-11-10';
        $browser->request('POST', $correct, $values); self::assertResponseRedirects('/prices/configuration/'.$configuration); $browser->followRedirect();
        self::assertSelectorTextContains('h2', 'Tarif en vigueur depuis le 10/11/2026'); self::assertSelectorTextContains('tfoot', '1,70 €');
        self::assertSelectorTextContains('.price-history', 'Du 15/09/2026 au 09/11/2026');
        // La correction est expliquée comme telle, sans parler de retard de saisie.
        self::assertSelectorTextContains('.flash.info', 'il remplace la saisie erronée du 01/11/2026, affichée jusqu’à cette correction');
        self::assertSelectorTextContains('.price-history', 'Remplacé par le tarif du 10/11/2026, corrigé le');
        self::assertSelectorTextNotContains('.price-history', 'saisi en retard');
        self::assertSelectorTextContains('.price-history', 'Tarif du 01/11/2026Saisie erronée, affichée jusqu’à sa correction le');
    }

    /** Prix de vente unitaire et prix de vente global (Fabrication au palier + frais globaux), jamais divisé. */
    public function testPriceListShowsUnitAndGlobalPricesWithFabricationAtPalier(): void
    {
        $browser = $this->createAuthenticatedBrowser(); $browser->catchExceptions(false); $this->prepareData();
        $types = $this->em->getRepository(\App\Entity\TypeVenteProduit::class);
        $fabrication = $types->findOneBy(['libelle' => 'Fabrication']); $conditionnement = $types->findOneBy(['libelle' => 'Conditionnement']);
        $reglage = (new \App\Entity\TypeVenteProduit())->setLibelle('Réglage démo')->setMode(\App\Enum\ModeTypeVente::Global);
        $this->em->persist($reglage); $this->em->flush();
        $browser->request('GET', '/prices/new');
        // Saisie : deux totaux, et la Fabrication proposée « au palier ».
        self::assertSelectorExists('#price-total'); self::assertSelectorExists('#price-total-global');
        self::assertSelectorExists('select[name="price_list[lines][0][type]"] option[value="'.$fabrication->getId().'"][data-mode="Palier"]');
        $values = $browser->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues();
        $values['price_list']['configuration'] = $this->data['configuration']->getId(); $values['price_list']['dateDebutValidite'] = '2026-01-01';
        $values['price_list']['lines'] = [['type' => $fabrication->getId(), 'montant' => '5000'], ['type' => $conditionnement->getId(), 'montant' => '0.48'], ['type' => $this->data['sale']->getId(), 'montant' => '0.12'], ['type' => $reglage->getId(), 'montant' => '100']];
        $browser->request('POST', '/prices/new', $values); self::assertResponseRedirects(); $crawler = $browser->followRedirect();
        $totals = $crawler->filter('tfoot tr')->each(fn ($tr) => implode(' ', $tr->filter('td')->each(fn ($td) => trim($td->text()))));
        // 0,48 + 0,12 = 0,60 € ; global : 5 000 € de Fabrication + 100 € de réglage (rien n'est divisé par 1 000 UC).
        self::assertSame(['Prix de vente unitaire 0,60 €', 'Prix de vente global 5 100,00 €'], $totals);
        self::assertSelectorTextContains('tbody', 'Au palier'); self::assertSelectorTextContains('tbody', 'Coût au palier de production');
        $browser->request('GET', '/prices?q='.$this->data['a']->getReference());
        self::assertSelectorTextContains('thead', 'Prix de vente global'); self::assertSelectorTextContains('tbody', '0,60 €'); self::assertSelectorTextContains('tbody', '5 100,00 €');
        // Fabrication et Conditionnement figés : pas de « Modifier », et l’adresse de modification renvoie à la liste.
        $browser->request('GET', '/references/type-vente?q=fabrication');
        self::assertSelectorTextNotContains('tbody', 'Figé'); self::assertSelectorNotExists('a[href="/references/type-vente/'.$fabrication->getId().'/edit"]');
        $browser->request('GET', '/references/type-vente/'.$fabrication->getId().'/edit'); self::assertResponseRedirects('/references/type-vente');
        // Un frais annexe se crée en unitaire ou global, jamais au palier.
        $browser->request('GET', '/references/type-vente/new');
        self::assertSelectorExists('input[name="type_vente_produit[mode]"][value="Unitaire"]'); self::assertSelectorExists('input[name="type_vente_produit[mode]"][value="Global"]');
        self::assertSelectorNotExists('input[name="type_vente_produit[mode]"][value="Palier"]');
    }

    public function testListsSortingGroupingAndNumberFormats(): void
    {
        $browser = $this->createAuthenticatedBrowser(); $browser->catchExceptions(false); $this->prepareData();
        $client = $this->data['client'];
        // Filtres type de produit / type de business : valeurs du référentiel.
        $crawler = $browser->request('GET', '/products?typeProduit='.$this->data['typeProduit']->getId().'&typeBusiness='.$this->data['typeBusiness']->getId());
        self::assertCount(2, $crawler->filter('tbody tr')); self::assertSelectorTextContains('tbody', 'Type produit démo');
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
        // Palier : nom explicite calculé, pertes à 0,1 près et volume sans zéros inutiles.
        $browser->request('GET', '/references/paliers');
        self::assertSelectorTextContains('table', 'Site démo · 1 000 UC · 250 L · 3 % pertes');
        self::assertSelectorTextContains('table', '3,0 %');
        self::assertSelectorTextNotContains('table', '250.0000');
        // Nouvelle configuration : produits regroupés par client et triés par référence.
        $crawler = $browser->request('GET', '/configurations/new');
        $options = $crawler->filter('select[name="configuration_production[produit]"] optgroup[label="'.$client->getNomClient().'"] option')->each(fn ($o) => $o->attr('value'));
        self::assertSame([(string) $this->data['a']->getId(), (string) $this->data['b']->getId()], $options);
    }

    /** « Nouveau produit » à partir d’un produit existant : nouvelle référence obligatoire et unique, puis fiche du nouveau produit. */
    public function testNewProductFromExistingProduct(): void
    {
        $browser = $this->createAuthenticatedBrowser(); $browser->catchExceptions(false); $this->prepareData();
        $a = $this->data['a'];
        // Plus de bouton sur la fiche produit : la copie part de « Nouveau produit ».
        $browser->request('GET', '/products/'.$a->getId());
        self::assertSelectorNotExists('a[href="/products/'.$a->getId().'/copy"]');
        $browser->request('GET', '/products/new');
        self::assertSelectorExists('#copy-source optgroup[label="'.$a->getClient()->getNomClient().'"] option[value="'.$a->getId().'"]');
        $browser->request('GET', '/products/new/from'); self::assertResponseRedirects('/products/new');
        $browser->request('GET', '/products/new/from?produit='.$a->getId()); self::assertResponseRedirects('/products/'.$a->getId().'/copy');
        $browser->followRedirect();
        self::assertSelectorTextContains('h1', 'Nouveau produit à partir de '.$a->getReference());
        self::assertSelectorTextContains('.details', 'Configurations (1)');
        // Référence déjà prise : refusée.
        $browser->submitForm('Enregistrer', ['product_copy[reference]' => $this->data['b']->getReference()]);
        self::assertResponseStatusCodeSame(422); self::assertSelectorTextContains('body', 'Cette référence existe déjà');
        $browser->submitForm('Enregistrer', ['product_copy[reference]' => $a->getReference().'-R']);
        self::assertResponseRedirects(); $browser->followRedirect();
        self::assertSelectorTextContains('h1', 'Produit '.$a->getReference().'-R');
        self::assertSelectorTextContains('body', 'créé par copie de '.$a->getReference());
        self::assertAnySelectorTextContains('h2', 'Amalgamé avec (1)');
    }

    /** Export des tarifs : bouton dans Tarifs, filtres et période, fichier Excel avec une colonne par élément du prix. */
    public function testPriceExportFiltersPeriodsAndDownloadsExcel(): void
    {
        $browser = $this->createAuthenticatedBrowser(); $browser->catchExceptions(false); $this->prepareData();
        $this->price('2025-01-01', '0.90'); $this->price('2026-09-01', '1.00'); $this->price('2099-01-01', '1.10');
        $browser->request('GET', '/prices');
        self::assertSelectorExists('.page-heading a[href="/prices/export"]');
        $client = $this->data['client']->getId();
        $reference = $this->data['a']->getReference();
        $count = function (array $query) use ($browser, $client): int {
            $browser->request('GET', '/prices/export', $query + ['client' => $client]);
            self::assertResponseIsSuccessful();
            return $browser->getCrawler()->filter('.table-wrap tbody td[data-col="reference"]')->count();
        };
        // Par défaut : le tarif en vigueur aujourd'hui.
        self::assertSame(1, $count([]));
        self::assertSelectorTextContains('tbody', 'En vigueur');
        self::assertSelectorTextContains('tbody', '1,00 €');
        self::assertSelectorExists('input[name="statuts[]"][value="vigueur"][checked]');
        self::assertSame(['En vigueur', 'À venir', 'Terminés'], $browser->getCrawler()->filter('.status-choice:not(.period-choice) label')->each(fn ($l) => $l->text()));
        // Dates : « Depuis » par défaut, sans date (aucune limite) ; un seul choix.
        self::assertSame(['Depuis', 'Période'], $browser->getCrawler()->filter('.period-choice label')->each(fn ($l) => $l->text()));
        self::assertSelectorExists('input[name=periode][value=depuis][checked]');
        self::assertSelectorExists('input[name=du]'); self::assertSelectorNotExists('input[name=au]');
        // Statuts cochés (un tarif de chaque : terminé en 2025, en vigueur, à venir) ; aucun statut valable : en vigueur.
        foreach ([[['futur'], 1], [['vigueur', 'futur'], 2], [['termine'], 1], [['vigueur', 'futur', 'termine'], 3], [['inconnu'], 1]] as [$statuses, $expected]) {
            self::assertSame($expected, $count(['statuts' => $statuses]), implode(',', $statuses));
        }
        $count(['statuts' => ['termine']]);
        self::assertSelectorTextContains('tbody .export-status.past', 'Terminé'); self::assertSelectorTextContains('tbody', '0,90 €');
        $all = ['vigueur', 'futur', 'termine'];
        // Depuis le : les tarifs appliqués à partir de cette date (celui en cours à cette date compris).
        self::assertSame(3, $count(['statuts' => $all, 'periode' => 'depuis', 'du' => '2025-06-01']));
        self::assertSame(2, $count(['statuts' => $all, 'periode' => 'depuis', 'du' => '2026-10-01']));
        self::assertSelectorExists('input[name=du]'); self::assertSelectorNotExists('input[name=au]');
        // Du … au : les tarifs appliqués entre ces dates ; statut et période se combinent.
        self::assertSame(1, $count(['statuts' => $all, 'periode' => 'entre', 'du' => '2025-06-01', 'au' => '2025-12-31']));
        self::assertSelectorExists('input[name=au]');
        self::assertSame(2, $count(['statuts' => $all, 'periode' => 'entre', 'du' => '2025-06-01', 'au' => '2026-12-31']));
        self::assertSame(1, $count(['statuts' => ['vigueur'], 'periode' => 'entre', 'du' => '2025-06-01', 'au' => '2026-12-31']));
        // Une fin avant le début est ignorée ; une période sans date ne filtre rien.
        self::assertSame(3, $count(['statuts' => $all, 'periode' => 'entre', 'du' => '2025-06-01', 'au' => '2025-01-01']));
        self::assertSame(3, $count(['statuts' => $all, 'periode' => 'depuis']));
        // Filtres combinés : rien ne correspond.
        self::assertSame(0, $count(['type_of' => '999999999']));
        self::assertSelectorTextContains('tbody', 'Aucun tarif');

        // Panneau « Colonnes de l’export » : colonnes du tableau et éléments du prix non vides cochés par défaut, tout décochable.
        $browser->request('GET', '/prices/export', ['client' => $client]);
        $element = 'e'.$this->data['sale']->getId();
        self::assertSelectorExists('#column-panel input[value="statut"][checked]');
        self::assertSelectorExists('#column-panel input[value="'.$element.'"][checked]');
        // Éléments du référentiel sans aucune valeur dans les tarifs filtrés : proposés, non cochés, signalés vides.
        self::assertSelectorExists('#column-panel .column-choice.empty input:not([checked])');
        self::assertSelectorTextContains('#column-panel .column-choice.empty', '(0)');
        self::assertSelectorNotExists('#column-panel .column-choice.empty input[value="'.$element.'"]');
        self::assertSelectorNotExists('#column-panel input[value="site"]');
        self::assertSelectorTextContains('#column-toggle', 'Choisir les colonnes de l’export');
        self::assertSelectorExists('th[data-col="statut"]:not([hidden])');
        self::assertSelectorExists('th[data-col="'.$element.'"]:not([hidden])');
        $xlsx = function (array $query) use ($browser, $client): string {
            $browser->request('GET', '/prices/export/xlsx', $query + ['client' => $client, 'statuts' => ['vigueur', 'futur']]);
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $file = tempnam(sys_get_temp_dir(), 'xlsx');
            file_put_contents($file, $browser->getInternalResponse()->getContent());
            $zip = new \ZipArchive(); self::assertTrue($zip->open($file));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml'); $zip->close(); unlink($file);
            return $sheet;
        };
        $sheet = $xlsx([]);
        // Nom explicite : période puis filtres choisis.
        self::assertStringContainsString(rawurlencode('Tarifs en vigueur et à venir au '.(new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris')))->format('d-m-Y').' - Client démo test.xlsx'), (string) $browser->getResponse()->headers->get('Content-Disposition'));
        foreach ([$reference, "Prix de vente\nunitaire", 'En vigueur', 'À venir', 'Client démo test', "Produit fini démo\n(unitaire)"] as $text) {
            self::assertStringContainsString(htmlspecialchars($text, ENT_XML1), $sheet);
        }
        self::assertStringContainsString('<t>Statut</t>', $sheet);
        // Statut et élément décochés à la main : absents (une clé inconnue est ignorée).
        $sheet = $xlsx(['off' => ['statut', $element, 'site']]);
        self::assertStringNotContainsString(htmlspecialchars("Produit fini démo\n(unitaire)", ENT_XML1), $sheet);
        self::assertStringNotContainsString('<t>Statut</t>', $sheet);
        self::assertStringContainsString(htmlspecialchars($reference, ENT_XML1), $sheet);
        // Le choix est gardé en rechargeant la page (changement de filtre).
        $browser->request('GET', '/prices/export', ['client' => $client, 'off' => ['statut']]);
        self::assertSelectorExists('th[data-col="statut"][hidden]');
        self::assertSelectorExists('#column-state input[name="off[]"][value="statut"]');
        // Toutes les colonnes du tableau décochées : on les remet (jamais de tableau vide).
        $browser->request('GET', '/prices/export', ['client' => $client, 'off' => array_keys(\App\Service\PriceExport::BASE)]);
        self::assertSelectorExists('th[data-col="reference"]:not([hidden])');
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
