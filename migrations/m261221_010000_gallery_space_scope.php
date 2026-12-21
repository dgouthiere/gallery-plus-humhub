<?php

use humhub\components\Migration;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\modules\space\models\Space;
use yii\db\Query;

class m261221_010000_gallery_space_scope extends Migration
{
    private const SETTING_NAMES = [
        'maxImagesPerGallery',
        'unlimitedGalleryImages',
        'coverMaxSizeMb',
    ];

    public function up()
    {
        $transaction = $this->db->beginTransaction();

        try {
            $containers = (new Query())
                ->select(['cc.id', 'cc.pk'])
                ->from(['cc' => 'contentcontainer'])
                ->innerJoin(['s' => 'space'], 's.id = cc.pk')
                ->where(['cc.class' => Space::class])
                ->orderBy(['cc.id' => SORT_ASC])
                ->all();

            $globalTags = (new Query())
                ->select([
                    'ct.id',
                    'ct.name',
                    'ct.color',
                    'ct.sort_order',
                    'add.category',
                    'add.description',
                ])
                ->from(['ct' => 'content_tag'])
                ->leftJoin(['add' => 'gallery_plus_tag_addition'], 'add.tag_id = ct.id')
                ->where([
                    'ct.module_id' => 'gallery_plus',
                    'ct.type' => GalleryImageTag::class,
                    'ct.contentcontainer_id' => null,
                ])
                ->orderBy(['ct.id' => SORT_ASC])
                ->all();

            $cloneMap = [];

            foreach ($globalTags as $tag) {
                foreach ($containers as $container) {
                    $containerId = (int)$container['id'];
                    $existingId = (new Query())
                        ->select('id')
                        ->from('content_tag')
                        ->where([
                            'module_id' => 'gallery_plus',
                            'type' => GalleryImageTag::class,
                            'contentcontainer_id' => $containerId,
                            'name' => $tag['name'],
                        ])
                        ->scalar();

                    if ($existingId !== false && $existingId !== null) {
                        $cloneMap[$containerId][(int)$tag['id']] = (int)$existingId;
                        continue;
                    }

                    $this->insert('content_tag', [
                        'name' => $tag['name'],
                        'module_id' => 'gallery_plus',
                        'contentcontainer_id' => $containerId,
                        'type' => GalleryImageTag::class,
                        'parent_id' => null,
                        'color' => $tag['color'],
                        'sort_order' => (int)$tag['sort_order'],
                    ]);
                    $newTagId = (int)$this->db->getLastInsertID();

                    if ($tag['category'] !== null) {
                        $this->insert('gallery_plus_tag_addition', [
                            'tag_id' => $newTagId,
                            'category' => $tag['category'],
                            'description' => $tag['description'],
                        ]);
                    }

                    $cloneMap[$containerId][(int)$tag['id']] = $newTagId;
                }
            }

            $relations = (new Query())
                ->select(['ctr.id AS relation_id', 'ctr.tag_id', 'c.contentcontainer_id'])
                ->from(['ctr' => 'content_tag_relation'])
                ->innerJoin(['ct' => 'content_tag'], 'ct.id = ctr.tag_id')
                ->innerJoin(['c' => 'content'], 'c.id = ctr.content_id')
                ->where([
                    'ct.module_id' => 'gallery_plus',
                    'ct.type' => GalleryImageTag::class,
                    'ct.contentcontainer_id' => null,
                ])
                ->all();

            foreach ($relations as $relation) {
                $containerId = (int)$relation['contentcontainer_id'];
                $oldTagId = (int)$relation['tag_id'];

                if (!isset($cloneMap[$containerId][$oldTagId])) {
                    continue;
                }

                $this->update(
                    'content_tag_relation',
                    ['tag_id' => $cloneMap[$containerId][$oldTagId]],
                    ['id' => (int)$relation['relation_id']],
                );
            }

            $globalIds = array_map('intval', array_column($globalTags, 'id'));

            if (!empty($globalIds)) {
                $this->delete('content_tag_relation', ['tag_id' => $globalIds]);
                $this->delete('gallery_plus_tag_addition', ['tag_id' => $globalIds]);
                $this->delete('content_tag', ['id' => $globalIds]);
            }

            $globalSettings = (new Query())
                ->select(['name', 'value'])
                ->from('setting')
                ->where([
                    'module_id' => 'gallery_plus',
                    'name' => self::SETTING_NAMES,
                ])
                ->all();

            if (!empty($globalSettings) && !empty($containers)) {
                foreach ($containers as $container) {
                    $containerId = (int)$container['id'];

                    foreach ($globalSettings as $setting) {
                        $this->db->createCommand()->upsert(
                            'contentcontainer_setting',
                            [
                                'module_id' => 'gallery_plus',
                                'contentcontainer_id' => $containerId,
                                'name' => $setting['name'],
                                'value' => (string)$setting['value'],
                            ],
                            ['value' => (string)$setting['value']],
                        )->execute();
                    }
                }

                $this->delete('setting', [
                    'module_id' => 'gallery_plus',
                    'name' => self::SETTING_NAMES,
                ]);
            }

            $transaction->commit();
        } catch (\Throwable $e) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            throw $e;
        }

        try {
            \Yii::$app->cache->flush();
        } catch (\Throwable $e) {
            // Cache invalidation is best effort during the migration.
        }
    }

    public function down()
    {
        // Per-space tag customizations cannot be merged back into global tags safely.
    }
}
