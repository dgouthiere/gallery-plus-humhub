<?php

namespace humhub\modules\gallery_plus\controllers;

use humhub\modules\admin\components\Controller;
use humhub\modules\content\models\ContentTagRelation;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\modules\gallery_plus\models\GalleryImageTagAddition;
use humhub\widgets\modal\ModalClose;
use Yii;
use yii\data\ActiveDataProvider;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class TagController extends Controller
{
    public function actionIndex()
    {
        $categories = GalleryImageTag::getCategories();
        $category = (string)Yii::$app->request->get('category', 'genre');

        if (!isset($categories[$category])) {
            $category = 'genre';
        }

        $addModel = new GalleryImageTag();
        $addModel->category = $category;

        $maxSortOrder = GalleryImageTag::find()->max('sort_order');
        $addModel->sort_order = $maxSortOrder === null ? 0 : ((int)$maxSortOrder + 1);

        if ($addModel->load(Yii::$app->request->post())) {
            $addModel->category = $category;
            $addModel->addition->category = $category;
            $addModel->addition->description = (string)$addModel->description;

            if ($addModel->validate() && $addModel->save()) {
                $this->view->saved();
                return $this->redirect(['index', 'category' => $category]);
            }
        }

        if ($addModel->hasErrors()) {
            $this->view->error($addModel->getFirstError('name'));
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'Mots-clés des images');

        return $this->render('index', [
            'dataProvider' => new ActiveDataProvider([
                'query' => GalleryImageTag::findByCategory($category),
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
            $tag = $id > 0 ? GalleryImageTag::findOne($id) : null;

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
        $remainingIds = GalleryImageTag::findByCategory($category)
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

        return ['success' => true];
    }

    public function actionEdit($id)
    {
        $model = $this->findTag((int)$id);
        $model->description = $model->getDescription();
        $model->category = $model->getCategoryValue();

        if ($model->load(Yii::$app->request->post())) {
            $model->addition->category = (string)$model->category;
            $model->addition->description = (string)$model->description;

            if ($model->validate() && $model->save()) {
                return ModalClose::widget([
                    'saved' => true,
                    'script' => 'window.location.reload();',
                ]);
            }
        }

        return $this->renderAjax('edit', ['model' => $model]);
    }

    public function actionMerge($id)
    {
        $source = $this->findTag((int)$id);

        if ($source->getCategoryValue() !== 'keyword') {
            throw new NotFoundHttpException();
        }

        $targets = GalleryImageTag::findByCategory('keyword')
            ->andWhere(['!=', 'content_tag.id', $source->id])
            ->orderBy(['content_tag.name' => SORT_ASC])
            ->all();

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
                $error = Yii::t('GalleryPlusModule.base', 'Sélectionnez un mot-clé cible.');
            } else {
                $transaction = Yii::$app->db->beginTransaction();

                try {
                    foreach (ContentTagRelation::find()->where(['tag_id' => $source->id])->all() as $relation) {
                        $conflict = ContentTagRelation::find()
                            ->where([
                                'content_id' => $relation->content_id,
                                'tag_id' => $target->id,
                            ])
                            ->exists();

                        if ($conflict) {
                            $relation->delete();
                        } else {
                            $relation->updateAttributes(['tag_id' => $target->id]);
                        }
                    }

                    GalleryImageTagAddition::deleteAll(['tag_id' => $source->id]);
                    $source->delete();
                    $transaction->commit();

                    return ModalClose::widget([
                        'saved' => true,
                        'script' => 'window.location.reload();',
                    ]);
                } catch (\Throwable $e) {
                    $transaction->rollBack();
                    throw $e;
                }
            }
        }

        return $this->renderAjax('merge', [
            'source' => $source,
            'targets' => $targets,
            'error' => $error,
        ]);
    }

    public function actionDelete($id)
    {
        $this->forcePostRequest();

        $this->findTag((int)$id)->delete();

        if (Yii::$app->request->isAjax) {
            return $this->asJson([
                'success' => true,
                'message' => Yii::t('GalleryPlusModule.base', 'Le mot-clé a été supprimé.'),
            ]);
        }

        $category = (string)Yii::$app->request->get('category', 'genre');

        return $this->redirect(['index', 'category' => $category]);
    }

    private function findTag(int $id): GalleryImageTag
    {
        $model = GalleryImageTag::findOne($id);

        if ($model === null) {
            throw new NotFoundHttpException();
        }

        return $model;
    }
}
