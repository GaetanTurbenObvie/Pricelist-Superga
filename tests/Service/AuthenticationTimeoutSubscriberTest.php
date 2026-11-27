<?php

namespace App\Tests\Service;

use App\EventSubscriber\AuthenticationTimeoutSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Teste le délai d’inactivité avec une session et un token en mémoire.
 */
class AuthenticationTimeoutSubscriberTest extends TestCase
{
    public function testExpiredSessionIsInvalidatedAndRedirected(): void
    {
        [$subscriber, $event, $session, $tokenStorage] = $this->createAuthenticatedRequest(time() - 601);

        $subscriber->onKernelRequest($event);

        self::assertSame('/login', $event->getResponse()?->headers->get('Location'));
        self::assertNull($tokenStorage->getToken());
        self::assertNull($session->get('last_activity'));
    }

    public function testActivityBeforeTimeoutRenewsSlidingDeadline(): void
    {
        $previousActivity = time() - 590;
        [$subscriber, $event, $session, $tokenStorage] = $this->createAuthenticatedRequest($previousActivity);

        $subscriber->onKernelRequest($event);

        self::assertNull($event->getResponse());
        self::assertGreaterThanOrEqual($previousActivity, $session->get('last_activity'));
        self::assertLessThanOrEqual(time(), $session->get('last_activity'));
        self::assertNotNull($tokenStorage->getToken());
    }

    /** Reconnexion après une longue absence : l’ancienne activité ne doit pas déconnecter dès la première page. */
    public function testLoginSuccessResetsActivityOfPreviousSession(): void
    {
        [$subscriber, $event, $session, $tokenStorage] = $this->createAuthenticatedRequest(time() - 7200);
        $authenticator = $this->createStub(\Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface::class);
        $passport = new \Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport(new \Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge('shared_user'));
        $subscriber->onLoginSuccess(new \Symfony\Component\Security\Http\Event\LoginSuccessEvent($authenticator, $passport, $tokenStorage->getToken(), $event->getRequest(), null, 'main'));

        $subscriber->onKernelRequest($event);

        self::assertNull($event->getResponse());
        self::assertNotNull($tokenStorage->getToken());
    }

    /** @return array{AuthenticationTimeoutSubscriber, RequestEvent, Session, TokenStorage} */
    private function createAuthenticatedRequest(int $lastActivity): array
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set('last_activity', $lastActivity);

        $request = Request::create('/');
        $request->attributes->set('_route', 'home');
        $request->setSession($session);

        $kernel = $this->createStub(HttpKernelInterface::class);
        $event = new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST);
        $tokenStorage = new TokenStorage();
        $user = new InMemoryUser('shared_user', 'unused-hash', ['ROLE_USER']);
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/login');
        $subscriber = new AuthenticationTimeoutSubscriber($tokenStorage, $urlGenerator);

        return [$subscriber, $event, $session, $tokenStorage];
    }
}
