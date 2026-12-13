<?php

namespace humhub\modules\gallery_plus\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\gallery_plus\models\SpaceSettings;
use humhub\modules\space\models\Space;
use Yii;
use yii\web\HttpException;

class SpaceConfigController extends ContentContainerController
{
    public $validContentContainerClasses = [Space::class];

    public function actionIndex()
    {
        $space = $this->contentContainer;

        if (!$space->isAdmin()) {
            throw new HttpException(403);
        }

        $module = Yii::$app->getModule('gallery_plus');
        $model = new SpaceSettings();
        $model->boardEnabled = $module->isBoardEnabled($space);

        if ($model->load(Yii::$app->request->post()) && $model->validate()) {
            $module->settings
                ->contentContainer($space)
                ->set('boardEnabled', (bool)$model->boardEnabled);

            $this->view->saved();

            return $this->redirect($space->createUrl('/gallery_plus/space-config'));
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'GalleryPlus');

        return $this->render('index', [
            'model' => $model,
            'space' => $space,
        ]);
    }
}
