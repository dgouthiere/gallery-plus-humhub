<?php

use humhub\components\Migration;

class m261201_000000_initial extends Migration
{
    public function up()
    {
        $this->createTable('gallery_plus_gallery', [
            'id' => $this->primaryKey(),
            'title' => $this->string(255)->notNull(),
            'description' => $this->text(),
            'cover_file_id' => $this->integer(),
            'cover_width' => $this->integer(),
            'cover_height' => $this->integer(),
            'visibility' => $this->tinyInteger(1)->notNull()->defaultValue(1),
            'is_published' => $this->boolean()->notNull()->defaultValue(1),
            'sort_order' => $this->integer()->notNull()->defaultValue(0),
            'created_at' => $this->dateTime(),
            'updated_at' => $this->dateTime(),
            'created_by' => $this->integer(),
            'updated_by' => $this->integer(),
        ]);

        $this->createIndex('idx_gallery_plus_sort', 'gallery_plus_gallery', 'sort_order');
        $this->createIndex('idx_gallery_plus_visibility', 'gallery_plus_gallery', 'visibility');
    }

    public function down()
    {
        $this->dropTable('gallery_plus_gallery');
    }
}
