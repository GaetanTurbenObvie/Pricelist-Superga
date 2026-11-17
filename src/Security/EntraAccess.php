<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Autorise uniquement les identités du tenant et du groupe configurés.
 * Cette classe attend des revendications déjà vérifiées cryptographiquement par EntraOidc.
 */
class EntraAccess
{
    public function __construct(
        #[Autowire(env: 'ENTRA_TENANT_ID')] private string $tenantId,
        #[Autowire(env: 'ENTRA_ALLOWED_GROUP_ID')] private string $groupId,
    ) {
    }

    public function userFromVerifiedClaims(object $claims): EntraUser
    {
        // Refus par défaut, notamment si Microsoft omet groups en cas de dépassement ; aucun repli permissif.
        if ('' === $this->tenantId || '' === $this->groupId
            || ($claims->tid ?? null) !== $this->tenantId
            || !\is_array($claims->groups ?? null)
            || !\in_array($this->groupId, $claims->groups, true)
            || !\is_string($claims->oid ?? null) || '' === $claims->oid
            || !\is_int($claims->exp ?? null) || $claims->exp <= time()) {
            throw new CustomUserMessageAuthenticationException('Votre compte ne dispose pas de l’accès à cette application. Contactez votre administrateur.');
        }

        return new EntraUser($this->tenantId.':'.$claims->oid, $claims->exp);
    }
}
