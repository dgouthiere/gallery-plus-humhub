<?php

use humhub\components\Migration;
use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\components\ImageFormat;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\ImageFileFormat;
use yii\db\Query;

class m261218_120000_gallery_image_formats extends Migration
{
    public function up()
    {
        $this->safeAddColumn(
            'gallery_plus_image',
            'format',
            $this->string(16)->null()->after('is_black_white'),
        );
        $this->safeCreateIndex(
            'idx_gp_image_format',
            'gallery_plus_image',
            ['format'],
        );

        $this->safeCreateTable('gallery_plus_file_format', [
            'file_id' => $this->integer()->notNull(),
            'width' => $this->integer()->null(),
            'height' => $this->integer()->null(),
            'format' => $this->string(16)->null(),
            'updated_at' => $this->dateTime()->null(),
        ]);
        $this->safeAddPrimaryKey(
            'pk_gp_file_format',
            'gallery_plus_file_format',
            ['file_id'],
        );
        $this->safeCreateIndex(
            'idx_gp_file_format_format',
            'gallery_plus_file_format',
            ['format'],
        );

        $db = $this->db;

        $images = (new Query())
            ->select(['id', 'width', 'height'])
            ->from('gallery_plus_image')
            ->all($db);

        foreach ($images as $image) {
            $db->createCommand()->update(
                'gallery_plus_image',
                [
                    'format' => ImageFormat::classify(
                        $image['width'] !== null ? (int)$image['width'] : null,
                        $image['height'] !== null ? (int)$image['height'] : null,
                    ),
                ],
                ['id' => (int)$image['id']],
            )->execute();
        }

        $fileIds = (new Query())
            ->select('id')
            ->from('file')
            ->where(['like', 'mime_type', 'image/'])
            ->andWhere(['state' => File::STATE_PUBLISHED])
            ->andWhere([
                'or',
                ['object_model' => null],
                ['<>', 'object_model', GalleryImage::class],
            ])
            ->column($db);

        foreach ($fileIds as $fileId) {
            $file = File::findOne(['id' => (int)$fileId]);

            if ($file !== null) {
                ImageFileFormat::indexFile($file);
            }
        }
    }

    public function down()
    {
        $this->safeDropIndex('idx_gp_image_format', 'gallery_plus_image');
        $this->safeDropColumn('gallery_plus_image', 'format');
        $this->safeDropTable('gallery_plus_file_format');
    }
}
