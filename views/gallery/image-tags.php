<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\widgets\bootstrap\Button;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;
use yii\helpers\ArrayHelper;

/* @var $image GalleryImage */
/* @var $tags GalleryImageTag[] */
/* @var $selectedTagIds int[] */
/* @var $keywordTags GalleryImageTag[] */
/* @var $canManageAuthor bool */
/* @var $authorOptions array<int, string> */
/* @var $suggestionsUrl string */
/* @var $tagsUrl string */

$footer = ModalButton::cancel() . ' ' . Button::save()->submit();

$thumbnailUrl = $image->getThumbUrl(120);
$title = '<span>' . Html::encode(Yii::t('GalleryPlusModule.base', 'Modifier l’image')) . '</span>';

if ($thumbnailUrl !== '') {
    $title .= '<img class="gp-image-edit-thumb" src="' . Html::encode($thumbnailUrl) . '" alt="">';
}

$form = Modal::beginFormDialog([
    'title' => $title,
    'titleOptions' => ['class' => 'gp-image-edit-modal-title'],
    'footer' => $footer,
    'form' => [
        'action' => $tagsUrl,
        'options' => [
            'data-gp-image-tags-form' => '1',
            'data-gp-image-id' => (string)$image->id,
        ],
    ],
]);
?>

<?= $form->field($image, 'title')->textarea([
    'rows' => 2,
    'maxlength' => 255,
    'style' => 'resize: vertical;',
]) ?>

<?= $form->field($image, 'description')->textarea([
    'rows' => 3,
    'style' => 'resize: vertical;',
]) ?>

<?php if ($canManageAuthor && !empty($authorOptions)): ?>
    <div class="mb-3">
        <label class="form-label" for="gp-image-author">
            <?= Yii::t('GalleryPlusModule.base', 'Auteur') ?>
        </label>

        <?= Html::dropDownList('authorId', (int)$image->created_by, $authorOptions, [
            'id' => 'gp-image-author',
            'class' => 'form-select',
        ]) ?>

        <div class="form-text">
            <?= Yii::t('GalleryPlusModule.base', 'L’auteur doit être un membre connu de l’espace.') ?>
        </div>
    </div>
<?php endif; ?>

<hr class="my-3">

<div class="gp-image-tags-group">
    <strong class="gp-image-tags-group__title"><?= Yii::t('GalleryPlusModule.base', 'Mots-clés') ?></strong>

    <div class="gp-tag-input" data-gp-tag-input-box>
        <div class="gp-tag-input__chips" data-gp-tag-chips>
            <?php foreach ($keywordTags as $tag): ?>
                <span class="gp-tag-chip" data-gp-tag-chip data-gp-tag-name="<?= Html::encode($tag->name) ?>">
                    <span><?= Html::encode($tag->name) ?></span>
                    <button
                        type="button"
                        class="gp-tag-chip__remove"
                        data-gp-tag-remove
                        aria-label="<?= Yii::t('GalleryPlusModule.base', 'Retirer ce mot-clé') ?>"
                    >&times;</button>
                    <input type="hidden" name="keywords[]" value="<?= Html::encode($tag->name) ?>">
                </span>
            <?php endforeach; ?>
        </div>

        <input
            type="text"
            class="form-control gp-tag-input__field"
            data-gp-tag-input
            data-gp-tag-suggestions-url="<?= Html::encode($suggestionsUrl) ?>"
            placeholder="<?= Yii::t('GalleryPlusModule.base', 'Ajouter un mot-clé…') ?>"
            autocomplete="off"
        >
    </div>

    <div class="gp-tag-suggestions" data-gp-tag-suggestions hidden></div>

    <p class="text-body-secondary mt-2 mb-0">
        <?= Yii::t(
            'GalleryPlusModule.base',
            'Tapez un mot-clé. Les tags existants sont proposés pour éviter les doublons.',
        ) ?>
    </p>
</div>

<?php if (!empty($tags)): ?>
    <p class="text-body-secondary">
        <?= Yii::t('GalleryPlusModule.base', 'Sélectionnez un ou plusieurs genres pour cette image.') ?>
    </p>

    <?php
    $renderTagGroup = function (string $title, array $groupTags) use ($selectedTagIds): string {
        if (empty($groupTags)) {
            return '';
        }

        return '<div class="gp-image-tags-group">'
            . '<strong class="gp-image-tags-group__title">' . Html::encode($title) . '</strong>'
            . Html::checkboxList(
                'tagIds',
                $selectedTagIds,
                ArrayHelper::map($groupTags, 'id', 'name'),
                [
                    'class' => 'gp-image-tags-list',
                    'item' => function ($index, $label, $name, $checked, $value) {
                        return '<label class="form-check gp-image-tags-list__item">'
                            . Html::checkbox($name, $checked, [
                                'value' => $value,
                                'class' => 'form-check-input',
                            ])
                            . '<span class="form-check-label">'
                            . '<span class="gp-image-tags-list__name">' . Html::encode($label) . '</span>'
                            . '</span></label>';
                    },
                ],
            )
            . '</div>';
    };
    ?>

    <?= $renderTagGroup(Yii::t('GalleryPlusModule.base', 'Genres'), $tags) ?>
<?php endif; ?>

<label class="form-check gp-image-tags-list__item gp-image-tags-nb">
    <?= Html::checkbox('isBlackWhite', (bool)$image->is_black_white, [
        'value' => 1,
        'class' => 'form-check-input',
    ]) ?>
    <span class="form-check-label">
        <span class="gp-image-tags-list__name"><?= Yii::t('GalleryPlusModule.base', 'N/B') ?></span>
    </span>
</label>

<div class="gp-image-tags-error text-danger" data-gp-image-tags-error></div>

<?php Modal::endFormDialog(); ?>
