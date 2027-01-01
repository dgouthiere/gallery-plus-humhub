<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;

/* @var $option array<string, mixed> */

if (!empty($option['html'])) {
    echo $option['html'];
    return;
}

$icon = $option['icon'] !== null && $option['icon'] !== ''
    ? Icon::get((string)$option['icon'])->class('me-1')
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
    $attributes['type'] = 'button';
    $attributes['data-gp-post-url'] = (string)$option['url'];
    $attributes['data-gp-post-csrf-name'] = Yii::$app->request->csrfParam;
    $attributes['data-gp-post-csrf'] = Yii::$app->request->csrfToken;

    foreach ((array)$option['formAttributes'] as $attributeName => $attributeValue) {
        if (is_string($attributeName) && strpos($attributeName, 'data-') === 0) {
            $attributes[$attributeName] = $attributeValue;
        }
    }

    echo Html::button($label, $attributes);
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
