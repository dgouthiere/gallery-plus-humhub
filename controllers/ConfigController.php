<?php

namespace humhub\modules\gallery_plus\controllers;

use humhub\modules\admin\components\Controller;
use humhub\modules\gallery_plus\models\Settings;
use Yii;

class ConfigController extends Controller
{
    public function actionIndex()
    {
        $module = $this->module;
        $model = new Settings();
        $model->maxImagesPerGallery = $module->getMaxImagesPerGallerySetting();
        $model->unlimitedGalleryImages = $module->isGalleryImagesUnlimited();
        $model->coverMaxSizeMb = $module->getCoverMaxSizeMb();

        if ($model->load(Yii::$app->request->post()) && $model->validate()) {
            $module->settings->set('unlimitedGalleryImages', (bool)$model->unlimitedGalleryImages);

            if (!$model->unlimitedGalleryImages) {
                $module->settings->set('maxImagesPerGallery', (int)$model->maxImagesPerGallery);
            }

            $module->settings->set('coverMaxSizeMb', (int)$model->coverMaxSizeMb);
            $this->view->saved();

            return $this->redirect(['/gallery_plus/config']);
        }

        $this->view->title = Yii::t('GalleryPlusModule.base', 'GalleryPlus');

        return $this->render('index', [
            'model' => $model,
            'module' => $module,
        ]);
    }
}
