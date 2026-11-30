<?php

namespace App\Tests\Service;

use App\Security\EntraAccess;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Teste le refus par défaut et l’attribution d’un rôle par groupe PriceList à partir de claims supposés validés.
 */
class EntraAccessTest extends KernelTestCase
{
    private const GROUPS = ['ROLE_TARIFS' => 'g-tarifs', 'ROLE_EXPORT' => 'g-export', 'ROLE_CLIENTS' => ''];

    public function testEachPriceListGroupGivesItsRole(): void
    {
        $user = (new EntraAccess('tenant', self::GROUPS))->userFromVerifiedClaims((object) [
            'tid' => 'tenant', 'oid' => 'user', 'groups' => ['other-group', 'g-tarifs', 'g-export'], 'exp' => time() + 3600,
        ]);

        self::assertSame('tenant:user', $user->getUserIdentifier());
        self::assertSame(['ROLE_USER', 'ROLE_TARIFS', 'ROLE_EXPORT'], $user->getRoles());
    }

    public function testNonMembersMissingGroupsOverageAndInvalidIdentityAreRejected(): void
    {
        $valid = ['tid' => 'tenant', 'oid' => 'user', 'groups' => ['g-tarifs'], 'exp' => time() + 3600];
        foreach ([
            ['groups' => ['other-group']],
            ['groups' => ['']],
            ['groups' => null],
            ['groups' => 'g-tarifs'],
            ['groups' => null, '_claim_names' => (object) ['groups' => 'src1']],
            ['tid' => 'another-tenant'],
            ['oid' => ''],
            ['exp' => time() - 1],
        ] as $overrides) {
            try {
                (new EntraAccess('tenant', self::GROUPS))->userFromVerifiedClaims((object) array_replace($valid, $overrides));
                self::fail('Invalid membership or identity was accepted.');
            } catch (CustomUserMessageAuthenticationException $exception) {
                self::assertStringContainsString('Contactez votre administrateur', $exception->getMessageKey());
            }
        }
    }

    public function testEmptyConfigurationNeverGrantsAccess(): void
    {
        $this->expectException(CustomUserMessageAuthenticationException::class);
        (new EntraAccess('', ['ROLE_TARIFS' => '']))->userFromVerifiedClaims((object) ['tid' => '', 'oid' => 'user', 'groups' => [''], 'exp' => time() + 3600]);
    }
}
