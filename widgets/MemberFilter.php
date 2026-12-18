<?php

namespace humhub\modules\gallery_plus\widgets;

use Yii;
use yii\base\Widget;

/**
 * Multi-select drop-down for filter options with integer or string keys.
 */
class MemberFilter extends Widget
{
    public string $name = 'members[]';

    /** @var array<int|string, string> option value => display label */
    public array $options = [];

    /** @var array<int, int|string> */
    public array $selected = [];

    /** @var array<int|string, string> Optional input name per option */
    public array $optionNames = [];

    public string $label = '';

    public string $icon = 'fa-users';

    public string $applyLabel = '';

    public bool $showApplyButton = true;

    public ?string $id = null;

    public function run()
    {
        if (empty($this->options)) {
            return '';
        }

        if ($this->label === '') {
            $this->label = Yii::t('GalleryPlusModule.base', 'Membres déposants');
        }

        if ($this->applyLabel === '') {
            $this->applyLabel = Yii::t('GalleryPlusModule.base', 'Appliquer');
        }

        $selected = array_map('strval', $this->selected);
        $selectedCount = 0;

        foreach ($selected as $value) {
            if (array_key_exists($value, $this->options)) {
                $selectedCount++;
            }
        }

        return $this->render('member-filter', [
            'name' => $this->name,
            'options' => $this->options,
            'selected' => $selected,
            'selectedCount' => $selectedCount,
            'optionNames' => $this->optionNames,
            'label' => $this->label,
            'icon' => $this->icon,
            'applyLabel' => $this->applyLabel,
            'showApplyButton' => $this->showApplyButton,
            'id' => $this->id ?? $this->getId(),
        ]);
    }
}
