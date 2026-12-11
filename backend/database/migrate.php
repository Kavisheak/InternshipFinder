<?php
declare(strict_types=1);

/*
 * Database setup (CLI only).
 *
 *   php database/migrate.php            create DB if missing + run new migrations
 *   php database/migrate.php --seed     ... and load demo data (one user per role + sample postings)
 *   php database/migrate.php --fresh --seed   DROP the database first (development only!)
 *   php database/migrate.php --jobs     run the time-based jobs once
 *
 * Uses DB_* settings from backend/.env (default database name: internfinder).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$args = array_slice($argv, 1);
define('APP_ROOT_CLI', dirname(__DIR__));

// minimal env loader (same rules as bootstrap)
$envFile = APP_ROOT_CLI . '/.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if (getenv($k) === false) putenv("$k=" . trim($v, "\"'"));
    }
}
$cfg = fn($k, $d) => getenv($k) === false ? $d : getenv($k);
$host = $cfg('DB_HOST', '127.0.0.1');
$port = $cfg('DB_PORT', '3306');
$name = $cfg('DB_NAME', 'internfinder');
$user = $cfg('DB_USER', 'root');
$pass = $cfg('DB_PASS', '');

if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
    fwrite(STDERR, "Invalid DB_NAME\n");
    exit(1);
}

$server = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (in_array('--fresh', $args, true)) {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
    echo "Dropped database $name\n";
}
$server->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("SET time_zone = '+00:00'");
$pdo->exec("CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL)");
$done = $pdo->query("SELECT name FROM migrations")->fetchAll(PDO::FETCH_COLUMN);

$files = glob(__DIR__ . '/migrations/*.sql');
sort($files);
foreach ($files as $file) {
    $base = basename($file);
    if (in_array($base, $done, true)) continue;
    $sql = file_get_contents($file);
    // strip comments, split on semicolons at line ends
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', preg_split('/;\s*$/m', $sql))) as $stmt) {
        $pdo->exec($stmt);
    }
    $pdo->prepare("INSERT INTO migrations (name, applied_at) VALUES (?, UTC_TIMESTAMP())")->execute([$base]);
    echo "Applied $base\n";
}
echo "Database $name is up to date.\n";

if (in_array('--seed', $args, true)) {
    require __DIR__ . '/seed.php';
}

if (in_array('--jobs', $args, true)) {
    putenv("DB_NAME=$name");
    $_SERVER['REQUEST_METHOD'] = 'GET';
    require APP_ROOT_CLI . '/src/bootstrap.php';
    App\Jobs::tick(true);
    echo "Jobs ran.\n";
}
