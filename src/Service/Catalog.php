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
    public const REFERENCES = ['type-of' => 'Type d’OF', 'palliers' => 'Palliers de production', 'type-vente' => 'Types de vente produit'];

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
            // Maquette 06 : le pallier porte site, quantités et unités ; son % de pertes est affiché à côté.
            'configurations' => [Entity\ConfigurationProduction::class, Form\ConfigurationProductionType::class, 'Configurations', 'Liste des configurations de production', ['produit.reference' => 'Référence', 'produit.designation' => 'Désignation', 'produit.client' => 'Client', 'typeOf' => 'Type d’OF', 'pallierProduction' => 'Pallier de production', 'pallierProduction.pourcentageDePertes' => '% pertes'], ['produit.reference', 'produit.designation', 'produit.client.nomClient'], 'Nouvelle configuration'],
        ];
        $references = ['type-of' => 'TypeOf', 'palliers' => 'PallierProduction', 'type-vente' => 'TypeVenteProduit'];
        foreach ($references as $key => $class) {
            $pallier = 'palliers' === $key;
            $definitions[$key] = ['App\\Entity\\'.$class, 'App\\Form\\'.$class.'Type', self::REFERENCES[$key], '', $pallier ? ['label' => 'Pallier', 'siteProduction' => 'Site', 'quantiteConditionnee' => 'Qté conditionnée', 'uniteConditionnement' => 'Unité cond.', 'volumeFabrique' => 'Volume fabriqué', 'uniteFabrication' => 'Unité fab.', 'pourcentageDePertes' => '% pertes'] : ['libelle' => 'Libellé', 'description' => 'Description'], $pallier ? ['siteProduction', 'quantiteConditionnee', 'uniteConditionnement', 'volumeFabrique', 'uniteFabrication'] : ['libelle', 'description'], ['type-of' => 'Nouveau type d’OF', 'palliers' => 'Nouveau pallier', 'type-vente' => 'Nouveau type de vente'][$key]];
        }
        if (!isset($definitions[$kind])) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
        }
        [$entity, $form, $title, $subtitle, $columns, $search, $newLabel] = $definitions[$kind];
        // Tri alphabétique des listes produits (référence) et clients (nom) ; les autres restent du plus récent au plus ancien.
        $sort = ['products' => ['reference'], 'clients' => ['nomClient']][$kind] ?? [];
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
            return ['client' => ['label' => 'Client', 'choices' => $this->em->getRepository(Entity\Client::class)->findBy([], ['nomClient' => 'ASC'])], 'typeProduit' => ['label' => 'Type produit', 'choices' => \App\Enum\ProductType::cases()], 'typeBusiness' => ['label' => 'Type business', 'choices' => \App\Enum\BusinessType::cases()]];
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
