<?php

namespace humhub\modules\gallery_plus\widgets;

use humhub\helpers\Html;
use humhub\models\RecordMap;
use humhub\modules\comment\models\Comment;
use humhub\modules\comment\services\CommentListService;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\like\models\Like;
use humhub\modules\like\services\LikeService;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use Yii;
use yii\db\Expression;
use yii\helpers\Url;

/**
 * Image grid preconfigured for the gallery list.
 */
class GalleryGrid extends ImageGrid
{
    /** @var Gallery[] */
    public array $galleries = [];

    public ?Space $space = null;

    public bool $isOwner = false;

    public bool $filtered = false;

    public string $group = 'none';

    /** @var array<int, int> Comment counts keyed by content ID */
    private static array $commentCounts = [];

    /** @var array<int, int> Like counts keyed by content ID */
    private static array $likeCounts = [];

    /** @var array<int, bool> Content IDs liked by the current user */
    private static array $likedContentIds = [];

    private static bool $commentMetricsReady = false;

    private static bool $likeMetricsReady = false;

    public function init()
    {
        parent::init();

        self::prepareGalleries($this->galleries);

        $this->items = [];
        $currentAuthorId = null;
        $currentProjectId = null;

        foreach ($this->galleries as $gallery) {
            if ($this->group === 'author') {
                $authorId = (int)$gallery->created_by;

                if ($authorId !== $currentAuthorId) {
                    $this->items[] = self::sectionItem(self::authorLabel($gallery));
                    $currentAuthorId = $authorId;
                }
            } elseif ($this->group === 'project') {
                $projectId = (int)$gallery->project_id;

                if ($projectId !== $currentProjectId) {
                    $this->items[] = self::sectionItem(self::projectLabel($gallery));
                    $currentProjectId = $projectId;
                }
            }

            $this->items[] = self::itemFor($gallery, $this->space, $this->isOwner, $this->filtered);
        }

        // Gallery order is driven by the selected sort, not by drag and drop.
        $this->draggable = false;
        $this->reorderUrl = null;
        $this->emptyText = Yii::t('GalleryPlusModule.base', 'Aucune galerie pour le moment.');

        $this->options['class'] = trim(($this->options['class'] ?? '') . ' gallery-plus-grid');
    }

    /**
     * @return array<string, mixed>
     */
    public static function sectionItem(string $label): array
    {
        return [
            'section' => $label,
            'options' => [],
        ];
    }

    /**
     * Preload relations and aggregate comment/like metrics for a batch of
     * galleries so card rendering does not issue queries per gallery.
     *
     * @param Gallery[] $galleries
     */
    public static function prepareGalleries(array $galleries): void
    {
        self::$commentCounts = [];
        self::$likeCounts = [];
        self::$likedContentIds = [];
        self::$commentMetricsReady = false;
        self::$likeMetricsReady = false;

        if (empty($galleries)) {
            return;
        }

        $contentIds = [];
        $creatorIds = [];

        foreach ($galleries as $gallery) {
            $content = $gallery->content;

            if ($content !== null && (int)$content->id > 0) {
                $contentIds[(int)$content->id] = (int)$content->id;
            }

            if (!$gallery->isRelationPopulated('creator') && (int)$gallery->created_by > 0) {
                $creatorIds[(int)$gallery->created_by] = (int)$gallery->created_by;
            }
        }

        if (!empty($creatorIds)) {
            $users = User::find()
                ->where(['id' => array_values($creatorIds)])
                ->with(['profile'])
                ->all();
            $usersById = [];

            foreach ($users as $user) {
                $usersById[(int)$user->id] = $user;
            }

            foreach ($galleries as $gallery) {
                $creatorId = (int)$gallery->created_by;

                if (isset($usersById[$creatorId]) && !$gallery->isRelationPopulated('creator')) {
                    $gallery->populateRelation('creator', $usersById[$creatorId]);
                }
            }
        }

        $coverIds = [];

        foreach ($galleries as $gallery) {
            $coverId = (int)$gallery->cover_image_id;

            if ($coverId > 0
                && (!$gallery->isRelationPopulated('coverImage') || $gallery->coverImage === null)) {
                $coverIds[$coverId] = $coverId;
            }
        }

        if (!empty($coverIds)) {
            $covers = GalleryImage::find()
                ->where(['id' => array_values($coverIds)])
                ->with(['file'])
                ->all();
            $coversById = [];

            foreach ($covers as $cover) {
                $coversById[(int)$cover->id] = $cover;
            }

            foreach ($galleries as $gallery) {
                $coverId = (int)$gallery->cover_image_id;
                $cover = $coversById[$coverId] ?? null;

                if ($cover !== null && (int)$cover->gallery_id === (int)$gallery->id) {
                    $gallery->populateRelation('coverImage', $cover);
                }
            }
        }

        $missingCoverGalleryIds = [];

        foreach ($galleries as $gallery) {
            $cover = $gallery->isRelationPopulated('coverImage') ? $gallery->coverImage : null;

            if ($cover === null || (int)$cover->gallery_id !== (int)$gallery->id) {
                $missingCoverGalleryIds[] = (int)$gallery->id;
            }
        }

        if (!empty($missingCoverGalleryIds)) {
            $fallbackImages = GalleryImage::find()
                ->where(['gallery_id' => array_values(array_unique($missingCoverGalleryIds))])
                ->with(['file'])
                ->orderBy(['gallery_id' => SORT_ASC, 'sort_order' => SORT_ASC, 'id' => SORT_ASC])
                ->all();
            $firstByGallery = [];

            foreach ($fallbackImages as $fallbackImage) {
                $galleryId = (int)$fallbackImage->gallery_id;

                if (!isset($firstByGallery[$galleryId])) {
                    $firstByGallery[$galleryId] = $fallbackImage;
                }
            }

            foreach ($galleries as $gallery) {
                $galleryId = (int)$gallery->id;
                $cover = $gallery->isRelationPopulated('coverImage') ? $gallery->coverImage : null;

                if (($cover === null || (int)$cover->gallery_id !== $galleryId)
                    && isset($firstByGallery[$galleryId])) {
                    $gallery->populateRelation('coverImage', $firstByGallery[$galleryId]);
                }
            }
        }

        if (empty($contentIds)) {
            return;
        }

        $contentIds = array_values($contentIds);

        if (class_exists(Comment::class)) {
            try {
                $rows = Comment::find()
                    ->select(['content_id', 'cnt' => new Expression('COUNT(*)')])
                    ->where(['content_id' => $contentIds])
                    ->groupBy('content_id')
                    ->asArray()
                    ->all();

                foreach ($rows as $row) {
                    self::$commentCounts[(int)$row['content_id']] = (int)$row['cnt'];
                }

                self::$commentMetricsReady = true;
            } catch (\Throwable $e) {
                self::$commentMetricsReady = false;
            }
        }

        if (class_exists(Like::class)) {
            try {
                $rows = Like::find()
                    ->select(['content_id', 'cnt' => new Expression('COUNT(*)')])
                    ->where([
                        'content_id' => $contentIds,
                        'content_addon_record_id' => null,
                    ])
                    ->groupBy('content_id')
                    ->asArray()
                    ->all();

                foreach ($rows as $row) {
                    self::$likeCounts[(int)$row['content_id']] = (int)$row['cnt'];
                }

                $userId = (int)Yii::$app->user->id;

                if ($userId > 0) {
                    $likedIds = Like::find()
                        ->select('content_id')
                        ->where([
                            'content_id' => $contentIds,
                            'content_addon_record_id' => null,
                            'created_by' => $userId,
                        ])
                        ->column();

                    foreach ($likedIds as $likedId) {
                        self::$likedContentIds[(int)$likedId] = true;
                    }
                }

                self::$likeMetricsReady = true;
            } catch (\Throwable $e) {
                self::$likeMetricsReady = false;
            }
        }
    }

    public static function authorLabel(Gallery $gallery): string
    {
        return $gallery->creator !== null
            ? $gallery->creator->displayName
            : Yii::t('GalleryPlusModule.base', 'Auteur inconnu');
    }

    public static function projectLabel(Gallery $gallery): string
    {
        $project = $gallery->project;

        return $project !== null
            ? $project->getDisplayLabel()
            : Yii::t('GalleryPlusModule.base', 'Sans projet');
    }

    public static function renderSection(string $label): string
    {
        return ImageGrid::renderItem(self::sectionItem($label), false);
    }

    /**
     * @return array<string, mixed>
     */
    public static function itemFor(Gallery $gallery, ?Space $space, bool $isOwner, bool $filtered): array
    {
        $cover = $gallery->getDisplayedCoverImage();
        $hasCover = $cover !== null;
        $menu = [];

        $authorName = $gallery->creator !== null ? $gallery->creator->displayName : '';
        $updatedDate = $gallery->updated_at !== null
            ? Yii::$app->formatter->asDate($gallery->updated_at, 'php:d/m/Y')
            : '';
        $changedText = $gallery->created_at !== null
            && $gallery->updated_at !== null
            && $gallery->updated_at !== $gallery->created_at
            ? Yii::t('GalleryPlusModule.base', 'Changée le {date}', ['date' => $updatedDate])
            : '';
        if ($space === null) {
            return [
                'id' => (string)$gallery->id,
                'title' => $gallery->title,
                'emptyLabel' => Yii::t('GalleryPlusModule.base', 'Aucune couverture'),
                'caption' => true,
                'captionTitle' => $gallery->title,
                'captionSubtitle' => $authorName,
                'description' => $gallery->description !== null
                    ? nl2br(Html::encode($gallery->description))
                    : '',
                'changedText' => $changedText,
                'hasComments' => false,
            ];
        }

        $manageLabel = ($gallery->canManageContent() || $gallery->canOperate())
            ? Yii::t('GalleryPlusModule.base', 'Modifier la galerie et/ou ses images')
            : ($gallery->canContribute() ? Yii::t('GalleryPlusModule.base', 'Contribuer') : null);

        if ($manageLabel !== null) {
            $menu[] = [
                'label' => $manageLabel,
                'icon' => 'fa-cog',
                'url' => $space->createUrl('/gallery_plus/gallery/manage', ['id' => $gallery->id]),
            ];
        }

        $contentId = $gallery->content !== null ? (int)$gallery->content->id : 0;

        if (self::$commentMetricsReady && $contentId > 0) {
            $commentCount = self::$commentCounts[$contentId] ?? 0;
        } else {
            $commentCount = CommentListService::create($gallery)->getCount();
        }

        $hasComments = $commentCount > 0;
        $commentModule = Yii::$app->getModule('comment');
        $canComment = $commentModule !== null && $commentModule->canComment($gallery->content);
        $commentUrl = Url::to([
            '/comment/comment/show',
            'contentId' => $gallery->content->id,
            'mode' => 'popup',
        ]);

        $likeService = new LikeService($gallery);
        $canLike = $likeService->canLike();

        if (self::$likeMetricsReady && $contentId > 0) {
            $likeCount = self::$likeCounts[$contentId] ?? 0;
            $hasLiked = isset(self::$likedContentIds[$contentId]);
        } else {
            $likeCount = $likeService->getCount();
            $hasLiked = $likeService->hasLiked();
        }

        $likeTitle = $likeCount > 0
            ? $likeService->generateLikeTitleText()
            : Yii::t('GalleryPlusModule.base', 'Aucun j’aime');
        $recordId = RecordMap::getId($gallery);
        $likeUrl = Url::to(['/like/like/like', 'recordId' => $recordId]);
        $unlikeUrl = Url::to(['/like/like/unlike', 'recordId' => $recordId]);
        $likeUsersUrl = Url::to(['/like/like/user-list', 'recordId' => $recordId]);

        $addons = '<span class="gp-card-actions">';
        $addons .= '<span class="gp-card-like" title="' . Html::encode($likeTitle) . '">';

        if ($canLike) {
            $addons .= '<a href="#" class="like likeAnchor gp-card-like-toggle'
                . ($hasLiked ? ' d-none' : '') . '"'
                . ' data-action-click="like.toggleLike"'
                . ' data-action-url="' . Html::encode($likeUrl) . '"'
                . ' aria-label="' . Yii::t('GalleryPlusModule.base', 'J’aime') . '">'
                . Yii::t('GalleryPlusModule.base', 'J’aime') . '</a>';
            $addons .= '<a href="#" class="unlike likeAnchor gp-card-like-toggle'
                . (!$hasLiked ? ' d-none' : '') . '"'
                . ' data-action-click="like.toggleLike"'
                . ' data-action-url="' . Html::encode($unlikeUrl) . '"'
                . ' aria-label="' . Yii::t('GalleryPlusModule.base', 'Je n’aime plus') . '">'
                . Yii::t('GalleryPlusModule.base', 'Je n’aime plus') . '</a>';
        } else {
            $addons .= '<span class="gp-card-like-label">'
                . Yii::t('GalleryPlusModule.base', 'J’aime') . '</span>';
        }

        $addons .= '<a href="' . Html::encode($likeUsersUrl) . '" class="gp-card-count-link"'
            . ' data-bs-target="#globalModal" title="' . Html::encode($likeTitle) . '">'
            . '<span class="likeCount">(' . $likeCount . ')</span></a>';
        $addons .= '</span>';

        if ($canComment) {
            $addons .= '<a href="#" class="gp-card-comment" data-action-click="ui.modal.load"'
                . ' data-action-url="' . Html::encode($commentUrl) . '"'
                . ' title="' . Html::encode(Yii::t(
                    'GalleryPlusModule.base',
                    'Voir les commentaires ({count})',
                    ['count' => $commentCount],
                )) . '">'
                . Yii::t('GalleryPlusModule.base', 'Commentaire')
                . ' <span class="gp-card-count">(' . $commentCount . ')</span></a>';
        } else {
            $addons .= '<span class="gp-card-comment is-disabled"'
                . ' title="' . Yii::t('GalleryPlusModule.base', 'Commentaires désactivés') . '">'
                . Yii::t('GalleryPlusModule.base', 'Commentaire')
                . ' <span class="gp-card-count">(' . $commentCount . ')</span></span>';
        }

        $addons .= '</span>';

        return [
            'id' => (string)$gallery->id,
            'title' => $gallery->title,
            'imageUrl' => $hasCover ? $cover->getThumbUrl(800, $gallery) : null,
            'href' => $space->createUrl('/gallery_plus/gallery/view', ['id' => $gallery->id]),
            'ratio' => $hasCover ? $cover->getRatio() : 1.0,
            'alt' => $gallery->title,
            'emptyLabel' => Yii::t('GalleryPlusModule.base', 'Aucune couverture'),
            'caption' => true,
            'captionTitle' => $gallery->title,
            'captionSubtitle' => $authorName,
            'hasComments' => $hasComments,
            'meta' => '',
            'addons' => $addons,
            'description' => $gallery->description !== null
                ? nl2br(Html::encode($gallery->description))
                : '',
            'changedText' => $changedText,
            'menu' => $menu,
            'status' => self::statusFor($gallery),
            'data' => ['gallery-id' => (string)$gallery->id],
        ];
    }

    public static function renderGalleryItem(Gallery $gallery, Space $space, bool $isOwner, bool $filtered): string
    {
        return ImageGrid::renderItem(
            self::itemFor($gallery, $space, $isOwner, $filtered),
            false,
        );
    }

    /**
     * @return array<string, string>|null
     */
    private static function statusFor(Gallery $gallery): ?array
    {
        $visibility = (int)$gallery->visibility;
        $variants = [
            Gallery::VISIBILITY_DRAFT => 'draft',
            Gallery::VISIBILITY_PUBLIC => 'public',
        ];

        if (!isset($variants[$visibility])) {
            return null;
        }

        $labels = Gallery::getVisibilityShortOptions();
        $titles = Gallery::getVisibilityOptions();

        return [
            'variant' => $variants[$visibility],
            'label' => $labels[$visibility] ?? '',
            'title' => $titles[$visibility] ?? ($labels[$visibility] ?? ''),
        ];
    }
}
