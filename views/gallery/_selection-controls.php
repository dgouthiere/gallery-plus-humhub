<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;

/* @var $selectedOne string */
/* @var $selectedMany string */
/* @var $actionLabel string */
/* @var $actionType string */
/* @var $actionIcon string|null */
/* @var $actionAttributes array<string, mixed> */

$actionLabel = $actionLabel ?? '';
$actionType = $actionType ?? 'modal';
$actionIcon = $actionIcon ?? null;
$actionAttributes = $actionAttributes ?? [];
$showHint = $showHint ?? true;
?>
<div
    class="gallery-plus-selection"
    data-gp-selection-controls
    data-gp-msg-selected-one="<?= Html::encode($selectedOne) ?>"
    data-gp-msg-selected-many="<?= Html::encode($selectedMany) ?>"
>
    <span
        class="gallery-plus-selection__count"
        data-gp-selection-count
        aria-live="polite"
        hidden
    ></span>

    <?php if ($showHint): ?>
        <?= $this->render('_selection-hint') ?>
    <?php endif; ?>

    <?php if ($actionLabel !== ''): ?>
        <button
            type="button"
            class="btn btn-primary btn-sm"
            data-gp-selection-action="<?= Html::encode($actionType) ?>"
            <?= Html::renderTagAttributes($actionAttributes) ?>
            disabled
        >
            <?php if ($actionIcon !== null && $actionIcon !== ''): ?>
                <?= Icon::get((string)$actionIcon)->class('me-1') ?>
            <?php endif; ?>
            <?= Html::encode($actionLabel) ?>
        </button>
    <?php endif; ?>

    <span
        class="gallery-plus-selection__status"
        data-gp-selection-status
        role="status"
        aria-live="polite"
        hidden
    ></span>
</div>
