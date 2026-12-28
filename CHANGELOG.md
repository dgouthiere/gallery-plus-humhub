# Changelog — GalleryPlus

Toutes les évolutions notables du module GalleryPlus sont consignées dans ce fichier.

## [Non publié]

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
