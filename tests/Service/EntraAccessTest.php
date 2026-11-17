<?php

namespace App\Tests\Service;

use App\Security\EntraAccess;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Teste le refus par défaut et l’autorisation par tenant et groupe à partir de claims supposés validés.
 */
class EntraAccessTest extends KernelTestCase
{
    public function testMemberOfConfiguredGroupGetsAccess(): void
    {
        $user = (new EntraAccess('tenant', 'allowed-group'))->userFromVerifiedClaims((object) [
            'tid' => 'tenant', 'oid' => 'user', 'groups' => ['other-group', 'allowed-group'], 'exp' => time() + 3600,
        ]);

        self::assertSame('tenant:user', $user->getUserIdentifier());
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testNonMembersMissingGroupsOverageAndInvalidIdentityAreRejected(): void
    {
        $valid = ['tid' => 'tenant', 'oid' => 'user', 'groups' => ['allowed-group'], 'exp' => time() + 3600];
        foreach ([
            ['groups' => ['other-group']],
            ['groups' => null],
            ['groups' => 'allowed-group'],
            ['groups' => null, '_claim_names' => (object) ['groups' => 'src1']],
            ['tid' => 'another-tenant'],
            ['oid' => ''],
            ['exp' => time() - 1],
        ] as $overrides) {
            try {
                (new EntraAccess('tenant', 'allowed-group'))->userFromVerifiedClaims((object) array_replace($valid, $overrides));
                self::fail('Invalid membership or identity was accepted.');
            } catch (CustomUserMessageAuthenticationException $exception) {
                self::assertStringContainsString('Contactez votre administrateur', $exception->getMessageKey());
            }
        }
    }

    public function testEmptyConfigurationNeverGrantsAccess(): void
    {
        $this->expectException(CustomUserMessageAuthenticationException::class);
        (new EntraAccess('', ''))->userFromVerifiedClaims((object) ['tid' => '', 'oid' => 'user', 'groups' => [''], 'exp' => time() + 3600]);
    }
}
