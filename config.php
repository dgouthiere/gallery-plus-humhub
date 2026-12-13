<?php

use humhub\modules\gallery_plus\Events;
use humhub\modules\space\widgets\Menu;
use humhub\modules\stream\models\StreamQuery;
use yii\base\Application;

return [
    'id' => 'gallery_plus',
    'class' => 'humhub\\modules\\gallery_plus\\Module',
    'namespace' => 'humhub\\modules\\gallery_plus',
    'events' => [
        [Menu::class, Menu::EVENT_INIT, [Events::class, 'onSpaceMenuInit']],
        [Application::class, Application::EVENT_BEFORE_REQUEST, [Events::class, 'onBeforeRequest']],
        [StreamQuery::class, StreamQuery::EVENT_BEFORE_FILTER, [Events::class, 'onStreamQueryBeforeFilter']],
    ],
];
