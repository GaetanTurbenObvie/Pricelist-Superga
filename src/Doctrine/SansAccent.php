<?php

namespace App\Doctrine;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * Fonction DQL SANS_ACCENT(champ) : texte en minuscules et sans accents, pour une recherche
 * insensible à la casse et aux accents (« etiquetage » trouve « Étiquetage »).
 * Utilise TRANSLATE de PostgreSQL : aucune extension ni migration nécessaire.
 * Le texte saisi doit être normalisé de la même façon avec SansAccent::fold().
 */
final class SansAccent extends FunctionNode
{
    private const FROM = 'àáâãäåçèéêëìíîïñòóôõöùúûüýÿ';
    private const TO = 'aaaaaaceeeeiiiinooooouuuuyy';

    private Node $value;

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->value = $parser->StringPrimary();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        return sprintf("TRANSLATE(LOWER(%s), '%s', '%s')", $this->value->dispatch($sqlWalker), self::FROM, self::TO);
    }

    /** Même normalisation côté PHP pour le texte recherché. */
    public static function fold(string $text): string
    {
        return strtr(mb_strtolower(trim($text)), array_combine(mb_str_split(self::FROM), mb_str_split(self::TO)));
    }
}
