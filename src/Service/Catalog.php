<?php

namespace App\Service;

use App\Entity;
use App\Form;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Décrit les écrans CRUD partagés : entité, formulaire, colonnes, recherche et filtres.
 * Les clés sont des identifiants internes utilisés par les routes et les templates.
 */
class Catalog
{
    // Ordre des onglets : les sites avant les palliers qui les utilisent ; types de produit et de business ajoutés à la revue du sprint 3.
    public const REFERENCES = ['type-of' => 'Type d’OF', 'sites' => 'Sites', 'palliers' => 'Palliers de production', 'type-vente' => 'Types de vente (constitution du prix de vente)', 'types-produit' => 'Types de produit', 'types-business' => 'Types de business'];

    public function __construct(private EntityManagerInterface $em) {}

    /**
     * Contrat partagé par le contrôleur, la recherche et les vues génériques.
     *
     * @return array{entity: class-string, form: class-string, title: string, subtitle: string, columns: array<string, string>, search: list<string>, newLabel: string, kind: string, sort: list<string>, reference: bool}
     */
    public function definition(string $kind): array
    {
        // Liste fermée : kind ne doit jamais devenir un nom de classe fourni librement par la requête.
        $definitions = [
            'products' => [Entity\Produit::class, Form\ProduitType::class, 'Produits', 'Liste des produits', ['reference' => 'Référence', 'designation' => 'Désignation', 'typeProduit' => 'Type produit', 'typeBusiness' => 'Type business', 'client' => 'Client', 'amalgamable' => 'Amalgamable'], ['reference', 'designation', 'client.nomClient'], 'Nouveau produit'],
            'clients' => [Entity\Client::class, Form\ClientType::class, 'Clients', 'Liste des clients', ['nomClient' => 'Nom', 'adresseSiegeClient' => 'Adresse siège'], ['nomClient', 'adresseSiegeClient'], 'Nouveau client'],
            // Maquette 06 : le pallier porte site, quantités, unités et % de pertes, tous lisibles dans son nom.
            'configurations' => [Entity\ConfigurationProduction::class, Form\ConfigurationProductionType::class, 'Configurations', 'Liste des configurations de production', ['produit.reference' => 'Référence', 'produit.designation' => 'Désignation', 'produit.client' => 'Client', 'typeOf' => 'Type d’OF', 'pallierProduction' => 'Pallier de production'], ['produit.reference', 'produit.designation', 'produit.client.nomClient'], 'Nouvelle configuration'],
        ];
        // Référentiels : libellé et description, plus les colonnes propres aux palliers et aux types de vente.
        $simple = ['libelle' => 'Libellé', 'description' => 'Description'];
        $references = [
            'types-produit' => [Entity\TypeProduit::class, Form\TypeProduitType::class, $simple, ['libelle', 'description'], 'Nouveau type de produit'],
            'types-business' => [Entity\TypeBusiness::class, Form\TypeBusinessType::class, $simple, ['libelle', 'description'], 'Nouveau type de business'],
            'type-of' => [Entity\TypeOf::class, Form\TypeOfType::class, $simple, ['libelle', 'description'], 'Nouveau type d’OF'],
            'sites' => [Entity\Site::class, Form\SiteType::class, $simple, ['libelle', 'description'], 'Nouveau site'],
            'palliers' => [Entity\PallierProduction::class, Form\PallierProductionType::class, ['label' => 'Pallier', 'siteProduction' => 'Site', 'quantiteConditionnee' => 'Qté conditionnée', 'uniteConditionnement' => 'Unité cond.', 'volumeFabrique' => 'Volume fabriqué', 'uniteFabrication' => 'Unité fab.', 'pourcentageDePertes' => '% pertes'], ['siteProduction.libelle', 'quantiteConditionnee', 'uniteConditionnement', 'volumeFabrique', 'uniteFabrication'], 'Nouveau pallier'],
            'type-vente' => [Entity\TypeVenteProduit::class, Form\TypeVenteProduitType::class, ['libelle' => 'Libellé', 'mode' => 'Mode', 'description' => 'Description'], ['libelle', 'description'], 'Nouveau type de vente'],
        ];
        foreach ($references as $key => [$class, $formClass, $columns, $search, $label]) {
            $definitions[$key] = [$class, $formClass, self::REFERENCES[$key], '', $columns, $search, $label];
        }
        if (!isset($definitions[$kind])) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
        }
        [$entity, $form, $title, $subtitle, $columns, $search, $newLabel] = $definitions[$kind];
        // Toutes les listes sont triées dans l’ordre alphanumérique de leur première colonne.
        // Palliers : comme leur libellé « Site A · 10 000 UC · 5 000 L · 2 % pertes », site puis quantité, volume et pertes (par valeur).
        $pallier = ['siteProduction.libelle', 'quantiteConditionnee', 'uniteConditionnement', 'volumeFabrique', 'uniteFabrication', 'pourcentageDePertes'];
        $sort = [
            'products' => ['reference'],
            'clients' => ['nomClient'],
            'configurations' => ['produit.reference', 'typeOf.libelle', ...array_map(fn (string $f) => 'pallierProduction.'.$f, $pallier)],
            'types-produit' => ['libelle'],
            'types-business' => ['libelle'],
            'type-of' => ['libelle'],
            'sites' => ['libelle'],
            'palliers' => $pallier,
            'type-vente' => ['libelle'],
        ][$kind];
        return compact('entity', 'form', 'title', 'subtitle', 'columns', 'search', 'newLabel', 'kind', 'sort') + ['reference' => isset($references[$kind])];
    }

    public function repository(string $kind): \App\Repository\CatalogRepository
    {
        return $this->em->getRepository($this->definition($kind)['entity']);
    }

    public function clientCounts(Entity\Client $client): array
    {
        return $this->em->getRepository(Entity\Client::class)->businessCounts($client);
    }

    /**
     * Combinaisons existantes des filtres (client, produit, type d’OF) d’après les configurations :
     * la page n’affiche dans chaque filtre que les valeurs compatibles avec les autres choix.
     *
     * @return list<array{client: string, produit: string, typeOf: string}>
     */
    public function facets(string $kind): array
    {
        if ('configurations' !== $kind) {
            return [];
        }
        $rows = $this->em->createQuery('SELECT IDENTITY(p.client) AS client, IDENTITY(c.produit) AS produit, IDENTITY(c.typeOf) AS typeOf FROM '.Entity\ConfigurationProduction::class.' c JOIN c.produit p')->getArrayResult();
        return array_map(fn (array $r) => array_map('strval', $r), $rows);
    }

    public function filters(string $kind): array
    {
        if ('products' === $kind) {
            return ['client' => ['label' => 'Client', 'choices' => $this->em->getRepository(Entity\Client::class)->findBy([], ['nomClient' => 'ASC'])], 'typeProduit' => ['label' => 'Type produit', 'choices' => $this->em->getRepository(Entity\TypeProduit::class)->findBy([], ['libelle' => 'ASC'])], 'typeBusiness' => ['label' => 'Type business', 'choices' => $this->em->getRepository(Entity\TypeBusiness::class)->findBy([], ['libelle' => 'ASC'])]];
        }
        if ('configurations' === $kind) {
            // Seuls les clients et produits qui ont au moins une configuration sont proposés : sinon le filtre ramène une liste vide.
            $configured = 'SELECT IDENTITY(cf.produit) FROM '.Entity\ConfigurationProduction::class.' cf';
            $clients = $this->em->createQuery('SELECT DISTINCT c FROM '.Entity\Client::class.' c JOIN '.Entity\Produit::class.' p WITH p.client = c WHERE p.id IN ('.$configured.') ORDER BY c.nomClient ASC')->getResult();
            $products = $this->em->createQuery('SELECT p FROM '.Entity\Produit::class.' p WHERE p.id IN ('.$configured.') ORDER BY p.reference ASC')->getResult();
            return ['client' => ['label' => 'Client', 'path' => 'produit.client', 'choices' => $clients], 'produit' => ['label' => 'Produit', 'choices' => $products], 'typeOf' => ['label' => 'Type d’OF', 'choices' => $this->em->createQuery('SELECT t FROM '.Entity\TypeOf::class.' t WHERE t.id IN (SELECT IDENTITY(ct.typeOf) FROM '.Entity\ConfigurationProduction::class.' ct) ORDER BY t.libelle ASC')->getResult()]];
        }
        // Clients : pas de filtre, la recherche porte déjà sur le nom et l’adresse du siège.
        return [];
    }
}
