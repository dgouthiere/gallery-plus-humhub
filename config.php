<?php

use humhub\modules\gallery_plus\Events;
use humhub\modules\space\widgets\Menu;

return [
    'id' => 'gallery_plus',
    'class' => 'humhub\\modules\\gallery_plus\\Module',
    'namespace' => 'humhub\\modules\\gallery_plus',
    'events' => [
        [Menu::class, Menu::EVENT_INIT, [Events::class, 'onSpaceMenuInit']],
    ],
];
