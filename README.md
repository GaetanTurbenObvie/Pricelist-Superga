# Web Price List

Application Symfony qui centralise les données nécessaires à l’établissement des tarifs : clients, produits et amalgames, référentiels, configurations de production et price lists. L’accès passe par Microsoft Entra ID et il est réservé à un groupe de sécurité.

## Documentation client

La notice regroupe la préparation du poste de recette, l’accès au dépôt, les mises à jour de sprint, PHP, Entra ID, les certificats, l’installation de production et l’utilisation de l’application :

- [Notice client au format PDF](docs/Notice_Client_Installation_PriceList.pdf)
- [Notice client au format Word](docs/Notice_Client_Installation_PriceList.docx)

La branche `dev` sert aux livraisons de recette. Après validation de tous les sprints, la version retenue est intégrée dans `main` pour la production. Les données et secrets propres au client restent dans son environnement et ne doivent pas être ajoutés au dépôt.

## Périmètre fonctionnel

| Sprint | Contenu |
|---|---|
| 1 | Socle applicatif, connexion Entra ID, contrôle du groupe autorisé |
| 2 | Clients, produits (référence unique), amalgames entre produits d’un même client, copie d’un produit |
| 3 | Référentiels (types d’OF, sites, paliers de production, types de vente, types de produit, types de business) et configurations de production |
| 4 | Price list : une par configuration, tarifs datés composés de plusieurs éléments du prix (types de vente), tarif en vigueur, à venir, précédents |
| 5 | Pas de page d’accueil ni de tableau de bord : arrivée sur le premier espace du menu, harmonisation des écrans, parcours complets testés, livraison V1 |

### Règles tarifaires

- Une configuration de production (produit + type d’OF + palier) a **une seule price list**. « Nouveau tarif » ne propose que les configurations qui n’en ont pas encore.
- Un **tarif** est une version complète de la price list : tous les **éléments du prix** (type de vente et montant, 3 décimales au plus) qui s’appliquent à partir d’une même **date de début de validité**.
- **Fabrication** (au palier : coût au palier de production) et **Conditionnement** (unitaire) sont figés par l’application : ni modifiables ni supprimables. Tous les autres types de vente sont des frais annexes, **unitaires** (montant par unité) ou **globaux** (montant global, ex. réglage).
- Le tarif affiche le prix par élément et deux prix : le **prix de vente unitaire** additionne les éléments unitaires, le **prix de vente global** la Fabrication (coût au palier) et les éléments globaux : les montants que le client ajoute à son prix unitaire. Ni la Fabrication ni un montant global ne sont divisés par la quantité du palier.
- Le tarif en vigueur est le dernier commencé ; il reste appliqué jusqu’au début du suivant (aucune date de fin). Les tarifs passés restent consultables dans « Tarifs précédents ».
- Changer les prix se fait depuis la price list, avec « Programmer un tarif » : on reprend le dernier tarif, on change les montants, on ajoute ou on retire des éléments, à partir d’une date après le début du tarif en vigueur, **future ou passée** (tarif du 1er février oublié et saisi le 5 : le tarif en vigueur s’applique jusqu’au 1er). Un tarif à venir se modifie (« Modifier » : sa date peut être avancée, même avant aujourd’hui, mais après le début du tarif en vigueur ; il devient alors le tarif en vigueur), ou se remplace en le ressaisissant à la même date. Les tarifs précédents ne se modifient jamais.
- Seul le **tarif en vigueur** se corrige, avec « Corriger », quand sa saisie est fausse : montants, ou date de début (saisi au 01/11 au lieu du 15/10). La date va du lendemain du début du tarif précédent à aujourd’hui. La saisie fausse est marquée « corrigé le … » et reste dans « Tarifs précédents », la correction s’applique à sa place. Rien n’est réécrit, car des commandes ont pu être passées à l’ancien prix.

## Prérequis

- PHP 8.4 ou supérieur, avec les extensions `pdo_pgsql`, `bcmath` (totaux exacts des price lists), `ctype`, `iconv` ;
- Composer ;
- PostgreSQL (développé et testé avec PostgreSQL 18) ;
- une inscription d’application dans Microsoft Entra ID et un groupe de sécurité autorisé.

Les versions exactes des dépendances sont figées dans `composer.lock`.

## Installation

```bash
composer install
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
```

Les migrations créent tout le schéma ; aucune donnée n’est importée (saisie directe dans l’application).

## Configuration

Les valeurs propres à chaque poste ou serveur se placent dans `.env.local` (jamais versionné) :

| Variable | Rôle |
|---|---|
| `APP_SECRET` | Secret Symfony (chaîne aléatoire) |
| `DATABASE_URL` | Connexion PostgreSQL, par exemple `postgresql://utilisateur:motdepasse@127.0.0.1:5432/price_list?serverVersion=18&charset=utf8` |
| `ENTRA_TENANT_ID` | ID de l’annuaire (tenant) Entra |
| `ENTRA_CLIENT_ID` | ID de l’application inscrite dans Entra |
| `ENTRA_CLIENT_SECRET` | Secret client de l’application |
| `ENTRA_GROUP_PRODUITS`, `ENTRA_GROUP_CONFIGURATIONS`, `ENTRA_GROUP_TARIFS`, `ENTRA_GROUP_EXPORT`, `ENTRA_GROUP_AUGMENTATIONS`, `ENTRA_GROUP_CLIENTS`, `ENTRA_GROUP_REFERENTIELS` | ID d’objet des 7 groupes de sécurité « PriceList - … », un par droit |
| `ENTRA_REDIRECT_URI` | Adresse complète de retour, identique à celle déclarée dans Entra : `https://<serveur>/login/microsoft/callback` |
| `ENTRA_CA_FILE` | Facultatif : chemin d’un fichier de certificats (`cacert.pem`) si PHP ne vérifie pas les certificats Microsoft |

Chaque groupe donne un droit : le menu correspondant (Produits, Configurations, Tarifs, Clients, Référentiels), le bouton « Exporter » des tarifs (Export) ou les augmentations (Augmentations, à venir). Un compte cumule les droits de ses groupes et arrive sur le premier menu autorisé. Hors de tout groupe PriceList, ou sans groupe dans le jeton, l’accès est refusé. La session expire après 10 minutes d’inactivité.

## Lancement en local

Avec la [Symfony CLI](https://symfony.com/download) :

```bash
symfony server:start
```

En production, le serveur web doit pointer sur le dossier `public/`.

## Mise à jour d’un poste de recette

Après un `git pull`, en environnement `dev` uniquement :

```bash
php bin/update-after-pull.php
```

Le script enchaîne `composer install`, les migrations et le vidage du cache.

## Tests

Les tests utilisent une base dédiée suffixée `_test` (par exemple `price_list_test`), créée et migrée une fois :

```bash
php bin/console doctrine:database:create --env=test
php bin/console doctrine:migrations:migrate --env=test
php bin/phpunit
```

La connexion se règle dans `.env.test.local`. Sans base de test disponible, les tests qui l’utilisent sont ignorés et les autres s’exécutent.

Contrôles avant livraison : `php bin/console lint:twig templates`, `php bin/console lint:container`, `php bin/console doctrine:schema:validate`.

## Organisation du code

- `src/Service/Catalog.php` : définition des écrans de liste partagés (colonnes, recherche, filtres, tris) ;
- `src/Service/PriceSheets.php` : price list d’une configuration (tarif en vigueur, tarifs à venir, tarifs précédents, prix de vente unitaire et global) ;
- `src/Service/PriceResolver.php` : jour de référence des tarifs (Europe/Paris) ;
- `src/Service/ProductAmalgameManager.php`, `ReferenceManager.php` : amalgames réciproques, suppression refusée d’un référentiel utilisé ;
- `src/Service/PriceExport.php` : export Excel des tarifs (bouton « Exporter » de la liste des tarifs), filtré par client, produit, types de produit et de business, type d’OF, site et palier ; statuts à cocher par rapport à aujourd’hui (en vigueur, à venir, terminés ; en vigueur par défaut) et dates « Depuis » une date ou « Période » du … au (sans date : aucune limite) ; panneau « Colonnes de l’export » : tout coché par défaut et décochable (colonnes du tableau puis éléments du prix, à droite) (aperçu à largeurs fixes qui défile, et Excel) ;
- `src/Service/ProductCopier.php` : « Nouveau produit » à partir d’un produit existant, sous une nouvelle référence (même client), avec ses informations, ses configurations, le tarif en vigueur et les tarifs à venir de chacune (pas l’historique), ses amalgames et un amalgame avec l’original ;
- `src/Security/` : connexion Entra ID (OpenID Connect) et contrôle du groupe ;
- `migrations/` : historique du schéma PostgreSQL.
