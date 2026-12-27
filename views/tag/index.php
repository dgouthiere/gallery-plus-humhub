<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\TagAdminAsset;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\widgets\bootstrap\Button;
use humhub\widgets\form\ActiveForm;
use humhub\widgets\GridView;
use humhub\widgets\modal\ModalButton;
use yii\grid\ActionColumn;

/* @var $space \humhub\modules\space\models\Space */
/* @var $usageCounts array<int, int> */
/* @var $dataProvider \yii\data\ActiveDataProvider */
/* @var $addModel GalleryImageTag */
/* @var $category string */
/* @var $categories array<string, string> */

TagAdminAsset::register($this);

$tagUrl = static function (string $action = '', array $params = []) use ($space): string {
    $route = '/gallery_plus/tag' . ($action !== '' ? '/' . $action : '');

    return $space->createUrl($route, $params);
};
?>
<?= $this->renderFile(Yii::$app->getModule('gallery_plus')->getViewPath() . '/space-config/_tabs.php', ['space' => $space]) ?>

<ul class="nav nav-pills mb-3">
    <?php foreach ($categories as $key => $label): ?>
        <li class="nav-item">
            <?= Html::a(
                Html::encode($label),
                $tagUrl('', ['category' => $key]),
                ['class' => 'nav-link' . ($category === $key ? ' active' : '')],
            ) ?>
        </li>
    <?php endforeach; ?>
</ul>

<div class="panel panel-default">
    <div class="panel-heading">
        <?= Yii::t('GalleryPlusModule.base', '<strong>Mots-clés des images</strong> : {category}', [
            'category' => Html::encode($categories[$category] ?? ''),
        ]) ?>
    </div>

    <div class="panel-body">
        <p class="text-body-secondary">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'Ces mots-clés sont propres à cet espace et communs à toutes ses galeries. Seul un administrateur de l’espace peut les créer, les renommer, les fusionner ou les supprimer.',
            ) ?>
        </p>

        <?php $form = ActiveForm::begin(['action' => $tagUrl('', ['category' => $category])]); ?>
        <div class="row g-3">
            <div class="col-md-4">
                <div class="mb-3">
                    <label class="form-label" for="gallery-image-tag-name">
                        <?= Yii::t('GalleryPlusModule.base', 'Nom du mot-clé') ?>
                    </label>
                    <?= Html::activeTextInput($addModel, 'name', [
                        'id' => 'gallery-image-tag-name',
                        'class' => 'form-control',
                        'maxlength' => 100,
                        'placeholder' => Yii::t('GalleryPlusModule.base', 'Nom du mot-clé'),
                    ]) ?>
                </div>
            </div>

            <div class="col-md-8">
                <div class="mb-3">
                    <label class="form-label" for="gallery-image-tag-description">
                        <?= Yii::t('GalleryPlusModule.base', 'Description courte') ?>
                    </label>
                    <?= Html::activeTextArea($addModel, 'description', [
                        'id' => 'gallery-image-tag-description',
                        'class' => 'form-control',
                        'rows' => 2,
                        'maxlength' => 255,
                        'placeholder' => Yii::t('GalleryPlusModule.base', 'Description facultative'),
                    ]) ?>
                </div>
            </div>
        </div>

        <?= Button::light(Yii::t('GalleryPlusModule.base', 'Enregistrer'))
            ->submit() ?>
        <?php ActiveForm::end(); ?>

        <div class="gp-tag-list-block">
            <div class="gp-tag-order-hint">
                <i class="fa fa-arrows-v" aria-hidden="true"></i>
                <?= Yii::t(
                    'GalleryPlusModule.base',
                    'Glissez les lignes par la poignée pour modifier l’ordre.',
                ) ?>
            </div>

            <?= GridView::widget([
                'dataProvider' => $dataProvider,
                'id' => 'gallery-plus-tag-grid',
                'options' => [
                    'class' => 'grid-view',
                    'data-gp-tag-order' => '1',
                    'data-gp-tag-order-url' => $tagUrl('reorder'),
                    'data-gp-tag-category' => $category,
                    'data-gp-tag-csrf' => Yii::$app->request->csrfToken,
                    'data-gp-tag-csrf-param' => Yii::$app->request->csrfParam,
                ],
                'tableOptions' => [
                    'class' => 'table table-hover',
                    'style' => 'table-layout: fixed; width: 100%;',
                ],
                'rowOptions' => static function (GalleryImageTag $model): array {
                    return [
                        'class' => 'gp-tag-row',
                        'data-tag-id' => (string)$model->id,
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
                        'value' => static function (GalleryImageTag $model): string {
                            return (string)$model->getDescription();
                        },
                    ],
                    [
                        'label' => Yii::t('GalleryPlusModule.base', 'Images'),
                        'headerOptions' => ['style' => 'width: 80px;'],
                        'contentOptions' => ['class' => 'text-center'],
                        'value' => static function (GalleryImageTag $model) use ($usageCounts): int {
                            return (int)($usageCounts[(int)$model->id] ?? 0);
                        },
                    ],
                [
                    'header' => Yii::t('base', 'Actions'),
                    'class' => ActionColumn::class,
                    'options' => ['width' => '230px'],
                    'template' => '{update} {merge} {delete}',
                    'buttons' => [
                        'update' => static function ($url, GalleryImageTag $model) use ($tagUrl): string {
                            return ModalButton::primary()
                                ->load($tagUrl('edit', ['id' => $model->id]))
                                ->icon('edit')
                                ->options(['aria-label' => Yii::t('base', 'Edit')])
                                ->sm()
                                ->loader(false);
                        },
                        'merge' => static function ($url, GalleryImageTag $model) use ($tagUrl): string {
                            return ModalButton::light(Yii::t('GalleryPlusModule.base', 'Fusionner'))
                                ->load($tagUrl('merge', ['id' => $model->id]))
                                ->icon('exchange')
                                ->sm()
                                ->loader(false);
                        },
                        'delete' => static function ($url, GalleryImageTag $model) use ($tagUrl, $category): string {
                            return Html::beginForm(
                                $tagUrl('delete', ['id' => $model->id, 'category' => $category]),
                                'post',
                                [
                                    'class' => 'd-inline',
                                    'data-gp-confirm-form' => Yii::t('GalleryPlusModule.base', 'Supprimer ce mot-clé ?'),
                                    'data-gp-confirm-title' => Yii::t('GalleryPlusModule.base', 'Supprimer le mot-clé'),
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
    </div>
</div>
