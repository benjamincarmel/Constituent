<?php
/**
 * Constituent — front controller.
 * Every request (except static assets) is routed through here.
 * Routes live in src/routes.php.
 */
require __DIR__ . '/src/bootstrap.php';

$router = new App\Router();
require __DIR__ . '/src/routes.php';

try {
    $router->dispatch((string)($_GET['r'] ?? ''), $_SERVER['REQUEST_METHOD'] ?? 'GET');
} catch (Throwable $e) {
    error_log('[constituent] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (config('app.debug')) {
        http_response_code(500);
        echo '<pre style="padding:20px">' . e($e) . '</pre>';
        exit;
    }
    abort(500, 'Something went wrong on our side. Please try again.');
}
