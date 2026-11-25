<?php

namespace App\Tests\Service;

use App\Service\SprintScope;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SprintScopeTest extends KernelTestCase
{
    public function testModulesOpenAccordingToTheDeliveryPlan(): void
    {
        foreach (range(1, 5) as $current) {
            $scope = new SprintScope($current);
            foreach (['home' => 1, 'products_amalgames' => 2, 'clients_new' => 2, 'configurations_delete' => 3, 'reference_delete' => 3, 'prices_configuration' => 4, 'dashboard' => 5] as $route => $required) {
                self::assertSame($required, $scope->requiredSprint($route));
                self::assertSame($current >= $required, $scope->isAvailable($route));
            }
            self::assertTrue($scope->isAvailable('app_entra_callback'));
            self::assertTrue($scope->isAvailable('_logout_main'));
        }
    }

    public function testInvalidConfigurationCannotOpenAllModules(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SprintScope(6);
    }
}
