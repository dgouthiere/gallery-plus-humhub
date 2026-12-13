<?php

use humhub\components\Migration;
use humhub\modules\gallery_plus\models\GalleryImageTag;

class m261203_040000_gallery_image_tag_categories extends Migration
{
    private const MENTIONS = [
        'Lumière' => 10,
        'Composition' => 20,
        'Narration' => 30,
        'Singularité' => 40,
    ];

    private const GENRES = [
        'Portrait' => 10,
        'Paysage' => 20,
        'Architecture & Urbain' => 30,
        'Street & Reportage' => 40,
        'Animalier' => 50,
        'Macro & Proxi' => 60,
        'Nature morte & Objet' => 70,
        'Créatif & Abstrait' => 80,
    ];

    public function up()
    {
        $this->safeAddColumn(
            'gallery_plus_tag_addition',
            'category',
            $this->string(20)->notNull()->defaultValue('mention')->after('tag_id'),
        );
        $this->safeAddColumn(
            'gallery_plus_image',
            'is_black_white',
            $this->boolean()->notNull()->defaultValue(0)->after('sort_order'),
        );

        // Nocturne was an early test tag and is not part of the new vocabularies.
        $this->delete('content_tag', [
            'module_id' => 'gallery_plus',
            'name' => 'Nocturne',
        ]);

        $this->ensureCategories();
    }

    public function down()
    {
        $this->safeDropColumn('gallery_plus_image', 'is_black_white');
        $this->safeDropColumn('gallery_plus_tag_addition', 'category');
    }

    private function ensureCategories(): void
    {
        $existingTags = (new \yii\db\Query())
            ->select(['id'])
            ->from('content_tag')
            ->where(['module_id' => 'gallery_plus'])
            ->indexBy('id')
            ->column();

        foreach ($existingTags as $tagId) {
            $this->upsertAddition((int)$tagId, 'mention');
        }

        foreach (self::MENTIONS as $name => $sortOrder) {
            $this->ensureTag($name, 'mention', $sortOrder);
        }

        foreach (self::GENRES as $name => $sortOrder) {
            $this->ensureTag($name, 'genre', $sortOrder);
        }
    }

    private function ensureTag(string $name, string $category, int $sortOrder): void
    {
        $tagId = (new \yii\db\Query())
            ->select(['id'])
            ->from('content_tag')
            ->where([
                'module_id' => 'gallery_plus',
                'type' => GalleryImageTag::class,
                'name' => $name,
            ])
            ->scalar();

        if ($tagId === false || $tagId === null) {
            $this->insert('content_tag', [
                'name' => $name,
                'module_id' => 'gallery_plus',
                'contentcontainer_id' => null,
                'type' => GalleryImageTag::class,
                'parent_id' => null,
                'color' => null,
                'sort_order' => $sortOrder,
            ]);
            $tagId = (int)$this->db->getLastInsertID();
        } else {
            $this->update('content_tag', ['sort_order' => $sortOrder], ['id' => (int)$tagId]);
        }

        $this->upsertAddition((int)$tagId, $category);
    }

    private function upsertAddition(int $tagId, string $category): void
    {
        $this->db->createCommand()->upsert(
            'gallery_plus_tag_addition',
            [
                'tag_id' => $tagId,
                'category' => $category,
            ],
            ['category' => $category],
        )->execute();
    }
}
