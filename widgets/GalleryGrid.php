<?php

namespace humhub\modules\gallery_plus\widgets;

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\space\models\Space;
use Yii;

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

    public function init()
    {
        parent::init();

        $this->items = array_map(function (Gallery $gallery): array {
            return self::itemFor($gallery, $this->space, $this->isOwner, $this->filtered);
        }, $this->galleries);

        $this->draggable = $this->isOwner && !$this->filtered;
        $this->reorderUrl = $this->space !== null
            ? $this->space->createUrl('/gallery_plus/gallery/reorder')
            : null;
        $this->reorderParam = 'order';
        $this->emptyText = Yii::t('GalleryPlusModule.base', 'Aucune galerie pour le moment.');

        $this->options['class'] = trim(($this->options['class'] ?? '') . ' gallery-plus-grid');
    }

    /**
     * @return array<string, mixed>
     */
    public static function itemFor(Gallery $gallery, ?Space $space, bool $isOwner, bool $filtered): array
    {
        $hasCover = $gallery->coverFile !== null;
        $menu = [];

        if ($space === null) {
            return [
                'id' => (string)$gallery->id,
                'title' => $gallery->title,
                'emptyLabel' => Yii::t('GalleryPlusModule.base', 'Aucune couverture'),
            ];
        }

        if ($gallery->canEdit()) {
            $menu[] = [
                'label' => Yii::t('GalleryPlusModule.base', 'Modifier'),
                'icon' => 'fa-pencil',
                'url' => $space->createUrl('/gallery_plus/gallery/edit', ['id' => $gallery->id]),
            ];
        }

        if ($gallery->canDelete()) {
            $menu[] = [
                'label' => Yii::t('GalleryPlusModule.base', 'Supprimer'),
                'icon' => 'fa-trash',
                'url' => $space->createUrl('/gallery_plus/gallery/delete', ['id' => $gallery->id]),
                'method' => 'post',
                'danger' => true,
                'confirm' => Yii::t('GalleryPlusModule.base', 'Supprimer cette galerie ?'),
                'formAttributes' => ['data-gallery-submit-once' => '1'],
                'loadingLabel' => Yii::t('GalleryPlusModule.base', 'Suppression…'),
            ];
        }

        return [
            'id' => (string)$gallery->id,
            'title' => $gallery->title,
            'imageUrl' => $hasCover ? $gallery->getCoverThumbUrl(1200) : null,
            'href' => $space->createUrl('/gallery_plus/gallery/view', ['id' => $gallery->id]),
            'ratio' => $gallery->getCoverRatio(),
            'alt' => $gallery->title,
            'emptyLabel' => Yii::t('GalleryPlusModule.base', 'Aucune couverture'),
            'meta' => self::metaFor($gallery),
            'menu' => $menu,
            'status' => self::statusFor($gallery),
            'data' => ['gallery-id' => (string)$gallery->id],
        ];
    }

    public static function renderGalleryItem(Gallery $gallery, Space $space, bool $isOwner, bool $filtered): string
    {
        return ImageGrid::renderItem(
            self::itemFor($gallery, $space, $isOwner, $filtered),
            $isOwner && !$filtered,
        );
    }

    private static function metaFor(Gallery $gallery): string
    {
        $creator = $gallery->creator;
        $createdAt = $gallery->created_at
            ? Yii::$app->formatter->asDate($gallery->created_at, 'short')
            : '—';

        $html = '<div class="gp-grid__meta-title">' . Html::encode($gallery->title) . '</div>';
        $html .= '<div>' . Html::encode(Yii::t(
            'GalleryPlusModule.base',
            'Créée le {date}',
            ['date' => $createdAt],
        )) . '</div>';

        if ($creator !== null) {
            $html .= '<div>' . Yii::t('GalleryPlusModule.base', 'par {author}', [
                'author' => Html::a(Html::encode($creator->displayName), $creator->createUrl()),
            ]) . '</div>';
        } else {
            $html .= '<div>' . Html::encode(Yii::t('GalleryPlusModule.base', 'Auteur inconnu')) . '</div>';
        }

        $html .= '<div>' . Html::encode($gallery->getVisibilityLabel()) . '</div>';

        return $html;
    }

    /**
     * @return array<string, string>
     */
    private static function statusFor(Gallery $gallery): array
    {
        switch ((int)$gallery->visibility) {
            case Gallery::VISIBILITY_DRAFT:
                return [
                    'variant' => 'draft',
                    'label' => Yii::t('GalleryPlusModule.base', 'Brouillon'),
                    'title' => Yii::t(
                        'GalleryPlusModule.base',
                        'Brouillon : visible par le créateur et les administrateurs',
                    ),
                ];

            case Gallery::VISIBILITY_PUBLIC:
                return [
                    'variant' => 'public',
                    'label' => Yii::t('GalleryPlusModule.base', 'Public'),
                    'title' => Yii::t(
                        'GalleryPlusModule.base',
                        'Visible par le public externe',
                    ),
                ];

            default:
                return [
                    'variant' => 'members',
                    'label' => Yii::t('GalleryPlusModule.base', 'Membres'),
                    'title' => Yii::t(
                        'GalleryPlusModule.base',
                        'Visible par les membres de l’espace',
                    ),
                ];
        }
    }
}
