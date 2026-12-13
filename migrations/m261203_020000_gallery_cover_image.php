<?php

use humhub\components\Migration;
use humhub\modules\content\models\Content;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use yii\db\Expression;
use yii\db\Query;

class m261203_020000_gallery_cover_image extends Migration
{
    public function up()
    {
        $this->safeAddColumn(
            'gallery_plus_gallery',
            'cover_image_id',
            $this->integer()->null()->after('cover_height'),
        );
        $this->safeCreateIndex(
            'idx_gallery_plus_cover_image',
            'gallery_plus_gallery',
            'cover_image_id',
        );

        $coverModel = 'humhub\modules\gallery_plus\models\GalleryCover';
        $db = $this->db;

        $galleries = (new Query())
            ->select(['id', 'cover_file_id', 'cover_width', 'cover_height', 'created_at', 'created_by'])
            ->from('gallery_plus_gallery')
            ->where(['not', ['cover_file_id' => null]])
            ->all($db);

        foreach ($galleries as $gallery) {
            $galleryId = (int)$gallery['id'];

            $cover = (new Query())
                ->select(['id', 'file_id', 'width', 'height', 'created_at', 'created_by'])
                ->from('gallery_plus_cover')
                ->where(['gallery_id' => $galleryId])
                ->one($db);

            $fileId = (int)($cover['file_id'] ?? $gallery['cover_file_id']);
            $createdAt = $cover['created_at'] ?? $gallery['created_at'] ?? date('Y-m-d H:i:s');
            $createdBy = (int)($cover['created_by'] ?? $gallery['created_by'] ?? 1);

            // Preserve the relative order of existing images and put the
            // imported cover first.
            $db->createCommand()->update(
                'gallery_plus_image',
                ['sort_order' => new Expression('sort_order + 1')],
                ['gallery_id' => $galleryId],
            )->execute();

            $db->createCommand()->insert('gallery_plus_image', [
                'gallery_id' => $galleryId,
                'file_id' => $fileId,
                'width' => $cover['width'] ?? $gallery['cover_width'],
                'height' => $cover['height'] ?? $gallery['cover_height'],
                'sort_order' => 0,
                'created_at' => $createdAt,
                'created_by' => $createdBy,
            ])->execute();

            $imageId = (int)$db->getLastInsertID();

            // The cover file now belongs to the gallery image.
            $db->createCommand()->update('file', [
                'object_model' => GalleryImage::class,
                'object_id' => $imageId,
            ], ['id' => $fileId])->execute();

            $coverContentId = null;

            if ($cover !== null) {
                $coverContentId = (new Query())
                    ->select('id')
                    ->from('content')
                    ->where([
                        'object_model' => $coverModel,
                        'object_id' => (int)$cover['id'],
                    ])
                    ->scalar($db);
            }

            if ($coverContentId !== null) {
                // Keep the existing comments and likes: only the polymorphic
                // relation changes from the cover record to the new image.
                $db->createCommand()->update('content', [
                    'object_model' => GalleryImage::class,
                    'object_id' => $imageId,
                ], ['id' => (int)$coverContentId])->execute();
            } else {
                $galleryContent = (new Query())
                    ->select(['contentcontainer_id', 'visibility', 'state', 'created_at', 'created_by'])
                    ->from('content')
                    ->where([
                        'object_model' => Gallery::class,
                        'object_id' => $galleryId,
                    ])
                    ->one($db);

                $content = new Content();
                $content->object_model = GalleryImage::class;
                $content->object_id = $imageId;
                $content->contentcontainer_id = $galleryContent['contentcontainer_id'] ?? null;
                $content->visibility = (int)($galleryContent['visibility'] ?? Content::VISIBILITY_PRIVATE);
                $content->state = (int)($galleryContent['state'] ?? Content::STATE_PUBLISHED);
                $content->stream_channel = null;
                $content->created_by = $createdBy;
                $content->created_at = $createdAt;
                $content->updated_at = $createdAt;
                $content->updated_by = $createdBy;
                $content->save(false);
            }

            $db->createCommand()->update(
                'gallery_plus_gallery',
                ['cover_image_id' => $imageId],
                ['id' => $galleryId],
            )->execute();

            $db->createCommand()->delete('gallery_plus_cover', ['gallery_id' => $galleryId])->execute();
        }

        // The old cover record map entries are no longer used.
        $db->createCommand()->delete('record_map', ['like', 'model', '%GalleryCover%'])->execute();

        // For galleries without an imported cover, use the first image.
        $db->createCommand(
            'UPDATE gallery_plus_gallery g
             SET cover_image_id = (
                 SELECT i.id
                 FROM gallery_plus_image i
                 WHERE i.gallery_id = g.id
                 ORDER BY i.sort_order ASC, i.id ASC
                 LIMIT 1
             )
             WHERE g.cover_image_id IS NULL',
        )->execute();

        $this->safeDropColumn('gallery_plus_gallery', 'cover_file_id');
        $this->safeDropColumn('gallery_plus_gallery', 'cover_width');
        $this->safeDropColumn('gallery_plus_gallery', 'cover_height');
        $this->safeDropTable('gallery_plus_cover');
    }

    public function down()
    {
        echo "m261203_020000_gallery_cover_image cannot be reverted.\n";

        return false;
    }
}
