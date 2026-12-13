<?php

use humhub\components\Migration;

class m261206_000000_gallery_board_layout extends Migration
{
    public function up()
    {
        $this->safeAddColumn(
            'gallery_plus_gallery',
            'board_layout',
            $this->text()->null()->after('publish_to_stream'),
        );
    }

    public function down()
    {
        $this->safeDropColumn('gallery_plus_gallery', 'board_layout');
    }
}
