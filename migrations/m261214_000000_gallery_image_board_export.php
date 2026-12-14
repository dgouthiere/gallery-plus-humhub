<?php

use humhub\components\Migration;

class m261214_000000_gallery_image_board_export extends Migration
{
    public function up()
    {
        $this->safeAddColumn(
            'gallery_plus_image',
            'is_board_export',
            $this->boolean()->notNull()->defaultValue(0)->after('is_black_white'),
        );
    }

    public function down()
    {
        $this->safeDropColumn('gallery_plus_image', 'is_board_export');
    }
}
