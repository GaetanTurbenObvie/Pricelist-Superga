<?php

namespace App\Form;

use App\Entity\Client;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\{TextType, TextareaType, NumberType, IntegerType, DateType, EnumType};
use Symfony\Bridge\Doctrine\Form\Type\EntityType;

/**
 * Saisie du nom et de l’adresse du client ; les contraintes métier résident sur Client.
 */
class ClientType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('nomClient', TextType::class, ['empty_data' => '', 'label' => 'Nom', 'required' => true]);
        $builder->add('adresseSiegeClient', TextareaType::class, ['label' => 'Adresse siège', 'required' => true]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Client::class]);
    }
}


