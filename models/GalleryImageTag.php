<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\content\models\ContentTag;
use humhub\modules\content\models\ContentTagRelation;
use humhub\modules\space\models\Space;
use Yii;
use yii\db\ActiveQuery;

class GalleryImageTag extends ContentTag
{
    /** @var array<string, int> Genres seeded in newly enabled spaces */
    private const DEFAULT_GENRES = [
        'Portrait' => 10,
        'Paysage' => 20,
        'Architecture & Urbain' => 30,
        'Street & Reportage' => 40,
        'Animalier' => 50,
        'Macro & Proxi' => 60,
        'Nature morte & Objet' => 70,
        'Créatif & Abstrait' => 80,
    ];

    public $moduleId = 'gallery_plus';

    public $includeTypeQuery = true;

    public $additionClass = GalleryImageTagAddition::class;

    /** @var string|null Short description used in admin and assignment views */
    public $description;

    /** @var string|null genre */
    public $category;

    public static function getLabel()
    {
        return Yii::t('GalleryPlusModule.base', 'Mot-clé d’image');
    }

    public function rules()
    {
        return array_merge(parent::rules(), [
            [['description'], 'string', 'max' => 255],
            [['description'], 'trim'],
            [['category'], 'in', 'range' => array_keys(static::getCategories())],
        ]);
    }

    public function attributeLabels()
    {
        return [
            'name' => Yii::t('GalleryPlusModule.base', 'Nom'),
            'category' => Yii::t('GalleryPlusModule.base', 'Catégorie'),
            'description' => Yii::t('GalleryPlusModule.base', 'Description courte'),
            'sort_order' => Yii::t('GalleryPlusModule.base', 'Ordre d’affichage'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getCategories(): array
    {
        return [
            'genre' => Yii::t('GalleryPlusModule.base', 'Genres'),
            'keyword' => Yii::t('GalleryPlusModule.base', 'Mots-clés'),
        ];
    }

    public static function contentContainerId(Space $space): int
    {
        return (int)$space->contentcontainer_id;
    }

    public function getCategoryValue(): ?string
    {
        $addition = $this->getAdditionRecord();
        $category = $addition !== null ? (string)$addition->category : null;

        return isset(static::getCategories()[$category]) ? $category : null;
    }

    public function getCategoryLabel(): string
    {
        $categories = static::getCategories();
        $category = $this->getCategoryValue();

        return $categories[$category] ?? '';
    }

    public function getDescription(): ?string
    {
        $addition = $this->getAdditionRecord();

        return $addition !== null ? (string)$addition->description : null;
    }

    public function getUsageCount(): int
    {
        return (int)ContentTagRelation::find()
            ->where(['tag_id' => $this->id])
            ->count();
    }

    /**
     * @return array<int, string>
     */
    public static function getOptions(string $category, Space $space): array
    {
        $options = [];

        foreach (static::findByCategory($category, $space)->all() as $tag) {
            $options[(int)$tag->id] = $tag->name;
        }

        return $options;
    }

    public static function findByCategory(string $category, Space $space): ActiveQuery
    {
        return static::findByContainer(static::contentContainerId($space))
            ->innerJoin(
                ['tag_addition' => 'gallery_plus_tag_addition'],
                'tag_addition.tag_id = content_tag.id',
            )
            ->andWhere(['tag_addition.category' => $category]);
    }

    public static function findInSpace(int $id, Space $space): ?self
    {
        return static::findByContainer(static::contentContainerId($space))
            ->andWhere(['content_tag.id' => $id])
            ->one();
    }

    public static function findByNameInSpace(string $name, Space $space): ?self
    {
        return static::findByContainer(static::contentContainerId($space))
            ->andWhere('LOWER(content_tag.name) = :name', [
                ':name' => mb_strtolower(trim($name), 'UTF-8'),
            ])
            ->one();
    }

    /**
     * Seed the standard genre list when the module is enabled in a new space.
     * Existing tags in the space are left untouched.
     */
    public static function seedDefaultGenres(Space $space): void
    {
        $contentContainerId = static::contentContainerId($space);

        if ($contentContainerId <= 0) {
            return;
        }

        foreach (self::DEFAULT_GENRES as $name => $sortOrder) {
            $exists = static::find()
                ->andWhere([
                    'content_tag.contentcontainer_id' => $contentContainerId,
                    'content_tag.name' => $name,
                ])
                ->exists();

            if ($exists) {
                continue;
            }

            $tag = new static($space, $name, ['sort_order' => $sortOrder]);
            $tag->addition->category = 'genre';

            if (!$tag->save()) {
                Yii::error($tag->getErrors(), 'gallery_plus');
            }
        }
    }

    private function getAdditionRecord(): ?GalleryImageTagAddition
    {
        if ($this->isRelationPopulated('addition')) {
            return $this->addition;
        }

        return $this->getAddition()->one();
    }
}
