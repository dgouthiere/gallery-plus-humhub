<?php

use humhub\helpers\Html;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $isOwner bool */
/* @var $filtered bool */
/* @var $canEdit bool */
/* @var $canDelete bool */

$hasCover = $gallery->coverFile !== null;
$coverUrl = $hasCover ? $gallery->getCoverUrl() : '';
$ratio = number_format($gallery->getCoverRatio(), 4, '.', '');
$creator = $gallery->creator;
$createdAt = $gallery->created_at
    ? Yii::$app->formatter->asDate($gallery->created_at, 'short')
    : '—';
$viewUrl = $space->createUrl('/gallery_plus/gallery/view', ['id' => $gallery->id]);
$editUrl = $space->createUrl('/gallery_plus/gallery/edit', ['id' => $gallery->id]);
$deleteUrl = $space->createUrl('/gallery_plus/gallery/delete', ['id' => $gallery->id]);
?>

<div class="gallery-plus-card" data-gallery-id="<?= (int)$gallery->id ?>" style="--gallery-ratio: <?= $ratio ?>;">
    <?php if ($hasCover): ?>
        <a class="gallery-plus-card__link" href="<?= Html::encode($viewUrl) ?>">
            <img
                class="gallery-plus-card__image"
                src="<?= Html::encode($coverUrl) ?>"
                alt="<?= Html::encode($gallery->title) ?>"
                loading="lazy"
                draggable="false"
            >
        </a>
    <?php else: ?>
        <a class="gallery-plus-card__link gallery-plus-card__link--empty" href="<?= Html::encode($viewUrl) ?>">
            <span><?= Yii::t('GalleryPlusModule.base', 'Aucune couverture') ?></span>
        </a>
    <?php endif; ?>

    <div class="gallery-plus-card__overlay">
        <div class="gallery-plus-card__top">
            <div class="gallery-plus-card__title"><?= Html::encode($gallery->title) ?></div>

            <div class="dropdown">
                <button
                    type="button"
                    class="gallery-plus-card__toggle"
                    data-bs-toggle="dropdown"
                    aria-expanded="false"
                    aria-label="<?= Yii::t('GalleryPlusModule.base', 'Détails de la galerie') ?>"
                >▾</button>

                <div class="dropdown-menu dropdown-menu-end gallery-plus-card__menu">
                    <div class="gallery-plus-card__meta">
                        <div class="gallery-plus-card__meta-title"><?= Html::encode($gallery->title) ?></div>
                        <div><?= Yii::t('GalleryPlusModule.base', 'Créée le {date}', ['date' => Html::encode($createdAt)]) ?></div>
                        <div>
                            <?php if ($creator !== null): ?>
                                <?= Yii::t('GalleryPlusModule.base', 'par {author}', [
                                    'author' => Html::a(Html::encode($creator->displayName), $creator->createUrl()),
                                ]) ?>
                            <?php else: ?>
                                <?= Yii::t('GalleryPlusModule.base', 'Auteur inconnu') ?>
                            <?php endif; ?>
                        </div>
                        <div>
                            <?= Html::encode($gallery->getVisibilityLabel()) ?>
                            ·
                            <?= $gallery->is_published
                                ? Yii::t('GalleryPlusModule.base', 'Publié')
                                : Yii::t('GalleryPlusModule.base', 'Brouillon') ?>
                        </div>
                    </div>

                    <div class="dropdown-divider"></div>

                    <?php if ($canEdit): ?>
                        <a class="dropdown-item" href="<?= Html::encode($editUrl) ?>">
                            <?= Yii::t('GalleryPlusModule.base', 'Modifier') ?>
                        </a>
                    <?php endif; ?>

                    <?php if ($canDelete): ?>
                        <form method="post" action="<?= Html::encode($deleteUrl) ?>" data-gallery-submit-once="1" onsubmit="return confirm('<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Supprimer cette galerie ?')) ?>');">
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
                                <?= Yii::t('GalleryPlusModule.base', 'Supprimer') ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($isOwner && !$filtered): ?>
            <span class="gallery-plus-card__drag" draggable="true" title="<?= Yii::t('GalleryPlusModule.base', 'Déplacer') ?>">⋮⋮</span>
        <?php endif; ?>
    </div>
</div>
