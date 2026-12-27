<?php

namespace humhub\modules\gallery_plus\widgets;

use humhub\helpers\Html;
use humhub\modules\comment\models\Comment;
use humhub\modules\comment\widgets\CommentLink;
use humhub\modules\content\models\Content;
use humhub\modules\content\widgets\ContentObjectLinks;
use humhub\modules\file\converter\PreviewImage;
use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\components\ImageVariant;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\GalleryProject;
use humhub\modules\gallery_plus\models\ImageFileFormat;
use humhub\modules\post\models\Post;
use humhub\modules\space\models\Space;
use Yii;

/**
 * Builds ImageGrid items for gallery images and images posted in the space
 * stream. Shared by the gallery view and the space-wide photo overview.
 */
class GalleryImageItems
{
    /**
     * @param GalleryImage[] $images
     * @param Gallery|null $scopeGallery Gallery shared by all images, if any
     * @return array<int, array<string, mixed>>
     */
    public static function build(
        array $images,
        Space $space,
        ?Gallery $scopeGallery = null,
        string $group = 'none',
    ): array {
        $items = [];
        $currentGroupKey = null;

        foreach ($images as $image) {
            $groupInfo = self::imageGroup($image, $group);

            if ($groupInfo !== null && $groupInfo['key'] !== $currentGroupKey) {
                $items[] = self::sectionItem($groupInfo['label']);
                $currentGroupKey = $groupInfo['key'];
            }

            $item = self::buildItem($image, $space, $scopeGallery, false);

            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Build the existing-image items of the Photos management form.
     *
     * @param GalleryImage[] $images
     * @return array<int, array<string, mixed>>
     */
    public static function buildManageItems(array $images, Gallery $gallery, Space $space): array
    {
        $coverImage = $gallery->getDisplayedCoverImage();
        $coverImageId = $coverImage !== null ? (string)$coverImage->id : '';
        $canOperate = $gallery->canOperate();
        $items = [];

        foreach ($images as $image) {
            if ($image->file === null) {
                continue;
            }

            $canEditImage = $image->canEditImage(null, $gallery);
            $exifUrl = self::exifUrl($space, $image);
            $menu = [];

            $editOption = self::editImageMenuOption($space, $image, $gallery);
            if ($editOption !== null) {
                $menu[] = $editOption;
            }

            $menu[] = self::exifMenuOption($exifUrl);

            if ($canEditImage && !$canOperate) {
                $menu[] = [
                    'label' => Yii::t('GalleryPlusModule.base', 'Retirer'),
                    'icon' => 'fa-trash',
                    'action' => 'remove',
                    'danger' => true,
                ];
            }

            $data = $coverImageId === (string)$image->id ? ['gp-cover' => '1'] : [];

            if (!$canEditImage) {
                $data['gp-no-select'] = '1';
            }

            $displayName = $image->getDisplayName();
            $viewer = self::viewerData($image, $gallery);
            $items[] = [
                'id' => (string)$image->id,
                'title' => $displayName,
                'imageUrl' => $image->getThumbUrl(ImageVariant::WIDTH_GRID, $gallery),
                'viewerUrl' => $viewer['url'],
                'viewerFullUrl' => $viewer['full'],
                'exifUrl' => $exifUrl,
                'ratio' => $image->getRatio(),
                'alt' => $displayName,
                'existing' => true,
                'data' => $data,
                'meta' => $image->getInfoHtml(false, $gallery),
                'menu' => $menu,
            ];
        }

        return $items;
    }

    /**
     * Extra actions available on every photo of the management drop zone.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function manageActionMenu(Gallery $gallery): array
    {
        if (!$gallery->canOperate()) {
            return [];
        }

        return [
            [
                'label' => Yii::t('GalleryPlusModule.base', 'Définir comme couverture'),
                'icon' => 'gp-cover-icon',
                'action' => 'cover',
            ],
            [
                'label' => Yii::t('GalleryPlusModule.base', 'Retirer'),
                'icon' => 'fa-trash',
                'action' => 'remove',
                'danger' => true,
            ],
        ];
    }

    /**
     * Build the space-wide photo list with an optional full-width group separator.
     *
     * @param array<int, array{
     *     type: string,
     *     image?: GalleryImage,
     *     file?: File,
     *     content?: Content,
     *     post?: Post|null,
     *     comment?: Comment|null,
     *     gallery_id?: int,
     *     gallery_title?: string,
     *     project_id?: int,
     *     project_name?: string,
     *     project_state?: int|null
     * }> $entries
     * @return array<int, array<string, mixed>>
     */
    public static function buildPhotoEntries(
        array $entries,
        Space $space,
        ?string $lastGroupKey = null,
        string $group = 'none',
    ): array {
        $items = [];
        $currentGroupKey = $lastGroupKey;

        $streamFileIds = [];
        foreach ($entries as $entry) {
            if (($entry['type'] ?? '') === 'stream'
                && isset($entry['file'])
                && $entry['file'] instanceof File) {
                $streamFileIds[(int)$entry['file']->id] = (int)$entry['file']->id;
            }
        }

        $fileFormats = [];
        if (!empty($streamFileIds)) {
            $formats = ImageFileFormat::find()
                ->where(['file_id' => array_values($streamFileIds)])
                ->all();

            foreach ($formats as $format) {
                $fileFormats[(int)$format->file_id] = $format;
            }
        }

        foreach ($entries as $entry) {
            $groupInfo = self::entryGroup($entry, $group);

            if ($groupInfo !== null && $groupInfo['key'] !== $currentGroupKey) {
                $items[] = self::sectionItem($groupInfo['label']);
                $currentGroupKey = $groupInfo['key'];
            }

            if ($entry['type'] === 'gallery' && isset($entry['image'])) {
                $item = self::buildItem($entry['image'], $space, null, true);
            } elseif ($entry['type'] === 'stream' && isset($entry['file'], $entry['content'])) {
                $item = self::buildStreamItem(
                    $entry['file'],
                    $entry['content'],
                    $entry['post'] ?? null,
                    $entry['comment'] ?? null,
                    $space,
                    $fileFormats[(int)$entry['file']->id] ?? null,
                );
            } else {
                $item = null;
            }

            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @param array{type: string, image?: GalleryImage, file?: File, post?: Post} $entry
     * @return array{key: string, label: string}|null
     */
    private static function entryGroup(array $entry, string $group): ?array
    {
        if ($group === 'author') {
            if ($entry['type'] === 'gallery' && isset($entry['image'])) {
                $author = $entry['image']->creator;

                return [
                    'key' => 'author:' . (int)($entry['image']->created_by ?? 0),
                    'label' => $author !== null
                        ? $author->displayName
                        : Yii::t('GalleryPlusModule.base', 'Auteur inconnu'),
                ];
            }

            if ($entry['type'] === 'stream' && isset($entry['content'])) {
                $comment = $entry['comment'] ?? null;
                $author = $comment !== null
                    ? $comment->createdBy
                    : $entry['content']->createdBy;
                $authorId = $comment !== null
                    ? (int)($comment->created_by ?? 0)
                    : (int)($entry['content']->created_by ?? 0);

                return [
                    'key' => 'author:' . $authorId,
                    'label' => $author !== null
                        ? $author->displayName
                        : Yii::t('GalleryPlusModule.base', 'Auteur inconnu'),
                ];
            }
        }

        if ($group === 'gallery') {
            if ($entry['type'] === 'gallery' && isset($entry['image'])) {
                return self::imageGroup($entry['image'], $group);
            }

            $galleryId = (int)($entry['gallery_id'] ?? 0);
            $galleryTitle = (string)($entry['gallery_title'] ?? '');

            return [
                'key' => 'gallery:' . $galleryId,
                'label' => $galleryTitle !== ''
                    ? $galleryTitle
                    : Yii::t('GalleryPlusModule.base', 'Fil d’actualité'),
            ];
        }

        if ($group === 'project') {
            if ($entry['type'] === 'gallery' && isset($entry['image'])) {
                return self::imageGroup($entry['image'], $group);
            }

            $projectId = (int)($entry['project_id'] ?? 0);

            return [
                'key' => 'project:' . $projectId,
                'label' => self::projectLabel(
                    $projectId,
                    (string)($entry['project_name'] ?? ''),
                    $entry['project_state'] ?? null,
                ),
            ];
        }

        return null;
    }

    /**
     * @return array{key: string, label: string}|null
     */
    private static function imageGroup(GalleryImage $image, string $group): ?array
    {
        if ($group === 'author') {
            $author = $image->creator;

            return [
                'key' => 'author:' . (int)($image->created_by ?? 0),
                'label' => $author !== null
                    ? $author->displayName
                    : Yii::t('GalleryPlusModule.base', 'Auteur inconnu'),
            ];
        }

        if ($group === 'gallery') {
            $gallery = $image->gallery;

            return [
                'key' => 'gallery:' . (int)($image->gallery_id ?? 0),
                'label' => $gallery !== null
                    ? $gallery->title
                    : Yii::t('GalleryPlusModule.base', 'Galerie inconnue'),
            ];
        }

        if ($group === 'project') {
            $gallery = $image->gallery;
            $project = $gallery !== null ? $gallery->project : null;

            return [
                'key' => 'project:' . ($project !== null ? (int)$project->id : 0),
                'label' => $project !== null
                    ? $project->getDisplayLabel()
                    : Yii::t('GalleryPlusModule.base', 'Sans projet'),
            ];
        }

        return null;
    }

    private static function projectLabel(int $projectId, string $projectName, $projectState): string
    {
        if ($projectId <= 0 || trim($projectName) === '') {
            return Yii::t('GalleryPlusModule.base', 'Sans projet');
        }

        $label = $projectName;

        if ((int)$projectState === GalleryProject::STATE_DELETED) {
            $label .= ' (' . Yii::t('GalleryPlusModule.base', 'supprimé') . ')';
        }

        return $label;
    }

    /**
     * @return array<string, mixed>
     */
    private static function sectionItem(string $label): array
    {
        return [
            'section' => $label,
            'options' => [],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function buildStreamItem(
        File $file,
        Content $content,
        ?Post $post,
        ?Comment $comment,
        Space $space,
        ?ImageFileFormat $format = null,
    ): ?array {
        $preview = new PreviewImage();

        if (!$preview->applyFile($file)) {
            return null;
        }

        $isComment = $comment !== null;
        $author = $isComment ? $comment->createdBy : $content->createdBy;
        $fileName = (string)$file->file_name;
        $postTitle = $post !== null ? trim((string)$post->title) : '';
        $displayName = $postTitle !== '' ? $postTitle : $fileName;
        $createdAt = $isComment ? $comment->created_at : $content->created_at;
        $dateText = $createdAt !== null
            ? Yii::$app->formatter->asDate($createdAt, 'short')
            : '';
        $label = $isComment
            ? Yii::t('GalleryPlusModule.base', 'Commentaire')
            : Yii::t('GalleryPlusModule.base', 'Fil d’actualité');

        $meta = '<div class="gp-grid__meta-gallery">'
            . $label
            . '</div>'
            . '<div class="gp-grid__meta-title">' . Html::encode($fileName) . '</div>';

        if ($dateText !== '') {
            $meta .= '<div class="gp-grid__meta-date">' . Html::encode($dateText) . '</div>';
        }

        $menu = [];
        $menu[] = $isComment
            ? [
                'label' => Yii::t('GalleryPlusModule.base', 'Ouvrir le commentaire'),
                'icon' => 'fa-external-link',
                'url' => $comment->getUrl(),
            ]
            : [
                'label' => Yii::t('GalleryPlusModule.base', 'Ouvrir la publication'),
                'icon' => 'fa-external-link',
                'url' => $content->getUrl(),
            ];

        return [
            'id' => 'stream-' . $file->id,
            'title' => $displayName,
            'galleryTitle' => '',
            'caption' => true,
            'captionTitle' => $postTitle,
            'captionTitleFallback' => false,
            'captionSubtitle' => $author !== null ? $author->displayName : '',
            'imageUrl' => $preview->getUrl(),
            'viewerUrl' => $file->getUrl(),
            'viewerFullUrl' => $file->getUrl(),
            'exifUrl' => $space->createUrl('/gallery_plus/gallery/file-exif', ['id' => (int)$file->id]),
            'ratio' => self::streamFileRatio($file, $format),
            'alt' => $fileName,
            'meta' => $meta,
            'menu' => $menu,
            'addons' => '',
        ];
    }

    private static function streamFileRatio(File $file, ?ImageFileFormat $format = null): float
    {
        if ($format !== null && (int)$format->width > 0 && (int)$format->height > 0) {
            return (float)$format->width / (float)$format->height;
        }

        try {
            $size = @getimagesizefromstring($file->store->getContent());

            if (is_array($size) && ($size[0] ?? 0) > 0 && ($size[1] ?? 0) > 0) {
                return (float)$size[0] / (float)$size[1];
            }
        } catch (\Throwable $e) {
            // Fall back to a square ratio when the image cannot be read.
        }

        return 1.0;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function exifUrl(Space $space, GalleryImage $image): string
    {
        return $space->createUrl('/gallery_plus/gallery/image-exif', ['id' => $image->id]);
    }

    /**
     * Shared "Edit image" menu entry used by gallery view, all photos and the
     * gallery management screen. Visibility follows the exact same permission
     * check as the edit endpoint itself.
     *
     * @return array<string, mixed>|null
     */
    private static function editImageMenuOption(Space $space, GalleryImage $image, ?Gallery $gallery = null): ?array
    {
        $gallery = $gallery ?? $image->gallery;

        if ($gallery === null || !$image->canEditImage(null, $gallery)) {
            return null;
        }

        $tagsUrl = $space->createUrl('/gallery_plus/gallery/image-tags', [
            'id' => $image->id,
        ]);

        return [
            'label' => Yii::t('GalleryPlusModule.base', 'Modifier l’image'),
            'icon' => 'fa-pencil',
            'url' => $tagsUrl,
            'attributes' => [
                'data-action-click' => 'ui.modal.load',
                'data-action-url' => $tagsUrl,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function exifMenuOption(string $exifUrl): array
    {
        return [
            'label' => Yii::t('GalleryPlusModule.base', 'Données EXIF'),
            'icon' => 'fa-camera',
            'url' => $exifUrl,
            'attributes' => [
                'data-action-click' => 'ui.modal.load',
                'data-action-url' => $exifUrl,
            ],
        ];
    }

    /**
     * Previews are capped at the viewer width. Images no wider than that use
     * their original as preview and offer no full-image button.
     *
     * @return array{url: string, full: string}
     */
    private static function viewerData(GalleryImage $image, Gallery $gallery): array
    {
        $originalWidth = (int)$image->width;

        if ($originalWidth > 0 && $originalWidth <= ImageVariant::WIDTH_VIEWER) {
            $url = $image->getFullUrl($gallery);

            return ['url' => $url, 'full' => $url];
        }

        return [
            'url' => $image->getThumbUrl(ImageVariant::WIDTH_VIEWER, $gallery),
            'full' => $image->getFullUrl($gallery),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function buildItem(
        GalleryImage $image,
        Space $space,
        ?Gallery $scopeGallery = null,
        bool $includeGallery = false,
    ): ?array {
        $file = $image->file;

        if ($file === null) {
            return null;
        }

        $gallery = $scopeGallery ?? $image->gallery;

        if ($gallery === null) {
            return null;
        }

        $menu = [];

        if ($includeGallery) {
            $menu[] = [
                'label' => Yii::t('GalleryPlusModule.base', 'Ouvrir la galerie'),
                'icon' => 'fa-external-link',
                'url' => $space->createUrl('/gallery_plus/gallery/view', [
                    'id' => $gallery->id,
                    'return' => 'photos',
                ]),
            ];
        }

        $editOption = self::editImageMenuOption($space, $image, $gallery);
        if ($editOption !== null) {
            $menu[] = $editOption;
        }

        $exifUrl = self::exifUrl($space, $image);
        $menu[] = self::exifMenuOption($exifUrl);

        $displayName = $image->getDisplayName();
        $authorName = $image->creator !== null ? $image->creator->displayName : '';
        $viewer = self::viewerData($image, $gallery);

        return [
            'id' => (string)$image->id,
            'title' => $displayName,
            'galleryTitle' => '',
            'caption' => $includeGallery,
            'captionTitle' => $includeGallery ? $gallery->title : '',
            'captionSubtitle' => $includeGallery ? $authorName : '',
            'imageUrl' => $image->getThumbUrl(ImageVariant::WIDTH_CARD, $gallery),
            'viewerUrl' => $viewer['url'],
            'viewerFullUrl' => $viewer['full'],
            'exifUrl' => $exifUrl,
            'ratio' => $image->getRatio(),
            'alt' => $displayName,
            'data' => [],
            'meta' => $image->getInfoHtml($includeGallery, $gallery),
            'menu' => $menu,
            'addons' => ContentObjectLinks::widget([
                'object' => $image,
                'widgetParams' => [
                    CommentLink::class => ['mode' => CommentLink::MODE_POPUP],
                ],
            ]),
        ];
    }
}
