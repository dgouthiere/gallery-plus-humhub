<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $csrf string */
/* @var $csrfParam string */

$deleteUrl = $space->createUrl('/gallery_plus/gallery/delete', ['id' => $gallery->id]);
?>

<div class="gp-manage-danger">
    <div class="alert alert-danger">
        <strong><?= Yii::t('GalleryPlusModule.base', 'Zone de suppression') ?></strong>
        <p class="mb-0 mt-1">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'La galerie et toutes ses images seront définitivement supprimées. Cette action est irréversible.',
            ) ?>
        </p>
    </div>

    <form
        method="post"
        action="<?= Html::encode($deleteUrl) ?>"
        data-gp-grid
        data-gp-confirm-title="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Supprimer la galerie')) ?>"
        data-gp-confirm-cancel="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Annuler')) ?>"
    >
        <?= Html::hiddenInput($csrfParam, $csrf) ?>

        <button
            type="submit"
            class="btn btn-danger"
            data-gp-confirm="<?= Html::encode(Yii::t(
                'GalleryPlusModule.base',
                'Supprimer définitivement cette galerie et toutes ses images ?',
            )) ?>"
        >
            <?= Icon::get('trash')->class('me-1') ?>
            <?= Yii::t('GalleryPlusModule.base', 'Supprimer la galerie') ?>
        </button>
    </form>
</div>
