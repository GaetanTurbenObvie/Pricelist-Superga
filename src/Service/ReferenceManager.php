<?php

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;

/**
 * Autorise la suppression d’un référentiel uniquement lorsqu’il n’est plus utilisé (jamais pour un type de vente figé).
 * Le contrôle préalable donne un message métier ; la clé étrangère reste la garantie finale.
 */
class ReferenceManager
{
    public function __construct(private EntityManagerInterface $em) {}

    public function delete(object $reference): void
    {
        if ($reference instanceof \App\Entity\TypeVenteProduit && $reference->isFige()) {
            throw new \DomainException('Ce type de vente est figé par l’application et ne peut pas être supprimé.');
        }
        $usage = match (true) {
            $reference instanceof \App\Entity\TypeProduit => [\App\Entity\Produit::class, 'typeProduit'],
            $reference instanceof \App\Entity\TypeBusiness => [\App\Entity\Produit::class, 'typeBusiness'],
            $reference instanceof \App\Entity\TypeOf => [\App\Entity\ConfigurationProduction::class, 'typeOf'],
            $reference instanceof \App\Entity\Site => [\App\Entity\PallierProduction::class, 'siteProduction'],
            $reference instanceof \App\Entity\PallierProduction => [\App\Entity\ConfigurationProduction::class, 'pallierProduction'],
            $reference instanceof \App\Entity\TypeVenteProduit => [\App\Entity\PriceList::class, 'typeVenteProduit'],
            default => throw new \InvalidArgumentException('Référentiel inconnu.'),
        };
        if ($this->em->getRepository($usage[0])->count([$usage[1] => $reference]) > 0) {
            throw new \DomainException('Cette valeur est utilisée et ne peut pas être supprimée.');
        }
        // Une autre requête peut créer un usage après le comptage : la contrainte SQL couvre cette course.
        try {
            $this->em->remove($reference);
            $this->em->flush();
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new \DomainException('Cette valeur est utilisée et ne peut pas être supprimée.', previous: $e);
        }
    }
}
