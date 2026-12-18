<?php

use humhub\components\Migration;
use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\ImageFileFormat;
use yii\db\Query;

class m261218_130000_gallery_file_color_modes extends Migration
{
    public function up()
    {
        $this->safeAddColumn(
            'gallery_plus_file_format',
            'is_black_white',
            $this->tinyInteger(1)->notNull()->defaultValue(0)->after('format'),
        );

        $db = $this->db;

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
        $this->safeDropColumn('gallery_plus_file_format', 'is_black_white');
    }
}
