<?php

namespace App\Tests\Service;

use App\Security\EntraOidc;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Teste les garde-fous OIDC sans échange réseau : configuration absente, state invalide et nettoyage.
 */
class EntraOidcTest extends KernelTestCase
{
    public function testRedirectOriginComesFromConfiguredCallback(): void
    {
        $oidc = new EntraOidc('tenant', 'client', 'secret', 'https://localhost:8000/login/microsoft/callback');
        self::assertSame('https://localhost:8000', $oidc->redirectOrigin());
    }

    public function testInvalidRedirectOriginIsRejected(): void
    {
        $this->expectException(\RuntimeException::class);
        (new EntraOidc('tenant', 'client', 'secret', '//localhost/callback'))->redirectOrigin();
    }

    public function testMissingConfigurationPreventsConnection(): void
    {
        $this->expectException(\RuntimeException::class);
        (new EntraOidc('', '', '', ''))->authenticate(Request::create('/login/microsoft'));
    }

    public function testForgedStateIsRejectedAndTransientSessionIsCleared(): void
    {
        $request = Request::create('/login/microsoft/callback?code=forged&state=forged');
        $request->attributes->set('_route', 'app_entra_callback');
        $session = new Session(new MockArraySessionStorage());
        $session->set('openid_connect_state', 'expected-state');
        $session->set('openid_connect_nonce', 'nonce');
        $session->set('openid_connect_code_verifier', 'verifier');
        $request->setSession($session);
        $previousRequest = $_REQUEST;

        try {
            (new EntraOidc('11111111-1111-1111-1111-111111111111', 'client', 'secret', 'https://example.org/login/microsoft/callback'))->authenticate($request);
            self::fail('Forged state was accepted.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Invalid OIDC callback.', $exception->getMessage());
        }

        self::assertSame($previousRequest, $_REQUEST);
        self::assertSame([], $session->all());
    }
}
