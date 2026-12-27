<?php

use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\widgets\bootstrap\Button;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $tags GalleryImageTag[] */
/* @var $suggestionsUrl string */
/* @var $tagsUrl string */

$footer = ModalButton::cancel() . ' ' . Button::save(
    Yii::t('GalleryPlusModule.base', 'Assigner'),
)->submit();

$formOptions = [
    'data-gp-bulk-tags-form' => '1',
    'data-gp-msg-no-selection' => Yii::t('GalleryPlusModule.base', 'Aucune image sélectionnée.'),
    'data-gp-msg-no-tags' => Yii::t('GalleryPlusModule.base', 'Sélectionnez au moins un tag ou un mot-clé.'),
    'data-gp-msg-generic-error' => Yii::t('GalleryPlusModule.base', 'Impossible d’assigner les tags.'),
];

$form = Modal::beginFormDialog([
    'title' => Yii::t('GalleryPlusModule.base', 'Assigner des tags'),
    'footer' => $footer,
    'form' => [
        'action' => $tagsUrl,
        'options' => $formOptions,
    ],
]);
?>

<p class="text-body-secondary mb-3" data-gp-bulk-modal-count></p>

<?= $this->render('_tag-selector', [
    'tags' => $tags,
    'selectedTagIds' => [],
    'keywordTags' => [],
    'suggestionsUrl' => $suggestionsUrl,
]) ?>

<div class="gp-image-tags-error text-danger" data-gp-bulk-tags-error></div>

<?php Modal::endFormDialog(); ?>
