<?php

namespace humhub\modules\gallery_plus\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\gallery_plus\components\GalleryFilterCache;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryProject;
use humhub\modules\space\models\Space;
use humhub\widgets\modal\ModalClose;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\web\HttpException;
use yii\web\Response;

class ProjectController extends ContentContainerController
{
    public $validContentContainerClasses = [Space::class];

    public function actionIndex()
    {
        $space = $this->requireSpaceAdmin();
        $contentContainerId = GalleryProject::contentContainerId($space);

        $addModel = new GalleryProject([
            'contentcontainer_id' => $contentContainerId,
            'state' => GalleryProject::STATE_ACTIVE,
            'sort_order' => $this->nextSortOrder($contentContainerId),
        ]);

        if (Yii::$app->request->isPost && $addModel->load(Yii::$app->request->post())) {
            $addModel->contentcontainer_id = $contentContainerId;
            $addModel->state = GalleryProject::STATE_ACTIVE;
            $addModel->sort_order = $this->nextSortOrder($contentContainerId);

            if ($addModel->validate() && $addModel->save()) {
                GalleryFilterCache::invalidateSpace($space);
                $this->view->saved();
                return $this->redirect($this->indexUrl($space));
            }
        }

        if ($addModel->hasErrors()) {
            $this->view->error($addModel->getFirstError('name') ?: $addModel->getFirstError('description'));
        }

        $activeProvider = new ActiveDataProvider([
            'query' => GalleryProject::find()
                ->where([
                    'contentcontainer_id' => $contentContainerId,
                    'state' => GalleryProject::STATE_ACTIVE,
                ])
                ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC]),
            'pagination' => false,
            'sort' => false,
        ]);

        $deletedProjects = GalleryProject::find()
            ->where([
                'contentcontainer_id' => $contentContainerId,
                'state' => GalleryProject::STATE_DELETED,
            ])
            ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC])
            ->all();

        $galleryCounts = [];
        $projectIds = GalleryProject::find()
            ->select('id')
            ->where(['contentcontainer_id' => $contentContainerId])
            ->column();

        if (!empty($projectIds)) {
            $rows = Gallery::find()
                ->select(['project_id', 'gallery_count' => new Expression('COUNT(*)')])
                ->where(['project_id' => array_map('intval', $projectIds)])
                ->groupBy('project_id')
                ->asArray()
                ->all();

            foreach ($rows as $row) {
                $galleryCounts[(int)$row['project_id']] = (int)$row['gallery_count'];
            }
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Projets');

        return $this->render('index', [
            'space' => $space,
            'dataProvider' => $activeProvider,
            'deletedProjects' => $deletedProjects,
            'galleryCounts' => $galleryCounts,
            'addModel' => $addModel,
        ]);
    }

    public function actionView($id)
    {
        $space = $this->requireSpaceAdmin();
        $project = $this->findProject((int)$id, $space);

        return $this->renderAjax('view', [
            'space' => $space,
            'project' => $project,
        ]);
    }

    public function actionEdit($id)
    {
        $space = $this->requireSpaceAdmin();
        $project = $this->findProject((int)$id, $space);
        $contentContainerId = GalleryProject::contentContainerId($space);

        if ($project->load(Yii::$app->request->post())) {
            $project->contentcontainer_id = $contentContainerId;

            if ($project->validate() && $project->save()) {
                GalleryFilterCache::invalidateSpace($space);
                return ModalClose::widget([
                    'saved' => true,
                    'script' => 'window.location.reload();',
                ]);
            }
        }

        return $this->renderAjax('edit', [
            'space' => $space,
            'project' => $project,
        ]);
    }

    public function actionDelete($id)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $space = $this->requireSpaceAdmin();
        $project = $this->findProject((int)$id, $space);

        if ($project->isActive()) {
            $project->state = GalleryProject::STATE_DELETED;

            if ($project->save(false)) {
                GalleryFilterCache::invalidateSpace($space);
                $this->view->success(
                    Yii::t('GalleryPlusModule.base', 'Le projet a été supprimé.'),
                );
            } else {
                $this->view->error(
                    Yii::t('GalleryPlusModule.base', 'Impossible de supprimer ce projet.'),
                );
            }
        }

        return $this->redirect($this->indexUrl($space));
    }

    public function actionRestore($id)
    {
        if (!Yii::$app->request->isPost) {
            throw new HttpException(405);
        }

        $space = $this->requireSpaceAdmin();
        $project = $this->findProject((int)$id, $space);

        if ($project->isDeleted()) {
            $project->state = GalleryProject::STATE_ACTIVE;
            $project->sort_order = $this->nextSortOrder(GalleryProject::contentContainerId($space));

            if ($project->save(false)) {
                GalleryFilterCache::invalidateSpace($space);
                $this->view->success(
                    Yii::t('GalleryPlusModule.base', 'Le projet a été restauré.'),
                );
            } else {
                $this->view->error(
                    Yii::t('GalleryPlusModule.base', 'Impossible de restaurer ce projet.'),
                );
            }
        }

        return $this->redirect($this->indexUrl($space));
    }

    public function actionReorder()
    {
        if (!Yii::$app->request->isPost) {
            Yii::$app->response->format = Response::FORMAT_JSON;
            Yii::$app->response->statusCode = 405;

            return ['success' => false];
        }

        $space = $this->requireSpaceAdmin();
        Yii::$app->response->format = Response::FORMAT_JSON;

        $contentContainerId = GalleryProject::contentContainerId($space);
        $order = Yii::$app->request->post('order', []);

        if (!is_array($order)) {
            $order = [];
        }

        $validIds = GalleryProject::find()
            ->select('id')
            ->where([
                'contentcontainer_id' => $contentContainerId,
                'state' => GalleryProject::STATE_ACTIVE,
            ])
            ->column();
        $validIds = array_map('intval', $validIds);

        $position = 0;
        $seen = [];
        $updatedAt = date('Y-m-d H:i:s');
        $updatedBy = (int)Yii::$app->user->id;

        foreach ($order as $id) {
            $id = (int)$id;

            if (!in_array($id, $validIds, true) || isset($seen[$id])) {
                continue;
            }

            GalleryProject::updateAll([
                'sort_order' => $position,
                'updated_at' => $updatedAt,
                'updated_by' => $updatedBy,
            ], ['id' => $id]);
            $seen[$id] = true;
            $position++;
        }

        $remainingIds = GalleryProject::find()
            ->select('id')
            ->where([
                'contentcontainer_id' => $contentContainerId,
                'state' => GalleryProject::STATE_ACTIVE,
            ])
            ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC])
            ->column();

        foreach ($remainingIds as $id) {
            $id = (int)$id;

            if (isset($seen[$id])) {
                continue;
            }

            GalleryProject::updateAll([
                'sort_order' => $position,
                'updated_at' => $updatedAt,
                'updated_by' => $updatedBy,
            ], ['id' => $id]);
            $position++;
        }

        GalleryFilterCache::invalidateSpace($space);

        return ['success' => true];
    }

    private function requireSpaceAdmin(): Space
    {
        $space = $this->contentContainer;

        if (!$space instanceof Space || !$space->isAdmin()) {
            throw new HttpException(403);
        }

        return $space;
    }

    private function findProject(int $id, Space $space): GalleryProject
    {
        $project = GalleryProject::find()
            ->where([
                'id' => $id,
                'contentcontainer_id' => GalleryProject::contentContainerId($space),
            ])
            ->one();

        if ($project === null) {
            throw new HttpException(404);
        }

        return $project;
    }

    private function nextSortOrder(int $contentContainerId): int
    {
        $max = GalleryProject::find()
            ->where([
                'contentcontainer_id' => $contentContainerId,
                'state' => GalleryProject::STATE_ACTIVE,
            ])
            ->max('sort_order');

        return $max === null ? 0 : ((int)$max + 1);
    }

    private function indexUrl(Space $space): string
    {
        return $space->createUrl('/gallery_plus/project');
    }
}
