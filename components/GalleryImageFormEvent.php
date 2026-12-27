<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\gallery_plus\models\GalleryImage;
use yii\base\Event;

/**
 * Generic extension point around the GalleryPlus image edit form.
 */
class GalleryImageFormEvent extends Event
{
    public const EVENT_RENDER = 'render';
    public const EVENT_SAVE = 'save';

    /** @var GalleryImage */
    public $image;

    /** @var string Extra HTML rendered inside the edit form */
    public $html = '';
}
