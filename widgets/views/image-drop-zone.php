<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;
use humhub\modules\gallery_plus\widgets\ImageGrid;

/* @var $inputId string */
/* @var $name string */
/* @var $minFiles int */
/* @var $maxFiles int */
/* @var $multiple bool */
/* @var $accept string */
/* @var $maxSize int|null */
/* @var $maxTotalSize int */
/* @var $existingItems array<int, array<string, mixed>> */
/* @var $existingHashes string[] */
/* @var $menu array<int, array<string, mixed>> */
/* @var $draggable bool */
/* @var $viewer bool */
/* @var $placeholder string */
/* @var $help string */
/* @var $existingRemoveSelector string|null */
/* @var $existingRemoveName string|null */
/* @var $orderName string|null */
/* @var $coverName string|null */
/* @var $options array<string, mixed> */

$maxSizeLabel = null;
$maxTotalSizeLabel = null;

if ($maxSize !== null && $maxSize > 0) {
    $maxSizeMb = (float)($maxSize / 1000000);
    $maxSizeLabel = Yii::$app->formatter->asDecimal(
        $maxSizeMb,
        $maxSizeMb === (float)(int)$maxSizeMb ? 0 : 2,
    );
}

if ($maxTotalSize > 0) {
    $maxTotalSizeMb = (float)($maxTotalSize / 1000000);
    $maxTotalSizeLabel = Yii::$app->formatter->asDecimal(
        $maxTotalSizeMb,
        $maxTotalSizeMb === (float)(int)$maxTotalSizeMb ? 0 : 1,
    );
}

$placeholderText = $maxSizeLabel !== null
    ? rtrim($placeholder, " \t\n\r\0\x0B.") . ' ' . Yii::t(
        'GalleryPlusModule.base',
        '(Max {size} Mo).',
        ['size' => $maxSizeLabel],
    )
    : $placeholder;

$attributes = array_merge([
    'class' => 'gp-dropzone',
    'data-gp-dropzone' => '1',
    'data-gp-min' => (string)$minFiles,
    'data-gp-max' => (string)$maxFiles,
    'data-gp-accept' => $accept,
    'data-gp-draggable' => $draggable ? '1' : '0',
    'data-gp-viewer' => $viewer ? '1' : '0',
    'data-gp-add-label' => Yii::t('GalleryPlusModule.base', 'Ajouter des images'),
    'data-gp-icon-add' => (string)Icon::get('plus'),
    'data-gp-msg-invalid' => Yii::t('GalleryPlusModule.base', 'Le fichier sélectionné n’est pas une image.'),
    'data-gp-msg-rejected-one' => Yii::t('GalleryPlusModule.base', '1 fichier n’a pas été ajouté :'),
    'data-gp-msg-rejected-many' => Yii::t('GalleryPlusModule.base', '{count} fichiers n’ont pas été ajoutés :'),
    'data-gp-msg-size-item' => Yii::t('GalleryPlusModule.base', '{name} — {size} (maximum : {max} Mo)'),
    'data-gp-msg-invalid-item' => Yii::t('GalleryPlusModule.base', '{name} — fichier non pris en charge.'),
    'data-gp-msg-max' => Yii::t('GalleryPlusModule.base', 'Vous pouvez ajouter au maximum {max} image(s).'),
    'data-gp-msg-none' => Yii::t('GalleryPlusModule.base', 'Aucune image détectée dans le glisser-déposer.'),
    'data-gp-msg-prepare' => Yii::t('GalleryPlusModule.base', 'Impossible de préparer cette image pour l’envoi.'),
    'data-gp-msg-import' => Yii::t('GalleryPlusModule.base', 'Impossible d’importer cette image depuis son adresse. Enregistrez-la sur votre disque puis glissez le fichier.'),
    'data-gp-msg-local' => Yii::t('GalleryPlusModule.base', 'Cette image est un fichier local. Enregistrez-la puis glissez le fichier dans la zone.'),
    'data-gp-msg-scheme' => Yii::t('GalleryPlusModule.base', 'Le lien glissé ne pointe pas vers une image importable.'),
    'data-gp-msg-importing' => Yii::t('GalleryPlusModule.base', 'Import de l’image…'),
    'data-gp-msg-viewer' => Yii::t('GalleryPlusModule.base', 'Voir la photo'),
    'data-gp-msg-duplicate-title' => Yii::t('GalleryPlusModule.base', 'Photos déjà présentes'),
    'data-gp-msg-duplicate-body' => Yii::t(
        'GalleryPlusModule.base',
        'Ces photos existent déjà dans cette galerie. Voulez-vous vraiment les ajouter ?',
    ),
    'data-gp-msg-duplicate-confirm' => Yii::t('GalleryPlusModule.base', 'Ajouter quand même'),
    'data-gp-msg-duplicate-cancel' => Yii::t('GalleryPlusModule.base', 'Retirer les doublons'),
    'data-gp-existing-hashes' => json_encode(array_values($existingHashes)) ?: '[]',
], $options);

if ($existingRemoveSelector !== null && $existingRemoveSelector !== '') {
    $attributes['data-gp-existing-remove'] = $existingRemoveSelector;
}

if ($existingRemoveName !== null && $existingRemoveName !== '') {
    $attributes['data-gp-existing-remove-name'] = $existingRemoveName;
}

if ($maxSize !== null && $maxSize > 0) {
    $attributes['data-gp-max-size'] = (string)$maxSize;
    $attributes['data-gp-max-size-label'] = (string)$maxSizeLabel;
    $attributes['data-gp-max-hint'] = Yii::t(
        'GalleryPlusModule.base',
        '(Max {size} Mo)',
        ['size' => $maxSizeLabel],
    );
    $attributes['data-gp-msg-size'] = Yii::t(
        'GalleryPlusModule.base',
        'Ce fichier dépasse la limite de {size} Mo.',
    );
}

if ($maxTotalSize > 0 && $maxTotalSizeLabel !== null) {
    $attributes['data-gp-max-total-size'] = (string)$maxTotalSize;
    $attributes['data-gp-max-total-size-label'] = (string)$maxTotalSizeLabel;
    $attributes['data-gp-msg-total-size'] = Yii::t(
        'GalleryPlusModule.base',
        'La taille totale sélectionnée ({size}) dépasse la limite d’un envoi ({max} Mo). Retirez des photos ou envoyez-les en plusieurs fois.',
    );
}

if (!empty($menu)) {
    $existingItems = array_map(function (array $item) use ($menu): array {
        $item['menu'] = array_merge((array)($item['menu'] ?? []), $menu);
        return $item;
    }, $existingItems);
}

$hasItems = !empty($existingItems);
$inputAttributes = [
    'type' => 'file',
    'id' => $inputId,
    'name' => $name,
    'class' => 'gp-dropzone__input',
    'accept' => $accept,
    'data-gp-dropzone-input' => '1',
];

if ($multiple) {
    $inputAttributes['multiple'] = true;
}
?>
<div<?= Html::renderTagAttributes($attributes) ?>>
    <?= Html::tag('input', '', $inputAttributes) ?>

    <?php if ($orderName !== null && $orderName !== ''): ?>
        <?= Html::hiddenInput($orderName, '', ['data-gp-order-input' => '1']) ?>
    <?php endif; ?>

    <?php if ($coverName !== null && $coverName !== ''): ?>
        <?= Html::hiddenInput($coverName, '', ['data-gp-cover-input' => '1']) ?>
    <?php endif; ?>

    <div class="gp-dropzone__zone<?= $hasItems ? ' has-items' : '' ?>" data-gp-dropzone-zone tabindex="0">
        <div class="gp-dropzone__placeholder" data-gp-dropzone-placeholder>
            <?= Icon::get('picture-o') ?>
            <span><?= Html::encode($placeholderText) ?></span>
        </div>

        <?= ImageGrid::widget([
            'items' => $existingItems,
            'draggable' => $draggable,
            'viewer' => $viewer,
            'showEmpty' => false,
            'options' => [
                'class' => 'gp-grid--dropzone',
                'data-gp-dropzone-grid' => '1',
            ],
        ]) ?>
    </div>

    <div class="gp-dropzone__footer">
        <div class="gp-dropzone__footer-main">
            <?php if ($help !== ''): ?>
                <div class="gp-dropzone__help"><?= $help ?></div>
            <?php endif; ?>

            <div class="gp-dropzone__error" data-gp-dropzone-error role="alert"></div>
        </div>

        <?php if ($maxFiles !== 1): ?>
            <div class="gp-dropzone__meta">
                <span class="gp-dropzone__count" data-gp-dropzone-count></span>
            </div>
        <?php endif; ?>
    </div>

    <template data-gp-dropzone-template>
        <?= ImageGrid::renderItem([
            'id' => '__preview__',
            'title' => '',
            'imageUrl' => null,
            'ratio' => 1,
            'menu' => $menu,
            'template' => true,
        ], false) ?>
    </template>
</div>
