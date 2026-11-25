<?php

namespace App\Form;

use App\Entity\TypeVenteProduit;
use App\Form\Model\PriceLineDraft;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Ligne de la saisie d’un tarif : type de vente (avec son mode) et montant. */
class PriceLineType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('type', EntityType::class, ['label' => 'Type de vente', 'required' => true, 'class' => TypeVenteProduit::class, 'placeholder' => 'Choisir…',
            'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('t')->orderBy('t.libelle', \SortDirection::Ascending),
            'choice_label' => fn (TypeVenteProduit $t) => $t->getLibelle().' ('.mb_strtolower($t->getMode()->value).')',
            'choice_attr' => fn (TypeVenteProduit $t) => ['data-mode' => $t->getMode()->value]]);
        // 3 décimales au plus, comme la price list du client (1,428 €/u) ; sans scale imposé, pas de zéros inutiles (0,98).
        $builder->add('montant', NumberType::class, ['label' => 'Montant (€)', 'required' => true, 'input' => 'string', 'html5' => true, 'attr' => ['min' => '0.001', 'step' => '0.001']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PriceLineDraft::class]);
    }
}
