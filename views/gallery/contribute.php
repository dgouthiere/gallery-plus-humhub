<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\DropZoneAsset;
use humhub\modules\gallery_plus\assets\GalleryBaseAsset;
use humhub\modules\gallery_plus\Module;
use humhub\modules\gallery_plus\widgets\ImageDropZone;
use humhub\widgets\bootstrap\Button;
use humhub\widgets\form\ActiveForm;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $remaining int */
/* @var $isFull bool */

GalleryBaseAsset::register($this);
DropZoneAsset::register($this);

$galleryModule = Yii::$app->getModule('gallery_plus');
$imageMaxSize = $galleryModule instanceof Module ? $galleryModule->getCoverMaxSizeBytes($space) : null;
$maxImages = $galleryModule instanceof Module ? $galleryModule->getMaxImagesPerGallery($space) : 0;
$currentUser = Yii::$app->user->identity;
$canManageUploadAuthor = $gallery->canManageUploadAuthor($currentUser);
$uploadAuthorOptions = $canManageUploadAuthor ? $gallery->getAuthorOptions() : [];
$selectedUploadAuthor = (int)($gallery->authorId ?: ($currentUser !== null ? $currentUser->id : 0));
$returnToManage = Yii::$app->request->get('return') === 'manage';
$returnUrl = $returnToManage
    ? $space->createUrl('/gallery_plus/gallery/manage', ['id' => $gallery->id, 'tab' => 'photos'])
    : $space->createUrl('/gallery_plus/gallery/view', ['id' => $gallery->id]);
?>

<div class="gallery-plus-form">
    <div class="gallery-plus-form__top">
        <?= Button::back(
            $returnUrl,
            $returnToManage
                ? Yii::t('GalleryPlusModule.base', 'Retour à la gestion')
                : Yii::t('GalleryPlusModule.base', 'Retour à la galerie'),
        )->right(false) ?>
    </div>

    <?= $this->render('_gallery-heading', [
        'gallery' => $gallery,
        'titleTag' => 'h1',
        'showDescription' => false,
    ]) ?>

    <h2><?= Yii::t('GalleryPlusModule.base', 'Ajouter des photos') ?></h2>

    <?php if ($isFull): ?>
        <div class="alert alert-info">
            <?= Yii::t('GalleryPlusModule.base', 'Cette galerie est pleine.') ?>
        </div>

        <?= Html::a(
            $returnToManage
                ? Yii::t('GalleryPlusModule.base', 'Retour à la gestion')
                : Yii::t('GalleryPlusModule.base', 'Retour à la galerie'),
            $returnUrl,
            ['class' => 'btn btn-light'],
        ) ?>
    <?php else: ?>
        <p class="text-body-secondary">
            <?php if ($maxImages > 0): ?>
                <?= Yii::t('GalleryPlusModule.base', 'Il reste {count} place(s) dans cette galerie.', [
                    'count' => $remaining,
                ]) ?>
            <?php else: ?>
                <?= Yii::t('GalleryPlusModule.base', 'Le nombre de photos est illimité.') ?>
            <?php endif; ?>
        </p>

        <?php $form = ActiveForm::begin([
            'options' => [
                'enctype' => 'multipart/form-data',
                'data-gallery-submit-once' => '1',
            ],
        ]); ?>

        <?= ImageDropZone::widget([
            'name' => 'Gallery[imageUploads][]',
            'inputId' => 'gallery-plus-contribute-input',
            'minFiles' => 0,
            'maxFiles' => $remaining,
            'accept' => 'image/*',
            'maxSize' => $imageMaxSize,
            'existingHashes' => $gallery->getImageHashes(),
            'placeholder' => Yii::t(
                'GalleryPlusModule.base',
                'Glissez des images ici ou cliquez pour choisir des fichiers.',
            ),
            'draggable' => true,
            'viewer' => true,
            'menu' => [
                [
                    'label' => Yii::t('GalleryPlusModule.base', 'Retirer'),
                    'icon' => 'fa-trash',
                    'action' => 'remove',
                    'danger' => true,
                ],
            ],
        ]) ?>

        <?= $this->render('_upload-errors', ['model' => $gallery]) ?>

        <?php if ($canManageUploadAuthor && !empty($uploadAuthorOptions)): ?>
            <div class="mb-3">
                <label class="form-label" for="gallery-plus-contribute-author">
                    <?= Yii::t('GalleryPlusModule.base', 'Auteur des photos') ?>
                </label>

                <?= Html::dropDownList(
                    'Gallery[authorId]',
                    $selectedUploadAuthor,
                    $uploadAuthorOptions,
                    [
                        'id' => 'gallery-plus-contribute-author',
                        'class' => 'form-select',
                    ],
                ) ?>

                <div class="form-text">
                    <?= Yii::t(
                        'GalleryPlusModule.base',
                        'Les photos ajoutées seront attribuées à ce membre.',
                    ) ?>
                </div>
                <?= Html::error($gallery, 'authorId', ['class' => 'invalid-feedback d-block']) ?>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <?= Html::submitButton(
                Yii::t('GalleryPlusModule.base', 'Ajouter'),
                [
                    'class' => 'btn btn-primary',
                    'data-loading-label' => Yii::t('GalleryPlusModule.base', 'Ajout…'),
                ],
            ) ?>
            <?= Html::a(
                Yii::t('GalleryPlusModule.base', 'Annuler'),
                $returnUrl,
                ['class' => 'btn btn-light'],
            ) ?>
        </div>

        <?php ActiveForm::end(); ?>
    <?php endif; ?>
</div>
