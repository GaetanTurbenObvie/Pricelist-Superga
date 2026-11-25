<?php

namespace App\Form;

use App\Entity\ConfigurationProduction;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\{TextType, TextareaType, NumberType, IntegerType, DateType, EnumType};
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;

/**
 * Saisie d’une configuration liée à un produit, un type d’OF et un pallier.
 * Le site, les unités et les pertes se lisent sur le pallier choisi.
 */
class ConfigurationProductionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Produits regroupés par client, triés par référence.
        $builder->add('produit', EntityType::class, ['label' => 'Produit', 'required' => true, 'class' => \App\Entity\Produit::class, 'placeholder' => 'Choisir…',
            'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('p')->join('p.client', 'c')->addSelect('c')->orderBy('c.nomClient', \SortDirection::Ascending)->addOrderBy('p.reference', \SortDirection::Ascending),
            'group_by' => fn (\App\Entity\Produit $p) => (string) $p->getClient()]);
        // La description du référentiel accompagne chaque type d’OF dans la liste (texte d’aide et info-bulle).
        $builder->add('typeOf', EntityType::class, ['label' => 'Type d’OF', 'required' => true, 'class' => \App\Entity\TypeOf::class, 'placeholder' => 'Choisir…',
            'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('t')->orderBy('t.libelle', \SortDirection::Ascending),
            'choice_attr' => fn (\App\Entity\TypeOf $t) => ['data-description' => (string) $t->getDescription(), 'title' => (string) $t->getDescription()]]);
        // Palliers dans l’ordre de leur libellé « Site A · 10 000 UC · 5 000 L · 2 % pertes » (valeurs numériques).
        $builder->add('pallierProduction', EntityType::class, ['label' => 'Pallier de production', 'required' => true, 'class' => \App\Entity\PallierProduction::class, 'placeholder' => 'Choisir…',
            'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('p')->join('p.siteProduction', 's')->addSelect('s')
                ->orderBy('s.libelle', \SortDirection::Ascending)->addOrderBy('p.quantiteConditionnee', \SortDirection::Ascending)->addOrderBy('p.uniteConditionnement', \SortDirection::Ascending)
                ->addOrderBy('p.volumeFabrique', \SortDirection::Ascending)->addOrderBy('p.uniteFabrication', \SortDirection::Ascending)->addOrderBy('p.pourcentageDePertes', \SortDirection::Ascending)]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ConfigurationProduction::class]);
    }
}


