<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;
use yii\helpers\ArrayHelper;

/* @var $source GalleryImageTag */
/* @var $targets GalleryImageTag[] */
/* @var $error string|null */

$form = Modal::beginFormDialog([
    'title' => Yii::t('GalleryPlusModule.base', 'Fusionner le mot-clé'),
    'footer' => ModalButton::cancel()
        . ' '
        . ModalButton::save(Yii::t('GalleryPlusModule.base', 'Fusionner'))->submit(),
    'form' => [
        'action' => ['/gallery_plus/tag/merge', 'id' => $source->id],
    ],
]);
?>

<p>
    <?= Yii::t('GalleryPlusModule.base', 'Le mot-clé suivant sera remplacé partout où il est utilisé :') ?>
    <strong><?= Html::encode($source->name) ?></strong>
</p>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?= Html::encode($error) ?></div>
<?php endif; ?>

<div class="mb-3">
    <label class="form-label" for="gp-tag-merge-target">
        <?= Yii::t('GalleryPlusModule.base', 'Remplacer par') ?>
    </label>

    <?= Html::dropDownList(
        'targetId',
        null,
        ArrayHelper::map($targets, 'id', 'name'),
        [
            'id' => 'gp-tag-merge-target',
            'class' => 'form-select',
            'prompt' => Yii::t('GalleryPlusModule.base', 'Sélectionnez un mot-clé'),
        ],
    ) ?>
</div>

<p class="text-body-secondary mb-0">
    <?= Yii::t(
        'GalleryPlusModule.base',
        'Toutes les images qui utilisaient l’ancien mot-clé utiliseront le mot-clé choisi. L’ancien mot-clé sera supprimé.',
    ) ?>
</p>

<?php Modal::endFormDialog(); ?>
