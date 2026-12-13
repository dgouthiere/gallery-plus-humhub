<?php

use humhub\components\Migration;

class m261203_030000_gallery_image_tag_description extends Migration
{
    public function up()
    {
        $this->safeCreateTable('gallery_plus_tag_addition', [
            'id' => $this->primaryKey(),
            'tag_id' => $this->integer()->notNull(),
            'description' => $this->string(255)->null(),
        ]);

        $this->safeCreateIndex(
            'idx_gallery_plus_tag_addition_tag',
            'gallery_plus_tag_addition',
            'tag_id',
            true,
        );

        $this->safeAddForeignKey(
            'fk_gallery_plus_tag_addition_tag',
            'gallery_plus_tag_addition',
            'tag_id',
            'content_tag',
            'id',
            'CASCADE',
            'CASCADE',
        );
    }

    public function down()
    {
        $this->safeDropForeignKey(
            'fk_gallery_plus_tag_addition_tag',
            'gallery_plus_tag_addition',
        );
        $this->safeDropTable('gallery_plus_tag_addition');
    }
}
