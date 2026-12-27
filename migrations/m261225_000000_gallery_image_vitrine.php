<?php

use humhub\components\Migration;
use yii\db\Query;

class m261225_000000_gallery_image_vitrine extends Migration
{
    public function up()
    {
        $this->safeAddColumn(
            'gallery_plus_image',
            'is_vitrine',
            $this->boolean()->notNull()->defaultValue(0)->after('is_board_export'),
        );
        $this->safeAddColumn(
            'gallery_plus_image',
            'vitrine_tagged_at',
            $this->dateTime()->null()->after('is_vitrine'),
        );
        $this->safeAddColumn(
            'gallery_plus_image',
            'vitrine_tagged_by',
            $this->integer()->null()->after('vitrine_tagged_at'),
        );
        $this->safeCreateIndex('idx_gallery_plus_image_vitrine', 'gallery_plus_image', 'is_vitrine');

        if ($this->db->getTableSchema('vitrine_candidate_photo', true) !== null) {
            $imageIds = (new Query())
                ->select('image_id')
                ->from('vitrine_candidate_photo')
                ->column();

            foreach ($imageIds as $imageId) {
                $imageId = (int)$imageId;
                if ($imageId <= 0) {
                    continue;
                }
                $this->update(
                    'gallery_plus_image',
                    [
                        'is_vitrine' => 1,
                        'vitrine_tagged_at' => date('Y-m-d H:i:s'),
                    ],
                    ['id' => $imageId, 'is_vitrine' => 0],
                );
            }
        }
    }

    public function down()
    {
        $this->safeDropIndex('idx_gallery_plus_image_vitrine', 'gallery_plus_image');
        $this->safeDropColumn('gallery_plus_image', 'vitrine_tagged_by');
        $this->safeDropColumn('gallery_plus_image', 'vitrine_tagged_at');
        $this->safeDropColumn('gallery_plus_image', 'is_vitrine');
    }
}
