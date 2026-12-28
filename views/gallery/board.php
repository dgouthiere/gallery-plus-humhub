<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\BoardAsset;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\space\models\Space;

/* @var $gallery Gallery */
/* @var $space Space */
/* @var $imageData array<int, array<string, mixed>> */
/* @var $boardLayout array<string, mixed>|null */
/* @var $saveUrl string */
/* @var $exportUrl string */
/* @var $resetUrl string */
/* @var $galleryUrl string */
/* @var $csrf string */
/* @var $csrfParam string */
/* @var $overlay bool */

$overlay = $overlay ?? false;
$embedded = $embedded ?? false;
$fullBoardUrl = $fullBoardUrl ?? '';
$overlayUrl = $overlayUrl ?? '';
$manageBoardUrl = $manageBoardUrl ?? '';

BoardAsset::register($this);

$backLinkOptions = [
    'class' => 'btn btn-light btn-sm',
    'encode' => false,
    'data-gp-board-back' => '1',
];

$formatPresets = [
    '36x24' => [
        'label' => Yii::t('GalleryPlusModule.base', '36 × 24 cm (paysage)'),
        'width' => 36,
        'height' => 24,
    ],
    'a4-portrait' => [
        'label' => Yii::t('GalleryPlusModule.base', 'A4 portrait (21 × 29,7 cm)'),
        'width' => 21,
        'height' => 29.7,
    ],
    'a4-landscape' => [
        'label' => Yii::t('GalleryPlusModule.base', 'A4 paysage (29,7 × 21 cm)'),
        'width' => 29.7,
        'height' => 21,
    ],
    'a3-portrait' => [
        'label' => Yii::t('GalleryPlusModule.base', 'A3 portrait (29,7 × 42 cm)'),
        'width' => 29.7,
        'height' => 42,
    ],
    'a3-landscape' => [
        'label' => Yii::t('GalleryPlusModule.base', 'A3 paysage (42 × 29,7 cm)'),
        'width' => 42,
        'height' => 29.7,
    ],
    '24x36' => [
        'label' => Yii::t('GalleryPlusModule.base', '24 × 36 cm'),
        'width' => 24,
        'height' => 36,
    ],
    'square' => [
        'label' => Yii::t('GalleryPlusModule.base', 'Carré (20 × 20 cm)'),
        'width' => 20,
        'height' => 20,
    ],
    '4x3' => [
        'label' => Yii::t('GalleryPlusModule.base', '4:3 (30 × 22,5 cm)'),
        'width' => 30,
        'height' => 22.5,
    ],
    '5x4' => [
        'label' => Yii::t('GalleryPlusModule.base', '5:4 (25 × 20 cm)'),
        'width' => 25,
        'height' => 20,
    ],
    '16x9' => [
        'label' => Yii::t('GalleryPlusModule.base', '16:9 (32 × 18 cm)'),
        'width' => 32,
        'height' => 18,
    ],
    'custom' => [
        'label' => Yii::t('GalleryPlusModule.base', 'Personnalisé'),
        'width' => null,
        'height' => null,
    ],
];
?>
<div
    class="gp-board<?= $overlay ? ' gp-board--overlay' : '' ?><?= $embedded ? ' gp-board--embedded' : '' ?>"
    data-gp-board
    data-gp-board-save-url="<?= Html::encode($saveUrl) ?>"
    data-gp-board-export-url="<?= Html::encode($exportUrl) ?>"
    data-gp-board-reset-url="<?= Html::encode($resetUrl) ?>"
    data-gp-board-layout="<?= Html::encode(json_encode($boardLayout)) ?>"
    data-gp-board-images="<?= Html::encode(json_encode($imageData)) ?>"
    data-gp-board-csrf="<?= Html::encode($csrf) ?>"
    data-gp-board-csrf-param="<?= Html::encode($csrfParam) ?>"
    data-gp-board-reset-confirm-title="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Réinitialiser la planche')) ?>"
    data-gp-board-reset-confirm-body="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'La composition enregistrée sera effacée. Continuer ?')) ?>"
    data-gp-board-reset-confirm-ok="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Réinitialiser')) ?>"
    data-gp-board-confirm-cancel="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Annuler')) ?>"
>
    <header class="gp-board__header<?= $embedded ? ' gp-board__header--embedded' : '' ?>">
        <?php if (!$embedded): ?>
            <div class="gp-board__heading">
                <?php if (!$overlay): ?>
                    <?= Html::a(
                        '<i class="fa fa-arrow-left me-1" aria-hidden="true"></i>'
                        . Html::encode(Yii::t('GalleryPlusModule.base', 'Retour à la galerie')),
                        $galleryUrl,
                        $backLinkOptions,
                    ) ?>
                <?php endif; ?>

                <div class="gp-board__heading-text">
                    <?= $this->render('_gallery-heading', [
                        'gallery' => $gallery,
                        'titleTag' => 'h1',
                        'showDescription' => false,
                        'showCover' => false,
                    ]) ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="gp-board__header-actions">
            <?php if ($embedded && $fullBoardUrl !== '' && $overlayUrl !== ''): ?>
                <?= Html::a(
                    '<i class="fa fa-expand me-1" aria-hidden="true"></i>'
                    . Html::encode(Yii::t('GalleryPlusModule.base', 'Plein écran')),
                    $fullBoardUrl,
                    [
                        'class' => 'btn btn-light btn-sm',
                        'encode' => false,
                        'data-gp-board-overlay-url' => $overlayUrl,
                        'data-gp-board-gallery-url' => $manageBoardUrl !== '' ? $manageBoardUrl : $galleryUrl,
                    ],
                ) ?>
            <?php endif; ?>

            <?php if ($overlay): ?>
                <button type="button" class="btn btn-light btn-sm" data-gp-board-overlay-dismiss
                        title="<?= Yii::t('GalleryPlusModule.base', 'Quitter le mode plein écran') ?>"
                        aria-label="<?= Yii::t('GalleryPlusModule.base', 'Quitter le mode plein écran') ?>">
                    <i class="fa fa-compress me-1" aria-hidden="true"></i>
                    <?= Yii::t('GalleryPlusModule.base', 'Quitter le mode plein écran') ?>
                </button>
            <?php endif; ?>

            <?php if (!empty($boardLayout)): ?>
                <button type="button" class="btn btn-light btn-sm" data-gp-board-new>
                    <i class="fa fa-refresh me-1" aria-hidden="true"></i>
                    <?= Yii::t('GalleryPlusModule.base', 'Réinitialiser la planche') ?>
                </button>
            <?php endif; ?>
            <button type="button" class="btn btn-light btn-sm" data-gp-board-save disabled>
                <span class="spinner-border spinner-border-sm me-1 d-none" data-gp-board-save-spinner
                      role="status" aria-hidden="true"></span>
                <i class="fa fa-floppy-o me-1" aria-hidden="true"></i>
                <?= Yii::t('GalleryPlusModule.base', 'Enregistrer la planche') ?>
            </button>
            <button type="button" class="btn btn-primary btn-sm" data-gp-board-export disabled>
                <span class="spinner-border spinner-border-sm me-1 d-none" data-gp-board-export-spinner
                      role="status" aria-hidden="true"></span>
                <i class="fa fa-upload me-1" aria-hidden="true"></i>
                <?= Yii::t('GalleryPlusModule.base', 'Exporter vers la galerie') ?>
            </button>
        </div>
    </header>

    <div class="gp-board__message d-none" data-gp-board-message role="status"></div>

    <div class="gp-board__workspace">
        <aside class="gp-board__strip" aria-label="<?= Yii::t('GalleryPlusModule.base', 'Images de la galerie') ?>">
            <div class="gp-board__strip-title">
                <?= Yii::t('GalleryPlusModule.base', 'Glissez une image sur la planche') ?>
            </div>

            <div class="gp-board__thumbs" data-gp-board-thumbs>
                <?php foreach ($imageData as $image): ?>
                    <button
                        type="button"
                        class="gp-board__thumb"
                        draggable="true"
                        data-gp-board-image-id="<?= (int)$image['id'] ?>"
                        title="<?= Html::encode($image['title']) ?>"
                    >
                        <img src="<?= Html::encode($image['thumb']) ?>" alt="" loading="lazy" decoding="async">
                        <span><?= Html::encode($image['title']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </aside>

        <main class="gp-board__main">
            <div class="gp-board__controls">
                <div class="gp-board__format">
                    <label>
                        <span><?= Yii::t('GalleryPlusModule.base', 'Format') ?></span>
                        <select data-gp-board-preset>
                            <?php foreach ($formatPresets as $key => $preset): ?>
                                <option
                                    value="<?= Html::encode($key) ?>"
                                    data-width="<?= $preset['width'] !== null ? Html::encode((string)$preset['width']) : '' ?>"
                                    data-height="<?= $preset['height'] !== null ? Html::encode((string)$preset['height']) : '' ?>"
                                ><?= Html::encode($preset['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        <span><?= Yii::t('GalleryPlusModule.base', 'Largeur (cm)') ?></span>
                        <input type="number" min="1" max="200" step="0.1" value="36" data-gp-board-width>
                    </label>

                    <label>
                        <span><?= Yii::t('GalleryPlusModule.base', 'Hauteur (cm)') ?></span>
                        <input type="number" min="1" max="200" step="0.1" value="24" data-gp-board-height>
                    </label>
                </div>

                <div class="gp-board__toolbar">
                    <button type="button" class="btn btn-light btn-sm" data-gp-board-undo disabled>
                        <i class="fa fa-undo me-1" aria-hidden="true"></i>
                        <?= Yii::t('GalleryPlusModule.base', 'Annuler') ?>
                    </button>
                    <button type="button" class="btn btn-light btn-sm" data-gp-board-redo disabled>
                        <i class="fa fa-repeat me-1" aria-hidden="true"></i>
                        <?= Yii::t('GalleryPlusModule.base', 'Rétablir') ?>
                    </button>
                    <button type="button" class="btn btn-light btn-sm" data-gp-board-add-text>
                        <i class="fa fa-font me-1" aria-hidden="true"></i>
                        <?= Yii::t('GalleryPlusModule.base', 'Ajouter un texte') ?>
                    </button>
                    <button type="button" class="btn btn-light btn-sm" data-gp-board-grid
                            title="<?= Yii::t('GalleryPlusModule.base', 'Afficher la grille') ?>"
                            aria-pressed="false">
                        <i class="fa fa-th me-1" aria-hidden="true"></i>
                        <?= Yii::t('GalleryPlusModule.base', 'Grille') ?>
                    </button>
                    <button type="button" class="btn btn-light btn-sm is-active" data-gp-board-snap-toggle
                            title="<?= Yii::t('GalleryPlusModule.base', 'Désactiver l’alignement automatique') ?>"
                            aria-pressed="true">
                        <i class="fa fa-magnet me-1" aria-hidden="true"></i>
                        <?= Yii::t('GalleryPlusModule.base', 'Alignement auto') ?>
                    </button>
                </div>
            </div>

            <div class="gp-board__text-tools d-none" data-gp-board-text-tools>
                <label>
                    <span><?= Yii::t('GalleryPlusModule.base', 'Police') ?></span>
                    <select data-gp-board-font>
                        <option value="Century Gothic, CenturyGothic, Futura, sans-serif">Century Gothic</option>
                        <option value="Gill Sans, Gill Sans MT, Calibri, sans-serif">Gill Sans</option>
                        <option value="Optima, Segoe UI, sans-serif">Optima</option>
                        <option value="Franklin Gothic Medium, Arial Narrow, sans-serif">Franklin Gothic</option>
                        <option value="Garamond, EB Garamond, Georgia, serif">Garamond</option>
                        <option value="Palatino Linotype, Book Antiqua, Palatino, serif">Palatino</option>
                        <option value="Baskerville, Times New Roman, serif">Baskerville</option>
                        <option value="Didot, Bodoni MT, serif">Didot</option>
                        <option value="Rockwell, Rockwell Nova, serif">Rockwell</option>
                        <option value="Impact, Haettenschweiler, sans-serif">Impact</option>
                        <option value="Brush Script MT, cursive">Brush Script</option>
                        <option value="Segoe Script, cursive">Segoe Script</option>
                        <option value="Lucida Handwriting, cursive">Lucida Handwriting</option>
                    </select>
                </label>

                <label>
                    <span><?= Yii::t('GalleryPlusModule.base', 'Taille (px)') ?></span>
                    <input type="number" min="8" max="200" step="1" value="32" data-gp-board-font-size>
                </label>

                <label>
                    <span><?= Yii::t('GalleryPlusModule.base', 'Couleur') ?></span>
                    <input type="color" value="#212529" data-gp-board-text-color>
                </label>

                <div class="gp-board__text-group">
                    <span><?= Yii::t('GalleryPlusModule.base', 'Style') ?></span>
                    <div class="gp-board__text-style">
                        <button type="button" class="btn btn-light btn-sm" data-gp-board-bold
                                title="<?= Yii::t('GalleryPlusModule.base', 'Gras') ?>"
                                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Gras') ?>">
                            <strong>B</strong>
                        </button>
                        <button type="button" class="btn btn-light btn-sm" data-gp-board-italic
                                title="<?= Yii::t('GalleryPlusModule.base', 'Italique') ?>"
                                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Italique') ?>">
                            <em>I</em>
                        </button>
                    </div>
                </div>

                <div class="gp-board__text-group">
                    <span><?= Yii::t('GalleryPlusModule.base', 'Alignement') ?></span>
                    <div class="gp-board__text-align">
                        <button type="button" class="btn btn-light btn-sm" data-gp-board-align="left"
                                title="<?= Yii::t('GalleryPlusModule.base', 'Aligner à gauche') ?>"
                                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Aligner à gauche') ?>">
                            <i class="fa fa-align-left" aria-hidden="true"></i>
                        </button>
                        <button type="button" class="btn btn-light btn-sm" data-gp-board-align="center"
                                title="<?= Yii::t('GalleryPlusModule.base', 'Centrer') ?>"
                                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Centrer') ?>">
                            <i class="fa fa-align-center" aria-hidden="true"></i>
                        </button>
                        <button type="button" class="btn btn-light btn-sm" data-gp-board-align="right"
                                title="<?= Yii::t('GalleryPlusModule.base', 'Aligner à droite') ?>"
                                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Aligner à droite') ?>">
                            <i class="fa fa-align-right" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                <div class="gp-board__text-group">
                    <span><?= Yii::t('GalleryPlusModule.base', 'Actions') ?></span>
                    <div class="gp-board__text-actions">
                        <button type="button" class="btn btn-light btn-sm" data-gp-board-action="front"
                                title="<?= Yii::t('GalleryPlusModule.base', 'Avancer vers l’avant-plan') ?>"
                                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Avancer vers l’avant-plan') ?>">
                            <i class="fa fa-arrow-up" aria-hidden="true"></i>
                        </button>
                        <button type="button" class="btn btn-light btn-sm" data-gp-board-action="back"
                                title="<?= Yii::t('GalleryPlusModule.base', 'Reculer vers l’arrière-plan') ?>"
                                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Reculer vers l’arrière-plan') ?>">
                            <i class="fa fa-arrow-down" aria-hidden="true"></i>
                        </button>
                        <button type="button" class="btn btn-light btn-sm is-danger" data-gp-board-action="delete"
                                title="<?= Yii::t('GalleryPlusModule.base', 'Supprimer la sélection') ?>"
                                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Supprimer la sélection') ?>">
                            <i class="fa fa-trash" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </div>
            <div class="gp-board__canvas-wrap" data-gp-board-canvas-wrap>
                <div class="gp-board__canvas-stage" data-gp-board-canvas-stage>
                    <div class="gp-board__sheet" data-gp-board-sheet></div>
                    <canvas id="gp-board-canvas"></canvas>
                </div>

                <div class="gp-board__loading<?= empty($boardLayout) ? ' d-none' : '' ?>" data-gp-board-loading>
                    <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                    <span><?= Yii::t('GalleryPlusModule.base', 'Chargement de la planche…') ?></span>
                </div>

                <details class="gp-board__shortcuts">
                    <summary><?= Yii::t('GalleryPlusModule.base', 'Raccourcis clavier') ?></summary>
                    <ul>
                        <li><kbd>Maintenir clic gauche</kbd> <?= Yii::t('GalleryPlusModule.base', 'déplacer la planche') ?></li>
                        <li><kbd>Maj</kbd> + <kbd>Maintenir clic gauche</kbd> <?= Yii::t('GalleryPlusModule.base', 'sélectionner plusieurs éléments') ?></li>
                        <li><kbd>Maj</kbd> + <kbd>Clic gauche</kbd> <?= Yii::t('GalleryPlusModule.base', 'ajouter/retirer de la sélection') ?></li>
                        <li><kbd>Ctrl</kbd> + <kbd>A</kbd> <?= Yii::t('GalleryPlusModule.base', 'tout sélectionner') ?></li>
                        <li><kbd>Suppr</kbd> <?= Yii::t('GalleryPlusModule.base', 'supprimer la sélection') ?></li>
                        <li><kbd>Ctrl</kbd> + <kbd>Z</kbd> <?= Yii::t('GalleryPlusModule.base', 'annuler') ?></li>
                        <li><kbd>Ctrl</kbd> + <kbd>Y</kbd> <?= Yii::t('GalleryPlusModule.base', 'rétablir') ?></li>
                        <li><kbd>Molette</kbd> <?= Yii::t('GalleryPlusModule.base', 'zoomer') ?></li>
                    </ul>
                </details>
            </div>
        </main>
    </div>

    <div class="gp-board__selection-tools d-none" data-gp-board-selection-tools>
        <span class="gp-board__selection-tools-label"><?= Yii::t('GalleryPlusModule.base', 'Actions') ?></span>
        <div class="gp-board__selection-tools-row">
            <button type="button" class="btn btn-light btn-sm" data-gp-board-action="front"
                    title="<?= Yii::t('GalleryPlusModule.base', 'Avancer vers l’avant-plan') ?>"
                    aria-label="<?= Yii::t('GalleryPlusModule.base', 'Avancer vers l’avant-plan') ?>">
                <i class="fa fa-arrow-up" aria-hidden="true"></i>
            </button>
            <button type="button" class="btn btn-light btn-sm" data-gp-board-action="back"
                    title="<?= Yii::t('GalleryPlusModule.base', 'Reculer vers l’arrière-plan') ?>"
                    aria-label="<?= Yii::t('GalleryPlusModule.base', 'Reculer vers l’arrière-plan') ?>">
                <i class="fa fa-arrow-down" aria-hidden="true"></i>
            </button>
            <button type="button" class="btn btn-light btn-sm" data-gp-board-action="crop"
                    data-gp-board-object-crop
                    title="<?= Yii::t('GalleryPlusModule.base', 'Recadrer') ?>"
                    aria-label="<?= Yii::t('GalleryPlusModule.base', 'Recadrer') ?>">
                <i class="fa fa-crop" aria-hidden="true"></i>
            </button>
            <button type="button" class="btn btn-light btn-sm is-danger" data-gp-board-action="delete"
                    title="<?= Yii::t('GalleryPlusModule.base', 'Supprimer la sélection') ?>"
                    aria-label="<?= Yii::t('GalleryPlusModule.base', 'Supprimer la sélection') ?>">
                <i class="fa fa-trash" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <div class="gp-board-crop-overlay" data-gp-board-crop-overlay>
        <div class="gp-board-crop-dialog">
            <div class="gp-board-crop-header">
                <strong><?= Yii::t('GalleryPlusModule.base', 'Recadrer l’image') ?></strong>
                <button type="button" class="gp-board-crop-close" data-gp-board-crop-close
                        aria-label="<?= Yii::t('base', 'Close') ?>">&times;</button>
            </div>

            <div class="gp-board-crop-body">
                <div class="gp-board-crop-image-wrap">
                    <img data-gp-board-crop-image src="" alt="">
                </div>

                <div class="gp-board-crop-ratios">
                    <button type="button" data-gp-board-crop-ratio="free"><?= Yii::t('GalleryPlusModule.base', 'Libre') ?></button>
                    <button type="button" data-gp-board-crop-ratio="1">1:1</button>
                    <button type="button" data-gp-board-crop-ratio="1.25">5:4</button>
                    <button type="button" data-gp-board-crop-ratio="1.333333">4:3</button>
                    <button type="button" data-gp-board-crop-ratio="1.777778">16:9</button>
                </div>
            </div>

            <div class="gp-board-crop-footer">
                <button type="button" class="btn btn-light btn-sm" data-gp-board-crop-cancel>
                    <?= Yii::t('base', 'Cancel') ?>
                </button>
                <button type="button" class="btn btn-primary btn-sm" data-gp-board-crop-apply>
                    <?= Yii::t('GalleryPlusModule.base', 'Appliquer') ?>
                </button>
            </div>
        </div>
    </div>
</div>
