<?php

use humhub\helpers\Html;

/* @var $name string */
/* @var $value string */
/* @var $options array<string, string> */
/* @var $label string */
/* @var $id string */

$selectedLabel = $options[$value] ?? '';
?>
<div
    class="dropdown gp-member-filter gp-type-filter"
    id="<?= Html::encode($id) ?>"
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
        <span class="gp-type-icon" aria-hidden="true"></span>
        <span><?= Html::encode($label) ?></span>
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
