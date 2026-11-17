<?php

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Vérifie le rendu métier des erreurs, les codes HTTP et l’absence de détails techniques dans le HTML.
 */
class ErrorPageTest extends WebTestCase
{
    public function testMissingRouteShowsBrandedPageEvenInDebug(): void
    {
        $browser = self::createClient();
        $browser->request('GET', '/client');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Page introuvable');
        self::assertSelectorExists('a[href="/"]');
        self::assertStringNotContainsString('No route found', $browser->getResponse()->getContent());
    }

    #[DataProvider('errors')]
    public function testErrorsKeepStatusAndHeadersWithoutExposingDetails(int $status, string $title): void
    {
        $browser = self::createClient();
        self::getContainer()->get('event_dispatcher')->addListener(KernelEvents::REQUEST, static function (RequestEvent $event) use ($status): void {
            if ($event->isMainRequest()) {
                throw new HttpException($status, 'PRIVATE_EXCEPTION_DETAILS', headers: ['Retry-After' => '60']);
            }
        }, 64);
        $browser->request('GET', '/test-error');

        self::assertResponseStatusCodeSame($status);
        self::assertResponseHeaderSame('Retry-After', '60');
        self::assertSelectorTextContains('h1', $title);
        self::assertSelectorTextContains('.error-code', (string) $status);
        self::assertStringNotContainsString('PRIVATE_EXCEPTION_DETAILS', $browser->getResponse()->getContent());
    }

    public static function errors(): iterable
    {
        yield [400, 'Demande invalide'];
        yield [403, 'Accès non autorisé'];
        yield [405, 'Action indisponible'];
        yield [429, 'Un peu de patience'];
        yield [500, 'Une erreur est survenue'];
        yield [503, 'Service momentanément indisponible'];
        yield [418, 'Impossible de poursuivre'];
    }
}
