<div
    class="gallery-plus-view-toggle"
    role="group"
    aria-label="<?= Yii::t('GalleryPlusModule.base', 'Affichage des galeries') ?>"
>
    <button
        type="button"
        class="btn btn-sm is-active"
        data-gp-view-toggle="grid"
        title="<?= Yii::t('GalleryPlusModule.base', 'Grille') ?>"
        aria-label="<?= Yii::t('GalleryPlusModule.base', 'Grille') ?>"
    >
        <i class="fa fa-th-large" aria-hidden="true"></i>
    </button>
    <button
        type="button"
        class="btn btn-sm"
        data-gp-view-toggle="list"
        title="<?= Yii::t('GalleryPlusModule.base', 'Liste') ?>"
        aria-label="<?= Yii::t('GalleryPlusModule.base', 'Liste') ?>"
    >
        <i class="fa fa-list" aria-hidden="true"></i>
    </button>
</div>
