<?php

use humhub\modules\file\models\File;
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
        [File::class, File::EVENT_AFTER_NEW_STORED_FILE, [Events::class, 'onFileAfterNewStoredFile']],
    ],
];
