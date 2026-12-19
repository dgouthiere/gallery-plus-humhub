<?php

namespace humhub\modules\gallery_plus\widgets;

use Yii;
use yii\base\Widget;

/**
 * Configurable image grid.
 *
 * Each item is an array with the following keys:
 *  - id:          unique identifier used for ordering
 *  - title:       text shown on hover/focus
 *  - imageUrl:    image URL, or null to render the empty label
 *  - href:        optional click target
 *  - ratio:       width / height ratio used for the tile width
 *  - alt:         image alternative text
 *  - emptyLabel:  text shown when there is no image
 *  - meta:        trusted HTML shown at the top of the context menu
 *  - addons:      trusted HTML with content addons (likes, comments)
 *  - description: trusted HTML shown under the title of gallery cards
 *  - changedText: plain text with the last change date
 *  - section:     full-width heading rendered before a group of items
 *  - galleryTitle: gallery name shown before the image title when relevant
 *  - menu:        list of context menu options (see normalizeOption())
 *  - data:        extra data-* attributes
 *  - options:     extra item HTML attributes
 *  - existing:    true for an item already stored on the server
 *  - selectable:  true to render a bulk-selection checkbox (manage view)
 *  - template:    true to render a preview template (empty <img>)
 *
 * Menu option keys:
 *  - label, icon, url, method (get|post), action, confirm, danger,
 *    visible, html, attributes, formAttributes, loadingLabel
 */
class ImageGrid extends Widget
{
    /** @var array<int, array<string, mixed>> */
    public array $items = [];

    /** @var bool Allow items to be reordered by drag and drop */
    public bool $draggable = false;

    /** @var bool Open items in the image viewer */
    public bool $viewer = false;

    /** @var string|null POST endpoint receiving the new order */
    public ?string $reorderUrl = null;

    /** @var string Request parameter used for the order */
    public string $reorderParam = 'order';

    /** @var string|null CSRF token, defaults to the current request token */
    public ?string $csrf = null;

    public string $emptyText = '';

    public bool $showEmpty = true;

    /** @var array<string, mixed> Extra wrapper attributes */
    public array $options = [];

    public function run(): string
    {
        $options = $this->options;

        if (!isset($options['id'])) {
            $options['id'] = $this->getId();
        }

        return $this->render('image-grid', [
            'items' => array_map([self::class, 'normalizeItem'], $this->items),
            'draggable' => $this->draggable,
            'viewer' => $this->viewer,
            'reorderUrl' => $this->reorderUrl,
            'reorderParam' => $this->reorderParam,
            'csrf' => $this->csrf ?? Yii::$app->request->csrfToken,
            'emptyText' => $this->emptyText,
            'showEmpty' => $this->showEmpty,
            'options' => $options,
        ]);
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    public static function normalizeItem(array $item): array
    {
        $item = array_merge([
            'id' => '',
            'title' => '',
            'imageUrl' => null,
            'viewerUrl' => null,
            'viewerFullUrl' => null,
            'viewerThumb' => null,
            'exifUrl' => null,
            'href' => null,
            'ratio' => 1.0,
            'alt' => '',
            'emptyLabel' => '',
            'meta' => '',
            'addons' => '',
            'description' => '',
            'changedText' => '',
            'section' => '',
            'galleryTitle' => '',
            'caption' => false,
            'captionTitle' => '',
            'captionTitleFallback' => true,
            'captionSubtitle' => '',
            'hasComments' => false,
            'menu' => [],
            'status' => null,
            'data' => [],
            'options' => [],
            'linkAttributes' => [],
            'existing' => false,
            'selectable' => false,
            'template' => false,
        ], $item);

        $ratio = (float)$item['ratio'];
        $item['ratio'] = $ratio > 0 ? $ratio : 1.0;

        $menu = [];
        foreach ((array)$item['menu'] as $option) {
            $normalized = self::normalizeOption((array)$option);
            if ($normalized['visible']) {
                $menu[] = $normalized;
            }
        }
        $item['menu'] = $menu;

        $item['status'] = is_array($item['status'])
            ? array_merge([
                'label' => '',
                'variant' => 'default',
                'title' => '',
            ], $item['status'])
            : null;

        return $item;
    }

    /**
     * @param array<string, mixed> $option
     * @return array<string, mixed>
     */
    public static function normalizeOption(array $option): array
    {
        return array_merge([
            'label' => '',
            'icon' => null,
            'url' => null,
            'method' => 'get',
            'action' => null,
            'confirm' => null,
            'danger' => false,
            'visible' => true,
            'html' => null,
            'attributes' => [],
            'formAttributes' => [],
            'loadingLabel' => null,
        ], $option);
    }

    public static function viewFile(string $name): string
    {
        return __DIR__ . '/views/' . $name . '.php';
    }

    /**
     * Render a single grid item, used by AJAX endpoints.
     *
     * @param array<string, mixed> $item
     */
    public static function renderItem(array $item, bool $draggable = false, bool $viewer = false): string
    {
        return Yii::$app->getView()->renderFile(self::viewFile('image-grid-item'), [
            'item' => self::normalizeItem($item),
            'draggable' => $draggable,
            'viewer' => $viewer,
        ]);
    }
}
