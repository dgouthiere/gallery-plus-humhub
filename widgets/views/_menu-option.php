<?php

use humhub\helpers\Html;

/* @var $option array<string, mixed> */

if (!empty($option['html'])) {
    echo $option['html'];
    return;
}

$icon = $option['icon'] !== null && $option['icon'] !== ''
    ? '<i class="fa ' . Html::encode($option['icon']) . ' me-1" aria-hidden="true"></i>'
    : '';
$label = $icon . Html::encode($option['label']);
$class = 'dropdown-item' . ($option['danger'] ? ' text-danger' : '');

$attributes = array_merge([
    'class' => $class,
    'type' => 'submit',
], $option['attributes']);

if ($option['action'] !== null && $option['action'] !== '') {
    $attributes['data-gp-action'] = $option['action'];
}

if ($option['confirm'] !== null && $option['confirm'] !== '') {
    $attributes['data-gp-confirm'] = $option['confirm'];
}

if ($option['loadingLabel'] !== null && $option['loadingLabel'] !== '') {
    $attributes['data-loading-label'] = $option['loadingLabel'];
}

if ($option['method'] === 'post') {
    $formAttributes = array_merge([
        'method' => 'post',
        'action' => (string)$option['url'],
        'class' => 'gp-grid__option-form',
    ], $option['formAttributes']);
    ?>
    <form<?= Html::renderTagAttributes($formAttributes) ?>>
        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken) ?>
        <button<?= Html::renderTagAttributes($attributes) ?>><?= $label ?></button>
    </form>
    <?php
    return;
}

if ($option['url'] !== null && $option['url'] !== '') {
    $linkAttributes = $attributes;
    unset($linkAttributes['type']);
    echo Html::a($label, $option['url'], $linkAttributes);
    return;
}

$attributes['type'] = 'button';
echo Html::button($label, $attributes);
