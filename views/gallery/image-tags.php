<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;
use humhub\modules\gallery_plus\components\ImageVariant;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $image GalleryImage */
/* @var $tags GalleryImageTag[] */
/* @var $selectedTagIds int[] */
/* @var $keywordTags GalleryImageTag[] */
/* @var $canManageAuthor bool */
/* @var $authorOptions array<int, string> */
/* @var $suggestionsUrl string */
/* @var $tagsUrl string */
/* @var $extraFormHtml string */

$extraFormHtml = (string)($extraFormHtml ?? '');
$footer = '<span class="gp-autosave-indicator" data-gp-autosave-indicator role="status" aria-live="polite" hidden></span>'
    . ModalButton::cancel(Yii::t('GalleryPlusModule.base', 'Fermer'));

$thumbnailUrl = $image->getThumbUrl(ImageVariant::WIDTH_THUMB);
$title = '<span>' . Html::encode(Yii::t('GalleryPlusModule.base', 'Modifier l’image')) . '</span>';

if ($thumbnailUrl !== '') {
    $title .= '<img class="gp-image-edit-thumb" src="' . Html::encode($thumbnailUrl) . '" alt="" decoding="async">';
}

$formOptions = [
    'data-gp-image-tags-form' => '1',
    'data-gp-image-id' => (string)$image->id,
];

$form = Modal::beginFormDialog([
    'title' => $title,
    'titleOptions' => ['class' => 'gp-image-edit-modal-title'],
    'footer' => $footer,
    'form' => [
        'action' => $tagsUrl,
        'options' => $formOptions,
    ],
]);
?>

<?= $form->field($image, 'title')->textInput([
    'maxlength' => 255,
]) ?>

<?php $rotationPreviewUrl = $image->getFullUrl(); ?>
<?php if ($rotationPreviewUrl !== ''): ?>
    <div class="gp-image-rotation" data-gp-image-rotation>
        <div class="gp-image-rotation__preview" data-gp-rotation-preview-box>
            <img
                src="<?= Html::encode($rotationPreviewUrl) ?>"
                alt=""
                decoding="async"
                data-gp-rotation-preview
            >
        </div>

        <div class="gp-image-rotation__controls">
            <input type="hidden" name="rotation" value="0" data-gp-rotation-input>

            <button
                type="button"
                class="btn btn-light btn-sm"
                data-gp-rotation="270"
                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Pivoter à gauche (90°)') ?>"
            >
                <?= Icon::get('undo')->class('me-1') ?>
                <?= Yii::t('GalleryPlusModule.base', 'Gauche 90°') ?>
            </button>

            <button
                type="button"
                class="btn btn-light btn-sm"
                data-gp-rotation="180"
                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Pivoter à 180°') ?>"
            >
                <?= Icon::get('refresh')->class('me-1') ?>
                <?= Yii::t('GalleryPlusModule.base', '180°') ?>
            </button>

            <button
                type="button"
                class="btn btn-light btn-sm"
                data-gp-rotation="90"
                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Pivoter à droite (90°)') ?>"
            >
                <?= Icon::get('repeat')->class('me-1') ?>
                <?= Yii::t('GalleryPlusModule.base', 'Droite 90°') ?>
            </button>
        </div>
    </div>
<?php endif; ?>

<?= $form->field($image, 'description')->textarea([
    'rows' => 3,
    'style' => 'resize: vertical;',
]) ?>

<?php if ($canManageAuthor && !empty($authorOptions)): ?>
    <div class="mb-3">
        <label class="form-label" for="gp-image-author">
            <?= Yii::t('GalleryPlusModule.base', 'Auteur') ?>
        </label>

        <?= Html::dropDownList('authorId', (int)$image->created_by, $authorOptions, [
            'id' => 'gp-image-author',
            'class' => 'form-select',
        ]) ?>
    </div>
<?php endif; ?>

<hr class="my-3">

<?= $this->render('_tag-selector', [
    'tags' => $tags,
    'selectedTagIds' => $selectedTagIds,
    'keywordTags' => $keywordTags,
    'suggestionsUrl' => $suggestionsUrl,
]) ?>

<label class="form-check gp-image-tags-list__item gp-image-tags-nb">
    <?= Html::checkbox('isBlackWhite', (bool)$image->is_black_white, [
        'value' => 1,
        'class' => 'form-check-input',
    ]) ?>
    <span class="form-check-label">
        <span class="gp-image-tags-list__name"><?= Yii::t('GalleryPlusModule.base', 'N/B') ?></span>
    </span>
</label>

<?php if ($extraFormHtml !== ''): ?>
    <div class="gp-image-extra-form">
        <?= $extraFormHtml ?>
    </div>
<?php endif; ?>

<div class="gp-image-tags-error text-danger" data-gp-image-tags-error></div>
<div class="form-text">
    <?= Yii::t('GalleryPlusModule.base', 'Les modifications sont enregistrées automatiquement.') ?>
</div>

<?php Modal::endFormDialog(); ?>
