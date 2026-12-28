<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\integration;

use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\user\models\User;
use Yii;

class GalleryImageVitrineTest extends GalleryIntegrationTestCase
{
    protected function tearDown(): void
    {
        $this->switchUser(null);
        parent::tearDown();
    }

    private function switchUser(?User $user): void
    {
        Yii::$app->user->setIdentity($user);
        $property = new \ReflectionProperty(Yii::$app->user, 'permissionManager');
        $property->setAccessible(true);
        $property->setValue(Yii::$app->user, null);
    }

    public function testPhotoVitrineBadgeIsShownOnlyToUsersAllowedToEdit(): void
    {
        $admin = User::findOne(['username' => 'admin']);
        $this->assertNotNull($admin, 'Compte admin requis dans la base de test.');

        $imageId = Yii::$app->db->createCommand(
            'SELECT gi.id FROM gallery_plus_image gi '
            . 'INNER JOIN gallery_plus_gallery g ON g.id = gi.gallery_id '
            . 'INNER JOIN content c ON c.object_id = g.id AND c.object_model = :galleryModel '
            . 'WHERE gi.created_by = :userId AND c.created_by = :userId ORDER BY gi.id ASC LIMIT 1',
            [
                ':galleryModel' => \humhub\modules\gallery_plus\models\Gallery::class,
                ':userId' => (int)$admin->id,
            ]
        )->queryScalar();

        if ($imageId === false || $imageId === null) {
            $this->markTestSkipped('Aucune image de galerie éditable par admin dans la base de test.');
        }

        $image = GalleryImage::findOne((int)$imageId);
        $this->assertInstanceOf(GalleryImage::class, $image);
        $image->is_vitrine = 1;
        $image->is_black_white = 0;

        // Guest: no admin editing badge.
        $this->switchUser(null);
        $this->assertStringNotContainsString('Photo Vitrine', $image->getInfoBadgesHtml());

        // Admin/editor: badge is displayed.
        $this->switchUser($admin);
        $html = $image->getInfoBadgesHtml();
        $this->assertStringContainsString('Photo Vitrine', $html);
        $this->assertStringContainsString('gp-grid__tag--vitrine', $html);

        // Untagged: no badge.
        $image->is_vitrine = 0;
        $this->assertStringNotContainsString('Photo Vitrine', $image->getInfoBadgesHtml());
    }
}
