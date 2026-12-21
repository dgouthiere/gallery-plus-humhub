<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\content\services\ContentTagService;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\modules\space\models\Space;
use Yii;

/**
 * Validates and applies the draft edits staged in the photo management form.
 */
class GalleryPhotoDraftService
{
    public static function hasPendingChanges(Gallery $gallery, $rawDraftState): bool
    {
        if (!empty($gallery->imageUploads) || !empty($gallery->removeImages)) {
            return true;
        }

        if (self::hasPendingDraftEntries($rawDraftState)) {
            return true;
        }

        if ($gallery->canOperate()) {
            if (self::hasPhotoOrderChanged($gallery, $gallery->imageOrder)) {
                return true;
            }

            if (self::hasPhotoCoverChanged($gallery, $gallery->coverToken)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $rawState
     */
    private static function hasPendingDraftEntries($rawState): bool
    {
        if (!is_string($rawState) || trim($rawState) === '') {
            return false;
        }

        $draft = json_decode($rawState, true);

        if (!is_array($draft)) {
            return false;
        }

        $imageEdits = is_array($draft['imageEdits'] ?? null) ? $draft['imageEdits'] : [];
        $bulkTags = is_array($draft['bulkTags'] ?? null) ? $draft['bulkTags'] : [];

        return !empty($imageEdits) || !empty($bulkTags);
    }

    /**
     * @param mixed $order
     */
    private static function hasPhotoOrderChanged(Gallery $gallery, $order): bool
    {
        if (is_string($order)) {
            $order = trim($order) === '' ? [] : explode(',', $order);
        }

        if (!is_array($order) || empty($order)) {
            return false;
        }

        $normalized = [];

        foreach ($order as $token) {
            $token = trim((string)$token);

            if ($token === '') {
                continue;
            }

            if (strncmp($token, 'existing:', 9) === 0) {
                $id = (int)substr($token, 9);
            } elseif (ctype_digit($token)) {
                $id = (int)$token;
            } else {
                return true;
            }

            if ($id <= 0) {
                return true;
            }

            $normalized[] = 'existing:' . $id;
        }

        if (empty($normalized)) {
            return false;
        }

        $expected = [];

        foreach ($gallery->getImages()->select('id')->column() as $imageId) {
            $expected[] = 'existing:' . (int)$imageId;
        }

        return $normalized !== $expected;
    }

    /**
     * @param mixed $token
     */
    private static function hasPhotoCoverChanged(Gallery $gallery, $token): bool
    {
        if (!is_string($token)) {
            return false;
        }

        $token = trim($token);

        if ($token === '') {
            return false;
        }

        if (strncmp($token, 'new:', 4) === 0) {
            return true;
        }

        if (strncmp($token, 'existing:', 9) !== 0) {
            return false;
        }

        $coverId = (int)substr($token, 9);

        if ($coverId <= 0) {
            return false;
        }

        $displayedCover = $gallery->getDisplayedCoverImage();
        $currentCoverId = $displayedCover !== null ? (int)$displayedCover->id : 0;

        return $coverId !== $currentCoverId;
    }

    /**
     * Applies all image edits and bulk tag additions prepared in the manage form
     * when the user clicks "Apply changes".
     *
     * Every entry is validated before the first stored file or database row is
     * changed. Any failure rolls the transaction back and restores rotated
     * files by the caller.
     *
     * @param mixed $rawState JSON encoded draft state from the manage form
     * @param array<int, array{file: object, content: string}> $rotationBackups
     */
    public static function apply(Gallery $gallery, $rawState, Space $space, array &$rotationBackups): void
    {
        if (!is_string($rawState) || trim($rawState) === '') {
            return;
        }

        $draft = json_decode($rawState, true);

        if (!is_array($draft)) {
            return;
        }

        $authorOptions = $gallery->getAuthorOptions();
        $imageEdits = is_array($draft['imageEdits'] ?? null) ? $draft['imageEdits'] : [];
        $bulkTags = is_array($draft['bulkTags'] ?? null) ? $draft['bulkTags'] : [];
        $preparedEdits = [];
        $preparedBulk = [];
        $requestedTagIds = [];

        foreach ($imageEdits as $imageId => $edit) {
            $imageId = (int)$imageId;

            if ($imageId <= 0 || !is_array($edit)) {
                continue;
            }

            $image = GalleryImage::find()
                ->where(['gallery_id' => $gallery->id, 'id' => $imageId])
                ->with(['content', 'file'])
                ->one();

            if ($image === null || $image->content === null) {
                continue;
            }

            if (!$image->canEditImage(null, $gallery)) {
                throw new \RuntimeException(
                    Yii::t('GalleryPlusModule.base', 'Vous n’avez pas l’autorisation de modifier cette image.'),
                );
            }

            $title = array_key_exists('title', $edit)
                ? trim((string)$edit['title'])
                : (string)$image->title;
            $description = array_key_exists('description', $edit)
                ? trim((string)$edit['description'])
                : (string)$image->description;

            $image->title = $title;
            $image->description = $description;

            if (!$image->validate(['title', 'description'])) {
                throw new \RuntimeException(
                    $image->getFirstError('title')
                        ?: $image->getFirstError('description')
                        ?: Yii::t('GalleryPlusModule.base', 'Les informations de cette image sont invalides.'),
                );
            }

            $attributes = [
                'title' => $title,
                'description' => $description,
            ];

            if (array_key_exists('isBlackWhite', $edit)) {
                $attributes['is_black_white'] = !empty($edit['isBlackWhite']) ? 1 : 0;
            }

            $authorId = null;

            if (array_key_exists('authorId', $edit) && $image->canManageAuthor()) {
                $candidateAuthorId = (int)$edit['authorId'];

                if ($candidateAuthorId > 0 && $candidateAuthorId !== (int)$image->created_by) {
                    if (!isset($authorOptions[$candidateAuthorId])) {
                        throw new \RuntimeException(
                            Yii::t('GalleryPlusModule.base', 'L’auteur sélectionné n’est pas un membre connu.'),
                        );
                    }

                    $authorId = $candidateAuthorId;
                }
            }

            $rotation = (int)($edit['rotation'] ?? 0);

            if ($rotation !== 0) {
                if (!in_array($rotation, [90, 180, 270], true)) {
                    throw new \RuntimeException(Yii::t('GalleryPlusModule.base', 'Rotation invalide.'));
                }

                if ($image->file === null) {
                    throw new \RuntimeException(Yii::t('GalleryPlusModule.base', 'Fichier image introuvable.'));
                }
            }

            $tagsSet = !empty($edit['tagsSet']);
            $tagIds = [];
            $keywordNames = [];

            if ($tagsSet) {
                $tagIds = self::normalizeDraftTagIds($edit['tagIds'] ?? []);
                $keywordNames = self::normalizeDraftKeywords($edit['keywords'] ?? []);
                $requestedTagIds = array_merge($requestedTagIds, $tagIds);
            }

            $preparedEdits[] = [
                'image' => $image,
                'attributes' => $attributes,
                'authorId' => $authorId,
                'rotation' => $rotation,
                'tagsSet' => $tagsSet,
                'tagIds' => $tagIds,
                'keywordNames' => $keywordNames,
            ];
        }

        foreach ($bulkTags as $imageId => $tags) {
            $imageId = (int)$imageId;

            if ($imageId <= 0 || !is_array($tags)) {
                continue;
            }

            $image = GalleryImage::find()
                ->where(['gallery_id' => $gallery->id, 'id' => $imageId])
                ->with('content')
                ->one();

            if ($image === null || $image->content === null) {
                continue;
            }

            if (!$image->canEditImage(null, $gallery)) {
                throw new \RuntimeException(
                    Yii::t('GalleryPlusModule.base', 'Vous n’avez pas l’autorisation de modifier cette image.'),
                );
            }

            $tagIds = self::normalizeDraftTagIds($tags['tagIds'] ?? []);
            $keywordNames = self::normalizeDraftKeywords($tags['keywords'] ?? []);
            $requestedTagIds = array_merge($requestedTagIds, $tagIds);

            if (empty($tagIds) && empty($keywordNames)) {
                throw new \RuntimeException(
                    Yii::t('GalleryPlusModule.base', 'Sélectionnez au moins un tag ou un mot-clé.'),
                );
            }

            $preparedBulk[] = [
                'image' => $image,
                'tagIds' => $tagIds,
                'keywordNames' => $keywordNames,
            ];
        }

        $existingGenreTagIds = [];
        $space = $gallery->getSpace() ?? $space;

        if (!empty($requestedTagIds)) {
            $existingTags = GalleryImageTag::findByCategory('genre', $space)
                ->andWhere(['content_tag.id' => array_values(array_unique($requestedTagIds))])
                ->all();

            foreach ($existingTags as $tag) {
                $existingGenreTagIds[(int)$tag->id] = true;
            }
        }

        foreach ($preparedBulk as $entry) {
            $hasGenreTag = false;

            foreach ($entry['tagIds'] as $tagId) {
                if (isset($existingGenreTagIds[$tagId])) {
                    $hasGenreTag = true;
                    break;
                }
            }

            if (!$hasGenreTag && empty($entry['keywordNames'])) {
                throw new \RuntimeException(
                    Yii::t('GalleryPlusModule.base', 'Sélectionnez au moins un tag ou un mot-clé.'),
                );
            }
        }

        foreach ($preparedEdits as $entry) {
            /** @var GalleryImage $image */
            $image = $entry['image'];
            $attributes = $entry['attributes'];

            if ($entry['authorId'] !== null) {
                $image->content->updateAttributes(['created_by' => $entry['authorId']]);
                $attributes['created_by'] = $entry['authorId'];
            }

            if ($entry['rotation'] !== 0) {
                $file = $image->file;

                try {
                    $originalContent = (string)$file->getStore()->getContent();
                    $result = ImageRotation::rotateContent($originalContent, $entry['rotation']);
                    $rotationBackups[] = ['file' => $file, 'content' => $originalContent];
                    $file->setStoredFileContent($result['content']);
                    ImageVariant::purgeFile((int)$file->id);
                } catch (\Throwable $e) {
                    $message = trim($e->getMessage());

                    throw new \RuntimeException(
                        $message !== ''
                            ? $message
                            : Yii::t('GalleryPlusModule.base', 'Impossible de pivoter cette image.'),
                        0,
                        $e,
                    );
                }

                $attributes['width'] = (int)$result['width'];
                $attributes['height'] = (int)$result['height'];
                $attributes['format'] = ImageFormat::classify((int)$result['width'], (int)$result['height']);
            }

            $image->updateAttributes($attributes);

            if ($entry['tagsSet']) {
                $selectedTags = GalleryTagService::resolveGenreTags($entry['tagIds'], $space);
                $selectedTags = array_merge($selectedTags, GalleryTagService::resolveKeywords($entry['keywordNames'], $space));

                GalleryImageTag::deleteContentRelations($image->content);
                (new ContentTagService($image->content))->addTags($selectedTags);
                $image->setTagList($selectedTags);
            }
        }

        foreach ($preparedBulk as $entry) {
            $image = $entry['image'];
            $selectedTags = GalleryTagService::resolveGenreTags($entry['tagIds'], $space);
            $selectedTags = array_merge($selectedTags, GalleryTagService::resolveKeywords($entry['keywordNames'], $space));

            if (empty($selectedTags)) {
                throw new \RuntimeException(
                    Yii::t('GalleryPlusModule.base', 'Sélectionnez au moins un tag ou un mot-clé.'),
                );
            }

            (new ContentTagService($image->content))->addTags($selectedTags);
        }
    }

    /**
     * @param mixed $rawIds
     * @return int[]
     */
    private static function normalizeDraftTagIds($rawIds): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', (array)$rawIds),
            static function (int $tagId): bool {
                return $tagId > 0;
            },
        )));
    }

    /**
     * @param mixed $rawNames
     * @return string[]
     */
    private static function normalizeDraftKeywords($rawNames): array
    {
        $keywords = [];
        $seen = [];

        foreach ((array)$rawNames as $name) {
            $name = trim((string)$name);
            $name = preg_replace('/\s+/u', ' ', $name) ?? '';

            if ($name === '' || mb_strlen($name) > 50 || strpos($name, ',') !== false) {
                continue;
            }

            $key = mb_strtolower($name, 'UTF-8');

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $keywords[] = $name;

            if (count($keywords) >= 30) {
                break;
            }
        }

        return $keywords;
    }

}
