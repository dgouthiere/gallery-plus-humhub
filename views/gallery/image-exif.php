<?php

use humhub\helpers\Html;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $image \humhub\modules\gallery_plus\models\GalleryImage */
/* @var $groups array<int, array{label: string, fields: array<int, array{label: string, value: string}>}> */

Modal::beginDialog([
    'id' => 'gallery-image-exif-modal',
    'title' => Yii::t('GalleryPlusModule.base', 'Données EXIF'),
    'footer' => ModalButton::cancel(),
]);
?>

<p class="text-body-secondary">
    <?= Html::encode($image->getDisplayName()) ?>
</p>

<?php if (empty($groups)): ?>
    <p class="text-body-secondary mb-0">
        <?= Yii::t('GalleryPlusModule.base', 'Aucune donnée EXIF disponible pour cette image.') ?>
    </p>
<?php else: ?>
    <table class="table table-sm gp-exif-table">
        <?php foreach ($groups as $group): ?>
            <tr class="gp-exif-group">
                <th colspan="2"><?= Html::encode($group['label']) ?></th>
            </tr>
            <?php foreach ($group['fields'] as $field): ?>
                <tr>
                    <th scope="row"><?= Html::encode($field['label']) ?></th>
                    <td><?= Html::encode($field['value']) ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </table>

    <p class="text-body-secondary small mb-0">
        <?= Yii::t('GalleryPlusModule.base', 'Les données GPS ne sont pas affichées.') ?>
    </p>
<?php endif; ?>

<?php Modal::endDialog(); ?>
