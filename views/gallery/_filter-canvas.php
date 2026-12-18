<?php

use humhub\helpers\Html;

/* @var $actionUrl string */
/* @var $resetUrl string */
/* @var $filterOpen bool */
/* @var $activeFilterCount int */
/* @var $activeFilterLabel string */
/* @var $filterBodyId string */
/* @var $formId string */
/* @var $formClass string */
/* @var $panels array<int, array<int, array{title: string, html: string, options?: array<string, mixed>}>> */
/* @var $hiddenInputs array<string, string> */
/* @var $headerExtra string */

$formId = $formId ?? 'gallery-plus-filter-nav';
$formClass = trim('gallery-plus__filters wallFilterPanel ' . ($formClass ?? ''));
$hiddenInputs = $hiddenInputs ?? [];
$headerExtra = $headerExtra ?? '';

$visiblePanels = [];
foreach ((array)$panels as $blocks) {
    $blocks = array_values(array_filter((array)$blocks));

    if (!empty($blocks)) {
        $visiblePanels[] = $blocks;
    }
}
?>

<?= Html::beginForm(
    $actionUrl,
    'get',
    [
        'id' => $formId,
        'class' => $formClass,
        'data-gallery-submit-once' => '1',
        'data-gp-filter-form' => '1',
    ],
) ?>

<?php foreach ($hiddenInputs as $name => $value): ?>
    <?= Html::hiddenInput((string)$name, (string)$value) ?>
<?php endforeach; ?>

<div class="wall-stream-filter-root nav-tabs">
    <div class="wall-stream-filter-head clearfix">
        <div class="wall-stream-filter-bar">
            <?php if ($activeFilterCount > 0): ?>
                <span class="gallery-plus-filter-count">
                    <?= Html::encode($activeFilterLabel) ?>
                </span>
            <?php endif; ?>

            <?php if ($filterOpen): ?>
                <a href="<?= Html::encode($resetUrl) ?>" class="btn btn-light btn-sm">
                    <?= Yii::t('GalleryPlusModule.base', 'Réinitialiser les filtres') ?>
                </a>
            <?php endif; ?>

            <?= $headerExtra ?>
        </div>

        <a
            href="#"
            class="link wall-stream-filter-toggle filter-toggle-link btn-sm"
            data-gp-filter-toggle
            aria-expanded="<?= $filterOpen ? 'true' : 'false' ?>"
            aria-controls="<?= Html::encode($filterBodyId) ?>"
        >
            <i class="fa fa-filter" aria-hidden="true"></i>
            <?= Yii::t('GalleryPlusModule.base', 'Filtrer') ?>
        </a>
    </div>

    <div
        id="<?= Html::encode($filterBodyId) ?>"
        class="wall-stream-filter-body<?= $filterOpen ? '' : ' d-none' ?>"
        data-gp-filter-body
    >
        <div class="filter-root">
            <div class="gallery-plus-filter-grid">
                <?php foreach ($visiblePanels as $blocks): ?>
                    <div class="filter-panel">
                        <?php foreach ($blocks as $block): ?>
                            <?php
                            $options = $block['options'] ?? [];
                            $blockClass = 'filter-block' . (!empty($options['class'])
                                ? ' ' . Html::encode((string)$options['class'])
                                : '');
                            ?>
                            <div class="<?= $blockClass ?>">
                                <strong><?= Html::encode($block['title']) ?></strong>
                                <?= $block['html'] ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?= Html::endForm() ?>
