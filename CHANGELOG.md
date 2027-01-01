# Changelog — GalleryPlus

Toutes les évolutions notables du module GalleryPlus sont consignées dans ce fichier.

## [Non publié]

### Filtres
- Listes « Galeries de » et « Photos de » : membres triés par nom affiché (alphabétique, insensible à la casse et aux accents) au lieu du nom d’utilisateur ; « Mes galeries » / « Mes photos » restent en première position pour un utilisateur connecté.
- Filtre « Planche » : icône dédiée `fa-object-group` (même icône que les actions Planche), distincte de « Couleur ».
- Filtre « Source » (Toutes les photos) : icône dédiée `fa-inbox`, distincte du demi-cercle de « Couleur ».

### Organisation des CSS
- Découpage de `resources/css/gallery.css` (2 759 lignes) en 9 feuilles par usage : `gallery-layout`, `gallery-list`, `gallery-grid`, `gallery-dropzone`, `gallery-forms`, `gallery-view`, `gallery-confirm-image`, `gallery-manage`, `gallery-fullscreen` (concaténation exacte, aucune règle modifiée).
- Répartition dans les bundles : `GalleryStyleAsset` = en-tête seul ; `GalleryBaseAsset` = formulaires/confirmation/image + gestion ; `GalleryGridAsset` = layout + grille ; `GalleryListAsset` (nouveau) = liste des galeries ; `DropZoneAsset`, `GalleryViewAsset`, `GalleryFullscreenAsset` pour leurs usages respectifs.

### Performances front
- `GalleryViewAsset` ne dépend plus de `GalleryManageAsset` : les scripts `gallery-manage.js` / `gallery-autosave.js` ne sont chargés sur la vue galerie que pour les utilisateurs pouvant gérer ou contribuer, et sur « Toutes les photos » que pour les utilisateurs connectés (les invités n’ont pas la modale d’édition).
- Ajout de `decoding="async"` sur les images de la grille, des entrées de flux, de l’en-tête de galerie, du board et de la modale d’édition ; `loading="lazy"` ajouté sur les vignettes du board.

### Qualité — Lot 2 (tests automatisés)
- Ajout d’un harnais PHPUnit exécutable dans l’environnement HumHub (`tests/`).
- Lot T1 : tests unitaires sans base — filtres extensibles (`GalleryFilterRegistry`), état de filtres (`GalleryFilterState`), formats d’image (`ImageFormat`), largeurs/variantes (`ImageVariant`), détection noir & blanc, rotation d’image, contexte de navigation.
- Lot T2 : tests d’intégration isolés sur `humhub_test` (transactions annulées, refus de `humhub_dev`) — cache des filtres et invalidation (contenu, galerie, image, adhésion), tags/mots-clés et suggestions (`GalleryTagService`), brouillons photos, validation des variantes, badge Photo Vitrine.
- Lot T3 : tests des permissions `CreateGallery` et `ManageAllGalleries` (groupes par défaut et groupes fixes).

### Qualité — Lot 1
- Ajout du `README.md`, de ce `CHANGELOG.md` et d’une CI GitHub Actions minimale (lint PHP et syntaxe JS).
- Nettoyage d’un import PHP non utilisé.
- Décision de branches : `develop` porte le développement en cours ; `main` reste sur l’état stable précédent.

## [0.1.0] — 2026-12-27

- Intégration Vitrine : tag « Photo Vitrine », événements de formulaire image et extension du registre de filtres.
- Enregistrement automatique des modifications d’image et confirmation intégrée (suppression des dialogues natifs).
- Dialogue de confirmation partagé (`gallery-confirm.js`, `GalleryConfirmAsset`).
- Tri générique réutilisable (`sortable.js`, `SortableAsset`).
- Refonte des filtres de galeries : registre, état, cache invalidé par événements et panneau dédié.
- Amélioration de la gestion des images : formats, rotation EXIF, publication/brouillon, sélection multiple, dropzone.
- Board éditorial, projects, tags, contributeurs et permissions.
