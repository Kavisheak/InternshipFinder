<?php
declare(strict_types=1);

/*
 * InternFinder API front controller.
 * Apache: .htaccess rewrites /api/* here.  PHP dev server: php -S localhost:8000 index.php
 */

// PHP built-in server: let it serve nothing but the API.
if (PHP_SAPI === 'cli-server' && strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') === false) {
    http_response_code(404);
    echo 'Not found';
    return true;
}

require __DIR__ . '/src/bootstrap.php';

$router = require __DIR__ . '/src/routes.php';
$router->dispatch();
