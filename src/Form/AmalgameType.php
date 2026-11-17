<?php

namespace App\Form;

use App\Entity\Produit;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulaire non lié à une entité : cases à cocher parmi les produits du même client
 * fournis par le contrôleur (option products). ProductAmalgameManager applique la sélection.
 */
class AmalgameType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('produits', EntityType::class, ['class' => Produit::class, 'choices' => $options['products'], 'multiple' => true, 'expanded' => true, 'required' => false, 'label' => false, 'choice_label' => 'reference']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('products')->setAllowedTypes('products', 'array');
    }
}
