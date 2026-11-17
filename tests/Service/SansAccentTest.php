<?php

namespace App\Tests\Service;

use App\Doctrine\SansAccent;
use PHPUnit\Framework\TestCase;

/** Recherche insensible aux accents et à la casse : même normalisation pour le texte saisi et les colonnes. */
class SansAccentTest extends TestCase
{
    public function testFoldRemovesAccentsAndCase(): void
    {
        self::assertSame('etiquetage', SansAccent::fold('Étiquetage'));
        self::assertSame('creme main', SansAccent::fold('  CRÈME main '));
        self::assertSame('coffret decouverte', SansAccent::fold('Coffret découverte'));
        self::assertSame('facon garcon', SansAccent::fold('Façon garçon'));
    }
}
