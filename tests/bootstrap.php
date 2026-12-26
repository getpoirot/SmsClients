<?php
/**
 * Test bootstrap for Faraz SMS driver.
 *
 * Loads Composer autoload when available, otherwise registers a local
 * autoloader and lightweight Poirot stubs so the suite can run with PHP only.
 */

$root = dirname(__DIR__);

if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
}

if (!function_exists('Poirot\\Sms\\isValidMobileNum'))
    require $root . '/src/_functions.php';

if (!is_file($root . '/vendor/autoload.php')) {
    $apiClientRoots = array_filter([
        getenv('POIROT_API_CLIENT_PATH') ?: null,
        $root . '/vendor/poirot/api-client',
        '/tmp/poirot-apiclient',
    ]);

    $stdRoots = array_filter([
        getenv('POIROT_STD_PATH') ?: null,
        $root . '/vendor/poirot/std',
    ]);

    spl_autoload_register(function ($class) use ($root, $apiClientRoots, $stdRoots) {
        $map = [
            'Poirot\\Sms\\'       => $root . '/src/',
            'Module\\SmsClients\\'=> $root . '/mod/',
        ];

        foreach ($map as $prefix => $dir) {
            if (strpos($class, $prefix) === 0) {
                $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                $file = $dir . $relative;
                if (is_file($file)) {
                    require $file;
                    return;
                }
            }
        }

        if (strpos($class, 'Poirot\\ApiClient\\') === 0) {
            $relative = str_replace('\\', '/', substr($class, strlen('Poirot\\ApiClient\\'))) . '.php';
            foreach ($apiClientRoots as $dir) {
                $file = rtrim($dir, '/') . '/' . $relative;
                if (is_file($file)) {
                    require $file;
                    return;
                }
            }
        }

        if (strpos($class, 'Poirot\\Std\\') === 0) {
            $relative = str_replace('\\', '/', substr($class, strlen('Poirot\\Std\\'))) . '.php';
            foreach ($stdRoots as $dir) {
                $file = rtrim($dir, '/') . '/' . $relative;
                if (is_file($file)) {
                    require $file;
                    return;
                }
            }
        }
    });

}

require __DIR__ . '/stubs/poirot_std.php';
