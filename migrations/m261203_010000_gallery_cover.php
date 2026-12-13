<?php

use humhub\components\Migration;

class m261203_010000_gallery_cover extends Migration
{
    public function up()
    {
        $this->createTable('gallery_plus_cover', [
            'id' => $this->primaryKey(),
            'gallery_id' => $this->integer()->notNull(),
            'file_id' => $this->integer()->notNull(),
            'width' => $this->integer(),
            'height' => $this->integer(),
            'created_at' => $this->dateTime(),
            'created_by' => $this->integer(),
        ]);

        $this->createIndex(
            'idx_gallery_plus_cover_gallery',
            'gallery_plus_cover',
            'gallery_id',
            true,
        );
        $this->createIndex('idx_gallery_plus_cover_file', 'gallery_plus_cover', 'file_id');
    }

    public function down()
    {
        $this->dropTable('gallery_plus_cover');
    }
}
