<?php

use humhub\components\Migration;

class m261204_000000_gallery_stream_publication extends Migration
{
    public function up()
    {
        $this->safeAddColumn(
            'gallery_plus_gallery',
            'publish_to_stream',
            $this->boolean()->notNull()->defaultValue(1)->after('visibility'),
        );

        $this->safeAddColumn(
            'gallery_plus_image',
            'stream_batch_size',
            $this->integer()->notNull()->defaultValue(0)->after('sort_order'),
        );
    }

    public function down()
    {
        $this->safeDropColumn('gallery_plus_image', 'stream_batch_size');
        $this->safeDropColumn('gallery_plus_gallery', 'publish_to_stream');
    }
}
