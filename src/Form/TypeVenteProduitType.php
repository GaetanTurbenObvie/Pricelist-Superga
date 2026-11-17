<?php

namespace App\Form;

use App\Entity\TypeVenteProduit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\{TextType, TextareaType, NumberType, IntegerType, DateType, EnumType};
use Symfony\Bridge\Doctrine\Form\Type\EntityType;

/**
 * Formulaire du référentiel TypeVenteProduit : libellé obligatoire et description facultative.
 * La validation des données est portée par les attributs de l’entité.
 */
class TypeVenteProduitType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('libelle', TextType::class, ['empty_data' => '', 'label' => 'Libellé', 'required' => true]);
        $builder->add('description', TextareaType::class, ['label' => 'Description', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => TypeVenteProduit::class]);
    }
}


