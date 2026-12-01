<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\GalleryAsset;
use humhub\modules\gallery_plus\widgets\ImageGrid;
use humhub\widgets\bootstrap\Button;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */

GalleryAsset::register($this);

$hasCover = $gallery->coverFile !== null;
$coverRatio = number_format($gallery->getCoverRatio(), 4, '.', '');
$coverViewerUrl = $hasCover ? $gallery->getCoverThumbUrl(1600) : '';
$coverViewerThumb = $coverViewerUrl;
$coverViewerFullUrl = $hasCover ? $gallery->getCoverFullUrl() : '';

$imageItems = [];

foreach ($gallery->images as $image) {
    $file = $image->file;

    if ($file === null) {
        continue;
    }

    $imageItems[] = [
        'id' => (string)$image->id,
        'title' => $file->file_name,
        'imageUrl' => $image->getThumbUrl(800),
        'viewerUrl' => $image->getThumbUrl(1600),
        'viewerFullUrl' => $image->getFullUrl(),
        'ratio' => $image->getRatio(),
        'alt' => $file->file_name,
    ];
}
?>

<div class="gallery-plus-view">
    <div class="gallery-plus-view__top">
        <?= Button::back(
            $space->createUrl('/gallery_plus/gallery'),
            Yii::t('GalleryPlusModule.base', 'Retour aux galeries'),
        )->right(false) ?>

        <?php if ($gallery->canEdit() || $gallery->canDelete()): ?>
            <div class="dropdown">
                <button
                    type="button"
                    class="btn btn-light btn-sm"
                    data-bs-toggle="dropdown"
                    aria-expanded="false"
                    aria-label="<?= Yii::t('GalleryPlusModule.base', 'Options') ?>"
                >
                    <i class="fa fa-ellipsis-h" aria-hidden="true"></i>
                </button>

                <div class="dropdown-menu dropdown-menu-end">
                    <?php if ($gallery->canEdit()): ?>
                        <a
                            class="dropdown-item"
                            href="<?= $space->createUrl('/gallery_plus/gallery/edit', ['id' => $gallery->id]) ?>"
                        >
                            <i class="fa fa-pencil me-1" aria-hidden="true"></i>
                            <?= Yii::t('GalleryPlusModule.base', 'Modifier') ?>
                        </a>
                    <?php endif; ?>

                    <?php if ($gallery->canDelete()): ?>
                        <form
                            method="post"
                            action="<?= $space->createUrl('/gallery_plus/gallery/delete', ['id' => $gallery->id]) ?>"
                            data-gallery-submit-once="1"
                            onsubmit="return confirm(<?= Html::encode(json_encode(Yii::t('GalleryPlusModule.base', 'Supprimer cette galerie ?'))) ?>);"
                        >
                            <input
                                type="hidden"
                                name="<?= Yii::$app->request->csrfParam ?>"
                                value="<?= Yii::$app->request->csrfToken ?>"
                            >
                            <button
                                type="submit"
                                class="dropdown-item text-danger"
                                data-loading-label="<?= Yii::t('GalleryPlusModule.base', 'Suppression…') ?>"
                            >
                                <i class="fa fa-trash me-1" aria-hidden="true"></i>
                                <?= Yii::t('GalleryPlusModule.base', 'Supprimer') ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="gallery-plus-view__hero">
        <div
            class="gallery-plus-view__cover<?= $hasCover ? ' gallery-plus-view__cover--viewable' : '' ?>"
            style="--gallery-cover-ratio: <?= $coverRatio ?>;"
            <?php if ($hasCover): ?>
                data-gp-viewer-cover
                data-gp-viewer-url="<?= Html::encode($coverViewerUrl) ?>"
                data-gp-viewer-full-url="<?= Html::encode($coverViewerFullUrl) ?>"
                data-gp-viewer-thumb="<?= Html::encode($coverViewerThumb) ?>"
                data-gp-viewer-ratio="<?= Html::encode($coverRatio) ?>"
                data-gp-viewer-alt="<?= Html::encode($gallery->title) ?>"
                title="<?= Yii::t('GalleryPlusModule.base', 'Voir la photo') ?>"
            <?php endif; ?>
        >
            <?php if ($hasCover): ?>
                <img
                    src="<?= Html::encode($coverViewerUrl) ?>"
                    alt="<?= Html::encode($gallery->title) ?>"
                >
            <?php else: ?>
                <div class="gallery-plus-view__cover-empty">
                    <?= Yii::t('GalleryPlusModule.base', 'Aucune couverture') ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="gallery-plus-view__info">
            <h2><?= Html::encode($gallery->title) ?></h2>

            <?php if ($gallery->description): ?>
                <div class="gallery-plus-view__description"><?= Html::encode($gallery->description) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="gallery-plus-view__images">
        <?= ImageGrid::widget([
            'items' => $imageItems,
            'draggable' => false,
            'viewer' => true,
            'emptyText' => Yii::t('GalleryPlusModule.base', 'Aucune image dans cette galerie.'),
        ]) ?>
    </div>
</div>
