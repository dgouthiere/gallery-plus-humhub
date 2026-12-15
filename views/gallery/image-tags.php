<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\widgets\bootstrap\Button;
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

$footer = ModalButton::cancel() . ' ' . Button::save()->submit();

$thumbnailUrl = $image->getThumbUrl(120);
$title = '<span>' . Html::encode(Yii::t('GalleryPlusModule.base', 'Modifier l’image')) . '</span>';

if ($thumbnailUrl !== '') {
    $title .= '<img class="gp-image-edit-thumb" src="' . Html::encode($thumbnailUrl) . '" alt="">';
}

$form = Modal::beginFormDialog([
    'title' => $title,
    'titleOptions' => ['class' => 'gp-image-edit-modal-title'],
    'footer' => $footer,
    'form' => [
        'action' => $tagsUrl,
        'options' => [
            'data-gp-image-tags-form' => '1',
            'data-gp-image-id' => (string)$image->id,
        ],
    ],
]);
?>

<?= $form->field($image, 'title')->textInput([
    'maxlength' => 255,
]) ?>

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

<div class="gp-image-tags-error text-danger" data-gp-image-tags-error></div>

<?php Modal::endFormDialog(); ?>
