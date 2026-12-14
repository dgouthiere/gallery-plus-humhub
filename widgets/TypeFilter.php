<?php

namespace humhub\modules\gallery_plus\widgets;

use Yii;
use yii\base\Widget;

/**
 * Single-choice drop-down for the image type filter.
 */
class TypeFilter extends Widget
{
    public string $name = 'colorMode';

    public string $value = 'all';

    /** @var array<string, string> */
    public array $options = [];

    public string $label = '';

    public ?string $icon = null;

    public bool $showSelected = false;

    public ?string $id = null;

    public function run()
    {
        if ($this->label === '') {
            $this->label = Yii::t('GalleryPlusModule.base', 'Type');
        }

        return $this->render('type-filter', [
            'name' => $this->name,
            'value' => $this->value,
            'options' => $this->options,
            'label' => $this->label,
            'icon' => $this->icon,
            'showSelected' => $this->showSelected,
            'id' => $this->id ?? $this->getId(),
        ]);
    }
}
