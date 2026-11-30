<?php

namespace App\Tests\Controller;

use App\Security\{EntraOidc, EntraUser};
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Parcours HTTP de connexion, autorisation et déconnexion.
 * Les revendications OIDC sont simulées ; ces tests ne remplacent pas une recette avec le tenant Microsoft.
 */
class AuthenticationTest extends WebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['ENTRA_TENANT_ID' => 'tenant', 'ENTRA_GROUP_TARIFS' => 'group'] as $key => $value) {
            $_SERVER[$key] = $_ENV[$key] = $value;
            putenv($key.'='.$value);
        }
    }

    public function testLoginShowsMicrosoftAndNoPassword(): void
    {
        $browser = self::createClient();
        $browser->request('GET', '/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/login/microsoft"]');
        self::assertSelectorNotExists('input[type="password"]');
        $stylesheet = $browser->getCrawler()->filter('link[rel="stylesheet"]')->attr('href');
        $browser->request('GET', $stylesheet);
        self::assertResponseIsSuccessful();
    }

    public function testBusinessRouteRequiresAuthentication(): void
    {
        $browser = self::createClient();
        $browser->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testMicrosoftStartRedirectsToProvider(): void
    {
        $browser = self::createClient();
        $oidc = $this->createMock(EntraOidc::class);
        $oidc->method('redirectOrigin')->willReturn('http://localhost');
        $oidc->expects(self::once())->method('authenticate')->willReturn('https://login.microsoftonline.com/tenant/authorize');
        self::getContainer()->set(EntraOidc::class, $oidc);
        $browser->request('GET', '/login/microsoft');
        self::assertResponseRedirects('https://login.microsoftonline.com/tenant/authorize');
    }

    public function testMicrosoftStartUsesCallbackOriginBeforeStartingAuthentication(): void
    {
        $browser = self::createClient();
        $oidc = $this->createMock(EntraOidc::class);
        $oidc->method('redirectOrigin')->willReturn('https://localhost:8000');
        $oidc->expects(self::never())->method('authenticate');
        self::getContainer()->set(EntraOidc::class, $oidc);

        $browser->request('GET', 'https://127.0.0.1:8000/login/microsoft');
        self::assertResponseRedirects('https://localhost:8000/login/microsoft');
    }

    public function testMemberAuthenticatesFromVerifiedClaims(): void
    {
        $browser = self::createClient();
        $oidc = $this->createStub(EntraOidc::class);
        $oidc->method('authenticate')->willReturn((object) ['tid' => 'tenant', 'oid' => 'member', 'groups' => ['group'], 'exp' => time() + 3600]);
        self::getContainer()->set(EntraOidc::class, $oidc);
        $browser->request('GET', '/login/microsoft/callback?code=test&state=test');
        self::assertResponseRedirects('/');
        $user = self::getContainer()->get('security.token_storage')->getToken()?->getUser();
        self::assertInstanceOf(EntraUser::class, $user);
        self::assertSame('tenant:member', $user->getUserIdentifier());
        self::assertSame(['ROLE_USER', 'ROLE_TARIFS'], $user->getRoles());
    }

    public function testNonMemberCannotAuthenticateOrOpenBusinessPages(): void
    {
        $browser = self::createClient();
        $oidc = $this->createStub(EntraOidc::class);
        $oidc->method('authenticate')->willReturn((object) ['tid' => 'tenant', 'oid' => 'outsider', 'groups' => ['other'], 'exp' => time() + 3600]);
        self::getContainer()->set(EntraOidc::class, $oidc);
        $browser->request('GET', '/login/microsoft/callback?code=test&state=test');
        self::assertResponseRedirects('/login');
        $browser->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'ne dispose pas');
        $browser->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testForgedCallbackIsRejectedWithoutMicrosoftRequest(): void
    {
        $browser = self::createClient();
        $browser->request('GET', '/login/microsoft/callback?code=forged&state=forged');
        self::assertResponseRedirects('/login');
        $browser->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'connexion Microsoft a échoué');
    }

    public function testLogoutAndExpiredSessionRemoveAccess(): void
    {
        $browser = self::createClient();
        $browser->loginUser(new EntraUser('tenant:member', time() + 3600, ['ROLE_TARIFS']));
        $browser->request('GET', '/login');
        self::assertResponseRedirects('/');
        $token = self::getContainer()->get('security.csrf.token_manager')->getToken('logout')->getValue();
        $browser->request('POST', '/logout', ['_csrf_token' => $token]);
        self::assertResponseRedirects('/login');
        $browser->request('GET', '/');
        self::assertResponseRedirects('/login');
        $browser->loginUser(new EntraUser('tenant:member', time() - 1, ['ROLE_TARIFS']));
        $browser->request('GET', '/');
        self::assertResponseRedirects('/login');
    }
}
