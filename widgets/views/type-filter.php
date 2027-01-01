<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;

/* @var $name string */
/* @var $value string */
/* @var $options array<string, string> */
/* @var $label string */
/* @var $icon string|null */
/* @var $showSelected bool */
/* @var $id string */

$selectedLabel = $options[$value] ?? '';
$buttonLabel = !empty($showSelected) && $selectedLabel !== '' ? $selectedLabel : $label;
?>
<div
    class="dropdown gp-member-filter gp-type-filter"
    id="<?= Html::encode($id) ?>"
    data-gp-type-filter
    data-gp-type-filter-label="<?= Html::encode($label) ?>"
>
    <button
        type="button"
        class="btn btn-light btn-sm dropdown-toggle"
        data-bs-toggle="dropdown"
        data-bs-auto-close="outside"
        aria-expanded="false"
        aria-label="<?= Html::encode($label . ($selectedLabel !== '' ? ' : ' . $selectedLabel : '')) ?>"
        title="<?= Html::encode($label . ($selectedLabel !== '' ? ' : ' . $selectedLabel : '')) ?>"
    >
        <?php if (!empty($icon)): ?>
            <?= Icon::get((string)$icon) ?>
        <?php else: ?>
            <span class="gp-type-icon" aria-hidden="true"></span>
        <?php endif; ?>
        <span><?= Html::encode($buttonLabel) ?></span>
    </button>

    <div class="dropdown-menu gp-member-filter__menu">
        <?php foreach ($options as $optionValue => $optionLabel): ?>
            <label class="dropdown-item gp-member-filter__option">
                <input
                    type="radio"
                    class="form-check-input"
                    name="<?= Html::encode($name) ?>"
                    value="<?= Html::encode((string)$optionValue) ?>"
                    <?= (string)$value === (string)$optionValue ? 'checked' : '' ?>
                >
                <span><?= Html::encode($optionLabel) ?></span>
            </label>
        <?php endforeach; ?>
    </div>
</div>
