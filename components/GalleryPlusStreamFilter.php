<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\content\models\Content;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\stream\models\filters\StreamQueryFilter;

/**
 * Keeps unpublished gallery content out of the stream.
 *
 * HumHub's DraftContentStreamFilter injects the current user's drafts into the
 * stream after the regular query was built, bypassing the stream_channel
 * condition. Gallery drafts must stay completely invisible, so the final
 * result is filtered again here.
 */
class GalleryPlusStreamFilter extends StreamQueryFilter
{
    private const CONTENT_CLASSES = [
        Gallery::class,
        GalleryImage::class,
    ];

    public function apply()
    {
    }

    public function postProcessStreamResult(array &$results): void
    {
        if ($this->streamQuery->isSingleContentQuery()) {
            return;
        }

        $results = array_values(array_filter($results, static function (Content $content): bool {
            if (!in_array($content->object_model, self::CONTENT_CLASSES, true)) {
                return true;
            }

            return $content->stream_channel === Content::STREAM_CHANNEL_DEFAULT
                && (int)$content->state === Content::STATE_PUBLISHED;
        }));
    }
}
