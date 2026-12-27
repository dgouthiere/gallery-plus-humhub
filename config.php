<?php

use humhub\modules\comment\models\Comment;
use humhub\modules\content\models\Content;
use humhub\modules\content\models\ContentTagRelation;
use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\Events;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryContributor;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\modules\gallery_plus\models\GalleryImageTagAddition;
use humhub\modules\gallery_plus\models\GalleryProject;
use humhub\modules\like\models\Like;
use humhub\modules\space\models\Membership;
use humhub\modules\space\widgets\Menu;
use humhub\modules\stream\models\StreamQuery;
use yii\base\Application;
use yii\db\BaseActiveRecord;

return [
    'id' => 'gallery_plus',
    'class' => 'humhub\\modules\\gallery_plus\\Module',
    'namespace' => 'humhub\\modules\\gallery_plus',
    'events' => [
        [Menu::class, Menu::EVENT_INIT, [Events::class, 'onSpaceMenuInit']],
        [Application::class, Application::EVENT_BEFORE_REQUEST, [Events::class, 'onBeforeRequest']],
        [StreamQuery::class, StreamQuery::EVENT_BEFORE_FILTER, [Events::class, 'onStreamQueryBeforeFilter']],
        [File::class, File::EVENT_AFTER_NEW_STORED_FILE, [Events::class, 'onFileAfterNewStoredFile']],
        [Content::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [Content::class, BaseActiveRecord::EVENT_AFTER_UPDATE, [Events::class, 'onGalleryFilterDataChanged']],
        [Content::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
        [Gallery::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [Gallery::class, BaseActiveRecord::EVENT_AFTER_UPDATE, [Events::class, 'onGalleryFilterDataChanged']],
        [Gallery::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryImage::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryImage::class, BaseActiveRecord::EVENT_AFTER_UPDATE, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryImage::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryContributor::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryContributor::class, BaseActiveRecord::EVENT_AFTER_UPDATE, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryContributor::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryProject::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryProject::class, BaseActiveRecord::EVENT_AFTER_UPDATE, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryProject::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryImageTag::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryImageTag::class, BaseActiveRecord::EVENT_AFTER_UPDATE, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryImageTag::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryImageTagAddition::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryImageTagAddition::class, BaseActiveRecord::EVENT_AFTER_UPDATE, [Events::class, 'onGalleryFilterDataChanged']],
        [GalleryImageTagAddition::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
        [ContentTagRelation::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [ContentTagRelation::class, BaseActiveRecord::EVENT_AFTER_UPDATE, [Events::class, 'onGalleryFilterDataChanged']],
        [ContentTagRelation::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
        [Like::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [Like::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
        [Comment::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [Comment::class, BaseActiveRecord::EVENT_AFTER_UPDATE, [Events::class, 'onGalleryFilterDataChanged']],
        [Comment::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
        [Membership::class, BaseActiveRecord::EVENT_AFTER_INSERT, [Events::class, 'onGalleryFilterDataChanged']],
        [Membership::class, BaseActiveRecord::EVENT_AFTER_UPDATE, [Events::class, 'onGalleryFilterMembershipChanged']],
        [Membership::class, BaseActiveRecord::EVENT_AFTER_DELETE, [Events::class, 'onGalleryFilterDataChanged']],
    ],
];
