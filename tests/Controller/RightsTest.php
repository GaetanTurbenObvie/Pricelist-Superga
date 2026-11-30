<?php

namespace App\Tests\Controller;

use App\Security\EntraUser;
use App\Tests\Support\PostgresqlData;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Droits par groupe Entra : le menu n’affiche que les espaces autorisés, les autres pages sont refusées,
 * l’arrivée se fait sur le premier espace autorisé et l’export dépend du seul groupe Export.
 */
class RightsTest extends WebTestCase
{
    use PostgresqlData;

    public function testTarifsOnlyUserSeesOnlyTarifsWithoutExport(): void
    {
        $browser = self::createClient();
        $browser->loginUser(new EntraUser('tenant:tarifs', time() + 3600, ['ROLE_TARIFS']));

        $browser->request('GET', '/');
        self::assertResponseRedirects('/prices');
        $browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame(['Tarifs'], $browser->getCrawler()->filter('nav a span')->each(fn ($span) => $span->text()));
        self::assertSelectorNotExists('a[href="/prices/export"]');

        foreach (['/products', '/configurations', '/clients', '/references/type-of', '/prices/export', '/prices/export/xlsx'] as $url) {
            $browser->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testExportGroupShowsTheButtonAndOpensTheExport(): void
    {
        $browser = self::createClient();
        $browser->loginUser(new EntraUser('tenant:export', time() + 3600, ['ROLE_CLIENTS', 'ROLE_TARIFS', 'ROLE_EXPORT']));

        $browser->request('GET', '/');
        self::assertResponseRedirects('/prices');
        $browser->followRedirect();
        self::assertSame(['Tarifs', 'Clients'], $browser->getCrawler()->filter('nav a span')->each(fn ($span) => $span->text()));
        self::assertSelectorExists('a[href="/prices/export"]');
        $browser->request('GET', '/prices/export');
        self::assertResponseIsSuccessful();
    }

    public function testClientsListOpensTheFileAndProductButtonsNeedTheProductRight(): void
    {
        foreach ([['ROLE_CLIENTS'], ['ROLE_CLIENTS', 'ROLE_PRODUITS']] as $roles) {
            self::ensureKernelShutdown();
            $browser = self::createClient(); $browser->disableReboot();
            $browser->loginUser(new EntraUser('tenant:clients', time() + 3600, $roles));
            $this->prepareData();
            $id = $this->data['client']->getId();
            // Liste : nom du client non cliquable, « Voir » seulement (on modifie depuis la fiche).
            $browser->request('GET', '/clients', ['q' => 'Client démo test']);
            self::assertSelectorNotExists('tbody a.primary-link');
            self::assertSelectorExists('tbody a[href="/clients/'.$id.'"]');
            self::assertSelectorNotExists('tbody a[href$="/edit"]');
            $browser->request('GET', '/clients/'.$id);
            self::assertSelectorExists('.page-heading a[href="/clients/'.$id.'/edit"]');
            // Produits associés : « Voir » (fiche produit) seulement avec le droit Produits.
            $granted = \in_array('ROLE_PRODUITS', $roles, true);
            self::assertSame($granted ? 2 : 0, $browser->getCrawler()->filter('a[href^="/products/"]')->count());
            self::assertSame($granted, \in_array('Actions', $browser->getCrawler()->filter('th')->each(fn ($th) => $th->text()), true));
            $this->em->getConnection()->rollBack();
        }
    }

    public function testGroupWithoutScreenGivesNoPage(): void
    {
        $browser = self::createClient();
        $browser->loginUser(new EntraUser('tenant:augmentations', time() + 3600, ['ROLE_AUGMENTATIONS']));
        $browser->request('GET', '/');
        self::assertResponseStatusCodeSame(403);
    }
}
