<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\integration;

use humhub\modules\gallery_plus\permissions\CreateGallery;
use humhub\modules\gallery_plus\permissions\ManageAllGalleries;
use humhub\modules\space\models\Space;

class GalleryPermissionsTest extends GalleryIntegrationTestCase
{
    public function testCreateGalleryPermissionDefaults(): void
    {
        $permission = new CreateGallery();

        $this->assertSame('gallery_plus', $permission->getModuleId());
        $this->assertSame(1, $permission->getDefaultState(Space::USERGROUP_OWNER));
        $this->assertSame(1, $permission->getDefaultState(Space::USERGROUP_ADMIN));
        $this->assertSame(1, $permission->getDefaultState(Space::USERGROUP_MEMBER));
        $this->assertSame(0, $permission->getDefaultState(Space::USERGROUP_USER));
        $this->assertSame(0, $permission->getDefaultState(Space::USERGROUP_GUEST));

        $this->assertTrue($permission->canChangeState(Space::USERGROUP_MEMBER));
        $this->assertTrue($permission->canChangeState(Space::USERGROUP_ADMIN));
        $this->assertFalse($permission->canChangeState(Space::USERGROUP_GUEST));
        $this->assertFalse($permission->canChangeState(Space::USERGROUP_USER));
    }

    public function testManageAllGalleriesPermissionDefaults(): void
    {
        $permission = new ManageAllGalleries();

        $this->assertSame('gallery_plus', $permission->getModuleId());
        $this->assertSame(1, $permission->getDefaultState(Space::USERGROUP_OWNER));
        $this->assertSame(1, $permission->getDefaultState(Space::USERGROUP_ADMIN));
        $this->assertSame(0, $permission->getDefaultState(Space::USERGROUP_MEMBER));
        $this->assertSame(0, $permission->getDefaultState(Space::USERGROUP_USER));
        $this->assertSame(0, $permission->getDefaultState(Space::USERGROUP_GUEST));

        $this->assertTrue($permission->canChangeState(Space::USERGROUP_MEMBER));
        $this->assertFalse($permission->canChangeState(Space::USERGROUP_GUEST));
        $this->assertFalse($permission->canChangeState(Space::USERGROUP_USER));
    }
}
