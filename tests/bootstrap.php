<?php

declare(strict_types=1);

/**
 * Loads the Composer autoloader of the Teme site at TEME_PATH, or the one this folder sits in (Pest, Teme's contracts, Teme's own Tests\TestCase)
 * and maps this plugin's namespace, which Teme's autoloader does not know outside a running site.
 */
$site = getenv('TEME_PATH') ?: dirname(__DIR__, 4);

require $site.'/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'KraftySprouts\\Linkmend\\';

    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $file = dirname(__DIR__).'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

    if (is_file($file)) {
        require_once $file;
    }
});

require __DIR__.'/helpers.php';
