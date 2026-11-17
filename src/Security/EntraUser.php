<?php

namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Identité minimale conservée en session, sans utilisateur local en base ni mot de passe.
 * L’identifiant combine le tenant et l’ID d’objet ; expiresAt borne la durée de la session.
 */
final readonly class EntraUser implements UserInterface
{
    public function __construct(private string $identifier, public int $expiresAt)
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->identifier;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }
}
