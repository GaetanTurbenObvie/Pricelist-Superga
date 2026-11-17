<?php

namespace App\Form;

use App\Entity\PriceList;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\{TextType, TextareaType, NumberType, IntegerType, DateType, EnumType};
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;

/**
 * Saisie d’une version tarifaire à deux décimales et d’une date d’effet immuable.
 * La combinaison tarifaire est la configuration de production et le type de vente.
 */
class PriceListType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Configurations triées par référence produit.
        $builder->add('configurationProduction', EntityType::class, ['label' => 'Configuration de production', 'required' => true, 'class' => \App\Entity\ConfigurationProduction::class, 'placeholder' => 'Choisir…', 'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('c')->join('c.produit', 'p')->addSelect('p')->orderBy('p.reference', \SortDirection::Ascending)->addOrderBy('c.id', \SortDirection::Ascending)]);
        $builder->add('typeVenteProduit', EntityType::class, ['label' => 'Type de vente produit', 'required' => true, 'class' => \App\Entity\TypeVenteProduit::class, 'placeholder' => 'Choisir…']);
        // input=string conserve le contrat des colonnes DECIMAL Doctrine pendant la soumission du formulaire.
        $builder->add('tarifUnitaire', NumberType::class, ['label' => 'Tarif unitaire (€)', 'required' => true, 'input' => 'string', 'scale' => 2, 'html5' => true, 'attr' => ['min' => 0, 'step' => '0.01']]);
        $builder->add('dateDebutValidite', DateType::class, ['label' => 'Date de début de validité', 'required' => true, 'widget' => 'single_text', 'input' => 'datetime_immutable']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PriceList::class]);
    }
}


