<?php

use humhub\components\Migration;

class m261201_020000_gallery_images extends Migration
{
    public function up()
    {
        $this->createTable('gallery_plus_image', [
            'id' => $this->primaryKey(),
            'gallery_id' => $this->integer()->notNull(),
            'file_id' => $this->integer(),
            'width' => $this->integer(),
            'height' => $this->integer(),
            'sort_order' => $this->integer()->notNull()->defaultValue(0),
            'created_at' => $this->dateTime(),
            'created_by' => $this->integer(),
        ]);

        $this->createIndex(
            'idx_gallery_plus_image_gallery',
            'gallery_plus_image',
            ['gallery_id', 'sort_order'],
        );
        $this->createIndex('idx_gallery_plus_image_file', 'gallery_plus_image', 'file_id');
    }

    public function down()
    {
        $this->dropTable('gallery_plus_image');
    }
}
