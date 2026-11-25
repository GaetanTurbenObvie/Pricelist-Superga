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
 * Le site est choisi dans le référentiel des sites (point sprint 2 : éviter un même site écrit de plusieurs façons).
 * Deux palliers ne peuvent pas avoir le même site, les mêmes quantité et volume, les mêmes unités et le même % de pertes :
 * contrôle côté serveur, sans index en base. Un % de pertes différent suffit à faire un autre pallier.
 */
#[ORM\Entity(repositoryClass: PallierProductionRepository::class)]
#[ORM\Table(name: 'pallier_production')]
#[UniqueEntity(fields: ['siteProduction', 'quantiteConditionnee', 'uniteConditionnement', 'volumeFabrique', 'uniteFabrication', 'pourcentageDePertes'], repositoryMethod: 'findIdentical', errorPath: 'siteProduction', message: 'Un pallier identique existe déjà (même site, quantité, volume, unités et % de pertes). Modifiez le pallier existant.')]
class PallierProduction
{
    /**
     * Unités validées au point sprint 2 : valeur enregistrée => libellé affiché.
     * Conditionnement : uniquement UC (unité de conditionnement, nombre d’articles). Fabrication : litre et kilo.
     * Elles vivent dans l’application, sans table ni migration ; les compléter ici suffit.
     */
    public const UNITES_CONDITIONNEMENT = ['UC' => 'UC'];
    public const UNITES_FABRICATION = ['L' => 'L', 'KG' => 'KG'];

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

    #[ORM\ManyToOne(targetEntity: Site::class)]
    #[ORM\JoinColumn(name: 'site_production', referencedColumnName: 'id_site', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'Choisissez un site de production.')]
    private ?Site $siteProduction = null;

    public function getSiteProduction(): ?Site
    {
        return $this->siteProduction;
    }
    public function setSiteProduction(?Site $value): self
    {
        $this->siteProduction = $value;
        return $this;
    }

    #[ORM\Column(name: 'quantite_conditionnee', type: 'integer', nullable: false)]
    #[Assert\NotBlank]
    // Un pallier de 0 unité n’a pas de sens, et la quantité sert à répartir les éléments globaux du prix.
    #[Assert\Positive(message: 'La quantité conditionnée doit être d’au moins 1.')]
    private ?int $quantiteConditionnee = null;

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
    // Seule unité de conditionnement utilisée : proposée d’office.
    private string $uniteConditionnement = 'UC';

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
    #[Assert\Positive(message: 'Le volume fabriqué doit être supérieur à 0.')]
    // Doctrine conserve les NUMERIC en chaînes pour éviter les approximations des nombres flottants.
    private ?string $volumeFabrique = null;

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
    // 0 % reste possible : aucune perte.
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
        // Nom explicite calculé à partir des caractéristiques, par exemple « Site A · 1 000 UC · 500 L · 2 % pertes ».
        // Les pertes en font partie : deux palliers qui ne diffèrent que par elles se distinguent dans les listes.
        return ($this->siteProduction?->getLibelle() ?? '').' · '.self::number($this->quantiteConditionnee).' '.$this->uniteConditionnement.' · '.self::number($this->volumeFabrique).' '.$this->uniteFabrication.' · '.self::number($this->pourcentageDePertes).' % pertes';
    }

    /** Formatage français de présentation : espace pour les milliers, virgule, sans zéros décimaux inutiles. */
    private static function number(int|string|null $value): string
    {
        $formatted = number_format((float) $value, 4, ',', ' ');
        return rtrim(rtrim($formatted, '0'), ',');
    }
}
