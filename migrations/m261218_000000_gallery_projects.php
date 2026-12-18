<?php

use humhub\components\Migration;

class m261218_000000_gallery_projects extends Migration
{
    public function up()
    {
        $this->safeCreateTable('gallery_plus_project', [
            'id' => $this->primaryKey(),
            'contentcontainer_id' => $this->integer()->notNull(),
            'name' => $this->string(255)->notNull(),
            'description' => $this->text()->null(),
            'sort_order' => $this->integer()->notNull()->defaultValue(0),
            'state' => $this->tinyInteger()->notNull()->defaultValue(1),
            'created_at' => $this->dateTime()->null(),
            'created_by' => $this->integer()->null(),
            'updated_at' => $this->dateTime()->null(),
            'updated_by' => $this->integer()->null(),
        ]);

        $this->safeCreateIndex(
            'idx_gp_project_container_state_order',
            'gallery_plus_project',
            ['contentcontainer_id', 'state', 'sort_order'],
        );

        $this->safeAddColumn(
            'gallery_plus_gallery',
            'project_id',
            $this->integer()->null()->after('sort_order'),
        );
        $this->safeCreateIndex(
            'idx_gp_gallery_project',
            'gallery_plus_gallery',
            ['project_id'],
        );
    }

    public function down()
    {
        $this->safeDropIndex('idx_gp_gallery_project', 'gallery_plus_gallery');
        $this->safeDropColumn('gallery_plus_gallery', 'project_id');
        $this->safeDropIndex('idx_gp_project_container_state_order', 'gallery_plus_project');
        $this->safeDropTable('gallery_plus_project');
    }
}
