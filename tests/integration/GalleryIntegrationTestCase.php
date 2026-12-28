<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\integration;

use humhub\modules\gallery_plus\components\GalleryFilterCache;
use humhub\modules\space\models\Space;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\db\Transaction;

abstract class GalleryIntegrationTestCase extends TestCase
{
    protected ?Transaction $transaction = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertStringContainsString('humhub_test', (string)Yii::$app->db->dsn, 'Les tests doivent cibler humhub_test.');
        Yii::$app->cache->flush();
        $this->transaction = Yii::$app->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->transaction !== null && $this->transaction->isActive) {
            $this->transaction->rollBack();
        }
        $this->transaction = null;
        Yii::$app->cache->flush();

        parent::tearDown();
    }

    protected function firstSpace(): Space
    {
        $space = Space::find()->orderBy(['id' => SORT_ASC])->one();
        $this->assertInstanceOf(Space::class, $space, 'Au moins un espace est requis dans la base de test.');
        $this->assertGreaterThan(0, GalleryFilterCache::scopeId($space));

        return $space;
    }

    protected function firstUserId(): ?int
    {
        $id = Yii::$app->db->createCommand('SELECT id FROM user ORDER BY id ASC LIMIT 1')->queryScalar();

        return $id !== false && $id !== null ? (int)$id : null;
    }
}
