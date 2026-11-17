<?php

namespace App\Form;

use App\Entity\PallierProduction;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\{TextType, NumberType, IntegerType, ChoiceType};

/**
 * Saisie d’un pallier : site, quantité entière, volume décimal, unités et pourcentage de pertes.
 * Les décimaux sont transmis comme chaînes pour respecter le contrat des colonnes NUMERIC.
 */
class PallierProductionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('siteProduction', TextType::class, ['empty_data' => '', 'label' => 'Site de production', 'required' => true]);
        $builder->add('quantiteConditionnee', IntegerType::class, ['label' => 'Quantité conditionnée', 'required' => true, 'attr' => ['min' => 0]]);
        // Unités choisies dans des listes fixes de l’application pour éviter « L », « l » ou « litre » pour la même unité.
        $builder->add('uniteConditionnement', ChoiceType::class, ['label' => 'Unité de conditionnement', 'required' => true, 'placeholder' => 'Choisir…', 'empty_data' => '', 'choices' => array_flip(PallierProduction::UNITES_CONDITIONNEMENT)]);
        // Sans scale imposé, le volume s’affiche sans zéros décimaux inutiles (500 plutôt que 500.0000).
        $builder->add('volumeFabrique', NumberType::class, ['label' => 'Volume fabriqué', 'required' => true, 'input' => 'string', 'html5' => true, 'attr' => ['min' => 0, 'step' => 'any']]);
        $builder->add('uniteFabrication', ChoiceType::class, ['label' => 'Unité de fabrication', 'required' => true, 'placeholder' => 'Choisir…', 'empty_data' => '', 'choices' => array_flip(PallierProduction::UNITES_FABRICATION)]);
        $builder->add('pourcentageDePertes', NumberType::class, ['label' => 'Pourcentage de pertes (%)', 'required' => true, 'input' => 'string', 'scale' => 1, 'html5' => true, 'attr' => ['min' => 0, 'step' => '0.1']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PallierProduction::class]);
    }
}
