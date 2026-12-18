<?php

use humhub\modules\gallery_plus\models\GalleryProject;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $space \humhub\modules\space\models\Space */
/* @var $project GalleryProject */

$form = Modal::beginFormDialog([
    'title' => Yii::t('GalleryPlusModule.base', 'Modifier le projet'),
    'footer' => ModalButton::cancel() . ' ' . ModalButton::save()->submit(),
    'form' => [
        'action' => $space->createUrl('/gallery_plus/project/edit', ['id' => $project->id]),
    ],
]);
?>

<?= $form->field($project, 'name')->textInput(['maxlength' => 255]) ?>
<?= $form->field($project, 'description')->textarea(['rows' => 3]) ?>

<?php Modal::endFormDialog(); ?>
