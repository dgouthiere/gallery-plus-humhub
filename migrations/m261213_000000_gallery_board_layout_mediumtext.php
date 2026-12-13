<?php

use humhub\components\Migration;

class m261213_000000_gallery_board_layout_mediumtext extends Migration
{
    public function up()
    {
        $this->safeAlterColumn(
            'gallery_plus_gallery',
            'board_layout',
            'MEDIUMTEXT NULL',
        );
    }

    public function down()
    {
        $this->safeAlterColumn(
            'gallery_plus_gallery',
            'board_layout',
            'TEXT NULL',
        );
    }
}
