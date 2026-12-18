<?php

use humhub\components\Migration;

class m261217_000000_gallery_contributors extends Migration
{
    public function up()
    {
        $this->safeCreateTable('gallery_plus_gallery_contributor', [
            'id' => $this->primaryKey(),
            'gallery_id' => $this->integer()->notNull(),
            'user_id' => $this->integer()->notNull(),
            'created_by' => $this->integer()->null(),
            'created_at' => $this->dateTime()->null(),
        ]);

        $this->safeCreateIndex(
            'idx_gp_gallery_contributor_gallery_user',
            'gallery_plus_gallery_contributor',
            ['gallery_id', 'user_id'],
            true,
        );

        $this->delete('contentcontainer_permission', [
            'class' => 'humhub\\modules\\gallery_plus\\permissions\\ContributeGallery',
        ]);
        $this->delete('contentcontainer_default_permission', [
            'class' => 'humhub\\modules\\gallery_plus\\permissions\\ContributeGallery',
        ]);
    }

    public function down()
    {
        $this->safeDropTable('gallery_plus_gallery_contributor');
    }
}
