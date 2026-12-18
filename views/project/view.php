<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\GalleryProject;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $space \humhub\modules\space\models\Space */
/* @var $project GalleryProject */

$creator = $project->creator;
$lastEditor = $project->lastEditor;
$formatDate = static function (?string $date): string {
    return $date ? Yii::$app->formatter->asDatetime($date, 'short') : '—';
};
?>

<?php Modal::beginDialog([
    'title' => Yii::t('GalleryPlusModule.base', 'Projet : {name}', ['name' => $project->name]),
    'footer' => ModalButton::cancel(Yii::t('GalleryPlusModule.base', 'Fermer')),
]); ?>

<dl class="row mb-0">
    <dt class="col-sm-4"><?= Yii::t('GalleryPlusModule.base', 'Nom') ?></dt>
    <dd class="col-sm-8"><?= Html::encode($project->name) ?></dd>

    <dt class="col-sm-4"><?= Yii::t('GalleryPlusModule.base', 'Description') ?></dt>
    <dd class="col-sm-8">
        <?= $project->description !== null && trim((string)$project->description) !== ''
            ? nl2br(Html::encode($project->description))
            : '—' ?>
    </dd>

    <dt class="col-sm-4"><?= Yii::t('GalleryPlusModule.base', 'Galeries') ?></dt>
    <dd class="col-sm-8"><?= $project->getGalleryCount() ?></dd>

    <dt class="col-sm-4"><?= Yii::t('GalleryPlusModule.base', 'État') ?></dt>
    <dd class="col-sm-8">
        <?= $project->isActive()
            ? Yii::t('GalleryPlusModule.base', 'Actif')
            : Yii::t('GalleryPlusModule.base', 'Supprimé') ?>
    </dd>

    <dt class="col-sm-4"><?= Yii::t('GalleryPlusModule.base', 'Créé le') ?></dt>
    <dd class="col-sm-8">
        <?= Html::encode($formatDate($project->created_at)) ?>
        <?php if ($creator !== null): ?>
            — <?= Html::encode($creator->displayName) ?>
        <?php endif; ?>
    </dd>

    <dt class="col-sm-4"><?= Yii::t('GalleryPlusModule.base', 'Modifié le') ?></dt>
    <dd class="col-sm-8">
        <?= Html::encode($formatDate($project->updated_at)) ?>
        <?php if ($lastEditor !== null): ?>
            — <?= Html::encode($lastEditor->displayName) ?>
        <?php endif; ?>
    </dd>
</dl>

<?php Modal::endDialog(); ?>
