<?php

namespace humhub\modules\gallery_plus\widgets;

use Yii;
use yii\base\Widget;

/**
 * Single-choice sort picker for the gallery list.
 */
class SortFilter extends Widget
{
    public string $name = 'GallerySearch[sort]';

    public string $value = 'activity';

    /** @var array<string, string> */
    public array $options = [];

    public string $label = '';

    public ?string $id = null;

    public function run()
    {
        if ($this->label === '') {
            $this->label = Yii::t('GalleryPlusModule.base', 'Trier par');
        }

        return $this->render('sort-filter', [
            'name' => $this->name,
            'value' => $this->value,
            'options' => $this->options,
            'label' => $this->label,
            'id' => $this->id ?? $this->getId(),
        ]);
    }
}
