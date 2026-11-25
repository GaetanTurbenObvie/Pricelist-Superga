<?php

namespace App\Form;

use App\Entity\ConfigurationProduction;
use App\Form\Model\PriceListDraft;
use App\Repository\PriceListRepository;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{CollectionType, DateType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Saisie d’un tarif : une date de début et tous les éléments du prix (type de vente + montant).
 * Création : seules les configurations sans price list sont proposées (une price list par configuration).
 * Modification d’une price list existante (« locked ») : la configuration est fixée.
 */
class PriceListType extends AbstractType
{
    public function __construct(private PriceListRepository $prices) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('configuration', EntityType::class, ['label' => 'Configuration de production', 'required' => true, 'class' => ConfigurationProduction::class, 'placeholder' => 'Choisir…',
            'disabled' => $options['locked'],
            // Quantité du pallier : le formulaire y répartit les éléments globaux pour afficher le prix de vente.
            'choice_attr' => fn (ConfigurationProduction $c) => ['data-quantite' => (string) ($c->getPallierProduction()?->getQuantiteConditionnee() ?? 0)],
            // Configurations regroupées par client dans la liste, comme les produits d’une configuration.
            'group_by' => fn (ConfigurationProduction $c) => (string) $c->getProduit()?->getClient(),
            'query_builder' => $options['locked'] ? null : fn (EntityRepository $r) => $this->prices->unpricedConfigurations($r)]);
        $builder->add('dateDebutValidite', DateType::class, ['label' => 'Date de début de validité', 'required' => true, 'widget' => 'single_text', 'input' => 'datetime_immutable']);
        $builder->add('lines', CollectionType::class, ['label' => false, 'entry_type' => PriceLineType::class, 'entry_options' => ['label' => false],
            'allow_add' => true, 'allow_delete' => true, 'delete_empty' => fn (?\App\Form\Model\PriceLineDraft $line) => null === $line || (null === $line->type && (null === $line->montant || '' === $line->montant)),
            'by_reference' => false, 'prototype' => true, 'error_bubbling' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PriceListDraft::class, 'locked' => false]);
        $resolver->setAllowedTypes('locked', 'bool');
    }
}
