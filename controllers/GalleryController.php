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
use humhub\modules\gallery_plus\components\GalleryBoardService;
use humhub\modules\gallery_plus\components\GalleryFilterCache;
use humhub\modules\gallery_plus\components\GalleryFilterState;
use humhub\modules\gallery_plus\components\GalleryImageFormEvent;
use humhub\modules\gallery_plus\components\GalleryNavigationContext;
use humhub\modules\gallery_plus\components\GalleryPhotoDraftService;
use humhub\modules\gallery_plus\components\GalleryTagService;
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

        if (($redirect = $this->restoreFilterState($space, 'galleries', 'GallerySearch', '/gallery_plus/gallery')) !== null) {
            return $redirect;
        }

        $user = Yii::$app->user->identity;
        $search = new GallerySearch();
        $search->load(Yii::$app->request->get());

        $isOwner = $user !== null && $space->isSpaceOwner($user->id);
        $filtered = $search->hasFilters();
        $canCreate = $this->canCreate();

        $result = GalleryFilterCache::remember($space, 'galleries', $search, static function () use ($space, $user, $search, $isOwner): array {
            $query = $search->buildQuery($space, $user);
            $total = (clone $query)->count();
            $galleries = $isOwner
                ? $query->all()
                : $query->limit(self::PAGE_SIZE)->all();
            $hasMore = !$isOwner && $total > count($galleries);
            $lastGallery = !empty($galleries) ? $galleries[count($galleries) - 1] : null;
            $lastGroupValue = 0;

            if ($lastGallery !== null) {
                if ($search->group === 'author') {
                    $lastGroupValue = (int)$lastGallery->created_by;
                } elseif ($search->group === 'project') {
                    $lastGroupValue = (int)$lastGallery->project_id;
                }
            }

            return [
                'gridHtml' => GalleryGrid::widget([
                    'id' => 'gallery-plus-grid',
                    'galleries' => $galleries,
                    'space' => $space,
                    'group' => $search->group,
                ]),
                'hasMore' => $hasMore,
                'nextOffset' => count($galleries),
                'lastGroupValue' => $lastGroupValue,
                'memberOptions' => $search->getDepositingMembers($space, $user),
                'galleryOwnerOptions' => $search->getGalleryCreatorOptions($space, $user),
            ];
        });

        $genreTagOptions = GalleryTagService::genreOptions($space);
        $keywordTagOptions = GalleryTagService::keywordOptions($space);

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Galeries');

        return $this->render('index', [
            'space' => $space,
            'search' => $search,
            'galleries' => [],
            'gridHtml' => $result['gridHtml'],
            'isOwner' => $isOwner,
            'filtered' => $filtered,
            'hasMore' => $result['hasMore'],
            'nextOffset' => $result['nextOffset'],
            'lastGroupValue' => $result['lastGroupValue'],
            'canCreate' => $canCreate,
            'memberOptions' => $result['memberOptions'],
            'galleryOwnerOptions' => $result['galleryOwnerOptions'],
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

        GalleryGrid::prepareGalleries($galleries);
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

            $html .= GalleryGrid::renderGalleryItem($gallery, $space);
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
                    $this->invalidateGalleryFilterCache($space);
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
                    $this->invalidateGalleryFilterCache($space);

                    if (Yii::$app->request->isAjax) {
                        $fresh = Gallery::findOne((int)$model->id) ?? $model;

                        return $this->asJson([
                            'success' => true,
                            'gallery' => [
                                'id' => (int)$fresh->id,
                                'title' => (string)$fresh->title,
                                'description' => (string)$fresh->description,
                                'project_id' => $fresh->project_id !== null ? (int)$fresh->project_id : null,
                                'created_by' => (int)$fresh->created_by,
                            ],
                            'headingHtml' => $this->getView()->renderFile(
                                __DIR__ . '/../views/gallery/_gallery-heading.php',
                                [
                                    'gallery' => $fresh,
                                    'titleTag' => 'h1',
                                    'showDescription' => true,
                                ]
                            ),
                        ]);
                    }

                    if ((int)Yii::$app->request->post('manageReturn', 0) === 1) {
                        return $this->redirect($space->createUrl(
                            '/gallery_plus/gallery/manage',
                            GalleryNavigationContext::fromPost()->params([
                                'id' => $model->id,
                                'tab' => 'informations',
                            ]),
                        ));
                    }

                    return $this->redirect($space->createUrl('/gallery_plus/gallery/view', ['id' => $model->id]));
                }
            } catch (\Throwable $e) {
                Yii::error($e, 'gallery_plus');
                $model->addError('title', $e->getMessage());
            }
        }

        if (Yii::$app->request->isAjax) {
            return $this->asJson([
                'success' => false,
                'message' => $this->firstModelError($model)
                    ?? Yii::t('GalleryPlusModule.base', 'Impossible d’enregistrer les paramètres de la galerie.'),
                'errors' => $model->getFirstErrors(),
            ]);
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Modifier la galerie');

        return $this->render('edit', [
            'model' => $model,
            'space' => $space,
        ]);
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

    /**
     * Public tile data returned by the autosave endpoints.
     *
     * @return array<string, mixed>
     */
    private function imageTilePayload(GalleryImage $image, Gallery $gallery): array
    {
        $originalWidth = (int)$image->width;

        if ($originalWidth > 0 && $originalWidth <= ImageVariant::WIDTH_VIEWER) {
            $viewerUrl = $image->getFullUrl($gallery);
            $viewerFullUrl = $viewerUrl;
        } else {
            $viewerUrl = $image->getThumbUrl(ImageVariant::WIDTH_VIEWER, $gallery);
            $viewerFullUrl = $image->getFullUrl($gallery);
        }

        return [
            'id' => (int)$image->id,
            'displayName' => $image->getDisplayName(),
            'title' => (string)$image->title,
            'description' => (string)$image->description,
            'ratio' => (float)$image->getRatio(),
            'width' => (int)$image->width,
            'height' => (int)$image->height,
            'isBlackWhite' => (bool)$image->is_black_white,
            'thumbUrl' => $image->getThumbUrl(ImageVariant::WIDTH_GRID, $gallery),
            'viewerUrl' => $viewerUrl,
            'viewerFullUrl' => $viewerFullUrl,
            'fullUrl' => $image->getFullUrl($gallery),
            'metaHtml' => $image->getInfoHtml(false, $gallery),
            'badgesHtml' => $image->getInfoBadgesHtml(),
        ];
    }

    private function renderManageTileHtml(GalleryImage $image, Gallery $gallery): string
    {
        $items = GalleryImageItems::buildManageItems([$image], $gallery, $this->contentContainer);

        if (empty($items)) {
            return '';
        }

        $actionMenu = GalleryImageItems::manageActionMenu($gallery);

        if (!empty($actionMenu)) {
            $items[0]['menu'] = array_merge((array)($items[0]['menu'] ?? []), $actionMenu);
        }

        return ImageGrid::renderItem($items[0], $gallery->canOperate(), true);
    }

    /**
     * @return array<string, mixed>
     */
    private function publicationPayload(Gallery $gallery, bool $success, string $message): array
    {
        $imageCount = (int)$gallery->getImages()->count();
        $hasCover = $gallery->getDisplayedCoverImage() !== null;

        return [
            'success' => $success,
            'message' => $message,
            'state' => [
                'status' => $gallery->isPublished() ? 'published' : 'draft',
                'publication_visibility' => (int)$gallery->getPublicationTargetVisibility(),
                'publish_to_stream' => (bool)$gallery->publish_to_stream,
                'visibility' => (int)$gallery->visibility,
                'visibilityLabel' => $gallery->getVisibilityLabel(),
                'isPublished' => $gallery->isPublished(),
                'canPublish' => $imageCount > 0 && $hasCover,
            ],
        ];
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
            $boardData = GalleryBoardService::viewData($gallery, $space);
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

        $returnUrl = $this->contentContainer->createUrl(
            '/gallery_plus/gallery/manage',
            GalleryNavigationContext::fromPost()->params([
                'id' => $gallery->id,
                'tab' => 'contributors',
            ]),
        );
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

        $this->invalidateGalleryFilterCache($this->contentContainer);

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

        $this->invalidateGalleryFilterCache($this->contentContainer);

        return $this->redirect($this->contentContainer->createUrl(
            '/gallery_plus/gallery/manage',
            GalleryNavigationContext::fromPost()->params([
                'id' => $gallery->id,
                'tab' => 'contributors',
            ]),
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

        $manageUrl = $this->contentContainer->createUrl(
            '/gallery_plus/gallery/manage',
            GalleryNavigationContext::fromPost()->params([
                'id' => $gallery->id,
                'tab' => 'publication',
            ]),
        );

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
            $message = Yii::t(
                'GalleryPlusModule.base',
                'Impossible de publier : la galerie est vide ou sans couverture.',
            );

            if (Yii::$app->request->isAjax) {
                return $this->asJson($this->publicationPayload($gallery, false, $message));
            }

            Yii::$app->session->setFlash('error', $message);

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
                $message = $this->firstModelError($gallery)
                    ?? Yii::t('GalleryPlusModule.base', 'Impossible d’enregistrer les paramètres de publication.');

                if (Yii::$app->request->isAjax) {
                    $fresh = Gallery::findOne((int)$gallery->id) ?? $gallery;

                    return $this->asJson($this->publicationPayload($fresh, false, $message));
                }

                Yii::$app->session->setFlash('error', $message);

                return $this->redirect($manageUrl);
            }
        } catch (\Throwable $e) {
            Yii::error($e, 'gallery_plus');
            $message = $this->firstModelError($gallery)
                ?? Yii::t('GalleryPlusModule.base', 'Impossible d’enregistrer les paramètres de publication.');

            if (Yii::$app->request->isAjax) {
                $fresh = Gallery::findOne((int)$gallery->id) ?? $gallery;

                return $this->asJson($this->publicationPayload($fresh, false, $message));
            }

            Yii::$app->session->setFlash('error', $message);

            return $this->redirect($manageUrl);
        }

        if ($isPublished && $wasDraft) {
            $message = Yii::t('GalleryPlusModule.base', 'La galerie a été publiée.');
        } elseif (!$isPublished && !$wasDraft) {
            $message = Yii::t('GalleryPlusModule.base', 'La galerie est repassée en brouillon.');
        } else {
            $message = Yii::t('GalleryPlusModule.base', 'Les paramètres de publication ont été enregistrés.');
        }

        $this->invalidateGalleryFilterCache($this->contentContainer);

        if (Yii::$app->request->isAjax) {
            $fresh = Gallery::findOne((int)$gallery->id) ?? $gallery;

            return $this->asJson($this->publicationPayload($fresh, true, $message));
        }

        Yii::$app->session->setFlash('success', $message);

        return $this->redirect($manageUrl);
    }

    public function actionSetCover($id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);

        if (!$gallery->canOperate()) {
            throw new HttpException(403);
        }

        $imageId = (int)Yii::$app->request->post('imageId', 0);
        $exists = $imageId > 0 && GalleryImage::find()
            ->where(['id' => $imageId, 'gallery_id' => (int)$gallery->id])
            ->exists();

        if (!$exists) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'Image introuvable dans cette galerie.'),
            ];
        }

        $gallery->setCoverImage($imageId);
        $gallery->updateAttributes([
            'updated_at' => date('Y-m-d H:i:s'),
            'updated_by' => Yii::$app->user->id,
        ]);

        if ($gallery->content !== null) {
            $gallery->content->updateAttributes([
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => Yii::$app->user->id,
            ]);
        }

        $this->invalidateGalleryFilterCache($this->contentContainer);

        return [
            'success' => true,
            'coverId' => $imageId,
        ];
    }

    public function actionRemoveImages($id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);
        $space = $this->contentContainer;

        if (!$gallery->canOperate() && !$gallery->canContribute()) {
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

        $images = GalleryImage::find()
            ->where(['gallery_id' => (int)$gallery->id, 'id' => $imageIds])
            ->all();
        $imagesById = [];

        foreach ($images as $image) {
            $imagesById[(int)$image->id] = $image;
        }

        foreach ($imageIds as $imageId) {
            $image = $imagesById[$imageId] ?? null;

            if ($image === null) {
                return [
                    'success' => false,
                    'message' => Yii::t('GalleryPlusModule.base', 'Image introuvable dans cette galerie.'),
                ];
            }

            if (!$image->canDeleteImage(null, $gallery)) {
                return [
                    'success' => false,
                    'message' => Yii::t('GalleryPlusModule.base', 'Vous n’avez pas l’autorisation de retirer cette image.'),
                ];
            }
        }

        $transaction = Yii::$app->db->beginTransaction();
        $removed = [];

        try {
            foreach ($imageIds as $imageId) {
                $imagesById[$imageId]->delete();
                $removed[] = $imageId;
            }

            // Keep the cover valid; if it was removed, fall back to the first remaining image.
            $gallery->setCoverImage(null);
            $gallery->updateAttributes([
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => Yii::$app->user->id,
            ]);

            if ($gallery->content !== null) {
                $gallery->content->updateAttributes([
                    'updated_at' => date('Y-m-d H:i:s'),
                    'updated_by' => Yii::$app->user->id,
                ]);
            }

            $transaction->commit();
        } catch (\Throwable $e) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            Yii::error($e, 'gallery_plus');

            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'Impossible de retirer cette image.'),
            ];
        }

        $freshGallery = Gallery::findOne((int)$gallery->id) ?? $gallery;
        $cover = $freshGallery->getDisplayedCoverImage();
        $this->invalidateGalleryFilterCache($space);

        return [
            'success' => true,
            'removed' => $removed,
            'coverId' => $cover !== null ? (int)$cover->id : 0,
            'imageCount' => (int)$freshGallery->getImages()->count(),
            'hashes' => array_values($freshGallery->getImageHashes()),
        ];
    }

    public function actionUploadPhotos($id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $gallery = $this->findGallery((int)$id);
        $space = $this->contentContainer;

        if (!$gallery->canContribute() && !$gallery->canOperate()) {
            throw new HttpException(403);
        }

        $gallery->imageUploads = UploadedFile::getInstances($gallery, 'imageUploads');

        if (empty($gallery->imageUploads)) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'Ajoutez au moins une photo.'),
            ];
        }

        $module = Yii::$app->getModule('gallery_plus');
        $maxImages = $module instanceof Module ? $module->getMaxImagesPerGallery($space) : 0;
        $existingCount = (int)$gallery->getImages()->count();

        if ($maxImages > 0 && $existingCount + count($gallery->imageUploads) > $maxImages) {
            return [
                'success' => false,
                'message' => Yii::t(
                    'GalleryPlusModule.base',
                    'Vous pouvez ajouter au maximum {max} image(s).',
                    ['max' => $maxImages],
                ),
            ];
        }

        if (!$gallery->validate(['imageUploads'])) {
            $errors = $gallery->getErrors('imageUploads');
            $message = !empty($errors)
                ? implode(' ', $errors)
                : Yii::t('GalleryPlusModule.base', 'Impossible d’ajouter ces photos.');

            return [
                'success' => false,
                'message' => $message,
            ];
        }

        $authorId = $this->resolveUploadAuthorId($gallery, $space);
        $tokens = (array)Yii::$app->request->post('uploadTokens', []);
        $confirmDuplicates = $this->confirmDuplicateUploads();
        $publishImages = (bool)$gallery->publish_to_stream
            && (int)$gallery->visibility !== Gallery::VISIBILITY_DRAFT;
        $transaction = Yii::$app->db->beginTransaction();

        try {
            $duplicates = [];
            $created = $this->saveImages(
                $gallery,
                $gallery->imageUploads,
                $publishImages,
                $authorId,
                $duplicates,
                !$confirmDuplicates,
                [],
            );

            if (empty($created) && empty($duplicates)) {
                throw new \RuntimeException(
                    Yii::t('GalleryPlusModule.base', 'Aucune photo n’a pu être ajoutée.'),
                );
            }

            $gallery->setCoverImage(null);
            $gallery->updateAttributes([
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => Yii::$app->user->id,
            ]);

            if ($gallery->content !== null) {
                $gallery->content->updateAttributes([
                    'updated_at' => date('Y-m-d H:i:s'),
                    'updated_by' => Yii::$app->user->id,
                ]);
            }

            $transaction->commit();
        } catch (\Throwable $e) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            Yii::error($e, 'gallery_plus');
            $message = trim((string)$e->getMessage());

            if ($message === '' || strpos(get_class($e), 'League\\Flysystem\\') === 0) {
                $message = Yii::t('GalleryPlusModule.base', 'Impossible d’enregistrer les photos : le dossier de stockage n’est pas accessible en écriture.');
            }

            return [
                'success' => false,
                'message' => $message,
            ];
        }

        $freshGallery = Gallery::findOne((int)$gallery->id) ?? $gallery;
        $this->invalidateGalleryFilterCache($space);
        $items = [];

        foreach ($created as $index => $imageId) {
            $image = GalleryImage::find()
                ->where(['id' => (int)$imageId])
                ->with(['content', 'file', 'creator'])
                ->one();

            if ($image === null) {
                continue;
            }

            $items[] = [
                'token' => isset($tokens[$index]) ? (string)$tokens[$index] : '',
                'id' => (int)$image->id,
                'html' => $this->renderManageTileHtml($image, $freshGallery),
            ];
        }

        $cover = $freshGallery->getDisplayedCoverImage();

        return [
            'success' => true,
            'items' => $items,
            'duplicates' => array_values(array_map('strval', $duplicates)),
            'coverId' => $cover !== null ? (int)$cover->id : 0,
            'imageCount' => (int)$freshGallery->getImages()->count(),
            'hashes' => array_values($freshGallery->getImageHashes()),
        ];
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

        $returnUrl = $space->createUrl(
            '/gallery_plus/gallery/manage',
            GalleryNavigationContext::fromPost()->params([
                'id' => $gallery->id,
                'tab' => 'photos',
            ]),
        );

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

        if (!GalleryPhotoDraftService::hasPendingChanges($gallery, $draftState)) {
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
                GalleryPhotoDraftService::apply($gallery, $draftState, $space, $rotationBackups);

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
                $this->invalidateGalleryFilterCache($space);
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
        $maxImages = $module instanceof Module
            ? $module->getMaxImagesPerGallery($this->contentContainer)
            : 0;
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
                    if ($gallery->content !== null) {
                        $gallery->content->updateAttributes([
                            'updated_at' => date('Y-m-d H:i:s'),
                            'updated_by' => Yii::$app->user->id,
                        ]);
                    }

                    $this->invalidateGalleryFilterCache($space);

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
        $this->invalidateGalleryFilterCache($this->contentContainer);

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

        $width = $w !== null
            ? min(ImageVariant::MAX_WIDTH, max(ImageVariant::MIN_WIDTH, (int)$w))
            : null;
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

        return $this->render('board', array_merge(
            GalleryBoardService::viewData($gallery, $this->contentContainer),
            ['overlay' => false],
        ));
    }

    public function actionBoardOverlay($id)
    {
        $gallery = $this->findBoardGallery((int)$id);

        return $this->renderAjax('board', array_merge(
            GalleryBoardService::viewData($gallery, $this->contentContainer),
            ['overlay' => true],
        ));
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

        if ((int)$upload->size > $module->getCoverMaxSizeBytes($this->contentContainer)) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'L’image de la planche est trop volumineuse.'),
            ];
        }

        $publish = (bool)$gallery->publish_to_stream
            && (int)$gallery->visibility !== Gallery::VISIBILITY_DRAFT;
        $duplicates = [];

        try {
            $newImageIds = $this->saveImages($gallery, [$upload], $publish, null, $duplicates, false);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => trim($e->getMessage()) !== ''
                    ? trim($e->getMessage())
                    : Yii::t('GalleryPlusModule.base', 'Impossible d’ajouter la planche à la galerie.'),
            ];
        }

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

        $this->invalidateGalleryFilterCache($this->contentContainer);

        return [
            'success' => true,
            'message' => Yii::t(
                'GalleryPlusModule.base',
                'La planche a été enregistrée et exportée vers la galerie.',
            ),
            'image' => $image !== null ? GalleryBoardService::imageData($image) : null,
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

        if (($redirect = $this->restoreFilterState(
            $space,
            'gallery:' . (int)$gallery->id,
            'GalleryImageSearch',
            '/gallery_plus/gallery/view',
            ['id' => (string)$gallery->id],
        )) !== null) {
            return $redirect;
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

        $result = GalleryFilterCache::remember(
            $space,
            'gallery:' . (int)$gallery->id,
            $search,
            static function () use ($space, $gallery, $search): array {
                $imagesQuery = $search->buildQuery($gallery);
                $imagesQuery->with(['creator', 'content', 'file']);
                $images = $imagesQuery->all();
                GalleryImage::preloadTags($images);

                return [
                    'imageItems' => GalleryImageItems::build($images, $space, $gallery, $search->group),
                ];
            },
        );

        $initialImageId = (int)Yii::$app->request->get('image', 0);
        $module = Yii::$app->getModule('gallery_plus');

        return $this->render('view', [
            'gallery' => $gallery,
            'space' => $space,
            'images' => [],
            'imageItems' => $result['imageItems'],
            'search' => $search,
            'filtered' => $search->hasFilters(),
            'initialImageId' => $initialImageId,
            'boardEnabled' => $module instanceof Module && $module->isBoardEnabled($space),
            'memberOptions' => GallerySearch::getMemberOptions($gallery->getDepositorIds()),
            'selectedMemberIds' => $selectedMemberIds,
            'genreTagOptions' => GalleryTagService::genreOptions($space),
            'keywordTagOptions' => GalleryTagService::keywordOptions($space),
            'projectOptions' => GalleryProject::getOptionsForSpace($space, true),
            'csrf' => Yii::$app->request->csrfToken,
            'csrfParam' => Yii::$app->request->csrfParam,
        ]);
    }

    public function actionAllImages()
    {
        $space = $this->contentContainer;

        if (($redirect = $this->restoreFilterState(
            $space,
            'all-photos',
            'GalleryImageSearch',
            '/gallery_plus/gallery/all-images',
        )) !== null) {
            return $redirect;
        }

        $user = Yii::$app->user->identity;
        $search = new GalleryImageSearch();
        $search->load(Yii::$app->request->get());

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Toutes les photos');
        $filtered = $search->hasFilters();

        $result = GalleryFilterCache::remember(
            $space,
            'all-photos',
            $search,
            function () use ($space, $user, $search): array {
                $galleryIds = $this->accessibleGalleryIds($space, $user);
                $rows = $search->fetchAllPhotosPage($space, $galleryIds, 0, self::ALL_IMAGES_PAGE_SIZE + 1);
                $hasMore = count($rows) > self::ALL_IMAGES_PAGE_SIZE;

                if ($hasMore) {
                    array_pop($rows);
                }

                [$entries, $galleryImages] = $this->buildAllPhotoEntries($rows);
                GalleryImage::preloadTags($galleryImages);

                return [
                    'imageItems' => GalleryImageItems::buildPhotoEntries($entries, $space, null, $search->group),
                    'lastGroupValue' => $this->lastPhotoGroupValue($rows, $search->group),
                    'hasMore' => $hasMore,
                    'nextOffset' => count($rows),
                    'memberOptions' => $this->imageMemberOptions($galleryIds, $space),
                    'galleryOwnerOptions' => $this->imageGalleryOwnerOptions($galleryIds, $space),
                ];
            },
        );

        return $this->render('all-images', [
            'space' => $space,
            'search' => $search,
            'images' => [],
            'imageItems' => $result['imageItems'],
            'lastGroupValue' => $result['lastGroupValue'],
            'lastAuthorId' => $result['lastGroupValue'],
            'memberOptions' => $result['memberOptions'],
            'galleryOwnerOptions' => $result['galleryOwnerOptions'],
            'genreTagOptions' => GalleryTagService::genreOptions($space),
            'keywordTagOptions' => GalleryTagService::keywordOptions($space),
            'projectOptions' => GalleryProject::getOptionsForSpace($space, true),
            'filtered' => $filtered,
            'hasMore' => $result['hasMore'],
            'nextOffset' => $result['nextOffset'],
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
    private function imageGalleryOwnerOptions(array $galleryIds, Space $space): array
    {
        $galleryIds = array_values(array_unique(array_filter(array_map('intval', $galleryIds))));

        if (empty($galleryIds)) {
            return [];
        }

        $ids = Gallery::find()
            ->select('created_by')
            ->where(['id' => $galleryIds])
            ->andWhere(['not', ['created_by' => null]])
            ->distinct()
            ->column();

        return GallerySearch::getMemberOptions($ids);
    }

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
        $this->invalidateGalleryFilterCache($this->contentContainer);

        return ['success' => true];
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

        $gallery = $this->findGallery((int)$image->gallery_id);
        $space = $this->contentContainer;

        if (!$image->canEditImage()) {
            throw new HttpException(403);
        }

        $tags = GalleryImageTag::findByCategory('genre', $space)->with('addition')->all();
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

            if ($rotation !== 0 && !in_array($rotation, [90, 180, 270], true)) {
                $message = Yii::t('GalleryPlusModule.base', 'Rotation invalide.');

                if (Yii::$app->request->isAjax) {
                    return $this->asJson(['success' => false, 'message' => $message]);
                }

                throw new HttpException(422, $message);
            }

            if ($rotation !== 0 && $image->file === null) {
                $message = Yii::t('GalleryPlusModule.base', 'Fichier image introuvable.');

                if (Yii::$app->request->isAjax) {
                    return $this->asJson(['success' => false, 'message' => $message]);
                }

                throw new HttpException(404, $message);
            }

            $authorId = (int)Yii::$app->request->post('authorId', 0);
            $authorWillChange = $canManageAuthor && $authorId > 0 && $authorId !== $oldAuthorId;

            if ($authorWillChange && !isset($authorOptions[$authorId])) {
                $message = Yii::t('GalleryPlusModule.base', 'L’auteur sélectionné n’est pas un membre connu.');

                if (Yii::$app->request->isAjax) {
                    return $this->asJson(['success' => false, 'message' => $message]);
                }

                throw new HttpException(422, $message);
            }

            $rotationBackups = [];
            $transaction = Yii::$app->db->beginTransaction();

            try {
                if ($rotation !== 0) {
                    $file = $image->file;
                    $currentContent = $file->getStore()->getContent();
                    $result = ImageRotation::rotateContent($currentContent, $rotation);
                    $rotationBackups[] = ['file' => $file, 'content' => $currentContent];
                    $file->setStoredFileContent($result['content']);
                    ImageVariant::purgeFile((int)$file->id);
                    $image->updateAttributes([
                        'width' => (int)$result['width'],
                        'height' => (int)$result['height'],
                        'format' => ImageFormat::classify((int)$result['width'], (int)$result['height']),
                    ]);
                    $rotated = true;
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

                if ($authorWillChange) {
                    $image->updateAttributes(['created_by' => $authorId]);
                    $image->content->updateAttributes(['created_by' => $authorId]);
                    $authorChanged = true;
                }

                $tagIds = array_map('intval', (array)Yii::$app->request->post('tagIds', []));
                $tagIds = array_values(array_unique(array_filter($tagIds)));

                $selectedTags = GalleryTagService::resolveGenreTags($tagIds, $space);
                $keywordNames = (array)Yii::$app->request->post('keywords', []);
                $selectedTags = array_merge($selectedTags, GalleryTagService::resolveKeywords($keywordNames, $space));

                $content = $image->content;
                if ($content === null) {
                    throw new HttpException(404, 'Contenu de l’image introuvable.');
                }

                GalleryImageTag::deleteContentRelations($content);
                (new ContentTagService($content))->addTags($selectedTags);

                $isBlackWhite = (bool)Yii::$app->request->post('isBlackWhite', false);
                $image->updateAttributes(['is_black_white' => $isBlackWhite ? 1 : 0]);
                $image->refresh();
                $image->setTagList($selectedTags);

                $formEvent = new GalleryImageFormEvent(['image' => $image]);
                \yii\base\Event::trigger(GalleryImageFormEvent::class, GalleryImageFormEvent::EVENT_SAVE, $formEvent);

                $profileChanged = $profileChanged || $authorChanged;
                $transaction->commit();
            } catch (\Throwable $e) {
                if ($transaction instanceof \yii\db\Transaction && $transaction->isActive) {
                    $transaction->rollBack();
                }

                $this->restoreRotatedImageContents($rotationBackups);

                Yii::error($e, 'gallery_plus');
                $message = trim($e->getMessage()) !== ''
                    ? $e->getMessage()
                    : Yii::t('GalleryPlusModule.base', 'Impossible d’enregistrer l’image.');

                if (Yii::$app->request->isAjax) {
                    return $this->asJson(['success' => false, 'message' => $message]);
                }

                throw new HttpException(422, $message);
            }

            $this->invalidateGalleryFilterCache($this->contentContainer);

            if (Yii::$app->request->isAjax) {
                $responseImage = GalleryImage::find()
                    ->where(['id' => (int)$image->id])
                    ->with(['content', 'file', 'creator'])
                    ->one() ?? $image;
                $responseImage->setTagList($selectedTags);

                return $this->asJson([
                    'success' => true,
                    'message' => Yii::t('GalleryPlusModule.base', 'Image enregistrée.'),
                    'html' => $responseImage->getInfoBadgesHtml(),
                    'profileChanged' => $profileChanged,
                    'tile' => $this->imageTilePayload($responseImage, $gallery),
                ]);
            }

            return $this->redirect($this->contentContainer->createUrl(
                '/gallery_plus/gallery/view',
                ['id' => $image->gallery_id],
            ));
        }

        $formEvent = new GalleryImageFormEvent(['image' => $image]);
        \yii\base\Event::trigger(GalleryImageFormEvent::class, GalleryImageFormEvent::EVENT_RENDER, $formEvent);

        return $this->renderAjax('image-tags', [
            'image' => $image,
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
            'extraFormHtml' => (string)$formEvent->html,
        ]);
    }

    public function actionBulkImageTagsForm($id)
    {
        $gallery = $this->findGallery((int)$id);
        $space = $this->contentContainer;
        $isOwner = $gallery->canManageContent();
        $canOperate = $gallery->canOperate();
        $canContribute = $gallery->canContribute();

        if (!$isOwner && !$canOperate && !$canContribute) {
            throw new HttpException(403);
        }

        return $this->renderAjax('image-bulk-tags', [
            'tags' => GalleryImageTag::findByCategory('genre', $space)->with('addition')->all(),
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
        $space = $this->contentContainer;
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

        $selectedTags = GalleryTagService::resolveGenreTags($tagIds, $space);
        $keywordNames = (array)Yii::$app->request->post('keywords', []);
        $selectedTags = array_merge($selectedTags, GalleryTagService::resolveKeywords($keywordNames, $space));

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
        $updatedIds = [];

        foreach ($images as $image) {
            if ($image->content === null || !$image->canEditImage(null, $gallery)) {
                $skipped++;
                continue;
            }

            (new ContentTagService($image->content))->addTags($selectedTags);
            $updatedIds[] = (int)$image->id;
            $updated++;
        }

        if ($updated === 0) {
            return [
                'success' => false,
                'message' => Yii::t('GalleryPlusModule.base', 'Aucune image modifiable dans la sélection.'),
            ];
        }

        $this->invalidateGalleryFilterCache($space);
        $tiles = [];

        if (!empty($updatedIds)) {
            $freshImages = GalleryImage::find()
                ->where(['gallery_id' => $gallery->id, 'id' => $updatedIds])
                ->with(['content', 'file', 'creator'])
                ->all();
            GalleryImage::preloadTags($freshImages);

            foreach ($freshImages as $freshImage) {
                $tiles[(string)$freshImage->id] = $this->imageTilePayload($freshImage, $gallery);
            }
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
            'tiles' => $tiles,
        ];
    }

    public function actionTagSuggestions($q = '', $category = 'keyword')
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        return [
            'results' => GalleryTagService::suggestions(
                $this->contentContainer,
                (string)$category,
                (string)$q,
            ),
        ];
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

    private function restoreFilterState(
        Space $space,
        string $context,
        string $formName,
        string $route,
        array $baseParams = [],
    ): ?Response {
        $params = GalleryFilterState::restoreOrStore($space, $context, $formName, $baseParams);

        if ($params === null) {
            return null;
        }

        return $this->redirect($space->createUrl($route, $params));
    }

    private function invalidateGalleryFilterCache(?Space $space = null): void
    {
        $space = $space ?? $this->contentContainer;

        if ($space instanceof Space) {
            GalleryFilterCache::invalidateSpace($space);
        }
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

        foreach ($uploads as $upload) {
            $uploadInfo = $upload->tempName !== '' && is_file($upload->tempName)
                ? @getimagesize($upload->tempName)
                : false;

            if (!is_array($uploadInfo) || empty($uploadInfo[0]) || empty($uploadInfo[1])) {
                throw new \RuntimeException(
                    Yii::t('GalleryPlusModule.base', 'Le fichier image est illisible ou corrompu.'),
                );
            }

            $sourceError = ImageVariant::validateDimensions((int)$uploadInfo[0], (int)$uploadInfo[1]);

            if ($sourceError !== null) {
                throw new \RuntimeException($sourceError);
            }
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

            // Decode the upload once to generate the card/board-strip variants
            // and derive the black-and-white flag from the same GD image.
            $prepared = ImageVariant::prepareFromContent($file, $originalContent, [
                ImageVariant::WIDTH_CARD,
                ImageVariant::WIDTH_STRIP,
            ], 'images');

            if (!empty($prepared['error'])) {
                throw new \RuntimeException((string)$prepared['error']);
            }

            $isBlackWhite = $prepared['is_black_white'];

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
                ImageVariant::purgeFile((int)$file->id);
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
