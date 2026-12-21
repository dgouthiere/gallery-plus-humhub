<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $space \humhub\modules\space\models\Space */
/* @var $source GalleryImageTag */
/* @var $targets GalleryImageTag[] */
/* @var $targetCounts array<int, int> */
/* @var $sourceCount int */
/* @var $error string|null */

$categoryLabel = $source->getCategoryLabel();
$targetItems = [];

foreach ($targets as $target) {
    $targetId = (int)$target->id;
    $usageCount = (int)($targetCounts[$targetId] ?? 0);

    $targetItems[$targetId] = $target->name . ' — ' . Yii::t(
        'GalleryPlusModule.base',
        '{count} image(s)',
        ['count' => $usageCount],
    );
}

$form = Modal::beginFormDialog([
    'title' => Yii::t('GalleryPlusModule.base', 'Fusionner le tag'),
    'footer' => ModalButton::cancel()
        . ' '
        . ModalButton::danger(Yii::t('GalleryPlusModule.base', 'Fusionner définitivement'))
            ->submit()
            ->options([
                'data-gp-tag-merge-submit' => '1',
                'disabled' => true,
            ]),
    'form' => [
        'action' => $space->createUrl('/gallery_plus/tag/merge', ['id' => $source->id]),
    ],
]);
?>

<div class="gp-tag-merge" data-gp-tag-merge>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= Html::encode($error) ?></div>
    <?php endif; ?>

    <p>
        <?= Yii::t('GalleryPlusModule.base', 'Tag à remplacer :') ?>
        <strong><?= Html::encode($source->name) ?></strong>
        <span class="text-body-secondary">
            (<?= Html::encode($categoryLabel) ?> —
            <?= Yii::t('GalleryPlusModule.base', '{count} image(s)', ['count' => (int)$sourceCount]) ?>)
        </span>
    </p>

    <p class="text-body-secondary">
        <?= Yii::t(
            'GalleryPlusModule.base',
            'Toutes les images qui utilisaient ce tag utiliseront le tag choisi. L’ancien tag sera supprimé.',
        ) ?>
    </p>

    <div class="mb-3">
        <label class="form-label" for="gp-tag-merge-target">
            <?= Yii::t('GalleryPlusModule.base', 'Remplacer par') ?>
        </label>

        <?= Html::dropDownList(
            'targetId',
            null,
            $targetItems,
            [
                'id' => 'gp-tag-merge-target',
                'class' => 'form-select',
                'data-gp-tag-merge-select' => '1',
                'prompt' => Yii::t('GalleryPlusModule.base', 'Sélectionnez le tag cible'),
            ],
        ) ?>
    </div>

    <div class="form-check">
        <input
            type="checkbox"
            class="form-check-input"
            id="gp-tag-merge-confirm"
            name="confirmIrreversible"
            value="1"
            data-gp-tag-merge-confirm
        >
        <label class="form-check-label" for="gp-tag-merge-confirm">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'Je comprends que cette fusion est irréversible : l’ancien tag sera supprimé définitivement.',
            ) ?>
        </label>
    </div>
</div>

<?php Modal::endFormDialog(); ?>
