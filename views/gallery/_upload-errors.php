<?php

use humhub\helpers\Html;

/* @var $model \yii\base\Model */

$errors = $model->getErrors('imageUploads');

if (empty($errors)) {
    return;
}
?>
<div class="invalid-feedback d-block" role="alert">
    <?php foreach ($errors as $error): ?>
        <div><?= Html::encode($error) ?></div>
    <?php endforeach; ?>
</div>
