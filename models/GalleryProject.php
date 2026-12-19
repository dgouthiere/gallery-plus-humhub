<?php

namespace humhub\modules\gallery_plus\models;

use humhub\components\ActiveRecord;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use Yii;
use yii\db\ActiveQuery;

/**
 * Space-scoped project grouping galleries together.
 *
 * @property int $id
 * @property int $contentcontainer_id
 * @property string $name
 * @property string|null $description
 * @property int $sort_order
 * @property int $state
 * @property string|null $created_at
 * @property int|null $created_by
 * @property string|null $updated_at
 * @property int|null $updated_by
 *
 * @property-read User|null $creator
 * @property-read User|null $lastEditor
 */
class GalleryProject extends ActiveRecord
{
    public const STATE_ACTIVE = 1;
    public const STATE_DELETED = 100;

    public static function tableName()
    {
        return 'gallery_plus_project';
    }

    public function attributeLabels()
    {
        return [
            'name' => Yii::t('GalleryPlusModule.base', 'Nom'),
            'description' => Yii::t('GalleryPlusModule.base', 'Description'),
            'sort_order' => Yii::t('GalleryPlusModule.base', 'Ordre'),
            'state' => Yii::t('GalleryPlusModule.base', 'État'),
        ];
    }

    public function rules()
    {
        return [
            [['contentcontainer_id', 'name'], 'required'],
            [['contentcontainer_id', 'sort_order', 'created_by', 'updated_by'], 'integer'],
            [['name'], 'trim'],
            [['name'], 'string', 'max' => 255],
            [['description'], 'string'],
            [['state'], 'in', 'range' => [self::STATE_ACTIVE, self::STATE_DELETED]],
            [['created_at', 'updated_at'], 'safe'],
        ];
    }

    public function beforeSave($insert)
    {
        if ($insert) {
            $this->created_at = $this->created_at ?: date('Y-m-d H:i:s');
            $this->created_by = $this->created_by ?: Yii::$app->user->id;
        }

        $this->updated_at = date('Y-m-d H:i:s');
        $this->updated_by = Yii::$app->user->id;

        return parent::beforeSave($insert);
    }

    public function getCreator()
    {
        return $this->hasOne(User::class, ['id' => 'created_by']);
    }

    public function getLastEditor()
    {
        return $this->hasOne(User::class, ['id' => 'updated_by']);
    }

    public function isActive(): bool
    {
        return (int)$this->state === self::STATE_ACTIVE;
    }

    public function isDeleted(): bool
    {
        return (int)$this->state === self::STATE_DELETED;
    }

    public function getDisplayLabel(): string
    {
        $label = (string)$this->name;

        if ($this->isDeleted()) {
            $label .= ' (' . Yii::t('GalleryPlusModule.base', 'supprimé') . ')';
        }

        return $label;
    }

    public function getGalleryCount(): int
    {
        return (int)Gallery::find()
            ->where(['project_id' => $this->id])
            ->count();
    }

    public static function contentContainerId(Space $space): int
    {
        return $space->contentContainerRecord !== null
            ? (int)$space->contentContainerRecord->id
            : 0;
    }

    public static function findActiveForSpace(Space $space): ActiveQuery
    {
        return static::find()
            ->where([
                'contentcontainer_id' => self::contentContainerId($space),
                'state' => self::STATE_ACTIVE,
            ])
            ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC]);
    }

    /**
     * @return array<int, string> project ID => label
     */
    public static function getOptionsForSpace(Space $space, bool $includeDeleted = false): array
    {
        $contentContainerId = self::contentContainerId($space);

        if ($contentContainerId <= 0) {
            return [];
        }

        $options = [];

        $activeProjects = static::find()
            ->where([
                'contentcontainer_id' => $contentContainerId,
                'state' => self::STATE_ACTIVE,
            ])
            ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC])
            ->all();

        foreach ($activeProjects as $project) {
            $options[(int)$project->id] = (string)$project->name;
        }

        if ($includeDeleted) {
            $deletedProjects = static::find()
                ->where([
                    'contentcontainer_id' => $contentContainerId,
                    'state' => self::STATE_DELETED,
                ])
                ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC])
                ->all();

            foreach ($deletedProjects as $project) {
                $options[(int)$project->id] = $project->getDisplayLabel();
            }
        }

        return $options;
    }
}
