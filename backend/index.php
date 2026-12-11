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

$router = new App\Router();
require __DIR__ . '/src/routes/auth.php';
require __DIR__ . '/src/routes/student.php';
require __DIR__ . '/src/routes/company.php';
require __DIR__ . '/src/routes/admin.php';
require __DIR__ . '/src/routes/internship.php';
require __DIR__ . '/src/routes/mentor.php';
require __DIR__ . '/src/routes/certificates.php';
require __DIR__ . '/src/routes/messages.php';
require __DIR__ . '/src/routes/cases.php';
require __DIR__ . '/src/routes/announcements.php';
require __DIR__ . '/src/routes/reports.php';
$router->dispatch();
