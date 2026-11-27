<?php

namespace App\Form;

use App\Entity\Produit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Copie d’un produit : seule la nouvelle référence se saisit ; son unicité est vérifiée par l’entité. */
class ProductCopyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reference', TextType::class, ['empty_data' => '', 'label' => 'Nouvelle référence', 'required' => true,
            'help' => 'Par exemple la référence d’origine suffixée (-1, -2, B, R…) ; elle doit être différente de toutes les références existantes.']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Produit::class]);
    }
}
