<?php

namespace humhub\modules\gallery_plus\permissions;

use humhub\libs\BasePermission;
use humhub\modules\space\models\Space;
use Yii;

class CreateGallery extends BasePermission
{
    protected $moduleId = 'gallery_plus';

    protected $defaultAllowedGroups = [
        Space::USERGROUP_OWNER,
        Space::USERGROUP_ADMIN,
        Space::USERGROUP_MEMBER,
    ];

    protected $fixedGroups = [
        Space::USERGROUP_GUEST,
        Space::USERGROUP_USER,
    ];

    public function getTitle()
    {
        return Yii::t('GalleryPlusModule.base', 'Créer des galeries');
    }

    public function getDescription()
    {
        return Yii::t('GalleryPlusModule.base', 'Permet de créer et de gérer ses propres galeries.');
    }
}
