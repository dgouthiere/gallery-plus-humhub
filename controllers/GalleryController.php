<?php

namespace humhub\modules\gallery_plus\controllers;

use humhub\modules\comment\models\Comment;
use humhub\modules\comment\services\CommentListService;
use humhub\modules\content\components\ContentContainerController;
use humhub\modules\content\models\Content;
use humhub\modules\content\services\ContentTagService;
use humhub\modules\file\models\File;
use humhub\modules\file\models\FileUpload;
use humhub\modules\post\models\Post;
use humhub\modules\gallery_plus\components\ImageBlackWhiteDetector;
use humhub\modules\gallery_plus\components\ImageExif;
use humhub\modules\gallery_plus\components\ImageFormat;
use humhub\modules\gallery_plus\components\ImageRotation;
use humhub\modules\gallery_plus\components\ImageVariant;
use humhub\modules\gallery_plus\Module;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryContributor;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\GalleryImageSearch;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\modules\gallery_plus\models\GalleryProject;
use humhub\modules\gallery_plus\models\GallerySearch;
use humhub\modules\gallery_plus\widgets\GalleryGrid;
use humhub\modules\gallery_plus\widgets\GalleryImageItems;
use humhub\modules\gallery_plus\widgets\ImageGrid;
use humhub\modules\gallery_plus\permissions\CreateGallery;
use humhub\modules\gallery_plus\permissions\ManageAllGalleries;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\helpers\Url;
use yii\web\HttpException;
use yii\web\Response;
use yii\web\UploadedFile;

class GalleryController extends ContentContainerController
{
    private const PAGE_SIZE = 24;
    private const ALL_IMAGES_PAGE_SIZE = 48;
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
        $memberOptions = $search->getDepositingMembers($space, $user);
        $genreTagOptions = GalleryImageTag::getOptions('genre');
        $keywordTagOptions = GalleryImageTag::getOptions('keyword');

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Galeries');

        return $this->render('index', [
            'space' => $space,
            'search' => $search,
            'galleries' => $galleries,
            'isOwner' => $isOwner,
            'filtered' => $search->hasFilters(),
            'hasMore' => !$isOwner && $total > count($galleries),
            'canCreate' => $this->canCreate(),
            'memberOptions' => $memberOptions,
            'genreTagOptions' => $genreTagOptions,
            'keywordTagOptions' => $keywordTagOptions,
            'projectOptions' => GalleryProject::getOptionsForSpace($space, true),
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
        $lastGroupParam = Yii::$app->request->get('lastGroupValue', null);
        if ($lastGroupParam === null || $lastGroupParam === '') {
            $lastGroupParam = Yii::$app->request->get('lastAuthorId', 0);
        }
        $currentGroupValue = (int)$lastGroupParam;

        foreach ($galleries as $gallery) {
            $groupKey = null;
            $groupLabel = '';

            if ($search->group === 'author') {
                $groupKey = (int)$gallery->created_by;
                $groupLabel = GalleryGrid::authorLabel($gallery);
            } elseif ($search->group === 'project') {
                $groupKey = (int)$gallery->project_id;
                $groupLabel = GalleryGrid::projectLabel($gallery);
            }

            if ($groupKey !== null && $groupKey !== $currentGroupValue) {
                $html .= GalleryGrid::renderSection($groupLabel);
                $currentGroupValue = $groupKey;
            }

            $html .= GalleryGrid::renderGalleryItem($gallery, $space, $isOwner, $search->hasFilters());
        }

        return [
            'html' => $html,
            'hasMore' => $hasMore,
            'nextOffset' => $offset + count($galleries),
            'lastGroupValue' => $currentGroupValue,
            'lastAuthorId' => $currentGroupValue,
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
        $model->creatorId = Yii::$app->user->id;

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
            $model->imageUploads = UploadedFile::getInstances($model, 'imageUploads');
            $authorId = $this->resolveUploadAuthorId($model, $space);

            try {
                if ($model->validate()) {
                    $this->applyGalleryCreator($model, $space);
                }

                if (!$model->hasErrors() && $model->save()) {
                    $duplicates = [];
                    $newImageIds = $this->saveImages(
                        $model,
                        $model->imageUploads,
                        false,
                        $authorId,
                        $duplicates,
                        !$this->confirmDuplicateUploads(),
                    );
                    $this->flashDuplicateUploads($duplicates);
                    $this->reorderImages($model, $model->imageOrder, $newImageIds);
                    $this->applyCoverSelection($model, $model->coverToken, $newImageIds);
                    Yii::$app->session->remove(self::CREATE_TOKEN_KEY);

                    return $this->redirect($space->createUrl('/gallery_plus/gallery/view', ['id' => $model->id]));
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

        if (!$model->canManageContent()) {
            throw new HttpException(403);
        }

        $model->creatorId = (int)$model->created_by;

        if ($model->load(Yii::$app->request->post())) {
            $model->imageUploads = UploadedFile::getInstances($model, 'imageUploads');
            $authorId = $this->resolveUploadAuthorId($model, $space);
            $wasDraft = (int)$model->getOldAttribute('visibility') === Gallery::VISIBILITY_DRAFT;

            try {
                if ($model->validate()) {
                    $this->applyGalleryCreator($model, $space);
                }

                if (!$model->hasErrors() && $model->save()) {
                    $publishImages = !$wasDraft
                        && (int)$model->visibility !== Gallery::VISIBILITY_DRAFT
                        && (bool)$model->publish_to_stream;

                    $this->removeImages($model);
                    $duplicates = [];
                    $newImageIds = $this->saveImages(
                        $model,
                        $model->imageUploads,
                        $publishImages,
                        $authorId,
                        $duplicates,
                        !$this->confirmDuplicateUploads(),
                    );
                    $this->flashDuplicateUploads($duplicates);
                    $this->reorderImages($model, $model->imageOrder, $newImageIds);
                    $this->applyCoverSelection($model, $model->coverToken, $newImageIds);

                    if (Yii::$app->request->isAjax) {
                        return $this->asJson(['success' => true]);
                    }

                    if ((int)Yii::$app->request->post('manageReturn', 0) === 1) {
                        return $this->redirect($space->createUrl('/gallery_plus/gallery/manage', array_merge([
                            'id' => $model->id,
                            'tab' => 'informations',
                        ], $this->manageContextParams())));
                    }

                    return $this->redirect($space->createUrl('/gallery_plus/gallery/view', ['id' => $model->id]));
                }
            } catch (\Throwable $e) {
                Yii::error($e, 'gallery_plus');
                $model->addError('title', $e->getMessage());
            }

            if (Yii::$app->request->isAjax) {
                return $this->asJson([
                    'success' => false,
                    'message' => $this->firstModelError($model) ?? Yii::t(
                        'GalleryPlusModule.base',
                        'Impossible d’enregistrer la galerie.',
                    ),
                ]);
            }
        }

        if (Yii::$app->request->isAjax) {
            return $this->renderAjax('edit-modal', [
                'model' => $model,
                'space' => $space,
            ]);
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Modifier la galerie');

        return $this->render('edit', [
            'model' => $model,
            'space' => $space,
        ]);
    }

    private function manageContextParams(): array
    {
        $params = [];

        if ((int)Yii::$app->request->post('gpFullscreen', 0) === 1) {
            $params['gpFullscreen'] = 1;
        }

        if ((string)Yii::$app->request->post('return', '') === 'photos') {
            $params['return'] = 'photos';
        }

        return $params;
    }

    private function firstModelError(\yii\base\Model $model): ?string
    {
        foreach ($model->getErrors() as $errors) {
            $error = reset($errors);

            if (is_string($error) && $error !== '') {
                return $error;
            }
        }

        return null;
    }

    public function actionManage($id, $tab = 'photos')
    {
        $space = $this->contentContainer;
        $gallery = $this->findGallery((int)$id);

        $isOwner = $gallery->isOwner();
        $canManageContent = $gallery->canManageContent();
        $canOperate = $gallery->canOperate();
        $canContribute = $gallery->canContribute();

        if (!$canManageContent && !$canOperate && !$canContribute) {
            throw new HttpException(403);
        }

        $module = Yii::$app->getModule('gallery_plus');
        $boardEnabled = $module instanceof Module && $module->isBoardEnabled($space);

        $allowedTabs = ['photos'];

        if ($canOperate) {
            $allowedTabs[] = 'board';
        }

        if ($canManageContent) {
            $allowedTabs[] = 'informations';
            $allowedTabs[] = 'contributors';
            $allowedTabs[] = 'publication';
            $allowedTabs[] = 'danger';
        }

        if (!in_array($tab, $allowedTabs, true)) {
            $tab = 'photos';
        }

        $images = [];
        $imageCount = 0;
        $hasCover = false;

        if ($tab === 'photos') {
            $images = $gallery->getImages()->with(['creator', 'content', 'file'])->all();
            $imageCount = count($images);
        } elseif ($tab === 'publication') {
            $imageCount = (int)$gallery->getImages()->count();
            $hasCover = $gallery->getDisplayedCoverImage() !== null;
        }

        $pageTitle = $canManageContent
            ? Yii::t('GalleryPlusModule.base', 'Modifier la galerie et/ou ses images')
            : Yii::t('GalleryPlusModule.base', 'Contribuer à la galerie');
        $this->view->title = $pageTitle;
        $this->view->setPageTitle($pageTitle);

        $boardData = null;

        if ($tab === 'board' && $canOperate && $boardEnabled) {
            $boardData = $this->boardViewData($gallery);
        }

        $contributors = [];
        $availableContributorOptions = [];

        if ($tab === 'contributors' && $canManageContent) {
            $contributors = GalleryContributor::find()
                ->where(['gallery_id' => $gallery->id])
                ->with(['user'])
                ->orderBy(['created_at' => SORT_ASC, 'id' => SORT_ASC])
                ->all();

            $existingContributorIds = [];
            foreach ($contributors as $contributor) {
                $existingContributorIds[(int)$contributor->user_id] = true;
            }

            foreach ($gallery->getAuthorOptions() as $memberId => $memberName) {
                $memberId = (int)$memberId;

                if ($memberId !== (int)$gallery->created_by
                    && !isset($existingContributorIds[$memberId])) {
                    $availableContributorOptions[$memberId] = $memberName;
                }
            }
        }

        return $this->render('manage', [
            'gallery' => $gallery,
            'space' => $space,
            'images' => $images,
            'tab' => $tab,
            'isOwner' => $isOwner,
            'canManageContent' => $canManageContent,
            'canOperate' => $canOperate,
            'canContribute' => $canContribute,
            'contributors' => $contributors,
            'availableContributorOptions' => $availableContributorOptions,
            'boardEnabled' => $boardEnabled,
            'boardData' => $boardData,
            'imageCount' => $imageCount,
            'hasCover' => $hasCover,
            'csrf' => Yii::$app->request->csrfToken,
            'csrfParam' => Yii::$app->request->csrfParam,
        ]);
    }

    public function actionAddContributor($id)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canManageContent()) {
            throw new HttpException(403);
        }

        $returnUrl = $this->contentContainer->createUrl('/gallery_plus/gallery/manage', array_merge([
            'id' => $gallery->id,
            'tab' => 'contributors',
        ], $this->manageContextParams()));
        $userId = (int)Yii::$app->request->post('userId', 0);
        $space = $this->contentContainer;
        $member = $userId > 0
            ? User::findOne(['id' => $userId, 'status' => User::STATUS_ENABLED])
            : null;
        $membership = $userId > 0 ? $space->getMembership($userId) : null;

        if ($member === null || $membership === null || !$membership->isMember()) {
            $this->view->error(
                Yii::t('GalleryPlusModule.base', 'Le contributeur sélectionné n’est pas un membre connu de l’espace.'),
            );

            return $this->redirect($returnUrl);
        }

        if ((int)$gallery->created_by === $userId) {
            $this->view->error(
                Yii::t('GalleryPlusModule.base', 'Le propriétaire de la galerie en est déjà responsable.'),
            );

            return $this->redirect($returnUrl);
        }

        if (!GalleryContributor::isContributor((int)$gallery->id, $userId)) {
            $contributor = new GalleryContributor([
                'gallery_id' => (int)$gallery->id,
                'user_id' => $userId,
                'created_by' => (int)Yii::$app->user->id,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            if ($contributor->save()) {
                $this->view->success(
                    Yii::t('GalleryPlusModule.base', 'Le contributeur a été ajouté à la galerie.'),
                );
            } else {
                Yii::error($contributor->getErrors(), 'gallery_plus');
                $this->view->error(
                    Yii::t('GalleryPlusModule.base', 'Impossible d’ajouter ce contributeur.'),
                );
            }
        }

        return $this->redirect($returnUrl);
    }

    public function actionRemoveContributor($id)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canManageContent()) {
            throw new HttpException(403);
        }

        $userId = (int)Yii::$app->request->post('userId', 0);

        if ($userId > 0) {
            GalleryContributor::deleteAll([
                'gallery_id' => (int)$gallery->id,
                'user_id' => $userId,
            ]);
            $this->view->success(
                Yii::t('GalleryPlusModule.base', 'Le contributeur a été retiré de la galerie.'),
            );
        }

        return $this->redirect($this->contentContainer->createUrl('/gallery_plus/gallery/manage', array_merge([
            'id' => $gallery->id,
            'tab' => 'contributors',
        ], $this->manageContextParams())));
    }

    public function actionPublish($id)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canPublish()) {
            throw new HttpException(403);
        }

        $manageUrl = $this->contentContainer->createUrl('/gallery_plus/gallery/manage', [
            'id' => $gallery->id,
            'tab' => 'publication',
        ]);

        if ((int)$gallery->getImages()->count() <= 0 || $gallery->getDisplayedCoverImage() === null) {
            Yii::$app->session->setFlash(
                'error',
                Yii::t(
                    'GalleryPlusModule.base',
                    'Impossible de publier : la galerie est vide ou sans couverture.',
                ),
            );

            return $this->redirect($manageUrl);
        }

        $target = (int)Yii::$app->request->post('target', Gallery::VISIBILITY_MEMBERS);

        if (!in_array($target, [Gallery::VISIBILITY_MEMBERS, Gallery::VISIBILITY_PUBLIC], true)) {
            $target = Gallery::VISIBILITY_MEMBERS;
        }

        $gallery->visibility = $target;
        $gallery->publish_to_stream = (int)Yii::$app->request->post('publish_to_stream', 0) === 1 ? 1 : 0;

        if (!$gallery->save()) {
            Yii::$app->session->setFlash(
                'error',
                $this->firstModelError($gallery)
                    ?? Yii::t('GalleryPlusModule.base', 'Impossible de publier la galerie.'),
            );

            return $this->redirect($manageUrl);
        }

        Yii::$app->session->setFlash(
            'success',
            Yii::t('GalleryPlusModule.base', 'La galerie a été publiée.'),
        );

        return $this->redirect($manageUrl);
    }

    public function actionUnpublish($id)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canPublish()) {
            throw new HttpException(403);
        }

        $gallery->visibility = Gallery::VISIBILITY_DRAFT;

        if ($gallery->save()) {
            Yii::$app->session->setFlash(
                'success',
                Yii::t('GalleryPlusModule.base', 'La galerie est repassée en brouillon.'),
            );
        }

        return $this->redirect($this->contentContainer->createUrl(
            '/gallery_plus/gallery/manage',
            ['id' => $gallery->id, 'tab' => 'publication'],
        ));
    }

    public function actionUpdatePublication($id)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canPublish()) {
            throw new HttpException(403);
        }

        $manageUrl = $this->contentContainer->createUrl('/gallery_plus/gallery/manage', array_merge([
            'id' => $gallery->id,
            'tab' => 'publication',
        ], $this->manageContextParams()));

        $status = (string)Yii::$app->request->post('status', $gallery->isPublished() ? 'published' : 'draft');

        if (!in_array($status, ['draft', 'published'], true)) {
            $status = $gallery->isPublished() ? 'published' : 'draft';
        }

        $isPublished = $status === 'published';
        $wasDraft = !$gallery->isPublished();
        $target = (int)Yii::$app->request->post(
            'publication_visibility',
            $gallery->getPublicationTargetVisibility(),
        );

        if (!in_array($target, [Gallery::VISIBILITY_MEMBERS, Gallery::VISIBILITY_PUBLIC], true)) {
            $target = $gallery->getPublicationTargetVisibility();
        }

        if ($isPublished
            && ((int)$gallery->getImages()->count() <= 0 || $gallery->getDisplayedCoverImage() === null)) {
            Yii::$app->session->setFlash(
                'error',
                Yii::t(
                    'GalleryPlusModule.base',
                    'Impossible de publier : la galerie est vide ou sans couverture.',
                ),
            );

            return $this->redirect($manageUrl);
        }

        $gallery->publication_visibility = $target;
        $gallery->publish_to_stream = (int)Yii::$app->request->post('publish_to_stream', 0) === 1 ? 1 : 0;

        if ($isPublished) {
            $gallery->visibility = $target;
        } else {
            $gallery->visibility = Gallery::VISIBILITY_DRAFT;
        }

        try {
            if (!$gallery->save()) {
                Yii::$app->session->setFlash(
                    'error',
                    $this->firstModelError($gallery)
                        ?? Yii::t('GalleryPlusModule.base', 'Impossible d’enregistrer les paramètres de publication.'),
                );

                return $this->redirect($manageUrl);
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'gallery_plus');
            Yii::$app->session->setFlash(
                'error',
                $this->firstModelError($gallery)
                    ?? Yii::t('GalleryPlusModule.base', 'Impossible d’enregistrer les paramètres de publication.'),
            );

            return $this->redirect($manageUrl);
        }

        if ($isPublished && $wasDraft) {
            $message = Yii::t('GalleryPlusModule.base', 'La galerie a été publiée.');
        } elseif (!$isPublished && !$wasDraft) {
            $message = Yii::t('GalleryPlusModule.base', 'La galerie est repassée en brouillon.');
        } else {
            $message = Yii::t('GalleryPlusModule.base', 'Les paramètres de publication ont été enregistrés.');
        }

        Yii::$app->session->setFlash('success', $message);

        return $this->redirect($manageUrl);
    }

    public function actionUpdatePhotos($id)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);
        $space = $this->contentContainer;

        if (!$gallery->canContribute() && !$gallery->canOperate()) {
            throw new HttpException(403);
        }

        $returnUrl = $space->createUrl('/gallery_plus/gallery/manage', array_merge([
            'id' => $gallery->id,
            'tab' => 'photos',
        ], $this->manageContextParams()));

        $postedGallery = Yii::$app->request->post('Gallery', []);

        if (!is_array($postedGallery)) {
            $postedGallery = [];
        }

        $draftState = $postedGallery['draftState'] ?? '';

        $gallery->removeImages = array_map(
            'intval',
            (array)($postedGallery['removeImages'] ?? []),
        );
        $postedOrder = $postedGallery['imageOrder'] ?? [];
        $gallery->imageOrder = is_array($postedOrder)
            ? $postedOrder
            : (is_string($postedOrder) ? $postedOrder : []);
        $gallery->coverToken = $postedGallery['coverToken'] ?? null;
        $gallery->imageUploads = UploadedFile::getInstances($gallery, 'imageUploads');

        if (!$gallery->canContribute()) {
            $gallery->imageUploads = [];
        }

        if (!$gallery->canOperate()) {
            $gallery->removeImages = $this->filterRemovableImageIds($gallery, $gallery->removeImages);
            $gallery->imageOrder = [];
            $gallery->coverToken = null;
        }

        $authorId = null;

        if (!$this->hasPendingPhotoChanges($gallery, $draftState)) {
            return $this->redirect($returnUrl);
        }

        try {
            if (!empty($gallery->imageUploads) && !$gallery->validate(['imageUploads'])) {
                $uploadErrors = $gallery->getErrors('imageUploads');
                $this->view->error(
                    !empty($uploadErrors)
                        ? implode(' ', $uploadErrors)
                        : Yii::t('GalleryPlusModule.base', 'Impossible d’ajouter ces photos.'),
                );

                return $this->redirect($returnUrl);
            }

            $transaction = Yii::$app->db->beginTransaction();
            $rotationBackups = [];

            try {
                $this->applyPendingDraftState($gallery, $draftState, $rotationBackups);

                $publishImages = (bool)$gallery->publish_to_stream
                    && (int)$gallery->visibility !== Gallery::VISIBILITY_DRAFT;
                $duplicates = [];
                $newImageIds = $this->saveImages(
                    $gallery,
                    $gallery->imageUploads,
                    $publishImages,
                    $authorId,
                    $duplicates,
                    !$this->confirmDuplicateUploads(),
                    $gallery->removeImages,
                );

                if (!empty($gallery->imageUploads) && empty($newImageIds) && empty($duplicates)) {
                    throw new \RuntimeException(
                        Yii::t('GalleryPlusModule.base', 'Aucune photo n’a pu être ajoutée.'),
                    );
                }

                $this->removeImages($gallery);

                if ($gallery->canOperate()) {
                    $this->reorderImages($gallery, $gallery->imageOrder, $newImageIds);
                    $this->applyCoverSelection($gallery, $gallery->coverToken, $newImageIds);
                }

                $gallery->updateAttributes([
                    'updated_at' => date('Y-m-d H:i:s'),
                    'updated_by' => Yii::$app->user->id,
                ]);
                $gallery->content->updateAttributes([
                    'updated_at' => date('Y-m-d H:i:s'),
                    'updated_by' => Yii::$app->user->id,
                ]);

                $transaction->commit();
                $rotationBackups = [];
            } catch (\Throwable $e) {
                if (isset($transaction) && $transaction instanceof \yii\db\Transaction && $transaction->isActive) {
                    $transaction->rollBack();
                }

                $this->restoreRotatedImageContents($rotationBackups);

                throw $e;
            }

            $this->flashDuplicateUploads($duplicates);

            if (empty($duplicates) || !empty($newImageIds)) {
                $this->view->success(
                    Yii::t('GalleryPlusModule.base', 'Les photos ont été mises à jour.'),
                );
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'gallery_plus');
            $message = trim((string)$e->getMessage());
            $isStorageError = strpos(get_class($e), 'League\\Flysystem\\') === 0
                || stripos($message, 'Unable to create a directory') !== false
                || stripos($message, 'Unable to write file') !== false
                || stripos($message, 'Permission denied') !== false;

            if ($isStorageError) {
                $message = Yii::t(
                    'GalleryPlusModule.base',
                    'Impossible d’enregistrer les photos : le dossier de stockage n’est pas accessible en écriture.',
                );
            } elseif ($message === '') {
                $message = Yii::t(
                    'GalleryPlusModule.base',
                    'Une erreur est survenue lors de l’enregistrement des photos.',
                );
            }

            $this->view->error($message);
        }

        return $this->redirect($returnUrl);
    }

    public function actionContribute($id)
    {
        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canContribute()) {
            throw new HttpException(403);
        }

        $returnToManage = Yii::$app->request->get('return') === 'manage';
        $returnUrl = $returnToManage
            ? $this->contentContainer->createUrl('/gallery_plus/gallery/manage', [
                'id' => $gallery->id,
                'tab' => 'photos',
            ])
            : $this->contentContainer->createUrl('/gallery_plus/gallery/view', ['id' => $gallery->id]);

        $module = Yii::$app->getModule('gallery_plus');
        $maxImages = $module instanceof Module ? $module->getMaxImagesPerGallery() : 0;
        $existingCount = (int)GalleryImage::find()->where(['gallery_id' => $gallery->id])->count();
        $remaining = $maxImages > 0 ? max(0, $maxImages - $existingCount) : 0;
        $isFull = $maxImages > 0 && $remaining <= 0;

        if (Yii::$app->request->isPost) {
            if ($isFull) {
                Yii::$app->session->setFlash(
                    'error',
                    Yii::t('GalleryPlusModule.base', 'Cette galerie est pleine.'),
                );

                return $this->redirect($returnUrl);
            }

            $postedGallery = Yii::$app->request->post('Gallery', []);
            $gallery->authorId = is_array($postedGallery) ? ($postedGallery['authorId'] ?? null) : null;
            $gallery->imageUploads = UploadedFile::getInstances($gallery, 'imageUploads');
            $authorId = $this->resolveUploadAuthorId($gallery, $this->contentContainer);

            try {
                if (empty($gallery->imageUploads)) {
                    $gallery->addError(
                        'imageUploads',
                        Yii::t('GalleryPlusModule.base', 'Ajoutez au moins une photo.'),
                    );
                } elseif ($gallery->validate(['imageUploads'])) {
                    $publishImages = (bool)$gallery->publish_to_stream
                        && (int)$gallery->visibility !== Gallery::VISIBILITY_DRAFT;
                    $duplicates = [];
                    $newImageIds = $this->saveImages(
                        $gallery,
                        $gallery->imageUploads,
                        $publishImages,
                        $authorId,
                        $duplicates,
                        !$this->confirmDuplicateUploads(),
                    );
                    $this->flashDuplicateUploads($duplicates);
                    $this->applyCoverSelection($gallery, null, $newImageIds);

                    $gallery->updateAttributes([
                        'updated_at' => date('Y-m-d H:i:s'),
                        'updated_by' => Yii::$app->user->id,
                    ]);
                    $gallery->content->updateAttributes([
                        'updated_at' => date('Y-m-d H:i:s'),
                        'updated_by' => Yii::$app->user->id,
                    ]);

                    return $this->redirect($returnUrl);
                }
            } catch (\Throwable $e) {
                Yii::error($e, 'gallery_plus');
                $gallery->addError('imageUploads', $e->getMessage());
            }
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Ajouter des photos');

        return $this->render('contribute', [
            'gallery' => $gallery,
            'space' => $this->contentContainer,
            'remaining' => $remaining,
            'isFull' => $isFull,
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
            || (!$gallery->canView() && !$gallery->canContribute())) {
            throw new HttpException(404);
        }

        $file = $image->file;
        if ($file === null) {
            throw new HttpException(404);
        }

        // Image requests do not need the session lock once access has been
        // checked. Releasing it lets the browser load several thumbnails in
        // parallel instead of serializing them behind the session file.
        if (Yii::$app->session->isActive) {
            Yii::$app->session->close();
        }

        $width = $w !== null ? min(1600, max(200, (int)$w)) : null;
        $isPublic = (int)$gallery->visibility === Gallery::VISIBILITY_PUBLIC;
        $maxAge = $isPublic ? 86400 : 3600;
        $etag = sprintf(
            '"%s-%s-%s"',
            $file->id,
            $width ?? 'full',
            substr((string)$file->hash_sha1, 0, 12),
        );

        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $response->headers->set('ETag', $etag);
        $response->headers->set('Cache-Control', ($isPublic ? 'public' : 'private') . ', max-age=' . $maxAge);
        $response->headers->set('Expires', gmdate('D, d M Y H:i:s', time() + $maxAge) . ' GMT');

        if (Yii::$app->request->headers->get('If-None-Match') === $etag) {
            $response->setStatusCode(304);
            $response->headers->remove('Content-Type');
            $response->headers->remove('Content-Length');

            return '';
        }

        [$content, $mimeType] = $width !== null
            ? ImageVariant::get($file, $width, 'images')
            : [$file->getStore()->getContent(), $file->mime_type ?: 'application/octet-stream'];

        $response->headers->set('Content-Type', $mimeType);
        $response->headers->set('Content-Length', (string)strlen($content));

        // PHP's session cache limiter adds Pragma/Expires headers that make
        // browsers re-download every thumbnail. Replace them with the values
        // above so the 240px strip is served from the browser cache.
        if (!headers_sent()) {
            header_remove('Pragma');
        }

        return $content;
    }

    private function findBoardGallery(int $id): Gallery
    {
        $gallery = $this->findGallery($id);
        $module = Yii::$app->getModule('gallery_plus');

        if (!$gallery->canOperate()
            || !($module instanceof Module)
            || !$module->isBoardEnabled($this->contentContainer)) {
            throw new HttpException(403);
        }

        return $gallery;
    }

    /**
     * @return array{0: string|null, 1: array|null}
     */
    private function parseBoardLayoutPayload(): array
    {
        $layoutJson = (string)Yii::$app->request->post('layout', '');

        if ($layoutJson === '' || strlen($layoutJson) > Gallery::BOARD_LAYOUT_MAX_BYTES) {
            return [null, null];
        }

        $layout = json_decode($layoutJson, true);

        if (!is_array($layout)
            || !isset($layout['fabric'])
            || !is_array($layout['fabric'])
            || !isset($layout['fabric']['objects'])
            || !is_array($layout['fabric']['objects'])) {
            return [null, null];
        }

        return [$layoutJson, $layout];
    }

    /**
     * @return array<string, mixed>
     */
    private function boardViewData(Gallery $gallery): array
    {
        $imageData = [];

        foreach ($gallery->getImages()->with(['file'])->all() as $image) {
            if ($image->file === null) {
                continue;
            }

            $imageData[] = $this->boardImageData($image);
        }

        $boardLayout = null;

        if (!empty($gallery->board_layout)) {
            $decoded = json_decode($gallery->board_layout, true);

            if (is_array($decoded)) {
                $boardLayout = $decoded;
            }
        }

        return [
            'gallery' => $gallery,
            'space' => $this->contentContainer,
            'imageData' => $imageData,
            'boardLayout' => $boardLayout,
            'saveUrl' => $this->contentContainer->createUrl(
                '/gallery_plus/gallery/save-board',
                ['id' => $gallery->id],
            ),
            'exportUrl' => $this->contentContainer->createUrl(
                '/gallery_plus/gallery/export-board',
                ['id' => $gallery->id],
            ),
            'resetUrl' => $this->contentContainer->createUrl(
                '/gallery_plus/gallery/reset-board',
                ['id' => $gallery->id],
            ),
            'galleryUrl' => $this->contentContainer->createUrl(
                '/gallery_plus/gallery/view',
                ['id' => $gallery->id],
            ),
            'csrf' => Yii::$app->request->csrfToken,
            'csrfParam' => Yii::$app->request->csrfParam,
        ];
    }

    public function actionBoard($id)
    {
        $gallery = $this->findBoardGallery((int)$id);

        if (!Yii::$app->request->isAjax && !Yii::$app->request->get('full')) {
            return $this->redirect($this->contentContainer->createUrl(
                '/gallery_plus/gallery/manage',
                [
                    'id' => $gallery->id,
                    'tab' => 'board',
                ],
            ));
        }

        $this->layout = '@humhub/views/layouts/main';
        $this->view->title = Yii::t('GalleryPlusModule.base', 'Planche à dessin');

        return $this->render('board', array_merge($this->boardViewData($gallery), [
            'overlay' => false,
        ]));
    }

    public function actionBoardOverlay($id)
    {
        $gallery = $this->findBoardGallery((int)$id);

        return $this->renderAjax('board', array_merge($this->boardViewData($gallery), [
            'overlay' => true,
        ]));
    }

    public function actionSaveBoard($id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findBoardGallery((int)$id);

        [$layoutJson] = $this->parseBoardLayoutPayload();

        if ($layoutJson === null) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'La disposition de la planche est invalide.'),
            ];
        }

        $gallery->updateAttributes(['board_layout' => $layoutJson]);

        return [
            'success' => true,
            'message' => Yii::t('GalleryPlusModule.base', 'La planche a été enregistrée.'),
        ];
    }

    public function actionExportBoard($id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findBoardGallery((int)$id);
        $module = Yii::$app->getModule('gallery_plus');

        if (!($module instanceof Module)) {
            throw new HttpException(403);
        }

        [$layoutJson] = $this->parseBoardLayoutPayload();

        if ($layoutJson === null) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'La disposition de la planche est invalide.'),
            ];
        }

        $upload = UploadedFile::getInstanceByName('image');

        if ($upload === null) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'Aucune image de planche n’a été reçue.'),
            ];
        }

        $imageInfo = $upload->tempName !== '' ? @getimagesize($upload->tempName) : false;

        if ($imageInfo === false || ($imageInfo[2] ?? null) !== IMAGETYPE_JPEG) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'Le format de la planche doit être JPEG.'),
            ];
        }

        if ((int)$upload->size > $module->getCoverMaxSizeBytes()) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'L’image de la planche est trop volumineuse.'),
            ];
        }

        $publish = (bool)$gallery->publish_to_stream
            && (int)$gallery->visibility !== Gallery::VISIBILITY_DRAFT;
        $duplicates = [];
        $newImageIds = $this->saveImages($gallery, [$upload], $publish, null, $duplicates, false);

        if (empty($newImageIds)) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'Impossible d’ajouter la planche à la galerie.'),
            ];
        }

        $gallery->updateAttributes(['board_layout' => $layoutJson]);

        $imageId = (int)reset($newImageIds);
        $image = GalleryImage::findOne($imageId);

        if ($image !== null) {
            $image->updateAttributes(['is_board_export' => 1]);
        }

        return [
            'success' => true,
            'message' => Yii::t(
                'GalleryPlusModule.base',
                'La planche a été enregistrée et exportée vers la galerie.',
            ),
            'image' => $image !== null ? $this->boardImageData($image) : null,
        ];
    }

    private function boardImageData(GalleryImage $image): array
    {
        $ratio = $image->getRatio();
        $originalWidth = (int)$image->width;
        $originalHeight = (int)$image->height;
        $previewWidth = $originalWidth > 0 ? min(1600, $originalWidth) : 1600;
        $previewHeight = $ratio > 0 ? (int)round($previewWidth / $ratio) : $previewWidth;
        $sources = [];

        foreach ([240, 800, 1600, 2400, 3200] as $sourceWidth) {
            if ($originalWidth > 0 && $sourceWidth >= $originalWidth) {
                continue;
            }

            $sources[] = [
                'width' => $sourceWidth,
                'url' => $image->getThumbUrl($sourceWidth),
            ];
        }

        $sources[] = [
            'width' => $originalWidth > 0 ? $originalWidth : $previewWidth,
            'url' => $image->getFullUrl(),
            'full' => true,
        ];

        return [
            'id' => (int)$image->id,
            'title' => $image->getDisplayName(),
            'thumb' => $image->getThumbUrl(240),
            'preview' => $originalWidth > 0 && $originalWidth <= 1600
                ? $image->getFullUrl()
                : $image->getThumbUrl($previewWidth),
            'url' => $image->getFullUrl(),
            'ratio' => $ratio,
            'width' => $originalWidth,
            'height' => $originalHeight,
            'previewWidth' => $previewWidth,
            'previewHeight' => $previewHeight,
            'sources' => $sources,
        ];
    }

    public function actionResetBoard($id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findBoardGallery((int)$id);

        $gallery->updateAttributes(['board_layout' => null]);

        return [
            'success' => true,
            'message' => Yii::t('GalleryPlusModule.base', 'La planche a été réinitialisée.'),
        ];
    }

    public function actionView($id)
    {
        $space = $this->contentContainer;
        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canView()) {
            throw new HttpException(404);
        }

        $search = new GalleryImageSearch();
        $search->load(Yii::$app->request->get());

        if (!in_array($search->group, ['none', 'author'], true)) {
            $search->group = 'none';
        }

        // Keep URLs using the original members[] parameter working.
        if (empty($search->normalizedMemberIds())) {
            $legacyMembers = (array)Yii::$app->request->get('members', []);
            if (!empty($legacyMembers)) {
                $search->memberIds = $legacyMembers;
            }
        }

        $search->memberIds = $search->normalizedMemberIds();
        $search->genreTagIds = $search->normalizedGenreTagIds();
        $selectedMemberIds = $search->memberIds;

        $imagesQuery = $search->buildQuery($gallery);
        $imagesQuery->with(['creator', 'content', 'file']);
        $initialImageId = (int)Yii::$app->request->get('image', 0);
        $module = Yii::$app->getModule('gallery_plus');

        return $this->render('view', [
            'gallery' => $gallery,
            'space' => $this->contentContainer,
            'images' => $imagesQuery->all(),
            'search' => $search,
            'filtered' => $search->hasFilters(),
            'initialImageId' => $initialImageId,
            'boardEnabled' => $module instanceof Module && $module->isBoardEnabled($this->contentContainer),
            'memberOptions' => GallerySearch::getMemberOptions($gallery->getDepositorIds()),
            'selectedMemberIds' => $selectedMemberIds,
            'genreTagOptions' => GalleryImageTag::getOptions('genre'),
            'keywordTagOptions' => GalleryImageTag::getOptions('keyword'),
            'projectOptions' => GalleryProject::getOptionsForSpace($space, true),
            'csrf' => Yii::$app->request->csrfToken,
            'csrfParam' => Yii::$app->request->csrfParam,
        ]);
    }

    public function actionAllImages()
    {
        $space = $this->contentContainer;
        $user = Yii::$app->user->identity;
        $search = new GalleryImageSearch();
        $search->load(Yii::$app->request->get());

        $galleryIds = $this->accessibleGalleryIds($space, $user);
        $rows = $search->fetchAllPhotosPage($space, $galleryIds, 0, self::ALL_IMAGES_PAGE_SIZE + 1);
        $hasMore = count($rows) > self::ALL_IMAGES_PAGE_SIZE;

        if ($hasMore) {
            array_pop($rows);
        }

        [$entries, $galleryImages] = $this->buildAllPhotoEntries($rows);
        GalleryImage::preloadTags($galleryImages);
        $imageItems = GalleryImageItems::buildPhotoEntries($entries, $space, null, $search->group);
        $lastGroupValue = $this->lastPhotoGroupValue($rows, $search->group);

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Toutes les photos');

        return $this->render('all-images', [
            'space' => $space,
            'search' => $search,
            'images' => $galleryImages,
            'imageItems' => $imageItems,
            'lastGroupValue' => $lastGroupValue,
            'lastAuthorId' => $lastGroupValue,
            'memberOptions' => $this->imageMemberOptions($galleryIds, $space),
            'genreTagOptions' => GalleryImageTag::getOptions('genre'),
            'keywordTagOptions' => GalleryImageTag::getOptions('keyword'),
            'projectOptions' => GalleryProject::getOptionsForSpace($space, true),
            'filtered' => $search->hasFilters(),
            'hasMore' => $hasMore,
            'nextOffset' => count($rows),
            'csrf' => Yii::$app->request->csrfToken,
            'csrfParam' => Yii::$app->request->csrfParam,
        ]);
    }

    public function actionAllImagesPage()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $space = $this->contentContainer;
        $user = Yii::$app->user->identity;
        $search = new GalleryImageSearch();
        $search->load(Yii::$app->request->get());
        $offset = max(0, (int)Yii::$app->request->get('offset', 0));

        $galleryIds = $this->accessibleGalleryIds($space, $user);
        $rows = $search->fetchAllPhotosPage($space, $galleryIds, $offset, self::ALL_IMAGES_PAGE_SIZE + 1);
        $hasMore = count($rows) > self::ALL_IMAGES_PAGE_SIZE;

        if ($hasMore) {
            array_pop($rows);
        }

        [$entries, $galleryImages] = $this->buildAllPhotoEntries($rows);
        GalleryImage::preloadTags($galleryImages);

        $lastGroupParam = Yii::$app->request->get('lastGroupValue', null);
        if ($lastGroupParam === null || $lastGroupParam === '') {
            $lastGroupParam = Yii::$app->request->get('lastAuthorId', null);
        }
        $lastGroupValue = $lastGroupParam !== null && $lastGroupParam !== ''
            ? (int)$lastGroupParam
            : null;
        $lastGroupKey = $lastGroupValue !== null && $search->group !== 'none'
            ? $search->group . ':' . $lastGroupValue
            : null;
        $items = GalleryImageItems::buildPhotoEntries($entries, $space, $lastGroupKey, $search->group);

        $html = '';

        foreach ($items as $item) {
            $html .= ImageGrid::renderItem($item, false, true);
        }

        $nextLastGroupValue = $this->lastPhotoGroupValue($rows, $search->group);

        return [
            'html' => $html,
            'hasMore' => $hasMore,
            'nextOffset' => $offset + count($rows),
            'lastGroupValue' => $nextLastGroupValue,
            'lastAuthorId' => $nextLastGroupValue,
        ];
    }

    /**
     * @return int[]
     */
    private function accessibleGalleryIds(Space $space, ?User $user): array
    {
        $search = new GallerySearch();
        $query = $search->buildQuery($space, $user);

        return array_map('intval', (clone $query)->select('gallery_plus_gallery.id')->column());
    }

    /**
     * Hydrate the ordered photo rows returned by GalleryImageSearch.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array{0: array<int, array<string, mixed>>, 1: GalleryImage[]}
     */
    private function buildAllPhotoEntries(array $rows): array
    {
        $galleryImageIds = [];
        $fileIds = [];
        $postIds = [];
        $contentIds = [];
        $commentIds = [];

        foreach ($rows as $row) {
            if (($row['source'] ?? '') === 'gallery') {
                $galleryImageIds[] = (int)$row['source_id'];
            } elseif (in_array($row['source'] ?? '', ['stream', 'comment'], true)) {
                $fileIds[] = (int)$row['source_id'];
                $postIds[] = (int)($row['post_id'] ?? 0);
                $contentIds[] = (int)($row['content_id'] ?? 0);
                $commentIds[] = (int)($row['comment_id'] ?? 0);
            }
        }

        $galleryImageIds = array_values(array_unique(array_filter($galleryImageIds)));
        $fileIds = array_values(array_unique(array_filter($fileIds)));
        $postIds = array_values(array_unique(array_filter($postIds)));
        $contentIds = array_values(array_unique(array_filter($contentIds)));
        $commentIds = array_values(array_unique(array_filter($commentIds)));

        $galleryImages = empty($galleryImageIds)
            ? []
            : GalleryImage::find()
                ->with(['creator.profile', 'content', 'file', 'gallery.project'])
                ->where(['id' => $galleryImageIds])
                ->indexBy('id')
                ->all();
        $files = empty($fileIds)
            ? []
            : File::find()->where(['id' => $fileIds])->indexBy('id')->all();
        $posts = empty($postIds)
            ? []
            : Post::find()->where(['id' => $postIds])->indexBy('id')->all();
        $contents = empty($contentIds)
            ? []
            : Content::find()
                ->with(['createdBy.profile'])
                ->where(['id' => $contentIds])
                ->indexBy('id')
                ->all();
        $comments = empty($commentIds)
            ? []
            : Comment::find()
                ->with(['createdBy.profile'])
                ->where(['id' => $commentIds])
                ->indexBy('id')
                ->all();

        $entries = [];

        foreach ($rows as $row) {
            if (($row['source'] ?? '') === 'gallery') {
                $image = $galleryImages[(int)$row['source_id']] ?? null;

                if ($image !== null) {
                    $entries[] = ['type' => 'gallery', 'image' => $image];
                }
            } elseif (in_array($row['source'] ?? '', ['stream', 'comment'], true)) {
                $file = $files[(int)$row['source_id']] ?? null;
                $content = $contents[(int)($row['content_id'] ?? 0)] ?? null;
                $post = $posts[(int)($row['post_id'] ?? 0)] ?? null;
                $comment = $comments[(int)($row['comment_id'] ?? 0)] ?? null;

                if ($file !== null && $content !== null) {
                    $entries[] = [
                        'type' => 'stream',
                        'file' => $file,
                        'content' => $content,
                        'post' => $post,
                        'comment' => $comment,
                        'gallery_id' => (int)($row['gallery_id'] ?? 0),
                        'gallery_title' => (string)($row['gallery_title'] ?? ''),
                        'project_id' => (int)($row['project_id'] ?? 0),
                        'project_name' => (string)($row['project_name'] ?? ''),
                        'project_state' => isset($row['project_state']) ? (int)$row['project_state'] : null,
                    ];
                }
            }
        }

        return [$entries, array_values($galleryImages)];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function lastPhotoGroupValue(array $rows, string $group): int
    {
        if (empty($rows) || $group === 'none') {
            return 0;
        }

        $last = $rows[count($rows) - 1];

        if ($group === 'author') {
            return (int)($last['created_by'] ?? 0);
        }

        if ($group === 'project') {
            return (int)($last['project_id'] ?? 0);
        }

        return (int)($last['gallery_id'] ?? 0);
    }

    /**
     * @param int[] $galleryIds
     * @return array<int, string>
     */
    private function imageMemberOptions(array $galleryIds, Space $space): array
    {
        $memberIds = [];

        if (!empty($galleryIds)) {
            $memberIds = GalleryImage::find()
                ->select('created_by')
                ->where(['gallery_id' => $galleryIds])
                ->andWhere(['not', ['created_by' => null]])
                ->distinct()
                ->column();
        }

        $readablePosts = Post::find()
            ->contentContainer($space)
            ->readable()
            ->select('post.id');
        $streamMemberIds = (new Query())
            ->select('content.created_by')
            ->from(['file' => File::tableName()])
            ->innerJoin(['content' => Content::tableName()], 'content.id = file.content_id')
            ->innerJoin(['post' => Post::tableName()], 'post.id = content.object_id')
            ->where([
                'file.object_model' => Post::class,
                'content.object_model' => Post::class,
                'content.state' => Content::STATE_PUBLISHED,
                'content.stream_channel' => Content::STREAM_CHANNEL_DEFAULT,
                'content.archived' => 0,
                'file.state' => File::STATE_PUBLISHED,
            ])
            ->andWhere(['in', 'content.object_id', $readablePosts])
            ->andWhere(['like', 'file.mime_type', 'image/'])
            ->andWhere('(file.show_in_stream = 1 OR POSITION(file.guid IN post.message) > 0)')
            ->andWhere(['not', ['content.created_by' => null]])
            ->distinct()
            ->column();

        $commentReadablePosts = Post::find()
            ->contentContainer($space)
            ->readable()
            ->select('post.id');
        $commentGalleryImages = (new Query())
            ->select('gallery_plus_image.id')
            ->from(['gallery_plus_image' => GalleryImage::tableName()])
            ->where(['gallery_plus_image.gallery_id' => $galleryIds]);
        $commentMemberIds = (new Query())
            ->select('stream_comment.created_by')
            ->from(['file' => File::tableName()])
            ->innerJoin(['stream_comment' => Comment::tableName()], 'stream_comment.id = file.object_id')
            ->innerJoin(['parent_content' => Content::tableName()], 'parent_content.id = stream_comment.content_id')
            ->where([
                'file.object_model' => Comment::class,
                'file.state' => File::STATE_PUBLISHED,
                'parent_content.contentcontainer_id' => $space->contentContainerRecord->id,
                'parent_content.state' => Content::STATE_PUBLISHED,
                'parent_content.stream_channel' => Content::STREAM_CHANNEL_DEFAULT,
                'parent_content.archived' => 0,
            ])
            ->andWhere([
                'or',
                [
                    'and',
                    ['parent_content.object_model' => Post::class],
                    ['in', 'parent_content.object_id', $commentReadablePosts],
                ],
                [
                    'and',
                    ['parent_content.object_model' => GalleryImage::class],
                    ['in', 'parent_content.object_id', $commentGalleryImages],
                ],
            ])
            ->andWhere(['like', 'file.mime_type', 'image/'])
            ->andWhere('(file.show_in_stream = 1 OR POSITION(file.guid IN stream_comment.message) > 0)')
            ->andWhere(['not', ['stream_comment.created_by' => null]])
            ->distinct()
            ->column();

        $memberIds = array_values(array_unique(array_filter(array_merge(
            (array)$memberIds,
            (array)$streamMemberIds,
            (array)$commentMemberIds,
        ))));

        return GallerySearch::getMemberOptions($memberIds);
    }

    public function actionReorderImages($id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canOperate()) {
            throw new HttpException(403);
        }

        $order = Yii::$app->request->post('order', []);

        if (!is_array($order)) {
            $order = [];
        }

        $gallery->reorderImages($order);

        return ['success' => true];
    }

    public function actionSetCover($id, $imageId)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canOperate()) {
            throw new HttpException(403);
        }

        $image = GalleryImage::findOne([
            'id' => (int)$imageId,
            'gallery_id' => $gallery->id,
        ]);

        if ($image === null) {
            throw new HttpException(404);
        }

        $gallery->setCoverImage((int)$image->id);

        $returnUrl = (string)Yii::$app->request->get('returnUrl', '');

        if ($returnUrl !== '' && Url::isRelative($returnUrl)) {
            return $this->redirect($returnUrl);
        }

        return $this->redirect($this->contentContainer->createUrl(
            '/gallery_plus/gallery/view',
            ['id' => $gallery->id],
        ));
    }

    public function actionDeleteImage($id)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $image = GalleryImage::findOne((int)$id);

        if ($image === null) {
            throw new HttpException(404);
        }

        $gallery = $image->gallery;
        $space = $gallery !== null ? $gallery->getSpace() : null;

        if ($gallery === null
            || $space === null
            || (int)$space->id !== (int)$this->contentContainer->id
            || !$image->canDeleteImage(null, $gallery)) {
            throw new HttpException(404);
        }

        $wasCover = (int)$gallery->cover_image_id === (int)$image->id;
        $deleted = false;

        try {
            $deleted = $image->delete() !== false;
        } catch (\Throwable $e) {
            Yii::error($e, 'gallery_plus');
        }

        if (!$deleted) {
            Yii::$app->session->setFlash(
                'error',
                Yii::t('GalleryPlusModule.base', 'Impossible de supprimer cette image.'),
            );

            return $this->redirect($space->createUrl('/gallery_plus/gallery/view', ['id' => $gallery->id]));
        }

        if ($wasCover) {
            $gallery->setCoverImage(null);
        }

        $now = date('Y-m-d H:i:s');
        $userId = Yii::$app->user->id;
        $gallery->updateAttributes(['updated_at' => $now, 'updated_by' => $userId]);

        if ($gallery->content !== null) {
            $gallery->content->updateAttributes(['updated_at' => $now, 'updated_by' => $userId]);
        }

        $returnUrl = (string)Yii::$app->request->get('returnUrl', '');

        if ($returnUrl !== '' && Url::isRelative($returnUrl)) {
            return $this->redirect($returnUrl);
        }

        return $this->redirect($space->createUrl('/gallery_plus/gallery/view', ['id' => $gallery->id]));
    }

    public function actionImageExif($id)
    {
        $image = GalleryImage::findOne((int)$id);

        if ($image === null
            || $image->gallery === null
            || (!$image->gallery->canView() && !$image->gallery->canContribute())) {
            throw new HttpException(404);
        }

        return $this->renderAjax('image-exif', [
            'displayName' => $image->getDisplayName(),
            'groups' => ImageExif::getGroups($image),
        ]);
    }

    public function actionFileExif($id)
    {
        $space = $this->contentContainer;
        $file = File::findOne((int)$id);

        if ($file === null || !$this->canViewImageFile($file, $space)) {
            throw new HttpException(404);
        }

        $displayName = trim((string)$file->file_name);

        if ($displayName === '') {
            $displayName = Yii::t('GalleryPlusModule.base', 'Image');
        }

        return $this->renderAjax('image-exif', [
            'displayName' => $displayName,
            'groups' => ImageExif::getGroupsForFile($file),
        ]);
    }

    /**
     * Checks that a stream/comment image file belongs to readable content
     * in the current space before exposing its EXIF metadata.
     */
    private function canViewImageFile(File $file, Space $space): bool
    {
        if ((int)$file->state !== File::STATE_PUBLISHED
            || stripos((string)$file->mime_type, 'image/') !== 0) {
            return false;
        }

        $contentContainerId = $space->contentContainerRecord !== null
            ? (int)$space->contentContainerRecord->id
            : 0;

        if ($contentContainerId <= 0) {
            return false;
        }

        $user = Yii::$app->user->identity;
        $readablePosts = Post::find()
            ->contentContainer($space)
            ->readable()
            ->select('post.id');

        if ($file->object_model === Post::class) {
            return (new Query())
                ->from(['file' => File::tableName()])
                ->innerJoin(['post_content' => Content::tableName()], 'post_content.id = file.content_id')
                ->innerJoin(['post' => Post::tableName()], 'post.id = post_content.object_id')
                ->where([
                    'file.id' => (int)$file->id,
                    'file.object_model' => Post::class,
                    'file.state' => File::STATE_PUBLISHED,
                    'post_content.object_model' => Post::class,
                    'post_content.state' => Content::STATE_PUBLISHED,
                    'post_content.stream_channel' => Content::STREAM_CHANNEL_DEFAULT,
                    'post_content.archived' => 0,
                    'post_content.contentcontainer_id' => $contentContainerId,
                ])
                ->andWhere(['like', 'file.mime_type', 'image/'])
                ->andWhere(new Expression(
                    '(file.show_in_stream = 1 OR POSITION(file.guid IN post.message) > 0)',
                ))
                ->andWhere(['in', 'post.id', $readablePosts])
                ->exists();
        }

        if ($file->object_model === Comment::class) {
            $accessibleGalleryImages = (new Query())
                ->select('gallery_plus_image.id')
                ->from(['gallery_plus_image' => GalleryImage::tableName()])
                ->where(['gallery_plus_image.gallery_id' => $this->accessibleGalleryIds($space, $user)]);

            return (new Query())
                ->from(['file' => File::tableName()])
                ->innerJoin(['stream_comment' => Comment::tableName()], 'stream_comment.id = file.object_id')
                ->innerJoin(['parent_content' => Content::tableName()], 'parent_content.id = stream_comment.content_id')
                ->where([
                    'file.id' => (int)$file->id,
                    'file.object_model' => Comment::class,
                    'file.state' => File::STATE_PUBLISHED,
                    'parent_content.state' => Content::STATE_PUBLISHED,
                    'parent_content.stream_channel' => Content::STREAM_CHANNEL_DEFAULT,
                    'parent_content.archived' => 0,
                    'parent_content.contentcontainer_id' => $contentContainerId,
                ])
                ->andWhere(['like', 'file.mime_type', 'image/'])
                ->andWhere(new Expression(
                    '(file.show_in_stream = 1 OR POSITION(file.guid IN stream_comment.message) > 0)',
                ))
                ->andWhere([
                    'or',
                    [
                        'and',
                        ['parent_content.object_model' => Post::class],
                        ['in', 'parent_content.object_id', $readablePosts],
                    ],
                    [
                        'and',
                        ['parent_content.object_model' => GalleryImage::class],
                        ['in', 'parent_content.object_id', $accessibleGalleryImages],
                    ],
                ])
                ->exists();
        }

        return false;
    }

    public function actionImageTags($id)
    {
        $image = GalleryImage::findOne((int)$id);

        if ($image === null || $image->gallery === null) {
            throw new HttpException(404);
        }

        if (!$image->canEditImage()) {
            throw new HttpException(403);
        }

        $gallery = $image->gallery;
        $tags = GalleryImageTag::findByCategory('genre')->with('addition')->all();
        $authorOptions = $gallery->getAuthorOptions();

        if ($image->created_by && !isset($authorOptions[(int)$image->created_by])) {
            $creator = $image->creator;

            if ($creator !== null) {
                $authorOptions[(int)$creator->id] = $creator->displayName;
            }
        }

        $canManageAuthor = $image->canManageAuthor();

        if (Yii::$app->request->isPost) {
            $oldTitle = (string)$image->title;
            $oldDescription = (string)$image->description;
            $oldAuthorId = (int)$image->created_by;

            $image->load(Yii::$app->request->post());

            if (!$image->validate(['title', 'description'])) {
                if (Yii::$app->request->isAjax) {
                    return $this->asJson([
                        'success' => false,
                        'message' => $image->getFirstError('title')
                            ?: $image->getFirstError('description')
                            ?: Yii::t('GalleryPlusModule.base', 'Impossible d’enregistrer l’image.'),
                    ]);
                }

                throw new HttpException(422, $image->getFirstError('title'));
            }

            $rotation = (int)Yii::$app->request->post('rotation', 0);
            $rotated = false;

            if ($rotation !== 0) {
                if (!in_array($rotation, [90, 180, 270], true)) {
                    $message = Yii::t('GalleryPlusModule.base', 'Rotation invalide.');

                    if (Yii::$app->request->isAjax) {
                        return $this->asJson(['success' => false, 'message' => $message]);
                    }

                    throw new HttpException(422, $message);
                }

                $file = $image->file;

                if ($file === null) {
                    $message = Yii::t('GalleryPlusModule.base', 'Fichier image introuvable.');

                    if (Yii::$app->request->isAjax) {
                        return $this->asJson(['success' => false, 'message' => $message]);
                    }

                    throw new HttpException(404, $message);
                }

                try {
                    $currentContent = $file->getStore()->getContent();
                    $result = ImageRotation::rotateContent($currentContent, $rotation);
                    $file->setStoredFileContent($result['content']);
                    $image->updateAttributes([
                        'width' => (int)$result['width'],
                        'height' => (int)$result['height'],
                        'format' => ImageFormat::classify((int)$result['width'], (int)$result['height']),
                    ]);
                    $rotated = true;
                } catch (\Throwable $e) {
                    $message = trim($e->getMessage()) !== ''
                        ? $e->getMessage()
                        : Yii::t('GalleryPlusModule.base', 'Impossible de pivoter cette image.');

                    if (Yii::$app->request->isAjax) {
                        return $this->asJson(['success' => false, 'message' => $message]);
                    }

                    throw new HttpException(422, $message);
                }
            }

            $profileChanged = $rotated
                || $oldTitle !== (string)$image->title
                || $oldDescription !== (string)$image->description;

            if ($profileChanged) {
                $image->updateAttributes([
                    'title' => (string)$image->title,
                    'description' => (string)$image->description,
                ]);
            }

            $authorChanged = false;
            $authorId = (int)Yii::$app->request->post('authorId', 0);

            if ($canManageAuthor && $authorId > 0 && $authorId !== $oldAuthorId) {
                if (!isset($authorOptions[$authorId])) {
                    $message = Yii::t('GalleryPlusModule.base', 'L’auteur sélectionné n’est pas un membre connu.');

                    if (Yii::$app->request->isAjax) {
                        return $this->asJson(['success' => false, 'message' => $message]);
                    }

                    throw new HttpException(422, $message);
                }

                $image->updateAttributes(['created_by' => $authorId]);
                $image->content->updateAttributes(['created_by' => $authorId]);
                $authorChanged = true;
            }

            $tagIds = array_map('intval', (array)Yii::$app->request->post('tagIds', []));
            $tagIds = array_values(array_unique(array_filter($tagIds)));

            $selectedTags = empty($tagIds)
                ? []
                : GalleryImageTag::findByCategory('genre')->andWhere(['content_tag.id' => $tagIds])->all();

            $keywordNames = (array)Yii::$app->request->post('keywords', []);
            $selectedTags = array_merge($selectedTags, $this->resolveKeywordTags($keywordNames));

            $content = $image->content;
            if ($content === null) {
                throw new HttpException(404);
            }

            GalleryImageTag::deleteContentRelations($content);
            (new ContentTagService($content))->addTags($selectedTags);

            $isBlackWhite = (bool)Yii::$app->request->post('isBlackWhite', false);
            $image->updateAttributes(['is_black_white' => $isBlackWhite ? 1 : 0]);
            $image->refresh();
            $image->setTagList($selectedTags);

            $profileChanged = $profileChanged || $authorChanged;

            if (Yii::$app->request->isAjax) {
                return $this->asJson([
                    'success' => true,
                    'html' => $image->getInfoBadgesHtml(),
                    'profileChanged' => $profileChanged,
                ]);
            }

            return $this->redirect($this->contentContainer->createUrl(
                '/gallery_plus/gallery/view',
                ['id' => $image->gallery_id],
            ));
        }

        return $this->renderAjax('image-tags', [
            'image' => $image,
            'draftMode' => (string)Yii::$app->request->get('mode') === 'manage',
            'tags' => $tags,
            'selectedTagIds' => $image->getTagIdsByCategory('genre'),
            'keywordTags' => $image->getTagsByCategory('keyword'),
            'canManageAuthor' => $canManageAuthor,
            'authorOptions' => $authorOptions,
            'suggestionsUrl' => $this->contentContainer->createUrl('/gallery_plus/gallery/tag-suggestions'),
            'tagsUrl' => $this->contentContainer->createUrl(
                '/gallery_plus/gallery/image-tags',
                ['id' => $image->id],
            ),
        ]);
    }

    public function actionBulkImageTagsForm($id)
    {
        $gallery = $this->findGallery((int)$id);
        $isOwner = $gallery->canManageContent();
        $canOperate = $gallery->canOperate();
        $canContribute = $gallery->canContribute();

        if (!$isOwner && !$canOperate && !$canContribute) {
            throw new HttpException(403);
        }

        return $this->renderAjax('image-bulk-tags', [
            'draftMode' => (string)Yii::$app->request->get('mode') === 'manage',
            'tags' => GalleryImageTag::findByCategory('genre')->with('addition')->all(),
            'suggestionsUrl' => $this->contentContainer->createUrl('/gallery_plus/gallery/tag-suggestions'),
            'tagsUrl' => $this->contentContainer->createUrl(
                '/gallery_plus/gallery/bulk-image-tags',
                ['id' => $gallery->id],
            ),
        ]);
    }

    public function actionBulkImageTags($id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);
        $isOwner = $gallery->canManageContent();
        $canOperate = $gallery->canOperate();
        $canContribute = $gallery->canContribute();

        if (!$isOwner && !$canOperate && !$canContribute) {
            throw new HttpException(403);
        }

        $imageIds = array_map('intval', (array)Yii::$app->request->post('imageIds', []));
        $imageIds = array_values(array_unique(array_filter($imageIds, static function (int $imageId): bool {
            return $imageId > 0;
        })));

        if (empty($imageIds)) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'Aucune image sélectionnée.'),
            ];
        }

        $tagIds = array_map('intval', (array)Yii::$app->request->post('tagIds', []));
        $tagIds = array_values(array_unique(array_filter($tagIds, static function (int $tagId): bool {
            return $tagId > 0;
        })));

        $selectedTags = empty($tagIds)
            ? []
            : GalleryImageTag::findByCategory('genre')->andWhere(['content_tag.id' => $tagIds])->all();
        $keywordNames = (array)Yii::$app->request->post('keywords', []);
        $selectedTags = array_merge($selectedTags, $this->resolveKeywordTags($keywordNames));

        $uniqueTags = [];
        foreach ($selectedTags as $tag) {
            $uniqueTags[(int)$tag->id] = $tag;
        }
        $selectedTags = array_values($uniqueTags);

        if (empty($selectedTags)) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'Sélectionnez au moins un tag.'),
            ];
        }

        $images = GalleryImage::find()
            ->where(['gallery_id' => $gallery->id, 'id' => $imageIds])
            ->with('content')
            ->all();

        $updated = 0;
        $skipped = count($imageIds) - count($images);

        foreach ($images as $image) {
            if ($image->content === null || !$image->canEditImage(null, $gallery)) {
                $skipped++;
                continue;
            }

            (new ContentTagService($image->content))->addTags($selectedTags);
            $updated++;
        }

        if ($updated === 0) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'Aucune image modifiable dans la sélection.'),
            ];
        }

        $message = $updated === 1
            ? Yii::t('GalleryPlusModule.base', '1 image mise à jour.')
            : Yii::t('GalleryPlusModule.base', '{count} images mises à jour.', ['count' => $updated]);

        if ($skipped > 0) {
            $message .= ' ' . ($skipped === 1
                ? Yii::t('GalleryPlusModule.base', '1 image ignorée car non modifiable.')
                : Yii::t('GalleryPlusModule.base', '{count} images ignorées car non modifiables.', ['count' => $skipped]));
        }

        $this->view->success($message);

        return [
            'success' => true,
            'message' => $message,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    private function resolveKeywordTags(array $names): array
    {
        $tags = [];
        $seen = [];
        $maxTags = 30;

        foreach ($names as $name) {
            $name = trim((string)$name);
            $name = preg_replace('/\s+/u', ' ', $name ?? '');

            if ($name === '' || mb_strlen($name) > 50 || strpos($name, ',') !== false) {
                continue;
            }

            $key = mb_strtolower($name, 'UTF-8');

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            $tag = GalleryImageTag::find()
                ->where([
                    'module_id' => 'gallery_plus',
                    'type' => GalleryImageTag::class,
                ])
                ->andWhere('LOWER(content_tag.name) = :name', [':name' => $key])
                ->one();

            if ($tag === null) {
                $tag = new GalleryImageTag(['name' => $name]);
                $tag->addition->category = 'keyword';

                if (!$tag->save()) {
                    Yii::error($tag->getErrors(), 'gallery_plus');
                    continue;
                }
            }

            $tags[] = $tag;

            if (count($tags) >= $maxTags) {
                break;
            }
        }

        return $tags;
    }

    public function actionTagSuggestions($q = '', $category = 'keyword')
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $term = trim((string)$q);
        $category = (string)$category;

        if (!array_key_exists($category, GalleryImageTag::getCategories())) {
            $category = 'keyword';
        }

        $query = GalleryImageTag::findByCategory($category)
            ->andWhere([
                'content_tag.module_id' => 'gallery_plus',
                'content_tag.type' => GalleryImageTag::class,
            ]);

        if ($term !== '') {
            $query->andWhere(['like', 'content_tag.name', $term]);
            $query->orderBy([
                new Expression(
                    'CASE WHEN content_tag.name LIKE :gpPrefix THEN 0 ELSE 1 END',
                    [':gpPrefix' => $term . '%'],
                ),
                'content_tag.name' => SORT_ASC,
            ]);
        } else {
            $query->orderBy(['content_tag.name' => SORT_ASC]);
        }

        $tags = $query
            ->limit($term === '' ? 100 : 20)
            ->all();

        if (empty($tags)) {
            return ['results' => []];
        }

        $tagIds = array_map(static function (GalleryImageTag $tag): int {
            return (int)$tag->id;
        }, $tags);

        $counts = [];
        $contentContainer = $this->contentContainer;
        $contentContainerId = $contentContainer !== null && $contentContainer->contentContainerRecord !== null
            ? (int)$contentContainer->contentContainerRecord->id
            : 0;

        if ($contentContainerId > 0) {
            $rows = (new Query())
                ->select([
                    'ctr.tag_id',
                    'image_count' => new Expression('COUNT(DISTINCT ctr.content_id)'),
                ])
                ->from(['ctr' => 'content_tag_relation'])
                ->innerJoin(['c' => Content::tableName()], 'c.id = ctr.content_id')
                ->where([
                    'ctr.tag_id' => $tagIds,
                    'c.object_model' => GalleryImage::class,
                    'c.contentcontainer_id' => $contentContainerId,
                ])
                ->groupBy('ctr.tag_id')
                ->all();

            foreach ($rows as $row) {
                $counts[(int)$row['tag_id']] = (int)$row['image_count'];
            }
        }

        $results = [];

        foreach ($tags as $tag) {
            $results[] = [
                'id' => (int)$tag->id,
                'name' => (string)$tag->name,
                'count' => $counts[(int)$tag->id] ?? 0,
            ];
        }

        return ['results' => $results];
    }

    public function actionCommentCount($contentId)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $content = Content::findOne((int)$contentId);

        if ($content === null
            || (int)$content->contentcontainer_id !== (int)$this->contentContainer->contentContainerRecord->id
            || !$content->canView()) {
            throw new HttpException(404);
        }

        return ['count' => (new CommentListService($content, null))->getCount()];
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

    /**
     * Administrators can attribute a gallery to another member when they create
     * or edit it on that member's behalf.
     */
    private function applyGalleryCreator(Gallery $gallery, Space $space): void
    {
        $user = Yii::$app->user->identity;
        $canManageCreator = $user !== null
            && (
                $user->isSystemAdmin()
                || $space->isAdmin($user)
                || $space->getPermissionManager($user)->can(new ManageAllGalleries())
            );

        if (!$canManageCreator) {
            $gallery->creatorId = (int)$gallery->created_by;

            return;
        }

        $creatorId = (int)$gallery->creatorId;

        if ($creatorId <= 0 || $creatorId === (int)$gallery->created_by) {
            $gallery->creatorId = (int)$gallery->created_by;

            return;
        }

        $creator = User::findOne(['id' => $creatorId, 'status' => User::STATUS_ENABLED]);
        $membership = $space->getMembership($creatorId);

        if ($creator === null || $membership === null || !$membership->isMember()) {
            $gallery->addError(
                'creatorId',
                Yii::t('GalleryPlusModule.base', 'Le créateur sélectionné n’est pas un membre connu de l’espace.'),
            );

            return;
        }

        $gallery->created_by = $creatorId;

        if ($gallery->content !== null) {
            $gallery->content->created_by = $creatorId;
        }
    }

    private function resolveUploadAuthorId(Gallery $gallery, Space $space): ?int
    {
        $user = Yii::$app->user->identity;

        if ($user === null) {
            return null;
        }

        if (!$gallery->canManageUploadAuthor($user)) {
            return null;
        }

        $authorId = (int)$gallery->authorId;

        if ($authorId <= 0) {
            return null;
        }

        $author = User::findOne(['id' => $authorId, 'status' => User::STATUS_ENABLED]);
        $membership = $space->getMembership($authorId);

        if ($author === null || $membership === null || !$membership->isMember()) {
            $gallery->addError(
                'authorId',
                Yii::t('GalleryPlusModule.base', 'L’auteur sélectionné n’est pas un membre connu de l’espace.'),
            );

            return null;
        }

        return $authorId;
    }

    private function confirmDuplicateUploads(): bool
    {
        return (int)Yii::$app->request->post('confirmDuplicates', 0) === 1;
    }

    /**
     * @param array<int, \yii\web\UploadedFile> $uploads
     * @param bool $publishToStream publish the first uploaded image as one stream entry
     * @param array<int, int> $excludeImageIds images removed by the same submission
     * @return array<int, int> Created image IDs keyed by upload index
     */
    private function saveImages(
        Gallery $gallery,
        array $uploads,
        bool $publishToStream = false,
        ?int $authorId = null,
        ?array &$duplicateNames = null,
        bool $detectDuplicates = true,
        array $excludeImageIds = [],
    ): array {
        $created = [];
        $duplicateNames = [];

        if (empty($uploads)) {
            return $created;
        }

        $authorId = $authorId !== null && $authorId > 0 ? $authorId : (int)Yii::$app->user->id;
        $excludeImageIds = array_values(array_unique(array_filter(array_map(
            'intval',
            $excludeImageIds,
        ))));

        $existingHashes = $detectDuplicates
            ? $this->galleryImageHashes($gallery, $excludeImageIds)
            : [];
        $seenHashes = [];

        $maxSortQuery = GalleryImage::find()->where(['gallery_id' => $gallery->id]);

        if (!empty($excludeImageIds)) {
            $maxSortQuery->andWhere(['not in', 'id', $excludeImageIds]);
        }

        $maxSort = $maxSortQuery->max('sort_order');
        $position = $maxSort === null ? 0 : ((int)$maxSort + 1);

        foreach ($uploads as $index => $upload) {
            $hash = $upload->tempName !== '' && is_file($upload->tempName)
                ? @sha1_file($upload->tempName)
                : false;
            $hash = is_string($hash) ? strtolower($hash) : null;

            if ($detectDuplicates
                && $hash !== null
                && (isset($existingHashes[$hash]) || isset($seenHashes[$hash]))) {
                $duplicateNames[] = (string)$upload->name;
                continue;
            }

            $image = new GalleryImage([
                'gallery_id' => $gallery->id,
                'sort_order' => $position,
                'created_by' => $authorId,
            ]);
            $image->content->created_by = $authorId;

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

            if ($hash !== null) {
                if (strtolower((string)$file->hash_sha1) !== $hash) {
                    $file->updateAttributes(['hash_sha1' => $hash]);
                }

                $seenHashes[$hash] = true;
            }

            $originalContent = $file->getStore()->getContent();
            $dimensions = @getimagesizefromstring($originalContent);
            $format = ImageFormat::detectFromContent((string)$originalContent)['format'];

            [$variantContent] = ImageVariant::getFromContent($file, $originalContent, 1000, 'images');
            // The board strip uses 240px thumbnails, so create this variant
            // during upload as well instead of waiting for the first view.
            ImageVariant::getFromContent($file, $variantContent, 240, 'images');
            $isBlackWhite = ImageBlackWhiteDetector::isBlackAndWhite($variantContent);

            $image->updateAttributes([
                'file_id' => $file->id,
                'width' => $dimensions[0] ?? null,
                'height' => $dimensions[1] ?? null,
                'format' => $format,
                'is_black_white' => $isBlackWhite ? 1 : 0,
            ]);

            $created[(int)$index] = (int)$image->id;
            $position++;
        }

        if ($publishToStream && !empty($created)) {
            $this->publishImageBatchToStream($created);
        }

        return $created;
    }

    /**
     * @param int[] $excludeImageIds
     * @return array<string, bool>
     */
    private function galleryImageHashes(Gallery $gallery, array $excludeImageIds = []): array
    {
        return array_fill_keys($gallery->getImageHashes($excludeImageIds), true);
    }

    /**
     * @param string[] $names
     */
    private function flashDuplicateUploads(array $names): void
    {
        if (empty($names)) {
            return;
        }

        $names = array_values(array_unique(array_map('strval', $names)));
        $count = count($names);
        $shown = array_slice($names, 0, 5);
        $files = implode(', ', array_map(static function (string $name): string {
            return '« ' . $name . ' »';
        }, $shown));

        if ($count > count($shown)) {
            $files .= '…';
        }

        $message = $count === 1
            ? Yii::t(
                'GalleryPlusModule.base',
                '1 image ignorée car déjà présente dans cette galerie : {files}',
                ['files' => $files],
            )
            : Yii::t(
                'GalleryPlusModule.base',
                '{count} images ignorées car déjà présentes dans cette galerie : {files}',
                ['count' => $count, 'files' => $files],
            );

        $this->view->warn($message);
    }

    /**
     * Publish a whole upload batch as a single stream entry.
     *
     * Only the first successfully uploaded image is attached to the stream. The
     * batch size is stored on that image so its wall entry can display
     * "+ N images" without any request context.
     *
     * @param array<int, int> $created
     */
    private function publishImageBatchToStream(array $created): void
    {
        $firstId = (int)reset($created);
        $first = $firstId > 0 ? GalleryImage::findOne($firstId) : null;

        if ($first === null || $first->content === null) {
            return;
        }

        $first->updateAttributes(['stream_batch_size' => count($created)]);
        $first->content->updateAttributes([
            'stream_channel' => 'default',
            'stream_sort_date' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Apply the order submitted by the drop zone.
     *
     * Tokens are "existing:<imageId>" for stored images and "new:<index>" for
     * uploads of the current request.
     *
     * @param array<int, int> $newImageIds
     */
    private function reorderImages(Gallery $gallery, $order, array $newImageIds): void
    {
        if (is_string($order)) {
            $order = trim($order) === '' ? [] : explode(',', $order);
        }

        if (!is_array($order) || empty($order)) {
            return;
        }

        $ids = [];

        foreach ($order as $token) {
            $token = trim((string)$token);
            $id = null;

            if (strncmp($token, 'new:', 4) === 0) {
                $index = (int)substr($token, 4);
                $id = $newImageIds[$index] ?? null;
            } elseif (strncmp($token, 'existing:', 9) === 0) {
                $id = (int)substr($token, 9);
            } elseif (ctype_digit($token)) {
                $id = (int)$token;
            }

            if ($id !== null && $id > 0) {
                $ids[] = $id;
            }
        }

        if (!empty($ids)) {
            $gallery->reorderImages($ids);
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

    private function filterRemovableImageIds(Gallery $gallery, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if (empty($ids)) {
            return [];
        }

        $images = GalleryImage::find()
            ->where(['gallery_id' => $gallery->id, 'id' => $ids])
            ->all();
        $allowed = [];

        foreach ($images as $image) {
            if ($image->canDeleteImage(null, $gallery)) {
                $allowed[] = (int)$image->id;
            }
        }

        return $allowed;
    }

    private function hasPendingPhotoChanges(Gallery $gallery, $rawDraftState): bool
    {
        if (!empty($gallery->imageUploads) || !empty($gallery->removeImages)) {
            return true;
        }

        if ($this->hasPendingDraftEntries($rawDraftState)) {
            return true;
        }

        if ($gallery->canOperate()) {
            if ($this->hasPhotoOrderChanged($gallery, $gallery->imageOrder)) {
                return true;
            }

            if ($this->hasPhotoCoverChanged($gallery, $gallery->coverToken)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $rawState
     */
    private function hasPendingDraftEntries($rawState): bool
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
    private function hasPhotoOrderChanged(Gallery $gallery, $order): bool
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
    private function hasPhotoCoverChanged(Gallery $gallery, $token): bool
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
    private function applyPendingDraftState(Gallery $gallery, $rawState, array &$rotationBackups): void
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
                $tagIds = $this->normalizeDraftTagIds($edit['tagIds'] ?? []);
                $keywordNames = $this->normalizeDraftKeywords($edit['keywords'] ?? []);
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

            $tagIds = $this->normalizeDraftTagIds($tags['tagIds'] ?? []);
            $keywordNames = $this->normalizeDraftKeywords($tags['keywords'] ?? []);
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

        if (!empty($requestedTagIds)) {
            $existingTags = GalleryImageTag::findByCategory('genre')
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
                $selectedTags = $this->resolveDraftGenreTags($entry['tagIds']);
                $selectedTags = array_merge($selectedTags, $this->resolveKeywordTags($entry['keywordNames']));

                GalleryImageTag::deleteContentRelations($image->content);
                (new ContentTagService($image->content))->addTags($selectedTags);
                $image->setTagList($selectedTags);
            }
        }

        foreach ($preparedBulk as $entry) {
            $image = $entry['image'];
            $selectedTags = $this->resolveDraftGenreTags($entry['tagIds']);
            $selectedTags = array_merge($selectedTags, $this->resolveKeywordTags($entry['keywordNames']));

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
    private function normalizeDraftTagIds($rawIds): array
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
    private function normalizeDraftKeywords($rawNames): array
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

    /**
     * @param int[] $tagIds
     * @return GalleryImageTag[]
     */
    private function resolveDraftGenreTags(array $tagIds): array
    {
        if (empty($tagIds)) {
            return [];
        }

        return GalleryImageTag::findByCategory('genre')
            ->andWhere(['content_tag.id' => $tagIds])
            ->all();
    }

    /**
     * Restores stored files rotated during a failed request.
     *
     * @param array<int, array{file: object, content: string}> $rotationBackups
     */
    private function restoreRotatedImageContents(array $rotationBackups): void
    {
        foreach (array_reverse($rotationBackups) as $backup) {
            $file = $backup['file'] ?? null;
            $content = $backup['content'] ?? null;

            if (!is_object($file)
                || !is_string($content)
                || !method_exists($file, 'setStoredFileContent')) {
                continue;
            }

            try {
                $file->setStoredFileContent($content, true);
            } catch (\Throwable $e) {
                Yii::error($e, 'gallery_plus');
            }
        }
    }

    protected function nextSortOrder(Space $space): int
    {
        $minimum = Gallery::find()
            ->contentContainer($space)
            ->min('gallery_plus_gallery.sort_order');

        return $minimum === null ? 0 : ((int)$minimum - 1);
    }

    /**
     * Apply the cover image submitted by the edit form.
     *
     * Tokens are "existing:<imageId>" for stored images and "new:<index>" for
     * uploads of the current request. Without a valid token, keep the current
     * cover if it still exists, otherwise use the first image.
     *
     * @param array<int, int> $newImageIds
     */
    private function applyCoverSelection(Gallery $gallery, $token, array $newImageIds): void
    {
        $coverId = null;
        $token = is_string($token) ? trim($token) : '';

        if (strncmp($token, 'new:', 4) === 0) {
            $index = (int)substr($token, 4);
            $coverId = $newImageIds[$index] ?? null;
        } elseif (strncmp($token, 'existing:', 9) === 0) {
            $coverId = (int)substr($token, 9);
        }

        $gallery->setCoverImage($coverId !== null ? (int)$coverId : null);
    }
}
