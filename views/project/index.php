<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\ProjectAdminAsset;
use humhub\modules\gallery_plus\models\GalleryProject;
use humhub\widgets\bootstrap\Button;
use humhub\widgets\form\ActiveForm;
use humhub\widgets\GridView;
use humhub\widgets\modal\ModalButton;
use yii\grid\ActionColumn;

/* @var $space \humhub\modules\space\models\Space */
/* @var $dataProvider \yii\data\ActiveDataProvider */
/* @var $deletedProjects GalleryProject[] */
/* @var $galleryCounts array<int, int> */
/* @var $addModel GalleryProject */

ProjectAdminAsset::register($this);

$indexUrl = $space->createUrl('/gallery_plus/project');
$projectUrl = static function (string $action, array $params = []) use ($space): string {
    return $space->createUrl('/gallery_plus/project/' . $action, $params);
};
?>

<?= $this->renderFile(Yii::$app->getModule('gallery_plus')->getViewPath() . '/space-config/_tabs.php', ['space' => $space]) ?>

<div class="panel panel-default">
    <div class="panel-heading">
        <?= Yii::t('GalleryPlusModule.base', '<strong>Projets</strong> de l’espace') ?>
    </div>

    <div class="panel-body">
        <p class="text-body-secondary">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'Les projets regroupent des galeries de cet espace. Seul un administrateur de l’espace peut les créer, les modifier, les supprimer ou les réordonner.',
            ) ?>
        </p>

        <?php $form = ActiveForm::begin(['action' => $indexUrl]); ?>
        <div class="row g-3">
            <div class="col-md-4">
                <div class="mb-3">
                    <label class="form-label" for="gallery-plus-project-name">
                        <?= Yii::t('GalleryPlusModule.base', 'Nom du projet') ?>
                    </label>
                    <?= Html::activeTextInput($addModel, 'name', [
                        'id' => 'gallery-plus-project-name',
                        'class' => 'form-control',
                        'maxlength' => 255,
                        'placeholder' => Yii::t('GalleryPlusModule.base', 'Nom du projet'),
                    ]) ?>
                </div>
            </div>

            <div class="col-md-8">
                <div class="mb-3">
                    <label class="form-label" for="gallery-plus-project-description">
                        <?= Yii::t('GalleryPlusModule.base', 'Description') ?>
                    </label>
                    <?= Html::activeTextArea($addModel, 'description', [
                        'id' => 'gallery-plus-project-description',
                        'class' => 'form-control',
                        'rows' => 2,
                        'placeholder' => Yii::t('GalleryPlusModule.base', 'Description facultative'),
                    ]) ?>
                </div>
            </div>
        </div>

        <?= Button::light(Yii::t('GalleryPlusModule.base', 'Enregistrer'))->submit() ?>
        <?php ActiveForm::end(); ?>

        <?php if ($dataProvider->getTotalCount() > 0): ?>
            <div class="gp-tag-list-block">
                <div class="gp-tag-order-hint">
                    <i class="fa fa-arrows-v" aria-hidden="true"></i>
                    <?= Yii::t('GalleryPlusModule.base', 'Glissez les lignes par la poignée pour modifier l’ordre.') ?>
                </div>

                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    'id' => 'gallery-plus-project-grid',
                    'options' => [
                        'class' => 'grid-view',
                        'data-gp-project-order' => '1',
                        'data-gp-project-order-url' => $projectUrl('reorder'),
                        'data-gp-project-csrf' => Yii::$app->request->csrfToken,
                        'data-gp-project-csrf-param' => Yii::$app->request->csrfParam,
                    ],
                    'tableOptions' => [
                        'class' => 'table table-hover',
                        'style' => 'table-layout: fixed; width: 100%;',
                    ],
                    'rowOptions' => static function (GalleryProject $model): array {
                        return [
                            'class' => 'gp-tag-row gp-project-row',
                            'data-project-id' => (string)$model->id,
                        ];
                    },
                    'columns' => [
                        [
                            'header' => '',
                            'format' => 'raw',
                            'value' => static function (): string {
                                return '<span class="gp-tag-drag-handle" title="'
                                    . Html::encode(Yii::t('GalleryPlusModule.base', 'Glisser pour réordonner'))
                                    . '"><i class="fa fa-arrows-v" aria-hidden="true"></i></span>';
                            },
                            'contentOptions' => ['class' => 'gp-tag-drag-cell'],
                            'headerOptions' => ['class' => 'gp-tag-drag-cell'],
                        ],
                        [
                            'attribute' => 'name',
                            'headerOptions' => ['style' => 'width: 180px;'],
                            'contentOptions' => ['class' => 'gp-tag-name-cell'],
                        ],
                        [
                            'label' => Yii::t('GalleryPlusModule.base', 'Description'),
                            'value' => static function (GalleryProject $model): string {
                                return (string)$model->description;
                            },
                        ],
                        [
                            'label' => Yii::t('GalleryPlusModule.base', 'Galeries'),
                            'headerOptions' => ['style' => 'width: 80px;'],
                            'contentOptions' => ['class' => 'text-center'],
                            'value' => static function (GalleryProject $model) use ($galleryCounts): int {
                                return (int)($galleryCounts[(int)$model->id] ?? 0);
                            },
                        ],
                        [
                            'header' => Yii::t('base', 'Actions'),
                            'class' => ActionColumn::class,
                            'options' => ['width' => '150px'],
                            'template' => '{view} {update} {delete}',
                            'buttons' => [
                                'view' => static function ($url, GalleryProject $model) use ($projectUrl): string {
                                    return ModalButton::light()
                                        ->load($projectUrl('view', ['id' => $model->id]))
                                        ->icon('eye')
                                        ->options(['aria-label' => Yii::t('GalleryPlusModule.base', 'Voir')])
                                        ->sm()
                                        ->loader(false);
                                },
                                'update' => static function ($url, GalleryProject $model) use ($projectUrl): string {
                                    return ModalButton::primary()
                                        ->load($projectUrl('edit', ['id' => $model->id]))
                                        ->icon('edit')
                                        ->options(['aria-label' => Yii::t('base', 'Edit')])
                                        ->sm()
                                        ->loader(false);
                                },
                                'delete' => static function ($url, GalleryProject $model) use ($projectUrl): string {
                                    return Html::beginForm(
                                        $projectUrl('delete', ['id' => $model->id]),
                                        'post',
                                        [
                                            'class' => 'd-inline',
                                            'data-gp-confirm-form' => Yii::t('GalleryPlusModule.base', 'Supprimer ce projet ? Les galeries liées conserveront leur référence.'),
                                            'data-gp-confirm-title' => Yii::t('GalleryPlusModule.base', 'Supprimer le projet'),
                                            'data-gp-confirm-confirm' => Yii::t('GalleryPlusModule.base', 'Supprimer'),
                                            'data-gp-confirm-cancel' => Yii::t('GalleryPlusModule.base', 'Annuler'),
                                        ],
                                    )
                                        . Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken)
                                        . Html::submitButton(
                                            '<i class="fa fa-trash" aria-hidden="true"></i>',
                                            [
                                                'class' => 'btn btn-danger btn-sm',
                                                'encode' => false,
                                                'aria-label' => Yii::t('base', 'Delete'),
                                            ],
                                        )
                                        . Html::endForm();
                                },
                            ],
                        ],
                    ],
                ]) ?>
            </div>
        <?php else: ?>
            <p class="text-body-secondary mt-3 mb-0">
                <?= Yii::t('GalleryPlusModule.base', 'Aucun projet actif dans cet espace.') ?>
            </p>
        <?php endif; ?>

        <?php if (!empty($deletedProjects)): ?>
            <div class="gp-tag-list-block">
                <div class="gp-tag-order-hint">
                    <i class="fa fa-archive" aria-hidden="true"></i>
                    <?= Yii::t('GalleryPlusModule.base', 'Projets supprimés') ?>
                </div>

                <table class="table table-hover" style="table-layout: fixed; width: 100%;">
                    <thead>
                        <tr>
                            <th style="width: 180px;"><?= Yii::t('GalleryPlusModule.base', 'Nom') ?></th>
                            <th><?= Yii::t('GalleryPlusModule.base', 'Description') ?></th>
                            <th style="width: 80px;" class="text-center"><?= Yii::t('GalleryPlusModule.base', 'Galeries') ?></th>
                            <th style="width: 150px;"><?= Yii::t('base', 'Actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deletedProjects as $project): ?>
                            <tr>
                                <td><?= Html::encode($project->name) ?></td>
                                <td><?= Html::encode((string)$project->description) ?></td>
                                <td class="text-center"><?= (int)($galleryCounts[(int)$project->id] ?? 0) ?></td>
                                <td>
                                    <form
                                        method="post"
                                        action="<?= Html::encode($projectUrl('restore', ['id' => $project->id])) ?>"
                                        class="d-inline"
                                    >
                                        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken) ?>
                                        <button type="submit" class="btn btn-light btn-sm">
                                            <i class="fa fa-undo me-1" aria-hidden="true"></i>
                                            <?= Yii::t('GalleryPlusModule.base', 'Restaurer') ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
