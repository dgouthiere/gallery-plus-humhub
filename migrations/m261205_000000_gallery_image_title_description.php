<?php

use humhub\components\Migration;

class m261205_000000_gallery_image_title_description extends Migration
{
    public function up()
    {
        $this->safeAddColumn(
            'gallery_plus_image',
            'title',
            $this->string(255)->null()->after('file_id'),
        );

        $this->safeAddColumn(
            'gallery_plus_image',
            'description',
            $this->text()->null()->after('title'),
        );
    }

    public function down()
    {
        $this->safeDropColumn('gallery_plus_image', 'description');
        $this->safeDropColumn('gallery_plus_image', 'title');
    }
}
