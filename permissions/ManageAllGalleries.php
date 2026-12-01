<?php

namespace humhub\modules\gallery_plus\permissions;

use humhub\libs\BasePermission;
use humhub\modules\space\models\Space;
use Yii;

class ManageAllGalleries extends BasePermission
{
    protected $moduleId = 'gallery_plus';

    protected $defaultAllowedGroups = [
        Space::USERGROUP_OWNER,
        Space::USERGROUP_ADMIN,
    ];

    protected $fixedGroups = [
        Space::USERGROUP_GUEST,
        Space::USERGROUP_USER,
    ];

    public function getTitle()
    {
        return Yii::t('GalleryPlusModule.base', 'Gérer toutes les galeries');
    }

    public function getDescription()
    {
        return Yii::t('GalleryPlusModule.base', 'Permet de modifier ou supprimer les galeries des autres membres.');
    }
}
