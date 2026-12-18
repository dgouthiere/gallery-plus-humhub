<?php

namespace humhub\modules\gallery_plus\components;

use humhub\helpers\Html;
use humhub\modules\gallery_plus\widgets\TypeFilter;
use Yii;

class GalleryFilterHelper
{
    /**
     * @param array<string, mixed> $options
     * @return array{title: string, html: string, options: array<string, mixed>}
     */
    public static function block(string $title, string $content, array $options = []): array
    {
        return [
            'title' => $title,
            'html' => $content,
            'options' => $options,
        ];
    }

    /**
     * @return array{title: string, html: string, options: array<string, mixed>}
     */
    public static function search(string $name, string $value, string $placeholder, string $ariaLabel): array
    {
        return self::block(
            Yii::t('GalleryPlusModule.base', 'Recherche'),
            Html::textInput($name, $value, [
                'class' => 'form-control form-control-sm',
                'placeholder' => $placeholder,
                'aria-label' => $ariaLabel,
            ]),
        );
    }

    /**
     * @param array<int, string> $options
     * @return array{title: string, html: string, options: array<string, mixed>}
     */
    public static function project(
        string $name,
        int $selectedId,
        array $options,
        string $id,
    ): array {
        $allLabel = Yii::t('GalleryPlusModule.base', 'Tous les projets');
        $items = ['' => $allLabel] + $options;

        return self::block(
            Yii::t('GalleryPlusModule.base', 'Projet'),
            TypeFilter::widget([
                'name' => $name,
                'value' => $selectedId > 0 ? (string)$selectedId : '',
                'options' => $items,
                'label' => $allLabel,
                'icon' => 'fa-folder-o',
                'showSelected' => true,
                'id' => $id,
            ]),
        );
    }

    /**
     * @return array{title: string, html: string, options: array<string, mixed>}
     */
    public static function dateRange(
        string $fromName,
        string $toName,
        string $fromValue,
        string $toValue,
        string $fromId,
        string $toId,
    ): array {
        $html = '<div class="gallery-plus-filter-period">'
            . '<label class="gallery-plus-filter-date-field" for="' . Html::encode($fromId) . '">'
            . '<span class="gallery-plus-filter-date-label">'
            . Yii::t('GalleryPlusModule.base', 'Depuis le')
            . '</span>'
            . Html::input('date', $fromName, $fromValue, [
                'id' => $fromId,
                'class' => 'form-control form-control-sm',
                'aria-label' => Yii::t('GalleryPlusModule.base', 'Date de début'),
            ])
            . '</label>'
            . '<label class="gallery-plus-filter-date-field" for="' . Html::encode($toId) . '">'
            . '<span class="gallery-plus-filter-date-label">'
            . Yii::t('GalleryPlusModule.base', 'Jusqu’au')
            . '</span>'
            . Html::input('date', $toName, $toValue, [
                'id' => $toId,
                'class' => 'form-control form-control-sm',
                'aria-label' => Yii::t('GalleryPlusModule.base', 'Date de fin'),
            ])
            . '</label>'
            . '</div>';

        return self::block(Yii::t('GalleryPlusModule.base', 'Ajouté'), $html);
    }
}
