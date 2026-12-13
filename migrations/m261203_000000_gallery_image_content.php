<?php

use humhub\components\Migration;
use humhub\modules\content\models\Content;
use humhub\modules\gallery_plus\models\GalleryImage;

class m261203_000000_gallery_image_content extends Migration
{
    public function up()
    {
        $objectModel = GalleryImage::class;

        foreach (GalleryImage::find()->each() as $image) {
            $exists = Content::find()
                ->where(['object_model' => $objectModel, 'object_id' => $image->id])
                ->exists();

            if ($exists) {
                continue;
            }

            $gallery = $image->gallery;
            $galleryContent = $gallery !== null ? $gallery->content : null;

            if ($galleryContent === null) {
                continue;
            }

            $content = new Content();
            $content->object_model = $objectModel;
            $content->object_id = (int)$image->id;
            $content->contentcontainer_id = $galleryContent->contentcontainer_id;
            $content->visibility = $galleryContent->visibility;
            $content->state = $galleryContent->state;
            $content->stream_channel = null;
            $content->created_by = $image->created_by
                ?: $gallery->created_by
                ?: $galleryContent->created_by
                ?: 1;
            $content->created_at = $image->created_at ?: $galleryContent->created_at;
            $content->updated_at = $content->created_at;
            $content->updated_by = $content->created_by;

            if (!$content->save()) {
                echo 'Could not create content for gallery image ' . $image->id . ': '
                    . print_r($content->getErrors(), true) . PHP_EOL;
            }
        }
    }

    public function down()
    {
        foreach (Content::findAll(['object_model' => GalleryImage::class]) as $content) {
            $content->hardDeleteInternal();
        }
    }
}
