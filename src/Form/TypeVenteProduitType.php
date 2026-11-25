<?php

namespace App\Form;

use App\Entity\TypeVenteProduit;
use App\Enum\ModeTypeVente;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\{TextType, TextareaType, EnumType};

/**
 * Formulaire du référentiel TypeVenteProduit : libellé obligatoire, mode unitaire ou global, description facultative.
 * La validation des données est portée par les attributs de l’entité.
 */
class TypeVenteProduitType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('libelle', TextType::class, ['empty_data' => '', 'label' => 'Libellé', 'required' => true]);
        // Même présentation que « Amalgamable » (bascule Oui/Non) ; l’explication figure sous le champ.
        $builder->add('mode', EnumType::class, ['label' => 'Mode', 'required' => true, 'class' => ModeTypeVente::class, 'expanded' => true, 'attr' => ['class' => 'segmented'],
            'help' => 'Unitaire : montant par unité. Global : montant global (ex. réglage), réparti automatiquement sur la quantité du pallier dans le prix de vente unitaire.']);
        $builder->add('description', TextareaType::class, ['label' => 'Description', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => TypeVenteProduit::class]);
    }
}


