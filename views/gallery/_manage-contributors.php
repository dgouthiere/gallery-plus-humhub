<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\GalleryContributor;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $contributors GalleryContributor[] */
/* @var $availableContributorOptions array<int, string> */
/* @var $fullscreen bool */
/* @var $returnTo string */
/* @var $csrf string */
/* @var $csrfParam string */

$fullscreen = $fullscreen ?? false;
$returnTo = $returnTo ?? '';
$addUrl = $space->createUrl('/gallery_plus/gallery/add-contributor', ['id' => $gallery->id]);
$removeUrl = $space->createUrl('/gallery_plus/gallery/remove-contributor', ['id' => $gallery->id]);
?>

<p class="text-body-secondary">
    <?= Yii::t(
        'GalleryPlusModule.base',
        'Les contributeurs peuvent ajouter des photos à cette galerie et gérer les photos qu’ils ont ajoutées. Ils ne peuvent pas modifier la galerie ni les photos des autres membres.',
    ) ?>
</p>

<?php if (!empty($availableContributorOptions)): ?>
    <form
        method="post"
        action="<?= Html::encode($addUrl) ?>"
        class="mb-4"
        data-gallery-submit-once="1"
        data-gp-gallery-fullscreen-form="1"
    >
        <?= Html::hiddenInput($csrfParam, $csrf) ?>
        <?php if ($fullscreen): ?>
            <?= Html::hiddenInput('gpFullscreen', '1') ?>
        <?php endif; ?>
        <?php if ($returnTo !== ''): ?>
            <?= Html::hiddenInput('return', $returnTo) ?>
        <?php endif; ?>

        <label class="form-label" for="gp-gallery-contributor-add">
            <?= Yii::t('GalleryPlusModule.base', 'Ajouter un contributeur') ?>
        </label>

        <div class="d-flex flex-wrap gap-2">
            <?= Html::dropDownList(
                'userId',
                null,
                $availableContributorOptions,
                [
                    'id' => 'gp-gallery-contributor-add',
                    'class' => 'form-select',
                    'style' => 'max-width: 360px;',
                    'prompt' => Yii::t('GalleryPlusModule.base', 'Sélectionnez un membre de l’espace'),
                    'required' => true,
                ],
            ) ?>
            <button
                type="submit"
                class="btn btn-primary"
                data-loading-label="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Ajout…')) ?>"
            >
                <?= Yii::t('GalleryPlusModule.base', 'Ajouter') ?>
            </button>
        </div>
    </form>
<?php else: ?>
    <p class="text-body-secondary fst-italic">
        <?= Yii::t(
            'GalleryPlusModule.base',
            'Aucun autre membre disponible : tous les membres de l’espace sont déjà contributeurs ou aucun membre ne peut être ajouté.',
        ) ?>
    </p>
<?php endif; ?>

<?php if (empty($contributors)): ?>
    <p class="text-body-secondary mb-0">
        <?= Yii::t('GalleryPlusModule.base', 'Aucun contributeur désigné pour cette galerie.') ?>
    </p>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th><?= Yii::t('GalleryPlusModule.base', 'Membre') ?></th>
                    <th style="width: 160px;"><?= Yii::t('GalleryPlusModule.base', 'Ajouté le') ?></th>
                    <th class="text-end" style="width: 120px;"><?= Yii::t('GalleryPlusModule.base', 'Action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($contributors as $contributor): ?>
                    <?php
                    $user = $contributor->user;
                    $displayName = $user !== null
                        ? $user->displayName
                        : Yii::t('GalleryPlusModule.base', 'Membre #{id}', ['id' => (int)$contributor->user_id]);
                    $addedAt = $contributor->created_at
                        ? Yii::$app->formatter->asDatetime($contributor->created_at, 'short')
                        : '';
                    ?>
                    <tr>
                        <td><?= Html::encode($displayName) ?></td>
                        <td><?= Html::encode($addedAt) ?></td>
                        <td class="text-end">
                            <form
                                method="post"
                                action="<?= Html::encode($removeUrl) ?>"
                                class="d-inline"
                                data-gp-grid
                                data-gp-confirm-title="<?= Html::encode(Yii::t(
                                    'GalleryPlusModule.base',
                                    'Retirer le contributeur',
                                )) ?>"
                                data-gp-confirm-cancel="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Annuler')) ?>"
                                data-gallery-submit-once="1"
                                data-gp-gallery-fullscreen-form="1"
                            >
                                <?= Html::hiddenInput($csrfParam, $csrf) ?>
                                <?php if ($fullscreen): ?>
                                    <?= Html::hiddenInput('gpFullscreen', '1') ?>
                                <?php endif; ?>
                                <?php if ($returnTo !== ''): ?>
                                    <?= Html::hiddenInput('return', $returnTo) ?>
                                <?php endif; ?>
                                <?= Html::hiddenInput('userId', (string)(int)$contributor->user_id) ?>
                                <button
                                    type="submit"
                                    class="btn btn-sm btn-light text-danger"
                                    data-gp-confirm="<?= Html::encode(Yii::t(
                                        'GalleryPlusModule.base',
                                        'Retirer ce contributeur de la galerie ?',
                                    )) ?>"
                                    data-loading-label="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Retrait…')) ?>"
                                >
                                    <i class="fa fa-user-times me-1" aria-hidden="true"></i>
                                    <?= Yii::t('GalleryPlusModule.base', 'Retirer') ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
