<?php

declare(strict_types=1);

/**
 * Shared PHPUnit bootstrap for GalleryPlus tests.
 *
 * Runs inside a HumHub installation. The protected directory can be overridden
 * with HUMHUB_PROTECTED when the module is not located under protected/modules.
 */

$protected = getenv('HUMHUB_PROTECTED');
if (!is_string($protected) || $protected === '') {
    $protected = dirname(__DIR__, 3);
}
$protected = rtrim(str_replace('\\', '/', $protected), '/');

$autoload = $protected . '/vendor/autoload.php';
$yii = $protected . '/vendor/yiisoft/yii2/Yii.php';
if (!is_file($autoload) || !is_file($yii)) {
    fwrite(STDERR, "HumHub vendor directory not found at {$protected}.\nSet HUMHUB_PROTECTED to the protected directory.\n");
    exit(1);
}

defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'test');
defined('YII_ENV_TEST') or define('YII_ENV_TEST', true);

require $autoload;
require $yii;

\Yii::setAlias('@humhub', $protected . '/humhub');
\Yii::setAlias('@modules', $protected . '/modules');
\Yii::setAlias('@runtime', sys_get_temp_dir());
\Yii::setAlias('@gallery_plus', dirname(__DIR__));

// HumHub resolves module namespaces through its ModuleManager at runtime.
// Register the same convention statically for unit tests that do not boot an application.
spl_autoload_register(static function (string $class) use ($protected): void {
    $prefix = 'humhub\\modules\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = $protected . '/modules/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require_once __DIR__ . '/support/TestImages.php';
