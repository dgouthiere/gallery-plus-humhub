<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;

/* @var $formId string */
/* @var $actionUrl string */
/* @var $resetUrl string */
/* @var $context string */
/* @var $filterOpen bool */
/* @var $filterBodyId string */
/* @var $headerExtra string */
/* @var $hiddenInputs array<string, string> */
/* @var $cells array<int, array{slot: string, block: array<string, mixed>|null}> */
/* @var $activeFilterCount int */
/* @var $activeFilterLabel string */

$resetActionUrl = $resetUrl . (strpos($resetUrl, '?') === false ? '?' : '&') . 'gpResetFilters=1';
?>

<?= Html::beginForm(
    $actionUrl,
    'get',
    [
        'id' => $formId,
        'class' => 'gallery-plus__filters wallFilterPanel gallery-plus-filter-panel',
        'data-gp-filter-form' => '1',
        'data-gp-filter-context' => $context,
    ],
) ?>

<?php foreach ($hiddenInputs as $name => $value): ?>
    <?= Html::hiddenInput((string)$name, (string)$value) ?>
<?php endforeach; ?>

<div class="wall-stream-filter-root nav-tabs">
    <div class="wall-stream-filter-head clearfix">
        <div class="wall-stream-filter-bar">
            <div class="gallery-plus-filter-actions">
                <button type="submit" class="btn btn-primary btn-sm" data-gp-filter-apply>
                    <?= Yii::t('GalleryPlusModule.base', 'Appliquer les filtres') ?>
                </button>
                <a class="btn btn-light btn-sm" href="<?= Html::encode($resetActionUrl) ?>" data-gp-filter-reset>
                    <?= Yii::t('GalleryPlusModule.base', 'Réinitialiser les filtres') ?>
                </a>
            </div>

            <?= $headerExtra ?>
        </div>

        <div class="gallery-plus-filter-toggle-group">
            <?php if ($activeFilterCount > 0): ?>
                <span class="gallery-plus-filter-count">
                    <?= Html::encode($activeFilterLabel) ?>
                </span>
            <?php endif; ?>

            <a
                href="#"
                class="link wall-stream-filter-toggle filter-toggle-link btn-sm"
                data-gp-filter-toggle
                aria-expanded="<?= $filterOpen ? 'true' : 'false' ?>"
                aria-controls="<?= Html::encode($filterBodyId) ?>"
            >
                <?= Icon::get('filter') ?>
                <?= Yii::t('GalleryPlusModule.base', 'Filtrer') ?>
            </a>
        </div>
    </div>

    <div
        id="<?= Html::encode($filterBodyId) ?>"
        class="wall-stream-filter-body<?= $filterOpen ? '' : ' d-none' ?>"
        data-gp-filter-body
    >
        <div class="filter-root">
            <div class="gallery-plus-filter-grid">
                <?php foreach ($cells as $cell): ?>
                    <?php $block = $cell['block'] ?? null; ?>
                    <?php if (empty($block)): ?>
                        <div
                            class="filter-block filter-block--empty"
                            data-gp-filter-slot="<?= Html::encode($cell['slot']) ?>"
                            aria-hidden="true"
                        ></div>
                    <?php else: ?>
                        <div
                            class="filter-block"
                            data-gp-filter-slot="<?= Html::encode($cell['slot']) ?>"
                        >
                            <?php $blockTitle = trim((string)($block['title'] ?? '')); ?>
                            <?php if ($blockTitle !== ''): ?>
                                <strong><?= Html::encode($blockTitle) ?></strong>
                            <?php endif; ?>
                            <?= $block['html'] ?? '' ?>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?= Html::endForm() ?>
