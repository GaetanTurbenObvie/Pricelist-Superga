# Web Price List

Application Symfony de gestion commerciale avec authentification Microsoft Entra ID. Les fonctionnalités sont livrées progressivement par sprint.

## Documentation client

La notice regroupe la préparation du poste de recette, l’accès au dépôt, les mises à jour de sprint, PHP, Entra ID, les certificats, l’installation de production et l’utilisation de l’application :

- [Notice client au format PDF](docs/Notice_Client_Installation_PriceList.pdf)
- [Notice client au format Word](docs/Notice_Client_Installation_PriceList.docx)

La branche `dev` sert aux livraisons de recette. Après validation de tous les sprints, la version retenue est intégrée dans `main` pour la production. Les données et secrets propres au client restent dans son environnement et ne doivent pas être ajoutés au dépôt.

## Technologies

PHP 8.4 ou supérieur, Symfony 8.1, PostgreSQL et Composer. Les versions exactes des dépendances sont définies dans `composer.lock`.
