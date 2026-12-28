# GalleryPlus

Module HumHub 1.19 de galeries d’images pour espaces, avec intégration Vitrine.

## Fonctionnalités principales

- Galeries d’espace, projets de galeries, contributeurs et gestion des droits (`CreateGallery`, `ManageAllGalleries`).
- Upload, variantes d’images, rotation transactionnelle, métadonnées EXIF, formats/conversions et détection noir & blanc.
- Publication et brouillons : visibilité, couverture, ordre des images, édition multiple et enregistrement automatique.
- Filtres de galeries extensibles (`GalleryFilterRegistry`, `GalleryFilterState`, `GalleryFilterCache`), recherche et filtres auteur/type/membre, avec cache invalidé sur événements métier.
- Tags images (genres, mots-clés), suggestions, fusion et administration.
- Board éditorial, overlay, export et réinitialisation.
- Visionneuse plein écran, wall entries et intégration au flux HumHub.
- Intégration Vitrine : tag « Photo Vitrine » dans le formulaire image et extension des filtres.

## Architecture

- `components/` : filtres et cache, brouillons/publication, board, tags, navigation, images (variantes, rotation, EXIF, formats, N&B).
- `controllers/` : `GalleryController`, `ProjectController`, `TagController`, `SpaceConfigController`.
- `models/` : galeries, images, contributeurs, projets, tags, formats, recherche, réglages d’espace.
- `widgets/` : grilles, wall entries, dropzone, filtres, panneau de filtres, entrées d’images.
- `resources/js/` : scripts ciblés par écran (`gallery-core`, `gallery-autosave`, `gallery-filters`, `gallery-manage`, `image-grid`, `image-dropzone`, `image-viewer`, `gallery-fullscreen`, `board-editor`, `board-overlay`, `sortable`, `gallery-confirm`, etc.).
- `resources/css/` : feuilles découpées par usage (`gallery-layout`, `list`, `grid`, `dropzone`, `forms`, `view`, `viewer`, `confirm-image`, `manage`, `fullscreen`, `board`, `wall`, `tag-admin`).
- `assets/` : bundles Yii2 par usage ; chargement ciblé et compatible Pjax.
- `migrations/` : schéma galeries/images/tags/projets/formats/publication/Vitrine.

## Prérequis et installation

- HumHub 1.19.x, PHP compatible HumHub, MySQL/MariaDB.
- Pour l’intégration Vitrine : module Vitrine actif.

Après installation ou mise à jour :

```bash
cd /var/www/html/protected
php yii migrate --interactive=0
rm -rf /var/www/html/assets/*
php yii cache/flush-all
```

## Développement

- Branche de développement : `develop`.
- Branche stable : `main`.
- Vérifier la syntaxe PHP et JS avant commit (voir `.github/workflows/ci.yml`).
- Après modification de `resources/js` ou `resources/css`, vider les assets compilés et le cache HumHub.
- Tests automatisés PHPUnit (unitaires et intégration sur base dédiée `humhub_test`) : voir `tests/README.md`. La recette navigateur complète reste manuelle pour l’instant.

## Points de vigilance

- Les scripts JS doivent rester compatibles Pjax et ne pas dupliquer les liaisons.
- Les actions sensibles utilisent des confirmations intégrées (pas de `window.confirm/alert/prompt`).
- Les opérations de rotation d’image sont transactionnelles (sauvegarde/restauration fichier + normalisation EXIF).
- Le cache des filtres doit être invalidé sur les événements de contenus, galeries, images, tags, likes, commentaires et adhésions.
- Les dépendances front embarquées (`resources/js/vendor`, `resources/css/vendor`) doivent être mises à jour avec vérification de compatibilité.

## Documentation

- `CHANGELOG.md` : historique des évolutions.
- Document de synthèse technique et checklists : `Vitrine_GalleryPlus_Synthese_Technique.docx` (hors dépôt).
