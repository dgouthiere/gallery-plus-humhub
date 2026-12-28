# Tests automatisés — GalleryPlus

Les tests PHPUnit s’exécutent dans l’environnement HumHub (le dossier `protected` fournit Yii et l’autoload). Le dossier `protected` est détecté automatiquement quand le module est dans `protected/modules/gallery_plus` ; sinon définir `HUMHUB_PROTECTED`.

## Tests unitaires (sans base)

```bash
docker exec humhub-dev-app-1 sh -c 'cd /var/www/html/protected/modules/gallery_plus && /var/www/html/protected/vendor/bin/phpunit -c tests/phpunit.unit.xml'
```

Couverts : `GalleryFilterRegistry`, `GalleryFilterState`, `ImageFormat`, `ImageVariant`, `ImageBlackWhiteDetector`, `ImageRotation`, `GalleryNavigationContext`, découpage des assets JS et CSS par usage (`AssetSplitTest`) et tri alphabétique des membres dans les filtres (`GalleryMemberSortTest`).

## Tests d’intégration (base dédiée `humhub_test`)

Ils ne touchent **jamais** `humhub_dev` : le bootstrap refuse toute DSN contenant `humhub_dev`, chaque test s’exécute dans une transaction annulée à la fin.

Créer la base de test locale à partir d’une base HumHub déjà migrée :

```bash
docker exec humhub-dev-db-1 mysql -uroot -p -e "DROP DATABASE IF EXISTS humhub_test; CREATE DATABASE humhub_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON humhub_test.* TO 'humhub'@'%'; FLUSH PRIVILEGES;"
docker exec humhub-dev-db-1 sh -c 'mysqldump -uroot -p humhub_dev | mysql -uroot -p humhub_test'
```

Variables optionnelles : `GALLERY_PLUS_TEST_DSN` (fallback `VITRINE_TEST_DSN`), `GALLERY_PLUS_TEST_DB_USER`, `GALLERY_PLUS_TEST_DB_PASSWORD` (par défaut `mysql:host=db;dbname=humhub_test`, `humhub`, `humhub_dev_password`).

Lancer :

```bash
docker exec humhub-dev-app-1 sh -c 'cd /var/www/html/protected/modules/gallery_plus && /var/www/html/protected/vendor/bin/phpunit -c tests/phpunit.integration.xml'
```

Lots couverts :

- **T1** (unitaire) : filtres, état de filtres, formats/variantes, noir & blanc, rotation, navigation.
- **T2** (intégration) : cache des filtres + invalidation, `GalleryTagService`, brouillons photos, validation des variantes, badge Photo Vitrine.
- **T3** (permissions) : `CreateGallery` et `ManageAllGalleries`.
- **T4** : recette navigateur GalleryPlus (à planifier séparément).
