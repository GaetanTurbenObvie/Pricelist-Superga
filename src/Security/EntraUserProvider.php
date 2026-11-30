<?php

namespace App\Security;

use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Recharge l’identité de session et refuse de prolonger l’accès au-delà du jeton initial.
 * Aucun appel Microsoft Graph n’est effectué : le groupe est revérifié à la prochaine connexion.
 */
final class EntraUserProvider implements UserProviderInterface
{
    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof EntraUser) {
            throw new UnsupportedUserException();
        }
        // Session ouverte avant les droits par groupe (sans rôles) : reconnexion.
        if ($user->expiresAt <= time() || !isset($user->roles)) {
            throw new UserNotFoundException();
        }

        return $user;
    }

    public function supportsClass(string $class): bool
    {
        return EntraUser::class === $class;
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        // Une identité ne peut être créée depuis un identifiant seul : elle doit venir du retour OIDC validé.
        throw new UserNotFoundException();
    }
}
