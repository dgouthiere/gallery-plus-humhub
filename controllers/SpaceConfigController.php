<?php

namespace humhub\modules\gallery_plus\controllers;

use humhub\modules\content\components\ContentContainerController;
use humhub\modules\gallery_plus\models\SpaceSettings;
use humhub\modules\gallery_plus\Module;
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
        $model->boardEnabled = $module instanceof Module && $module->isBoardEnabled($space);
        $model->maxImagesPerGallery = $module instanceof Module
            ? $module->getMaxImagesPerGallerySetting($space)
            : Module::DEFAULT_MAX_IMAGES;
        $model->unlimitedGalleryImages = $module instanceof Module && $module->isGalleryImagesUnlimited($space);
        $model->coverMaxSizeMb = $module instanceof Module
            ? $module->getCoverMaxSizeMb($space)
            : Module::DEFAULT_COVER_MAX_SIZE_MB;

        if ($model->load(Yii::$app->request->post()) && $model->validate()) {
            $settings = $module->settings->contentContainer($space);
            $settings->set('boardEnabled', (bool)$model->boardEnabled);
            $settings->set('unlimitedGalleryImages', (bool)$model->unlimitedGalleryImages);

            if (!$model->unlimitedGalleryImages) {
                $settings->set('maxImagesPerGallery', (int)$model->maxImagesPerGallery);
            }

            $settings->set('coverMaxSizeMb', (int)$model->coverMaxSizeMb);
            $this->view->saved();

            return $this->redirect($space->createUrl('/gallery_plus/space-config'));
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'GalleryPlus');

        return $this->render('index', [
            'model' => $model,
            'space' => $space,
            'module' => $module,
        ]);
    }
}
