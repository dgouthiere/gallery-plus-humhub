<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;

/* @var $name string */
/* @var $options array<int|string, string> */
/* @var $selected string[] */
/* @var $selectedCount int */
/* @var $optionNames array<int|string, string> */
/* @var $label string */
/* @var $icon string */
/* @var $applyLabel string */
/* @var $showApplyButton bool */
/* @var $id string */
?>
<div class="dropdown gp-member-filter" id="<?= Html::encode($id) ?>" data-gp-member-filter data-gp-member-filter-empty="<?= Html::encode($label) ?>">
    <button
        type="button"
        class="btn btn-light btn-sm dropdown-toggle"
        data-bs-toggle="dropdown"
        data-bs-auto-close="outside"
        aria-expanded="false"
    >
        <?= Icon::get((string)$icon)->class('me-1') ?>
        <span data-gp-member-filter-label>
            <?= Html::encode($label) ?><?= $selectedCount > 0 ? ' (' . $selectedCount . ')' : '' ?>
        </span>
    </button>

    <div class="dropdown-menu gp-member-filter__menu">
        <?php foreach ($options as $optionValue => $optionLabel): ?>
            <label class="dropdown-item gp-member-filter__option">
                <input
                    type="checkbox"
                    class="form-check-input"
                    name="<?= Html::encode($optionNames[$optionValue] ?? $name) ?>"
                    value="<?= Html::encode((string)$optionValue) ?>"
                    <?= in_array((string)$optionValue, $selected, true) ? 'checked' : '' ?>
                >
                <span><?= Html::encode($optionLabel) ?></span>
            </label>
        <?php endforeach; ?>

        <?php if ($showApplyButton): ?>
            <div class="dropdown-divider"></div>

            <button type="submit" class="btn btn-primary btn-sm w-100">
                <?= Html::encode($applyLabel) ?>
            </button>
        <?php endif; ?>
    </div>
</div>
