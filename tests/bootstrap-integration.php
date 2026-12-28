<?php

declare(strict_types=1);

/**
 * Bootstrap for database-backed GalleryPlus tests.
 *
 * Always targets a dedicated test database (humhub_test by default), never the
 * development database. The DSN can be overridden with VITRINE_TEST_DSN,
 * VITRINE_TEST_DB_USER and VITRINE_TEST_DB_PASSWORD.
 */

require __DIR__ . '/bootstrap.php';

$protected = getenv('HUMHUB_PROTECTED');
if (!is_string($protected) || $protected === '') {
    $protected = dirname(__DIR__, 3);
}
$protected = rtrim(str_replace('\\', '/', $protected), '/');

$dsn = getenv('GALLERY_PLUS_TEST_DSN');
if (!is_string($dsn) || $dsn === '') {
    $dsn = getenv('VITRINE_TEST_DSN');
}
if (!is_string($dsn) || $dsn === '') {
    $dsn = 'mysql:host=db;dbname=humhub_test';
}
if (stripos($dsn, 'humhub_dev') !== false) {
    fwrite(STDERR, "Refusing to run integration tests against the development database.\n");
    exit(1);
}

$username = getenv('GALLERY_PLUS_TEST_DB_USER');
if (!is_string($username) || $username === '') {
    $username = getenv('VITRINE_TEST_DB_USER');
}
if (!is_string($username) || $username === '') {
    $username = 'humhub';
}
$password = getenv('GALLERY_PLUS_TEST_DB_PASSWORD');
if (!is_string($password) || $password === '') {
    $password = getenv('VITRINE_TEST_DB_PASSWORD');
}
if (!is_string($password) || $password === '') {
    $password = 'humhub_dev_password';
}

$_ENV['HUMHUB_CONFIG__COMPONENTS__DB__DSN'] = $dsn;
$_ENV['HUMHUB_CONFIG__COMPONENTS__DB__USERNAME'] = $username;
$_ENV['HUMHUB_CONFIG__COMPONENTS__DB__PASSWORD'] = $password;

require $protected . '/humhub/services/BootstrapService.php';

$bootstrap = new \humhub\services\BootstrapService();
$config = $bootstrap->getConfig('console');
$config['id'] = 'gallery-plus-tests';
$config['components']['cache'] = ['class' => \yii\caching\ArrayCache::class];

new \humhub\components\console\Application($config);

\Yii::setAlias('@webroot', dirname($protected));
\Yii::setAlias('@web', 'http://localhost');

require __DIR__ . '/integration/GalleryIntegrationTestCase.php';
