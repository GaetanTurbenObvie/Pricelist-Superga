<?php

namespace App\Tests\Controller;

use App\Service\SprintScope;
use App\Tests\Support\AuthenticatedBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SprintScopeTest extends WebTestCase
{
    use AuthenticatedBrowser;

    public function testSprintOneHomeAndNavigationWithoutBusinessQueries(): void
    {
        $browser = $this->createAuthenticatedBrowser();
        self::getContainer()->set(SprintScope::class, new SprintScope(1));
        $connection = self::getContainer()->get('doctrine')->getConnection();
        self::assertFalse($connection->isConnected());

        $browser->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Sprint 1');
        self::assertSelectorCount(5, 'nav [aria-disabled="true"]');
        self::assertSelectorCount(1, 'nav a');
        self::assertSelectorNotExists('.stats');
        self::assertSelectorNotExists('a[href="/products/new"]');
        self::assertSelectorExists('form[action="/logout"] input[name="_csrf_token"]');
        self::assertFalse($connection->isConnected(), 'L’accueil du socle ne doit pas consulter les données métier.');
    }

    public function testEveryFutureBusinessRouteIsBlockedBeforeReadingOrWritingData(): void
    {
        $browser = $this->createAuthenticatedBrowser();
        $scope = new SprintScope(1);
        self::getContainer()->set(SprintScope::class, $scope);
        $router = self::getContainer()->get('router');
        $connection = self::getContainer()->get('doctrine')->getConnection();
        $checked = 0;

        foreach ($router->getRouteCollection() as $name => $route) {
            if ($scope->isAvailable($name)) {
                continue;
            }

            $parameters = [];
            foreach ($route->compile()->getVariables() as $variable) {
                $parameters[$variable] = match ($variable) {
                    'kind' => 'type-of',
                    'other' => 2,
                    'date' => '2099-01-01',
                    default => 1,
                };
            }
            $url = $router->generate($name, $parameters);
            foreach ($route->getMethods() as $method) {
                $browser->request($method, $url);
                self::assertResponseStatusCodeSame(403, $method.' '.$url);
                self::assertSelectorTextContains('h1', 'Module à venir');
                self::assertSelectorTextContains('.page-heading p', 'sprint '.$scope->requiredSprint($name));
                ++$checked;
            }
        }

        self::assertGreaterThan(20, $checked);
        self::assertFalse($connection->isConnected(), 'Les routes bloquées ne doivent pas accéder à PostgreSQL.');
    }

    public function testAnonymousVisitorStillNeedsMicrosoftAuthentication(): void
    {
        $browser = self::createClient();
        self::getContainer()->set(SprintScope::class, new SprintScope(1));
        $browser->request('GET', '/products');
        self::assertResponseRedirects('/login');
        $browser->followRedirect();
        self::assertSelectorExists('a[href="/login/microsoft"]');
    }

    public function testLaterSprintOpensItsNavigationWithoutOpeningFutureModules(): void
    {
        $browser = $this->createAuthenticatedBrowser();
        self::getContainer()->set(SprintScope::class, new SprintScope(2));
        $browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav a[href="/products"]');
        self::assertSelectorExists('nav a[href="/clients"]');
        self::assertSelectorCount(3, 'nav [aria-disabled="true"]');
        self::assertSelectorNotExists('.stats');
    }
}
