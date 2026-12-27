<?php

namespace humhub\modules\gallery_plus\models;

use humhub\helpers\Html;
use humhub\modules\content\components\ContentActiveRecord;
use humhub\modules\content\models\Content;
use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\components\ImageVariant;
use humhub\modules\gallery_plus\permissions\ManageAllGalleries;
use humhub\modules\gallery_plus\widgets\GalleryImageWallEntry;
use humhub\modules\user\helpers\UserHelper;
use humhub\modules\user\models\User;
use Yii;
use yii\db\Query;

/**
 * @property int $id
 * @property int $gallery_id
 * @property int|null $file_id
 * @property string|null $title
 * @property string|null $description
 * @property int|null $width
 * @property int|null $height
 * @property int $sort_order
 * @property int $stream_batch_size
 * @property int $is_black_white
 * @property string|null $format
 * @property int $is_board_export
 * @property int $is_vitrine
 * @property string|null $vitrine_tagged_at
 * @property int|null $vitrine_tagged_by
 * @property string|null $created_at
 * @property int|null $created_by
 * @property-read Gallery $gallery
 * @property-read File|null $file
 */
class GalleryImage extends ContentActiveRecord
{
    public $wallEntryClass = GalleryImageWallEntry::class;
    public $autoAddToWall = false;
    public $autoFollow = false;
    public $silentContentCreation = true;

    protected $streamChannel = null;

    /** @var GalleryImageTag[]|null */
    private ?array $_tagList = null;

    public static function tableName()
    {
        return 'gallery_plus_image';
    }

    public function rules()
    {
        return [
            [['gallery_id'], 'required'],
            [['gallery_id', 'file_id', 'width', 'height', 'sort_order', 'stream_batch_size', 'created_by', 'vitrine_tagged_by'], 'integer'],
            [['is_black_white', 'is_board_export', 'is_vitrine'], 'boolean'],
            [['vitrine_tagged_at'], 'safe'],
            [['title'], 'string', 'max' => 255],
            [['title'], 'trim'],
            [['description'], 'string'],
            [['description'], 'trim'],
            [['created_at'], 'safe'],
        ];
    }

    public function attributeLabels()
    {
        return [
            'title' => Yii::t('GalleryPlusModule.base', 'Nom'),
            'description' => Yii::t('GalleryPlusModule.base', 'Description'),
        ];
    }

    public function getContentName()
    {
        return Yii::t('GalleryPlusModule.base', 'Photo de galerie');
    }

    public function getContentDescription()
    {
        return $this->getDisplayName();
    }

    public function getFileName(): string
    {
        $file = $this->file;

        return $file !== null ? (string)$file->file_name : '';
    }

    public function getDisplayName(): string
    {
        $title = trim((string)$this->title);

        return $title !== '' ? $title : $this->getFileName();
    }

    public function getIcon()
    {
        return 'picture-o';
    }

    public function getUrl(bool $scheme = false): string
    {
        $gallery = $this->gallery;
        $space = $gallery !== null ? $gallery->getSpace() : null;

        return $space !== null
            ? $space->createUrl(
                '/gallery_plus/gallery/view',
                ['id' => $gallery->id, 'image' => $this->id],
                $scheme,
            )
            : '';
    }

    public function beforeSave($insert)
    {
        if ($insert) {
            $this->created_at = $this->created_at ?: date('Y-m-d H:i:s');
            $this->created_by = $this->created_by ?: Yii::$app->user->id;
        }

        $this->syncContentSettings();

        if (!$insert) {
            // Saving an existing image must not remove it from the stream.
            $this->streamChannel = $this->content->stream_channel;
        }

        return parent::beforeSave($insert);
    }

    public function afterDelete()
    {
        if (!empty($this->file_id)) {
            ImageVariant::purgeFile((int)$this->file_id);
            $file = File::findOne(['id' => $this->file_id]);

            if ($file !== null) {
                $file->delete();
            }
        }

        parent::afterDelete();
    }

    /**
     * Gallery images are hard deleted, including their Content record.
     */
    public function delete()
    {
        return $this->hardDelete();
    }

    public function getGallery()
    {
        return $this->hasOne(Gallery::class, ['id' => 'gallery_id']);
    }

    public function getFile()
    {
        return $this->hasOne(File::class, ['id' => 'file_id']);
    }

    public function getCreator()
    {
        return $this->hasOne(User::class, ['id' => 'created_by']);
    }

    /**
     * @return GalleryImageTag[]
     */
    public function getTagList(): array
    {
        if ($this->_tagList === null) {
            $content = $this->content;
            $this->_tagList = $content !== null
                ? $content->getTags(GalleryImageTag::class)->all()
                : [];
        }

        return $this->_tagList;
    }

    /**
     * @param GalleryImageTag[] $tags
     */
    public function setTagList(array $tags): void
    {
        $this->_tagList = array_values($tags);
    }

    /**
     * @return int[]
     */
    public function getTagsByCategory(string $category): array
    {
        return array_values(array_filter(
            $this->getTagList(),
            static function (GalleryImageTag $tag) use ($category): bool {
                return $tag->getCategoryValue() === $category;
            },
        ));
    }

    public function getTagIdsByCategory(string $category): array
    {
        return array_map(static function (GalleryImageTag $tag): int {
            return (int)$tag->id;
        }, $this->getTagsByCategory($category));
    }

    public function getTagNamesByCategory(string $category): array
    {
        return array_map(static function (GalleryImageTag $tag): string {
            return (string)$tag->name;
        }, $this->getTagsByCategory($category));
    }

    public function getTagIds(): array
    {
        return array_map(static function (GalleryImageTag $tag): int {
            return (int)$tag->id;
        }, $this->getTagList());
    }

    public function getTagBadgesHtml(): string
    {
        $html = '<div class="gp-grid__meta-tags" data-gp-image-tags="' . (int)$this->id . '">';

        foreach ($this->getTagList() as $tag) {
            $category = $tag->getCategoryValue();

            if ($category !== 'genre' && $category !== 'keyword') {
                continue;
            }

            $description = $tag->getDescription();
            $title = $description !== null && $description !== ''
                ? ' title="' . Html::encode($description) . '"'
                : '';

            $html .= '<span class="gp-grid__tag gp-grid__tag--' . Html::encode($category) . '"'
                . ' data-gp-tag-category="' . Html::encode($category) . '"'
                . $title . '>'
                . Html::encode($tag->name)
                . '</span>';
        }

        return $html . '</div>';
    }

    public function getInfoBadgesHtml(): string
    {
        $html = '<div class="gp-grid__meta-extra" data-gp-image-extra="' . (int)$this->id . '">';

        if ((int)$this->is_vitrine === 1 && $this->canEditImage()) {
            $html .= '<span class="gp-grid__tag gp-grid__tag--vitrine">'
                . Yii::t('GalleryPlusModule.base', 'Photo Vitrine')
                . '</span>';
        }

        if ($this->is_black_white) {
            $html .= '<span class="gp-grid__tag gp-grid__tag--nb">'
                . Yii::t('GalleryPlusModule.base', 'N/B')
                . '</span>';
        }

        return $html . $this->getTagBadgesHtml() . '</div>';
    }

    /**
     * Load tags for a list of images in one query.
     *
     * @param GalleryImage[] $images
     */
    public static function preloadTags(array $images): void
    {
        if (empty($images)) {
            return;
        }

        $contentIds = [];
        foreach ($images as $image) {
            $content = $image->content;
            if ($content !== null) {
                $contentIds[(int)$content->id] = (int)$content->id;
            }
        }

        if (empty($contentIds)) {
            return;
        }

        $relations = (new Query())
            ->select(['content_id', 'tag_id'])
            ->from('content_tag_relation')
            ->where(['content_id' => array_values($contentIds)])
            ->all();

        if (empty($relations)) {
            foreach ($images as $image) {
                $image->setTagList([]);
            }

            return;
        }

        $tags = GalleryImageTag::find()
            ->with('addition')
            ->where(['id' => array_values(array_unique(array_column($relations, 'tag_id')))])
            ->all();

        $tagsById = [];
        foreach ($tags as $tag) {
            $tagsById[(int)$tag->id] = $tag;
        }

        $byContent = [];
        foreach ($relations as $relation) {
            $tag = $tagsById[(int)$relation['tag_id']] ?? null;

            if ($tag !== null) {
                $byContent[(int)$relation['content_id']][] = $tag;
            }
        }

        foreach ($images as $image) {
            $content = $image->content;
            $image->setTagList($content !== null ? ($byContent[(int)$content->id] ?? []) : []);
        }
    }

    public function canEditImage($user = null, ?Gallery $gallery = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $gallery = $gallery ?? $this->gallery;
        $space = $gallery !== null ? $gallery->getSpace() : null;

        if ($user === null || $gallery === null || $space === null) {
            return false;
        }

        if ($gallery->canManageContent($user)) {
            return true;
        }

        return $gallery->canContribute($user)
            && (int)$this->created_by === (int)$user->id;
    }

    public function canDeleteImage($user = null, ?Gallery $gallery = null): bool
    {
        return $this->canEditImage($user, $gallery);
    }

    public function canManageTags($user = null, ?Gallery $gallery = null): bool
    {
        return $this->canEditImage($user, $gallery);
    }

    public function canManageAuthor($user = null, ?Gallery $gallery = null): bool
    {
        return $this->canEditImage($user, $gallery);
    }

    /**
     * Metadata shown in the image context menu.
     *
     * The author is rendered as plain text on purpose: the image menu is an
     * information panel, not a set of links.
     */
    public function getInfoHtml(bool $includeGallery = false, ?Gallery $gallery = null): string
    {
        $gallery = $gallery ?? $this->gallery;
        $creator = $this->creator;
        $createdAt = $this->created_at
            ? Yii::$app->formatter->asDate($this->created_at, 'short')
            : '—';
        $displayName = $this->getDisplayName();
        $fileName = $this->getFileName();
        $hasCustomTitle = trim((string)$this->title) !== '';
        $showFileName = $hasCustomTitle && $fileName !== '' && $displayName !== $fileName;

        $html = '';

        if ($includeGallery && $gallery !== null) {
            $html .= '<div class="gp-grid__meta-gallery">'
                . Yii::t('GalleryPlusModule.base', 'Galerie')
                . ' '
                . Html::encode($gallery->title)
                . '</div>';
        }

        if ($displayName !== '') {
            $html .= '<div class="gp-grid__meta-title" title="' . Html::encode($displayName) . '">'
                . Html::encode($displayName) . '</div>';
        }

        if ($this->description !== null && trim((string)$this->description) !== '') {
            $html .= '<div class="gp-grid__meta-description">'
                . nl2br(Html::encode($this->description))
                . '</div>';
        }

        $dateLine = '';

        if ($showFileName) {
            $dateLine .= '<span class="gp-grid__meta-filename">' . Html::encode($fileName) . '</span>'
                . '<span class="gp-grid__meta-separator"> · </span>';
        }

        $author = $creator !== null
            ? Html::encode($creator->displayName)
            : Html::encode(Yii::t('GalleryPlusModule.base', 'Auteur inconnu'));

        $dateLine .= Yii::t('GalleryPlusModule.base', 'Ajouté le {date} par {author}', [
            'date' => Html::encode($createdAt),
            'author' => $author,
        ]);

        $html .= '<div class="gp-grid__meta-date">' . $dateLine . '</div>';

        $project = $gallery !== null ? $gallery->project : null;

        if ($project !== null && $project->isActive()) {
            $html .= '<div class="gp-grid__meta-project">'
                . '<i class="fa fa-folder-o me-1" aria-hidden="true"></i>'
                . '<span class="gp-grid__meta-project-label">'
                . Yii::t('GalleryPlusModule.base', 'Projet :')
                . '</span> '
                . '<strong>' . Html::encode($project->name) . '</strong>'
                . '</div>';
        }

        $html .= $this->getInfoBadgesHtml();

        return $html;
    }

    public function getRatio(): float
    {
        $width = (int)$this->width;
        $height = (int)$this->height;

        return $width > 0 && $height > 0 ? $width / $height : 1.0;
    }

    public function getThumbUrl(int $width = ImageVariant::WIDTH_CARD, ?Gallery $gallery = null): string
    {
        $gallery = $gallery ?? $this->gallery;
        $space = $gallery !== null ? $gallery->getSpace() : null;

        return $space !== null
            ? $space->createUrl('/gallery_plus/gallery/image', [
                'id' => $this->id,
                'w' => $width,
                'v' => $this->getFileVersion(),
            ])
            : '';
    }

    public function getFullUrl(?Gallery $gallery = null): string
    {
        $gallery = $gallery ?? $this->gallery;
        $space = $gallery !== null ? $gallery->getSpace() : null;

        return $space !== null
            ? $space->createUrl('/gallery_plus/gallery/image', [
                'id' => $this->id,
                'v' => $this->getFileVersion(),
            ])
            : '';
    }

    /**
     * Cache-busting token that changes whenever the stored file is replaced
     * (for example after a rotation), so browsers request the new image.
     */
    private function getFileVersion(): string
    {
        $file = $this->file;

        return $file !== null ? substr((string)$file->hash_sha1, 0, 12) : '';
    }

    /**
     * Keep the image Content record aligned with the parent gallery.
     */
    protected function syncContentSettings(): void
    {
        $gallery = $this->gallery;

        if ($gallery === null) {
            return;
        }

        $galleryContent = $gallery->content;
        $content = $this->content;

        $content->contentcontainer_id = $galleryContent->contentcontainer_id;
        $content->visibility = $galleryContent->visibility;
        $content->state = $galleryContent->state;
        $content->created_by = $this->created_by ?: $galleryContent->created_by;

        if ($content->isNewRecord) {
            $content->created_at = $this->created_at ?: $galleryContent->created_at;
            $content->updated_at = $content->created_at;
            $content->updated_by = $content->created_by;
        }
    }
}
