<?php

use humhub\components\Migration;
use humhub\modules\gallery_plus\models\Gallery;

class m261221_000000_gallery_publication_visibility extends Migration
{
    public function up()
    {
        $this->safeAddColumn(
            'gallery_plus_gallery',
            'publication_visibility',
            $this->smallInteger()->notNull()->defaultValue(Gallery::VISIBILITY_MEMBERS)->after('visibility'),
        );

        // Preserve the current audience for galleries that are already published.
        $this->update(
            'gallery_plus_gallery',
            ['publication_visibility' => Gallery::VISIBILITY_PUBLIC],
            ['visibility' => Gallery::VISIBILITY_PUBLIC],
        );
        $this->update(
            'gallery_plus_gallery',
            ['publication_visibility' => Gallery::VISIBILITY_MEMBERS],
            ['visibility' => Gallery::VISIBILITY_MEMBERS],
        );
    }

    public function down()
    {
        $this->safeDropColumn('gallery_plus_gallery', 'publication_visibility');
    }
}
