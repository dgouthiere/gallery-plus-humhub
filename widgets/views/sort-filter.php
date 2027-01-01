<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;

/* @var $name string */
/* @var $value string */
/* @var $options array<string, string> */
/* @var $label string */
/* @var $id string */

$selectedLabel = $options[$value] ?? '';
$buttonLabel = $selectedLabel !== '' ? $selectedLabel : $label;
?>
<div
    class="dropdown gp-sort-filter"
    id="<?= Html::encode($id) ?>"
    data-gp-sort-filter
    data-gp-sort-filter-label="<?= Html::encode($label) ?>"
>
    <button
        type="button"
        class="btn btn-light btn-sm dropdown-toggle"
        data-bs-toggle="dropdown"
        aria-expanded="false"
        aria-label="<?= Html::encode($label . ($selectedLabel !== '' ? ' : ' . $selectedLabel : '')) ?>"
        title="<?= Html::encode($label . ($selectedLabel !== '' ? ' : ' . $selectedLabel : '')) ?>"
    >
        <?= Icon::get('sort') ?>
        <span class="gp-sort-filter__label"><?= Html::encode($buttonLabel) ?></span>
    </button>

    <div class="dropdown-menu dropdown-menu-end gp-member-filter__menu gp-sort-filter__menu">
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
