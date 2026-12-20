<?php

namespace humhub\modules\gallery_plus\widgets;

use Yii;
use yii\base\Widget;
use yii\helpers\StringHelper;

/**
 * Configurable image drop zone.
 *
 * The selected previews are rendered with the ImageGrid component, so they
 * use exactly the same tiles as the gallery list. The zone accepts between
 * `minFiles` and `maxFiles` images and submits them through a regular file
 * input.
 */
class ImageDropZone extends Widget
{
    /** @var string File input name, e.g. Gallery[imageUploads][] */
    public string $name = 'images';

    /** @var string|null Explicit input id (useful for a <label for="...">) */
    public ?string $inputId = null;

    public int $minFiles = 0;

    /** @var int Maximum number of files, 0 for unlimited */
    public int $maxFiles = 1;

    public string $accept = 'image/*';

    /** @var int|null Maximum file size in bytes */
    public ?int $maxSize = null;

    /** @var int|null Total request size budget in bytes (defaults to post_max_size minus overhead) */
    public ?int $maxTotalSize = null;

    /** @var array<int, array<string, mixed>> Already stored grid items */
    public array $existingItems = [];

    /** @var string[] SHA1 hashes of the images already stored in the gallery */
    public array $existingHashes = [];

    /** @var array<int, array<string, mixed>> Context menu options for every item */
    public array $menu = [];

    public bool $draggable = true;

    /** @var bool Open dropped images in the viewer */
    public bool $viewer = false;

    public string $placeholder = '';

    public string $help = '';

    /**
     * @var string|null Selector of the input to set when an existing item is
     * removed (for example a hidden remove input).
     */
    public ?string $existingRemoveSelector = null;

    /**
     * @var string|null Name of a hidden input appended for each removed existing
     * item, e.g. Gallery[removeImages][].
     */
    public ?string $existingRemoveName = null;

    /**
     * @var string|null Name of a hidden input receiving the image order as a
     * comma-separated list of existing:<id> and new:<index> tokens.
     */
    public ?string $orderName = null;

    /**
     * @var string|null Name of a hidden input receiving the selected cover
     * image as existing:<id> or new:<index>.
     */
    public ?string $coverName = null;

    /** @var array<string, mixed> Extra wrapper attributes */
    public array $options = [];

    public function init()
    {
        parent::init();

        if ($this->maxFiles < 0) {
            $this->maxFiles = 0;
        }

        if ($this->minFiles < 0) {
            $this->minFiles = 0;
        }

        if ($this->maxFiles > 0 && $this->minFiles > $this->maxFiles) {
            $this->minFiles = $this->maxFiles;
        }

        if ($this->placeholder === '') {
            $this->placeholder = Yii::t(
                'GalleryPlusModule.base',
                'Glissez une image ici ou cliquez pour choisir un fichier.',
            );
        }
    }

    public function run(): string
    {
        $inputId = $this->inputId ?? ($this->getId() . '-input');
        $maxTotalSize = $this->maxTotalSize;

        if ($maxTotalSize === null) {
            $postLimit = (int)StringHelper::convertIniSizeToBytes((string)ini_get('post_max_size'));

            if ($postLimit > 0) {
                $reserve = (int)min(262144, floor($postLimit * 0.05));
                $maxTotalSize = max(0, $postLimit - $reserve);
            } else {
                $maxTotalSize = 0;
            }
        }

        return $this->render('image-drop-zone', [
            'inputId' => $inputId,
            'name' => $this->name,
            'minFiles' => $this->minFiles,
            'maxFiles' => $this->maxFiles,
            'multiple' => $this->maxFiles !== 1,
            'accept' => $this->accept,
            'maxSize' => $this->maxSize,
            'maxTotalSize' => max(0, (int)$maxTotalSize),
            'existingItems' => array_map([ImageGrid::class, 'normalizeItem'], $this->existingItems),
            'existingHashes' => $this->existingHashes,
            'menu' => $this->menu,
            'draggable' => $this->draggable,
            'viewer' => $this->viewer,
            'placeholder' => $this->placeholder,
            'help' => $this->help,
            'existingRemoveSelector' => $this->existingRemoveSelector,
            'existingRemoveName' => $this->existingRemoveName,
            'orderName' => $this->orderName,
            'coverName' => $this->coverName,
            'options' => $this->options,
        ]);
    }
}
