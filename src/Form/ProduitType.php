<?php

namespace App\Form;

use App\Entity\Produit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\{ChoiceType, TextType, NumberType};
use Symfony\Bridge\Doctrine\Form\Type\EntityType;

/**
 * Saisie d’un produit avec type de produit et type de business choisis dans leurs référentiels, tolérance transmise comme chaîne
 * et statut « Amalgamable » ; les amalgames eux-mêmes se cochent dans l’onglet dédié.
 */
class ProduitType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('client', EntityType::class, ['label' => 'Client', 'required' => true, 'class' => \App\Entity\Client::class, 'placeholder' => 'Choisir…',
            'query_builder' => fn (\Doctrine\ORM\EntityRepository $r) => $r->createQueryBuilder('c')->orderBy('c.nomClient', \SortDirection::Ascending)]);
        $builder->add('reference', TextType::class, ['empty_data' => '', 'label' => 'Référence', 'required' => true]);
        $builder->add('designation', TextType::class, ['empty_data' => '', 'label' => 'Désignation', 'required' => true]);
        // Revue du sprint 3 : choix tirés des référentiels « Types de produit » et « Types de business », triés par libellé.
        $byLabel = fn (\Doctrine\ORM\EntityRepository $r) => $r->createQueryBuilder('t')->orderBy('t.libelle', \SortDirection::Ascending);
        $builder->add('typeProduit', EntityType::class, ['label' => 'Type produit', 'required' => true, 'class' => \App\Entity\TypeProduit::class, 'placeholder' => 'Choisir…', 'query_builder' => $byLabel]);
        $builder->add('typeBusiness', EntityType::class, ['label' => 'Type business', 'required' => true, 'class' => \App\Entity\TypeBusiness::class, 'placeholder' => 'Choisir…', 'query_builder' => $byLabel]);
        // Oui/Non comme sur la maquette ; la liste des amalgames se gère dans l’onglet « Amalgames ».
        $builder->add('amalgamable', ChoiceType::class, ['label' => 'Amalgamable', 'required' => true, 'expanded' => true, 'choices' => ['Oui' => true, 'Non' => false], 'attr' => ['class' => 'segmented']]);
        // Saisie à 0,1 près ; la colonne garde sa précision NUMERIC(14,4).
        $builder->add('tolerancePlusMoins', NumberType::class, ['label' => 'Tolérance ± (%)', 'required' => true, 'input' => 'string', 'scale' => 1, 'html5' => true, 'attr' => ['min' => 0, 'step' => '0.1']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Produit::class]);
    }
}


