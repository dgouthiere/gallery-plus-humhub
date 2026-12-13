<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\content\models\ContentTag;
use humhub\modules\content\models\ContentTagRelation;
use Yii;
use yii\db\ActiveQuery;

class GalleryImageTag extends ContentTag
{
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
    public static function getOptions(?string $category = null): array
    {
        $query = static::find();

        if ($category !== null) {
            $query->innerJoin(
                ['tag_addition' => 'gallery_plus_tag_addition'],
                'tag_addition.tag_id = content_tag.id',
            )->andWhere(['tag_addition.category' => $category]);
        }

        $options = [];

        foreach ($query->all() as $tag) {
            $options[(int)$tag->id] = $tag->name;
        }

        return $options;
    }

    public static function findByCategory(string $category): ActiveQuery
    {
        return static::find()
            ->innerJoin(
                ['tag_addition' => 'gallery_plus_tag_addition'],
                'tag_addition.tag_id = content_tag.id',
            )
            ->andWhere(['tag_addition.category' => $category]);
    }

    private function getAdditionRecord(): ?GalleryImageTagAddition
    {
        if ($this->isRelationPopulated('addition')) {
            return $this->addition;
        }

        return $this->getAddition()->one();
    }
}
