<?php

namespace humhub\modules\gallery_plus\components;

use humhub\helpers\Html;
use humhub\modules\gallery_plus\widgets\MemberFilter;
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
     * Build filter blocks contributed by modules through the generic registry.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public static function extraBlocks(string $scope, array $filters, string $formName): array
    {
        return array_values(self::extraBlocksWithIds($scope, $filters, $formName));
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, array{title: string, html: string, options: array<string, mixed>}>
     */
    public static function extraBlocksWithIds(string $scope, array $filters, string $formName): array
    {
        $blocks = [];

        foreach (GalleryFilterRegistry::definitions($scope) as $definition) {
            $id = (string)$definition['id'];
            $value = GalleryFilterRegistry::normalizeValue($definition, $filters[$id] ?? null);
            $blocks[$id] = self::block(
                (string)($definition['block_label'] ?? $definition['label'] ?? $id),
                TypeFilter::widget([
                    'name' => $formName . '[filters][' . $id . ']',
                    'value' => $value,
                    'options' => (array)$definition['options'],
                    'label' => (string)($definition['label'] ?? Yii::t('GalleryPlusModule.base', 'Toutes')),
                    'icon' => isset($definition['icon']) ? (string)$definition['icon'] : null,
                    'showSelected' => true,
                    'id' => 'gallery-filter-extra-' . $scope . '-' . $id,
                ]),
            );
        }

        return $blocks;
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
     * @param array<int, int|string> $selectedIds
     * @param array<int, string> $options
     * @return array{title: string, html: string, options: array<string, mixed>}
     */
    public static function project(
        string $name,
        array $selectedIds,
        array $options,
        string $id,
    ): array {
        return self::block(
            Yii::t('GalleryPlusModule.base', 'Projet'),
            MemberFilter::widget([
                'name' => $name,
                'options' => $options,
                'selected' => $selectedIds,
                'label' => Yii::t('GalleryPlusModule.base', 'Tous les projets'),
                'icon' => 'fa-folder-o',
                'showApplyButton' => false,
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
            . Yii::t('GalleryPlusModule.base', 'Ajouté depuis le')
            . '</span>'
            . Html::input('date', $fromName, $fromValue, [
                'id' => $fromId,
                'class' => 'form-control form-control-sm',
                'aria-label' => Yii::t('GalleryPlusModule.base', 'Date de début'),
            ])
            . '</label>'
            . '<label class="gallery-plus-filter-date-field" for="' . Html::encode($toId) . '">'
            . '<span class="gallery-plus-filter-date-label">'
            . Yii::t('GalleryPlusModule.base', 'jusqu’au')
            . '</span>'
            . Html::input('date', $toName, $toValue, [
                'id' => $toId,
                'class' => 'form-control form-control-sm',
                'aria-label' => Yii::t('GalleryPlusModule.base', 'Date de fin'),
            ])
            . '</label>'
            . '</div>';

        return self::block('', $html);
    }
}
