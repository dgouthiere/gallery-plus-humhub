<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\content\models\Content;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\modules\space\models\Space;
use Yii;
use yii\db\Expression;
use yii\db\Query;

/**
 * Space-scoped tag lookup, keyword resolution and suggestion counts.
 */
class GalleryTagService
{
    /**
     * @return array<int, string>
     */
    public static function genreOptions(Space $space): array
    {
        return GalleryImageTag::getOptions('genre', $space);
    }

    /**
     * @return array<int, string>
     */
    public static function keywordOptions(Space $space): array
    {
        return GalleryImageTag::getOptions('keyword', $space);
    }

    /**
     * @param int[] $tagIds
     * @return GalleryImageTag[]
     */
    public static function resolveGenreTags(array $tagIds, Space $space): array
    {
        if (empty($tagIds)) {
            return [];
        }

        return GalleryImageTag::findByCategory('genre', $space)
            ->andWhere(['content_tag.id' => $tagIds])
            ->all();
    }

    /**
     * Resolve submitted keyword names to space tags, creating missing ones in
     * the given space only.
     *
     * @param string[] $names
     * @return GalleryImageTag[]
     */
    public static function resolveKeywords(array $names, Space $space): array
    {
        $tags = [];
        $seen = [];
        $maxTags = 30;

        foreach ($names as $name) {
            $name = trim((string)$name);
            $name = preg_replace('/\s+/u', ' ', $name ?? '');

            if ($name === '' || mb_strlen($name) > 50 || strpos($name, ',') !== false) {
                continue;
            }

            $key = mb_strtolower($name, 'UTF-8');

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            $tag = GalleryImageTag::findByNameInSpace($name, $space);

            if ($tag === null) {
                $tag = new GalleryImageTag($space, $name);
                $tag->addition->category = 'keyword';

                if (!$tag->save()) {
                    Yii::error($tag->getErrors(), 'gallery_plus');
                    continue;
                }
            }

            $tags[] = $tag;

            if (count($tags) >= $maxTags) {
                break;
            }
        }

        return $tags;
    }

    /**
     * @return array<int, array{id: int, name: string, count: int}>
     */
    public static function suggestions(Space $space, string $category, string $term = ''): array
    {
        $term = trim($term);

        if (!array_key_exists($category, GalleryImageTag::getCategories())) {
            $category = 'keyword';
        }

        $query = GalleryImageTag::findByCategory($category, $space)
            ->andWhere([
                'content_tag.module_id' => 'gallery_plus',
                'content_tag.type' => GalleryImageTag::class,
            ]);

        if ($term !== '') {
            $query->andWhere(['like', 'content_tag.name', $term]);
            $query->orderBy([
                new Expression(
                    'CASE WHEN content_tag.name LIKE :gpPrefix THEN 0 ELSE 1 END',
                    [':gpPrefix' => $term . '%'],
                ),
                'content_tag.name' => SORT_ASC,
            ]);
        } else {
            $query->orderBy(['content_tag.name' => SORT_ASC]);
        }

        $tags = $query
            ->limit($term === '' ? 100 : 20)
            ->all();

        if (empty($tags)) {
            return [];
        }

        $tagIds = array_map(static function (GalleryImageTag $tag): int {
            return (int)$tag->id;
        }, $tags);

        $counts = [];
        $contentContainerId = (int)$space->contentcontainer_id;

        if ($contentContainerId > 0) {
            $rows = (new Query())
                ->select([
                    'ctr.tag_id',
                    'image_count' => new Expression('COUNT(DISTINCT ctr.content_id)'),
                ])
                ->from(['ctr' => 'content_tag_relation'])
                ->innerJoin(['c' => Content::tableName()], 'c.id = ctr.content_id')
                ->where([
                    'ctr.tag_id' => $tagIds,
                    'c.object_model' => GalleryImage::class,
                    'c.contentcontainer_id' => $contentContainerId,
                ])
                ->groupBy('ctr.tag_id')
                ->all();

            foreach ($rows as $row) {
                $counts[(int)$row['tag_id']] = (int)$row['image_count'];
            }
        }

        $results = [];

        foreach ($tags as $tag) {
            $results[] = [
                'id' => (int)$tag->id,
                'name' => (string)$tag->name,
                'count' => $counts[(int)$tag->id] ?? 0,
            ];
        }

        return $results;
    }
}
