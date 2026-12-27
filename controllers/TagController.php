<?php

namespace humhub\modules\gallery_plus\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\content\models\ContentTagRelation;
use humhub\modules\gallery_plus\components\GalleryFilterCache;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\modules\gallery_plus\models\GalleryImageTagAddition;
use humhub\modules\space\models\Space;
use humhub\widgets\modal\ModalClose;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\db\Query;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class TagController extends ContentContainerController
{
    public $validContentContainerClasses = [Space::class];

    public function actionIndex()
    {
        $space = $this->requireSpaceAdmin();
        $categories = GalleryImageTag::getCategories();
        $category = (string)Yii::$app->request->get('category', 'genre');

        if (!isset($categories[$category])) {
            $category = 'genre';
        }

        $addModel = new GalleryImageTag($space);
        $addModel->category = $category;

        $maxSortOrder = GalleryImageTag::findByContainer($space)->max('sort_order');
        $addModel->sort_order = $maxSortOrder === null ? 0 : ((int)$maxSortOrder + 1);

        if ($addModel->load(Yii::$app->request->post())) {
            $addModel->category = $category;
            $addModel->addition->category = $category;
            $addModel->addition->description = (string)$addModel->description;

            if ($addModel->validate() && $addModel->save()) {
                GalleryFilterCache::invalidateSpace($space);
                $this->view->saved();

                return $this->redirect($space->createUrl('/gallery_plus/tag', [
                    'category' => $category,
                ]));
            }
        }

        if ($addModel->hasErrors()) {
            $this->view->error($addModel->getFirstError('name'));
        }

        $usageCounts = [];
        $usageRows = (new Query())
            ->select(['ctr.tag_id', 'usage_count' => new Expression('COUNT(*)')])
            ->from(['ctr' => 'content_tag_relation'])
            ->innerJoin(['ct' => 'content_tag'], 'ct.id = ctr.tag_id')
            ->where([
                'ct.module_id' => 'gallery_plus',
                'ct.type' => GalleryImageTag::class,
                'ct.contentcontainer_id' => GalleryImageTag::contentContainerId($space),
            ])
            ->groupBy('ctr.tag_id')
            ->all();

        foreach ($usageRows as $row) {
            $usageCounts[(int)$row['tag_id']] = (int)$row['usage_count'];
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Mots-clés des images');

        return $this->render('index', [
            'space' => $space,
            'usageCounts' => $usageCounts,
            'dataProvider' => new ActiveDataProvider([
                'query' => GalleryImageTag::findByCategory($category, $space),
                'pagination' => false,
                'sort' => false,
            ]),
            'addModel' => $addModel,
            'category' => $category,
            'categories' => $categories,
        ]);
    }

    public function actionReorder()
    {
        $this->forcePostRequest();
        $space = $this->requireSpaceAdmin();
        Yii::$app->response->format = Response::FORMAT_JSON;

        $category = (string)Yii::$app->request->post('category', '');
        $categories = GalleryImageTag::getCategories();

        if (!isset($categories[$category])) {
            Yii::$app->response->statusCode = 400;

            return ['success' => false];
        }

        $order = Yii::$app->request->post('order', []);

        if (!is_array($order)) {
            $order = [];
        }

        $position = 0;
        $seen = [];

        foreach ($order as $id) {
            $id = (int)$id;
            $tag = $id > 0 ? GalleryImageTag::findInSpace($id, $space) : null;

            if ($tag === null
                || $tag->getCategoryValue() !== $category
                || isset($seen[$id])) {
                continue;
            }

            $tag->updateAttributes(['sort_order' => $position]);
            $seen[$id] = true;
            $position++;
        }

        // Keep tags that were not part of the submitted order at the end.
        $remainingIds = GalleryImageTag::findByCategory($category, $space)
            ->select('content_tag.id')
            ->orderBy(null)
            ->column();

        foreach ($remainingIds as $id) {
            $id = (int)$id;

            if (isset($seen[$id])) {
                continue;
            }

            GalleryImageTag::updateAll(['sort_order' => $position], ['id' => $id]);
            $position++;
        }

        GalleryFilterCache::invalidateSpace($space);

        return ['success' => true];
    }

    public function actionEdit($id)
    {
        $space = $this->requireSpaceAdmin();
        $model = $this->findTag((int)$id, $space);
        $model->description = $model->getDescription();
        $model->category = $model->getCategoryValue();

        if ($model->load(Yii::$app->request->post())) {
            $model->addition->category = (string)$model->category;
            $model->addition->description = (string)$model->description;

            if ($model->validate() && $model->save()) {
                GalleryFilterCache::invalidateSpace($space);
                return ModalClose::widget([
                    'saved' => true,
                    'script' => 'window.location.reload();',
                ]);
            }
        }

        return $this->renderAjax('edit', [
            'space' => $space,
            'model' => $model,
        ]);
    }

    public function actionMerge($id)
    {
        $space = $this->requireSpaceAdmin();
        $source = $this->findTag((int)$id, $space);
        $category = (string)$source->getCategoryValue();

        if (!array_key_exists($category, GalleryImageTag::getCategories())) {
            throw new NotFoundHttpException();
        }

        $targets = GalleryImageTag::findByCategory($category, $space)
            ->andWhere(['!=', 'content_tag.id', $source->id])
            ->orderBy(['content_tag.name' => SORT_ASC])
            ->all();

        $sourceCount = (int)ContentTagRelation::find()
            ->where(['tag_id' => $source->id])
            ->count();

        $targetCounts = [];
        $targetIds = array_map(static function (GalleryImageTag $tag): int {
            return (int)$tag->id;
        }, $targets);

        if (!empty($targetIds)) {
            $usageRows = (new Query())
                ->select(['tag_id', 'usage_count' => new Expression('COUNT(*)')])
                ->from(ContentTagRelation::tableName())
                ->where(['tag_id' => $targetIds])
                ->groupBy('tag_id')
                ->all();

            foreach ($targetIds as $targetId) {
                $targetCounts[$targetId] = 0;
            }

            foreach ($usageRows as $row) {
                $targetId = (int)$row['tag_id'];

                if (array_key_exists($targetId, $targetCounts)) {
                    $targetCounts[$targetId] = (int)$row['usage_count'];
                }
            }
        }

        $error = null;

        if (Yii::$app->request->isPost) {
            $targetId = (int)Yii::$app->request->post('targetId', 0);
            $target = null;

            foreach ($targets as $candidate) {
                if ((int)$candidate->id === $targetId) {
                    $target = $candidate;
                    break;
                }
            }

            if ($target === null) {
                $error = Yii::t('GalleryPlusModule.base', 'Sélectionnez un tag cible.');
            } elseif (!Yii::$app->request->post('confirmIrreversible', false)) {
                $error = Yii::t(
                    'GalleryPlusModule.base',
                    'Vous devez confirmer que cette fusion est irréversible.',
                );
            } else {
                $transaction = Yii::$app->db->beginTransaction();

                try {
                    $moved = 0;
                    $duplicates = 0;

                    foreach (ContentTagRelation::find()->where(['tag_id' => $source->id])->all() as $relation) {
                        $conflict = ContentTagRelation::find()
                            ->where([
                                'content_id' => $relation->content_id,
                                'tag_id' => $target->id,
                            ])
                            ->exists();

                        if ($conflict) {
                            $relation->delete();
                            $duplicates++;
                        } else {
                            $relation->updateAttributes(['tag_id' => $target->id]);
                            $moved++;
                        }
                    }

                    GalleryImageTagAddition::deleteAll(['tag_id' => $source->id]);
                    $source->delete();
                    $transaction->commit();
                    GalleryFilterCache::invalidateSpace($space);

                    $message = Yii::t(
                        'GalleryPlusModule.base',
                        '« {source} » fusionné dans « {target} » : {moved} image(s) mise(s) à jour, {duplicates} doublon(s) supprimé(s).',
                        [
                            'source' => $source->name,
                            'target' => $target->name,
                            'moved' => $moved,
                            'duplicates' => $duplicates,
                        ],
                    );

                    return ModalClose::widget([
                        'success' => $message,
                        'script' => 'window.location.reload();',
                    ]);
                } catch (\Throwable $e) {
                    $transaction->rollBack();
                    throw $e;
                }
            }
        }

        return $this->renderAjax('merge', [
            'space' => $space,
            'source' => $source,
            'targets' => $targets,
            'targetCounts' => $targetCounts,
            'sourceCount' => $sourceCount,
            'error' => $error,
        ]);
    }

    public function actionDelete($id)
    {
        $this->forcePostRequest();
        $space = $this->requireSpaceAdmin();
        $this->findTag((int)$id, $space)->delete();
        GalleryFilterCache::invalidateSpace($space);

        if (Yii::$app->request->isAjax) {
            return $this->asJson([
                'success' => true,
                'message' => Yii::t('GalleryPlusModule.base', 'Le mot-clé a été supprimé.'),
            ]);
        }

        $category = (string)Yii::$app->request->get('category', 'genre');

        return $this->redirect($space->createUrl('/gallery_plus/tag', [
            'category' => $category,
        ]));
    }

    private function requireSpaceAdmin(): Space
    {
        $space = $this->contentContainer;

        if (!$space instanceof Space || !$space->isAdmin()) {
            throw new HttpException(403);
        }

        return $space;
    }

    private function findTag(int $id, Space $space): GalleryImageTag
    {
        $model = GalleryImageTag::findInSpace($id, $space);

        if ($model === null) {
            throw new NotFoundHttpException();
        }

        return $model;
    }
}
