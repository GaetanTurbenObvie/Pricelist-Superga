<?php

namespace App\Entity;

use App\Repository\PallierProductionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Pallier de production d’un site : quantité conditionnée, volume fabriqué, leurs unités
 * et le pourcentage de pertes, qui diminue généralement quand le pallier augmente.
 * Le nom Pallier est conservé pour correspondre au modèle et au schéma existants.
 * Deux palliers ne peuvent pas avoir le même site, les mêmes quantité et volume et les mêmes unités :
 * contrôle côté serveur (site comparé sans tenir compte de la casse ni des espaces), sans index en base.
 */
#[ORM\Entity(repositoryClass: PallierProductionRepository::class)]
#[ORM\Table(name: 'pallier_production')]
#[UniqueEntity(fields: ['siteProduction', 'quantiteConditionnee', 'uniteConditionnement', 'volumeFabrique', 'uniteFabrication'], repositoryMethod: 'findIdentical', errorPath: 'siteProduction', message: 'Un pallier identique existe déjà (même site, quantité, volume et unités). Modifiez le pallier existant.')]
class PallierProduction
{
    /**
     * Listes provisoires des unités, à valider avec le client : valeur enregistrée => libellé affiché.
     * Elles vivent dans l’application, sans table ni migration ; les compléter ici suffit.
     */
    public const UNITES_CONDITIONNEMENT = ['UC' => 'UC', 'Carton' => 'Carton', 'Palette' => 'Palette'];
    public const UNITES_FABRICATION = ['L' => 'L', 'KG' => 'KG', 'T' => 'T'];

    public static function unitesConditionnement(): array { return array_keys(self::UNITES_CONDITIONNEMENT); }
    public static function unitesFabrication(): array { return array_keys(self::UNITES_FABRICATION); }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_pallier')]
    private ?int $id = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    #[ORM\Column(name: 'site_production', type: 'string', length: 255, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $siteProduction = '';

    public function getSiteProduction(): string
    {
        return $this->siteProduction;
    }
    public function setSiteProduction(string $value): self
    {
        // Espaces superflus retirés : « BPS  Artois » et « BPS Artois » désignent le même site.
        $this->siteProduction = trim(preg_replace('/\s+/u', ' ', $value));
        return $this;
    }

    #[ORM\Column(name: 'quantite_conditionnee', type: 'integer', nullable: false)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    private ?int $quantiteConditionnee = 0;

    public function getQuantiteConditionnee(): ?int
    {
        return $this->quantiteConditionnee;
    }
    public function setQuantiteConditionnee(?int $value): self
    {
        $this->quantiteConditionnee = $value;
        return $this;
    }

    #[ORM\Column(name: 'unite_conditionnement', type: 'string', length: 255, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Assert\Choice(callback: 'unitesConditionnement', message: 'Choisissez une unité de conditionnement de la liste.')]
    private string $uniteConditionnement = '';

    public function getUniteConditionnement(): string
    {
        return $this->uniteConditionnement;
    }
    /** Une liste de choix laissée vide transmet null : stocké vide pour que la validation le signale. */
    public function setUniteConditionnement(?string $value): self
    {
        $this->uniteConditionnement = $value ?? '';
        return $this;
    }

    #[ORM\Column(name: 'volume_fabrique', type: 'decimal', precision: 14, scale: 4, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    // Doctrine conserve les NUMERIC en chaînes pour éviter les approximations des nombres flottants.
    private ?string $volumeFabrique = '0';

    public function getVolumeFabrique(): ?string
    {
        return $this->volumeFabrique;
    }
    public function setVolumeFabrique(?string $value): self
    {
        $this->volumeFabrique = $value;
        return $this;
    }

    #[ORM\Column(name: 'unite_fabrication', type: 'string', length: 255, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Assert\Choice(callback: 'unitesFabrication', message: 'Choisissez une unité de fabrication de la liste.')]
    private string $uniteFabrication = '';

    public function getUniteFabrication(): string
    {
        return $this->uniteFabrication;
    }
    public function setUniteFabrication(?string $value): self
    {
        $this->uniteFabrication = $value ?? '';
        return $this;
    }

    #[ORM\Column(name: 'pourcentage_de_pertes', type: 'decimal', precision: 14, scale: 4, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    // Doctrine conserve les NUMERIC en chaînes pour éviter les approximations des nombres flottants.
    private ?string $pourcentageDePertes = '0';

    public function getPourcentageDePertes(): ?string
    {
        return $this->pourcentageDePertes;
    }
    public function setPourcentageDePertes(?string $value): self
    {
        $this->pourcentageDePertes = $value;
        return $this;
    }

    public function __toString(): string
    {
        // Nom explicite calculé à partir des caractéristiques, par exemple « BPS Artois · 1 000 UC · 500 L ».
        return $this->siteProduction.' · '.self::number($this->quantiteConditionnee).' '.$this->uniteConditionnement.' · '.self::number($this->volumeFabrique).' '.$this->uniteFabrication;
    }

    /** Formatage français de présentation : espace pour les milliers, virgule, sans zéros décimaux inutiles. */
    private static function number(int|string|null $value): string
    {
        $formatted = number_format((float) $value, 4, ',', ' ');
        return rtrim(rtrim($formatted, '0'), ',');
    }
}
