<?php

namespace humhub\modules\gallery_plus\widgets;

use humhub\helpers\Html;
use humhub\modules\comment\widgets\CommentLink;
use humhub\modules\content\widgets\ContentObjectLinks;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\space\models\Space;
use Yii;

/**
 * Builds ImageGrid items for gallery images. Shared by the gallery view and the
 * space-wide image overview.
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
        ?Gallery $coverGallery = null,
        bool $allowCover = false,
        bool $manageMode = false,
        string $group = 'none',
    ): array {
        $coverImage = $allowCover && $coverGallery !== null
            ? $coverGallery->getDisplayedCoverImage()
            : null;

        $items = [];
        $currentGroupKey = null;

        foreach ($images as $image) {
            $groupInfo = self::imageGroup($image, $group);

            if ($groupInfo !== null && $groupInfo['key'] !== $currentGroupKey) {
                $items[] = self::sectionItem($groupInfo['label']);
                $currentGroupKey = $groupInfo['key'];
            }

            $item = self::buildItem(
                $image,
                $space,
                $scopeGallery,
                $coverGallery,
                $allowCover,
                $coverImage,
                false,
                $manageMode,
            );

            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Build the space-wide image list with an optional full-width group separator.
     *
     * @param GalleryImage[] $images
     * @return array<int, array<string, mixed>>
     */
    public static function buildForAllImages(
        array $images,
        Space $space,
        ?string $lastGroupKey = null,
        string $group = 'author',
    ): array {
        $items = [];
        $currentGroupKey = $lastGroupKey;

        foreach ($images as $image) {
            $groupInfo = self::imageGroup($image, $group);

            if ($groupInfo !== null && $groupInfo['key'] !== $currentGroupKey) {
                $items[] = self::sectionItem($groupInfo['label']);
                $currentGroupKey = $groupInfo['key'];
            }

            $item = self::buildItem($image, $space, null, null, false, null, true);

            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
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

        return null;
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
    private static function buildItem(
        GalleryImage $image,
        Space $space,
        ?Gallery $scopeGallery = null,
        ?Gallery $coverGallery = null,
        bool $allowCover = false,
        ?GalleryImage $coverImage = null,
        bool $includeGallery = false,
        bool $manageMode = false,
    ): ?array {
        $file = $image->file;

        if ($file === null) {
            return null;
        }

        $gallery = $scopeGallery ?? $image->gallery;

        if ($gallery === null) {
            return null;
        }

        $tagsUrl = $space->createUrl('/gallery_plus/gallery/image-tags', ['id' => $image->id]);
        $menu = [];
        $isOwner = $gallery->canManageContent();
        $canOperate = $gallery->canOperate();

        if ($manageMode && $image->canEditImage(null, $gallery)) {
            $menu[] = [
                'label' => Yii::t('GalleryPlusModule.base', 'Modifier l’image'),
                'icon' => 'fa-pencil',
                'url' => $tagsUrl,
                'attributes' => [
                    'data-action-click' => 'ui.modal.load',
                    'data-action-url' => $tagsUrl,
                ],
            ];
        }

        $isCover = false;

        if ($manageMode
            && $allowCover
            && $canOperate
            && $coverGallery !== null
            && (int)$coverGallery->id === (int)$gallery->id) {
            $isCover = $coverImage !== null && (int)$coverImage->id === (int)$image->id;

            if ($isCover) {
                $menu[] = [
                    'html' => '<div class="dropdown-item-text gp-grid__cover-current">'
                        . '<span class="gp-cover-icon me-1" aria-hidden="true"></span>'
                        . Html::encode(Yii::t('GalleryPlusModule.base', 'Couverture actuelle'))
                        . '</div>',
                ];
            } else {
                $menu[] = [
                    'label' => Yii::t('GalleryPlusModule.base', 'Définir comme couverture'),
                    'icon' => 'gp-cover-icon',
                    'url' => $space->createUrl('/gallery_plus/gallery/set-cover', [
                        'id' => $gallery->id,
                        'imageId' => $image->id,
                        'returnUrl' => Yii::$app->request->url,
                    ]),
                    'method' => 'post',
                    'formAttributes' => ['data-gallery-submit-once' => '1'],
                ];
            }
        }

        $exifUrl = $space->createUrl('/gallery_plus/gallery/image-exif', ['id' => $image->id]);
        $menu[] = [
            'label' => Yii::t('GalleryPlusModule.base', 'Données EXIF'),
            'icon' => 'fa-camera',
            'url' => $exifUrl,
            'attributes' => [
                'data-action-click' => 'ui.modal.load',
                'data-action-url' => $exifUrl,
            ],
        ];

        $displayName = $image->getDisplayName();
        $authorName = $image->creator !== null ? $image->creator->displayName : '';

        if ($manageMode && $isOwner) {
            $deleteUrl = $space->createUrl('/gallery_plus/gallery/delete-image', [
                'id' => $image->id,
                'returnUrl' => Yii::$app->request->url,
            ]);
            $menu[] = [
                'label' => Yii::t('GalleryPlusModule.base', 'Supprimer'),
                'icon' => 'fa-trash',
                'url' => $deleteUrl,
                'method' => 'post',
                'danger' => true,
                'confirm' => Yii::t('GalleryPlusModule.base', 'Supprimer cette image ?'),
                'formAttributes' => [
                    'data-gp-confirm-title' => Yii::t('GalleryPlusModule.base', 'Confirmer la suppression'),
                    'data-gp-confirm-cancel' => Yii::t('GalleryPlusModule.base', 'Annuler'),
                    'data-gp-confirm-image' => $displayName,
                    'data-gp-confirm-thumb' => $image->getThumbUrl(800),
                    'data-gp-no-viewer' => '1',
                ],
                'loadingLabel' => Yii::t('GalleryPlusModule.base', 'Suppression…'),
            ];
        }

        return [
            'id' => (string)$image->id,
            'title' => $displayName,
            'galleryTitle' => '',
            'caption' => $includeGallery,
            'captionTitle' => $includeGallery ? $gallery->title : '',
            'captionSubtitle' => $includeGallery ? $authorName : '',
            'imageUrl' => $image->getThumbUrl(800),
            'viewerUrl' => $image->getThumbUrl(1600),
            'viewerFullUrl' => $image->getFullUrl(),
            'ratio' => $image->getRatio(),
            'alt' => $displayName,
            'data' => $isCover ? ['gp-cover' => '1'] : [],
            'meta' => $image->getInfoHtml($includeGallery),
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
