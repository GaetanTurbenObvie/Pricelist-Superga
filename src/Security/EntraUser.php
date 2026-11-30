<?php

namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Identité minimale conservée en session, sans utilisateur local en base ni mot de passe.
 * L’identifiant combine le tenant et l’ID d’objet ; expiresAt borne la durée de la session.
 * Les rôles viennent des groupes Entra du jeton (voir Rights) et sont revérifiés à chaque connexion.
 */
final readonly class EntraUser implements UserInterface
{
    /** @param list<string> $roles */
    public function __construct(private string $identifier, public int $expiresAt, public array $roles = [])
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->identifier;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER', ...$this->roles];
    }
}
