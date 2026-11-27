<?php

namespace App\Form;

use App\Entity\TypeVenteProduit;
use App\Enum\ModeTypeVente;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\{TextType, TextareaType, EnumType};

/**
 * Formulaire du référentiel TypeVenteProduit (frais annexes) : libellé obligatoire, mode unitaire ou global, description facultative.
 * Fabrication et Conditionnement sont figés par l’application et ne passent pas par ce formulaire.
 * La validation des données est portée par les attributs de l’entité.
 */
class TypeVenteProduitType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('libelle', TextType::class, ['empty_data' => '', 'label' => 'Libellé', 'required' => true]);
        // Même présentation que « Amalgamable » (bascule) ; le mode palier est réservé à la Fabrication.
        $builder->add('mode', EnumType::class, ['label' => 'Mode', 'required' => true, 'class' => ModeTypeVente::class, 'choices' => [ModeTypeVente::Unitaire, ModeTypeVente::Global], 'expanded' => true, 'attr' => ['class' => 'segmented'],
            'help' => 'Unitaire : montant par unité, additionné dans le prix de vente unitaire. Global : montant global (ex. réglage), additionné dans le prix de vente global, jamais réparti sur la quantité.']);
        $builder->add('description', TextareaType::class, ['label' => 'Description', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => TypeVenteProduit::class]);
    }
}
