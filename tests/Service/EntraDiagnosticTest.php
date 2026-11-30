<?php

namespace App\Tests\Service;

use App\Security\EntraDiagnostic;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * Vérifie que la cause d’un échec de connexion est journalisée avec une piste lisible, au bon niveau, sans secret.
 */
class EntraDiagnosticTest extends TestCase
{
    public static function failures(): array
    {
        return [
            'certificat' => [new \RuntimeException('Curl error: (60) SSL certificate problem: unable to get local issuer certificate'), 'ENTRA_CA_FILE'],
            'configuration' => [new \RuntimeException('La connexion Microsoft Entra ID doit être configurée.'), 'variables ENTRA_*'],
            'secret' => [new \RuntimeException('Error: invalid_client Description: AADSTS7000215: Invalid client secret provided.'), 'secret client invalide'],
            'réseau' => [new \RuntimeException('Curl error: (28) Operation timed out'), 'injoignable'],
            'retour' => [new \RuntimeException('wrapper', 0, new \RuntimeException('Invalid OIDC callback.')), 'retour de connexion non reconnu'],
        ];
    }

    #[DataProvider('failures')]
    public function testTechnicalFailureIsLoggedAsErrorWithHint(\Throwable $exception, string $expectedHint): void
    {
        $logger = $this->logger();
        (new EntraDiagnostic($logger, 'tenant', ['ROLE_TARIFS' => 'group']))->technicalFailure('étape', $exception);
        self::assertSame('error', $logger->records[0]['level']);
        self::assertStringContainsString($expectedHint, $logger->records[0]['context']['hint']);
    }

    public function testRefusalReasonsDistinguishMisconfigurationFromNormalRefusal(): void
    {
        $logger = $this->logger();
        $diagnostic = new EntraDiagnostic($logger, 'tenant', ['ROLE_TARIFS' => 'group']);
        $diagnostic->accessRefused((object) ['tid' => 'tenant', 'oid' => 'u']); // revendication groups absente
        $diagnostic->accessRefused((object) ['tid' => 'tenant', 'oid' => 'u', 'groups' => ['autre']]); // hors groupe
        $diagnostic->accessRefused((object) ['tid' => 'autre', 'oid' => 'u', 'groups' => ['group']]); // autre annuaire
        self::assertSame(['error', 'info', 'error'], array_column($logger->records, 'level'));
        self::assertStringContainsString('revendication « groups »', $logger->records[0]['context']['reason']);
        self::assertStringContainsString('membre d’aucun groupe PriceList', $logger->records[1]['context']['reason']);
        self::assertStringContainsString('autre annuaire', $logger->records[2]['context']['reason']);
    }

    private function logger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            public array $records = [];
            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
    }
}
