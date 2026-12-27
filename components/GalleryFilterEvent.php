<?php

namespace humhub\modules\gallery_plus\components;

use yii\base\Event;

/**
 * Event used by modules to contribute filters to GalleryPlus filter panels.
 */
class GalleryFilterEvent extends Event
{
    /** @var string gallery|image */
    public $scope = 'image';

    /** @var array<int, array<string, mixed>> */
    public $definitions = [];
}
