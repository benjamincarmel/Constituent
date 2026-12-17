<?php
/**
 * Bootstrap — loaded by index.php for every request.
 *  1. Loads config.php (or sends the visitor to install.php)
 *  2. Registers the autoloader for src/services and src/controllers
 *  3. Starts a hardened session and connects to the database
 */

define('CN_ROOT', dirname(__DIR__));
define('CN_VERSION', '1.0.0');

if (!is_file(CN_ROOT . '/config.php')) {
    header('Location: install.php');
    exit;
}

$GLOBALS['CN_CONFIG'] = require CN_ROOT . '/config.php';

// Errors: verbose only when debug is on in config.php.
$debug = (bool)($GLOBALS['CN_CONFIG']['app']['debug'] ?? false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
date_default_timezone_set('UTC'); // everything is stored in UTC

require CN_ROOT . '/src/core/helpers.php';
require CN_ROOT . '/src/core/Database.php';
require CN_ROOT . '/src/core/Core.php';
require CN_ROOT . '/src/core/Auth.php';
require CN_ROOT . '/src/core/Icons.php';

// Autoload App\ClassName from src/services/ or src/controllers/.
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $name = substr($class, 4);
    foreach (['services', 'controllers'] as $dir) {
        $file = CN_ROOT . "/src/$dir/$name.php";
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

// Hardened session cookie.
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('cn_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// Basic security headers (pages that must be framed, like embeds, relax this themselves).
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

try {
    App\DB::connect($GLOBALS['CN_CONFIG']['db']);
    App\Migrator::migrate();
} catch (Throwable $e) {
    http_response_code(500);
    echo $debug ? '<pre>' . e($e->getMessage()) . '</pre>' : 'Database connection failed. Check config.php.';
    exit;
}
