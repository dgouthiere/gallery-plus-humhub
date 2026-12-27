<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\content\models\Content;
use humhub\modules\content\models\ContentTag;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\space\models\Space;
use Yii;

/**
 * Short-lived server cache for filtered GalleryPlus screens.
 *
 * Each space has a version token in the cache. The token changes whenever
 * GalleryPlus data or a related content/interaction changes. Cached results
 * use the token in their key, so they are recalculated only after an update.
 * A 10 minute TTL is kept as a safety net for updates from modules whose
 * events are not bound.
 */
class GalleryFilterCache
{
    public const RESULT_TTL = 600;
    private const VERSION_PREFIX = 'galleryPlus.filterVersion.';

    public static function scopeId(Space $space): int
    {
        $record = $space->contentContainerRecord ?? null;

        if ($record !== null && (int)$record->id > 0) {
            return (int)$record->id;
        }

        return (int)($space->contentcontainer_id ?? 0);
    }

    public static function version(int $containerId): string
    {
        if ($containerId <= 0) {
            return '0';
        }

        $key = self::versionKey($containerId);
        $version = Yii::$app->cache->get($key);

        if (is_string($version) && $version !== '') {
            return $version;
        }

        $version = self::newVersion();
        Yii::$app->cache->set($key, $version, 0);

        return $version;
    }

    public static function invalidateContainer(int $containerId): void
    {
        if ($containerId <= 0) {
            return;
        }

        Yii::$app->cache->set(self::versionKey($containerId), self::newVersion(), 0);
    }

    public static function invalidateSpace(Space $space): void
    {
        self::invalidateContainer(self::scopeId($space));
    }

    /**
     * @param callable(): array<string, mixed> $producer
     * @return array<string, mixed>
     */
    public static function remember(Space $space, string $namespace, $search, callable $producer): array
    {
        $containerId = self::scopeId($space);

        if ($containerId <= 0) {
            return $producer();
        }

        $userKey = Yii::$app->user->isGuest ? 'guest' : (string)(int)Yii::$app->user->id;
        $key = [
            'galleryPlus.result',
            $containerId,
            $userKey,
            (string)Yii::$app->language,
            $namespace,
            self::version($containerId),
            GalleryFilterState::hashSearch($search),
        ];

        $cached = Yii::$app->cache->get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $value = $producer();

        if (is_array($value)) {
            Yii::$app->cache->set($key, $value, self::RESULT_TTL);
        }

        return $value;
    }

    public static function invalidateForSender($sender): void
    {
        if (!is_object($sender)) {
            return;
        }

        try {
            $containerId = self::resolveContainerId($sender);

            if ($containerId > 0) {
                self::invalidateContainer($containerId);
            }
        } catch (\Throwable $e) {
            Yii::warning('GalleryPlus cache invalidation failed: ' . $e->getMessage(), 'gallery_plus');
        }
    }

    private static function resolveContainerId($sender): int
    {
        if ($sender instanceof Space) {
            return self::scopeId($sender);
        }

        if ($sender instanceof Content) {
            return (int)$sender->contentcontainer_id;
        }

        if (isset($sender->contentcontainer_id) && (int)$sender->contentcontainer_id > 0) {
            return (int)$sender->contentcontainer_id;
        }

        if (isset($sender->content)) {
            $content = $sender->content;

            if ($content instanceof Content) {
                return (int)$content->contentcontainer_id;
            }
        }

        if (isset($sender->content_id) && (int)$sender->content_id > 0) {
            $content = Content::findOne((int)$sender->content_id);

            if ($content !== null) {
                return (int)$content->contentcontainer_id;
            }
        }

        if (isset($sender->image_id) && (int)$sender->image_id > 0) {
            $containerId = Content::find()
                ->select('contentcontainer_id')
                ->where([
                    'object_model' => GalleryImage::class,
                    'object_id' => (int)$sender->image_id,
                ])
                ->scalar();

            if ((int)$containerId > 0) {
                return (int)$containerId;
            }
        }

        if (isset($sender->tag_id) && (int)$sender->tag_id > 0) {
            $tag = ContentTag::findOne((int)$sender->tag_id);

            if ($tag !== null) {
                return (int)$tag->contentcontainer_id;
            }
        }

        if (isset($sender->gallery_id) && (int)$sender->gallery_id > 0) {
            $gallery = Gallery::findOne((int)$sender->gallery_id);

            if ($gallery !== null && $gallery->content !== null) {
                return (int)$gallery->content->contentcontainer_id;
            }
        }

        if (isset($sender->space_id) && (int)$sender->space_id > 0) {
            $space = Space::findOne((int)$sender->space_id);

            if ($space !== null) {
                return self::scopeId($space);
            }
        }

        return 0;
    }

    private static function versionKey(int $containerId): string
    {
        return self::VERSION_PREFIX . $containerId;
    }

    private static function newVersion(): string
    {
        try {
            return bin2hex(random_bytes(8));
        } catch (\Throwable $e) {
            return uniqid('v', true);
        }
    }
}
