<?php

namespace App\Form;

use App\Entity\TypeBusiness;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{TextareaType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulaire du référentiel TypeBusiness (type de business) : libellé obligatoire et description facultative.
 */
class TypeBusinessType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('libelle', TextType::class, ['empty_data' => '', 'label' => 'Libellé', 'required' => true]);
        $builder->add('description', TextareaType::class, ['label' => 'Description', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => TypeBusiness::class]);
    }
}
