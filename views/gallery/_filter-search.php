<?php

use humhub\helpers\Html;

/* @var $space \humhub\modules\space\models\Space */
/* @var $keywordFieldName string */
/* @var $tagFieldName string */
/* @var $keywordValue string */
/* @var $selectedIds int[] */
/* @var $options array<int, string> */

$selectedIds = array_values(array_unique(array_filter(array_map('intval', (array)$selectedIds))));
$suggestionsUrl = $space->createUrl('/gallery_plus/gallery/tag-suggestions', ['category' => 'keyword']);
?>

<div
    class="gp-filter-tag gp-filter-search"
    data-gp-filter-tag
    data-gp-filter-tag-name="<?= Html::encode($tagFieldName) ?>"
    data-gp-filter-tag-suggestions-url="<?= Html::encode($suggestionsUrl) ?>"
>
    <div class="gp-tag-input" data-gp-filter-tag-box>
        <div class="gp-tag-input__chips" data-gp-filter-tag-chips>
            <?php foreach ($selectedIds as $tagId): ?>
                <?php if (isset($options[$tagId])): ?>
                    <span
                        class="gp-tag-chip"
                        data-gp-filter-tag-chip
                        data-gp-filter-tag-id="<?= (int)$tagId ?>"
                        data-gp-filter-tag-label="<?= Html::encode($options[$tagId]) ?>"
                    >
                        <span><?= Html::encode($options[$tagId]) ?></span>
                        <button
                            type="button"
                            class="gp-tag-chip__remove"
                            data-gp-filter-tag-remove
                            aria-label="<?= Yii::t('GalleryPlusModule.base', 'Retirer ce mot-clé') ?>"
                        >&times;</button>
                        <input type="hidden" name="<?= Html::encode($tagFieldName) ?>" value="<?= (int)$tagId ?>">
                    </span>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <input
            type="text"
            class="form-control gp-tag-input__field"
            data-gp-filter-tag-input
            name="<?= Html::encode($keywordFieldName) ?>"
            value="<?= Html::encode($keywordValue) ?>"
            placeholder="<?= Yii::t('GalleryPlusModule.base', 'Rechercher dans les textes ou les mots-clés…') ?>"
            aria-label="<?= Yii::t('GalleryPlusModule.base', 'Recherche / Contient / mots clés') ?>"
            autocomplete="off"
        >
    </div>

    <div class="gp-tag-suggestions" data-gp-filter-tag-suggestions hidden></div>
</div>
