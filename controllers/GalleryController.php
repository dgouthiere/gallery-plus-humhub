<?php

namespace humhub\modules\gallery_plus\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\file\models\File;
use humhub\modules\file\models\FileUpload;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\GallerySearch;
use humhub\modules\gallery_plus\widgets\GalleryGrid;
use humhub\modules\gallery_plus\permissions\CreateGallery;
use humhub\modules\space\models\Space;
use Yii;
use yii\web\HttpException;
use yii\web\Response;
use yii\web\UploadedFile;

class GalleryController extends ContentContainerController
{
    private const PAGE_SIZE = 24;
    private const CREATE_TOKEN_KEY = 'gallery_plus_create_token';

    public $validContentContainerClasses = [Space::class];

    public function actionIndex()
    {
        $space = $this->contentContainer;
        $user = Yii::$app->user->identity;
        $search = new GallerySearch();
        $search->load(Yii::$app->request->get());

        $isOwner = $user !== null && $space->isSpaceOwner($user->id);
        $query = $search->buildQuery($space, $user);
        $total = (clone $query)->count();
        $galleries = $isOwner
            ? $query->all()
            : $query->limit(self::PAGE_SIZE)->all();

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Galeries');

        return $this->render('index', [
            'space' => $space,
            'search' => $search,
            'galleries' => $galleries,
            'isOwner' => $isOwner,
            'filtered' => $search->hasFilters(),
            'hasMore' => !$isOwner && $total > count($galleries),
            'canCreate' => $this->canCreate(),
        ]);
    }

    public function actionList()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $space = $this->contentContainer;
        $user = Yii::$app->user->identity;
        $search = new GallerySearch();
        $search->load(Yii::$app->request->get());
        $offset = max(0, (int)Yii::$app->request->get('offset', 0));

        $query = $search->buildQuery($space, $user);
        $galleries = $query->limit(self::PAGE_SIZE + 1)->offset($offset)->all();
        $hasMore = count($galleries) > self::PAGE_SIZE;

        if ($hasMore) {
            array_pop($galleries);
        }

        $isOwner = $user !== null && $space->isSpaceOwner($user->id);
        $html = '';

        foreach ($galleries as $gallery) {
            $html .= GalleryGrid::renderGalleryItem($gallery, $space, $isOwner, $search->hasFilters());
        }

        return [
            'html' => $html,
            'hasMore' => $hasMore,
            'nextOffset' => $offset + count($galleries),
        ];
    }

    public function actionCreate()
    {
        if (!$this->canCreate()) {
            throw new HttpException(403);
        }

        $space = $this->contentContainer;
        $model = new Gallery($space, [
            'visibility' => Gallery::VISIBILITY_DRAFT,
            'sort_order' => $this->nextSortOrder($space),
        ]);

        $createToken = (string)Yii::$app->session->get(self::CREATE_TOKEN_KEY, '');

        if (Yii::$app->request->isPost) {
            $postedToken = (string)Yii::$app->request->post('createToken', '');

            if ($createToken === '' || !hash_equals($createToken, $postedToken)) {
                Yii::$app->session->setFlash(
                    'error',
                    Yii::t('GalleryPlusModule.base', 'Cette galerie a déjà été enregistrée.'),
                );

                return $this->redirect($space->createUrl('/gallery_plus/gallery'));
            }
        }

        if ($model->load(Yii::$app->request->post())) {
            $model->coverUpload = UploadedFile::getInstance($model, 'coverUpload');
            $model->imageUploads = UploadedFile::getInstances($model, 'imageUploads');

            try {
                if ($model->validate() && $model->save()) {
                    $this->saveCover($model);
                    $this->saveImages($model, $model->imageUploads);
                    Yii::$app->session->remove(self::CREATE_TOKEN_KEY);

                    return $this->redirect($space->createUrl('/gallery_plus/gallery'));
                }
            } catch (\Throwable $e) {
                Yii::error($e, 'gallery_plus');
                $model->addError('title', $e->getMessage());
            }
        }

        if ($createToken === '') {
            $createToken = Yii::$app->security->generateRandomString(32);
            Yii::$app->session->set(self::CREATE_TOKEN_KEY, $createToken);
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Nouvelle galerie');

        return $this->render('create', [
            'model' => $model,
            'space' => $space,
            'createToken' => $createToken,
        ]);
    }

    public function actionEdit($id)
    {
        $space = $this->contentContainer;
        $model = $this->findGallery((int)$id);

        if (!$model->canEdit()) {
            throw new HttpException(403);
        }

        $oldCoverId = $model->cover_file_id;

        if ($model->load(Yii::$app->request->post())) {
            $model->coverUpload = UploadedFile::getInstance($model, 'coverUpload');
            $model->imageUploads = UploadedFile::getInstances($model, 'imageUploads');

            try {
                if ($model->validate() && $model->save()) {
                    $this->saveCover($model, $oldCoverId);
                    $this->removeImages($model);
                    $this->saveImages($model, $model->imageUploads);

                    return $this->redirect($space->createUrl('/gallery_plus/gallery'));
                }
            } catch (\Throwable $e) {
                Yii::error($e, 'gallery_plus');
                $model->addError('title', $e->getMessage());
            }
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Modifier la galerie');

        return $this->render('edit', [
            'model' => $model,
            'space' => $space,
        ]);
    }

    public function actionDelete($id)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $model = $this->findGallery((int)$id);

        if (!$model->canDelete()) {
            throw new HttpException(403);
        }

        $model->delete();

        return $this->redirect($this->contentContainer->createUrl('/gallery_plus/gallery'));
    }

    public function actionReorder()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $space = $this->contentContainer;

        if (Yii::$app->user->isGuest || !$space->isSpaceOwner()) {
            throw new HttpException(403);
        }

        $order = Yii::$app->request->post('order', []);
        if (!is_array($order)) {
            $order = [];
        }

        $allowedIds = Gallery::find()
            ->contentContainer($space)
            ->select('gallery_plus_gallery.id')
            ->column();
        $allowedIds = array_map('intval', $allowedIds);

        $position = 0;
        foreach ($order as $id) {
            $id = (int)$id;
            if (!in_array($id, $allowedIds, true)) {
                continue;
            }

            Gallery::updateAll(['sort_order' => $position], ['id' => $id]);
            $position++;
        }

        return ['success' => true];
    }

    public function actionCover($id, $w = null)
    {
        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canView()) {
            throw new HttpException(404);
        }

        $file = $gallery->coverFile;
        if ($file === null) {
            throw new HttpException(404);
        }

        $width = $w !== null ? min(1600, max(200, (int)$w)) : null;
        [$content, $mimeType] = $width !== null
            ? $this->getCoverVariant($file, $width)
            : [$file->getStore()->getContent(), $file->mime_type ?: 'application/octet-stream'];

        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $response->headers->set('Content-Type', $mimeType);
        $response->headers->set('Content-Length', (string)strlen($content));
        $response->headers->set(
            'Cache-Control',
            (int)$gallery->visibility === Gallery::VISIBILITY_PUBLIC
                ? 'public, max-age=86400'
                : 'private, max-age=3600',
        );

        return $content;
    }

    public function actionImage($id, $w = null)
    {
        $image = GalleryImage::findOne((int)$id);
        if ($image === null) {
            throw new HttpException(404);
        }

        $gallery = $image->gallery;
        $space = $gallery !== null ? $gallery->getSpace() : null;

        if ($gallery === null
            || $space === null
            || (int)$space->id !== (int)$this->contentContainer->id
            || !$gallery->canView()) {
            throw new HttpException(404);
        }

        $file = $image->file;
        if ($file === null) {
            throw new HttpException(404);
        }

        $width = $w !== null ? min(1600, max(200, (int)$w)) : null;
        [$content, $mimeType] = $width !== null
            ? $this->getImageVariant($file, $width, 'images')
            : [$file->getStore()->getContent(), $file->mime_type ?: 'application/octet-stream'];

        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $response->headers->set('Content-Type', $mimeType);
        $response->headers->set('Content-Length', (string)strlen($content));
        $response->headers->set(
            'Cache-Control',
            (int)$gallery->visibility === Gallery::VISIBILITY_PUBLIC
                ? 'public, max-age=86400'
                : 'private, max-age=3600',
        );

        return $content;
    }

    private function getCoverVariant(File $file, int $width): array
    {
        return $this->getImageVariant($file, $width, 'covers');
    }

    private function getImageVariant(File $file, int $width, string $cacheDirName): array
    {
        $original = $file->getStore()->getContent();
        $fallbackMime = $file->mime_type ?: 'application/octet-stream';

        if (!function_exists('imagecreatefromstring')) {
            return [$original, $fallbackMime];
        }

        $cacheDir = Yii::getAlias('@runtime') . '/gallery_plus/' . $cacheDirName;
        if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0775, true) && !is_dir($cacheDir)) {
            return [$original, $fallbackMime];
        }

        $hash = $file->getHash(8) ?: md5($original);
        $cacheFile = $cacheDir . '/' . $file->id . '_' . $width . '_' . $hash . '.jpg';

        if (is_file($cacheFile) && filesize($cacheFile) > 0) {
            $cached = @file_get_contents($cacheFile);
            if ($cached !== false) {
                return [$cached, 'image/jpeg'];
            }
        }

        $image = @imagecreatefromstring($original);
        if ($image === false) {
            return [$original, $fallbackMime];
        }

        $scaled = @imagescale($image, $width, -1, IMG_BILINEAR_FIXED);
        if ($scaled === false) {
            imagedestroy($image);
            return [$original, $fallbackMime];
        }

        ob_start();
        imagejpeg($scaled, null, 85);
        $thumbnail = ob_get_clean();

        imagedestroy($scaled);
        imagedestroy($image);

        if ($thumbnail === false || $thumbnail === '') {
            return [$original, $fallbackMime];
        }

        @file_put_contents($cacheFile, $thumbnail);

        return [$thumbnail, 'image/jpeg'];
    }

    public function actionView($id)
    {
        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canView()) {
            throw new HttpException(404);
        }

        return $this->render('view', [
            'gallery' => $gallery,
            'space' => $this->contentContainer,
        ]);
    }

    protected function findGallery(int $id): Gallery
    {
        $gallery = Gallery::find()
            ->contentContainer($this->contentContainer)
            ->andWhere(['gallery_plus_gallery.id' => $id])
            ->one();

        if ($gallery === null) {
            throw new HttpException(404);
        }

        return $gallery;
    }

    protected function canCreate(): bool
    {
        $space = $this->contentContainer;

        if (Yii::$app->user->isGuest) {
            return false;
        }

        if ($space->isAdmin()) {
            return true;
        }

        return $space->getPermissionManager()->can(new CreateGallery());
    }

    private function saveImages(Gallery $gallery, array $uploads): void
    {
        if (empty($uploads)) {
            return;
        }

        $maxSort = GalleryImage::find()
            ->where(['gallery_id' => $gallery->id])
            ->max('sort_order');
        $position = $maxSort === null ? 0 : ((int)$maxSort + 1);

        foreach ($uploads as $upload) {
            $image = new GalleryImage([
                'gallery_id' => $gallery->id,
                'sort_order' => $position,
            ]);

            if (!$image->save()) {
                Yii::error($image->getErrors(), 'gallery_plus');
                continue;
            }

            $file = new FileUpload();
            $file->setUploadedFile($upload);
            $file->object_model = GalleryImage::class;
            $file->object_id = $image->id;

            if (!$file->save()) {
                Yii::error($file->getErrors(), 'gallery_plus');
                $image->delete();
                continue;
            }

            if (!$file->getStore()->has()) {
                $file->setStoredFile($upload);
            }

            $dimensions = @getimagesizefromstring($file->getStore()->getContent());

            $image->updateAttributes([
                'file_id' => $file->id,
                'width' => $dimensions[0] ?? null,
                'height' => $dimensions[1] ?? null,
            ]);

            $position++;
        }
    }

    private function removeImages(Gallery $gallery): void
    {
        $ids = array_map('intval', (array)$gallery->removeImages);
        if (empty($ids)) {
            return;
        }

        $images = GalleryImage::find()
            ->where(['gallery_id' => $gallery->id, 'id' => $ids])
            ->all();

        foreach ($images as $image) {
            $image->delete();
        }
    }

    protected function nextSortOrder(Space $space): int
    {
        $minimum = Gallery::find()
            ->contentContainer($space)
            ->min('gallery_plus_gallery.sort_order');

        return $minimum === null ? 0 : ((int)$minimum - 1);
    }

    protected function saveCover(Gallery $model, ?int $oldCoverId = null): void
    {
        if ($model->coverUpload !== null) {
            $file = new FileUpload();
            $file->setUploadedFile($model->coverUpload);
            $file->object_model = Gallery::class;
            $file->object_id = $model->id;

            if (!$file->save()) {
                Yii::error($file->getErrors(), 'gallery_plus');
                return;
            }

            if (!$file->getStore()->has()) {
                $file->setStoredFile($model->coverUpload);
            }

            $dimensions = @getimagesizefromstring($file->getStore()->getContent());

            $model->updateAttributes([
                'cover_file_id' => $file->id,
                'cover_width' => $dimensions[0] ?? null,
                'cover_height' => $dimensions[1] ?? null,
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => Yii::$app->user->id,
            ]);
            $model->content->updateAttributes([
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => Yii::$app->user->id,
            ]);

            if ($oldCoverId !== null && (int)$oldCoverId !== (int)$file->id) {
                $oldFile = File::findOne(['id' => $oldCoverId]);
                if ($oldFile !== null) {
                    $oldFile->delete();
                }
            }

            return;
        }

        if ($model->removeCover && !empty($model->cover_file_id)) {
            $oldFile = File::findOne(['id' => $model->cover_file_id]);
            if ($oldFile !== null) {
                $oldFile->delete();
            }

            $model->updateAttributes([
                'cover_file_id' => null,
                'cover_width' => null,
                'cover_height' => null,
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => Yii::$app->user->id,
            ]);
            $model->content->updateAttributes([
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => Yii::$app->user->id,
            ]);
        }
    }


}
