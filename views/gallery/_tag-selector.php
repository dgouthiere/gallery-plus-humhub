<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use yii\helpers\ArrayHelper;

/* @var $tags GalleryImageTag[] */
/* @var $selectedTagIds int[] */
/* @var $keywordTags GalleryImageTag[] */
/* @var $suggestionsUrl string */

$selectedTagIds = $selectedTagIds ?? [];
$keywordTags = $keywordTags ?? [];
?>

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
</div>

<?php if (!empty($tags)): ?>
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
