<?php

namespace App\Tests\Support;

use App\Security\{EntraUser, Rights};
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Crée une session Symfony de test sans effectuer de connexion Microsoft réelle.
 * Réserver cet outil aux tests métier ; les tests d’authentification exercent le callback séparément.
 */
trait AuthenticatedBrowser
{
    protected function createAuthenticatedBrowser(): KernelBrowser
    {
        $browser = static::createClient();
        $browser->disableReboot();
        $browser->loginUser(new EntraUser('test-tenant:test-user', time() + 3600, array_keys(Rights::GROUPS)));

        return $browser;
    }
}
