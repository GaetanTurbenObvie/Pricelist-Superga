<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\Client;
use App\Tests\Support\AuthenticatedBrowser;

/**
 * Vérifie la saisie d’un client via le formulaire HTTP et les réponses de validation.
 */
class ClientFormTest extends WebTestCase
{
    use AuthenticatedBrowser;

    public function testClientFormRendersAndRejectsBlankName(): void
    {
        $browser = $this->createAuthenticatedBrowser();
        $browser->request('GET', '/clients/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="client[_token]"]');
        $browser->submitForm('Enregistrer', ['client[nomClient]' => '', 'client[adresseSiegeClient]' => 'Paris']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('form ul li');
    }

    public function testClientFormPersistsCallerData(): void
    {
        $browser = $this->createAuthenticatedBrowser();
        $browser->disableReboot();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->with(self::callback(fn ($client) => $client instanceof Client && 'Client démo' === $client->getNomClient() && 'Paris' === $client->getAdresseSiegeClient()));
        $em->expects(self::once())->method('flush');
        $controller = self::getContainer()->get(\App\Controller\CatalogController::class);
        (new \ReflectionProperty($controller, 'em'))->setValue($controller, $em);
        $browser->request('GET', '/clients/new');
        $browser->submitForm('Enregistrer', ['client[nomClient]' => 'Client démo', 'client[adresseSiegeClient]' => 'Paris']);
        self::assertResponseRedirects('/clients');
    }

    public function testMissingCsrfIsRejected(): void
    {
        $browser = $this->createAuthenticatedBrowser();
        $browser->request('POST', '/clients/new', ['client' => ['nomClient' => 'Test', 'adresseSiegeClient' => 'Paris']]);
        self::assertResponseStatusCodeSame(422);
    }
}

