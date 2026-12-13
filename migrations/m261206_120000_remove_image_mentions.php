<?php

use humhub\components\Migration;
use yii\db\Query;

class m261206_120000_remove_image_mentions extends Migration
{
    public function up()
    {
        $mentionTagIds = (new Query())
            ->select('tag_id')
            ->from('gallery_plus_tag_addition')
            ->where(['category' => 'mention'])
            ->column();

        if (!empty($mentionTagIds)) {
            $this->delete('content_tag_relation', ['tag_id' => $mentionTagIds]);
            $this->delete('gallery_plus_tag_addition', ['tag_id' => $mentionTagIds]);
            $this->delete('content_tag', ['id' => $mentionTagIds]);
        }

        $this->alterColumn(
            'gallery_plus_tag_addition',
            'category',
            $this->string(20)->notNull()->defaultValue('genre'),
        );
    }

    public function down()
    {
        $this->alterColumn(
            'gallery_plus_tag_addition',
            'category',
            $this->string(20)->notNull()->defaultValue('mention'),
        );
    }
}
