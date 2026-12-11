<?php
declare(strict_types=1);

/** Builds the router with every API route. Used by index.php and by database/api-docs.php. */
$router = new App\Router();
foreach (['auth', 'student', 'company', 'admin', 'internship', 'mentor', 'certificates', 'messages', 'cases', 'announcements', 'reports'] as $file) {
    App\Router::$group = $file;
    require __DIR__ . "/routes/$file.php";
}
return $router;
