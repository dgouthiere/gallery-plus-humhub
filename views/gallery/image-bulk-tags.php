<?php

use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\widgets\bootstrap\Button;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $tags GalleryImageTag[] */
/* @var $suggestionsUrl string */
/* @var $tagsUrl string */
/* @var $draftMode bool */

$draftMode = !empty($draftMode);
$footer = ModalButton::cancel() . ' ' . Button::save(
    $draftMode
        ? Yii::t('GalleryPlusModule.base', 'Ajouter aux changements')
        : Yii::t('GalleryPlusModule.base', 'Assigner'),
)->submit();

$formOptions = [
    'data-gp-bulk-tags-form' => '1',
    'data-gp-msg-no-selection' => Yii::t('GalleryPlusModule.base', 'Aucune image sélectionnée.'),
    'data-gp-msg-no-tags' => Yii::t('GalleryPlusModule.base', 'Sélectionnez au moins un tag ou un mot-clé.'),
    'data-gp-msg-generic-error' => Yii::t('GalleryPlusModule.base', 'Impossible d’assigner les tags.'),
];

if ($draftMode) {
    $formOptions['data-gp-bulk-tags-draft'] = '1';
}

$form = Modal::beginFormDialog([
    'title' => Yii::t('GalleryPlusModule.base', 'Assigner des tags'),
    'footer' => $footer,
    'form' => [
        'action' => $tagsUrl,
        'options' => $formOptions,
    ],
]);
?>

<?php if ($draftMode): ?>
    <p class="text-body-secondary small">
        <?= Yii::t('GalleryPlusModule.base', 'Les tags seront appliqués avec « Appliquer les changements ».') ?>
    </p>
<?php endif; ?>

<p class="text-body-secondary mb-3" data-gp-bulk-modal-count></p>

<?= $this->render('_tag-selector', [
    'tags' => $tags,
    'selectedTagIds' => [],
    'keywordTags' => [],
    'suggestionsUrl' => $suggestionsUrl,
]) ?>

<div class="gp-image-tags-error text-danger" data-gp-bulk-tags-error></div>

<?php Modal::endFormDialog(); ?>
