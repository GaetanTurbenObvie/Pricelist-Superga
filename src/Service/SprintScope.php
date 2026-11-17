<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class SprintScope
{
    public function __construct(
        #[Autowire(env: 'int:APP_SPRINT')]
        public readonly int $current,
    ) {
        if ($current < 1 || $current > 5) {
            throw new \InvalidArgumentException('APP_SPRINT doit être compris entre 1 et 5.');
        }
    }

    public function requiredSprint(string $route): int
    {
        return match (true) {
            'dashboard' === $route => 5,
            (bool) preg_match('/^(products|clients)(?:_|$)/', $route) => 2,
            (bool) preg_match('/^(configurations|reference)(?:_|$)/', $route) => 3,
            (bool) preg_match('/^prices(?:_|$)/', $route) => 4,
            default => 1,
        };
    }

    public function isAvailable(string $route): bool
    {
        return $this->current >= $this->requiredSprint($route);
    }
}
