<?php
declare(strict_types=1);

namespace App;

use PDO;

class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $host = env('DB_HOST', '127.0.0.1');
            $port = env('DB_PORT', '3306');
            $name = env('DB_NAME', 'internfinder');
            self::$pdo = new PDO(
                "mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",
                env('DB_USER', 'root'),
                env('DB_PASS', ''),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            self::$pdo->exec("SET time_zone = '+00:00'");
        }
        return self::$pdo;
    }

    public static function all(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = [])
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function exec(string $sql, array $params = []): int
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . "`) VALUES (" .
            implode(',', array_fill(0, count($cols), '?')) . ")";
        self::exec($sql, array_values($data));
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $set = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($data)));
        return self::exec("UPDATE `$table` SET $set WHERE $where", array_merge(array_values($data), $params));
    }

    public static function tx(callable $fn)
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) return $fn();
        $pdo->beginTransaction();
        try {
            $r = $fn();
            $pdo->commit();
            return $r;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Server-side table helper: search, filters, sort, pagination.
     * $base is "FROM ... WHERE ..." (must contain a WHERE clause).
     */
    public static function paginate(string $select, string $base, array $params, array $searchCols, array $sortable, string $defaultSort): array
    {
        $q = trim((string)Http::query('q', ''));
        if ($q !== '' && $searchCols) {
            $like = [];
            foreach ($searchCols as $c) {
                $like[] = "$c LIKE ?";
                $params[] = '%' . $q . '%';
            }
            $base .= ' AND (' . implode(' OR ', $like) . ')';
        }
        $total = (int)self::value("SELECT COUNT(*) $base", $params);

        $sortKey = (string)Http::query('sort', '');
        $order = $sortable[$sortKey] ?? $defaultSort;
        $dir = strtolower((string)Http::query('dir', '')) === 'asc' ? 'ASC' : 'DESC';
        if (!isset($sortable[$sortKey])) $dir = '';

        $perPage = max(1, min(500, (int)Http::query('per_page', 20)));
        $page = max(1, (int)Http::query('page', 1));
        $offset = ($page - 1) * $perPage;
        if (Http::query('export') === 'csv') {
            $perPage = 10000;
            $offset = 0;
        }

        $rows = self::all("SELECT $select $base ORDER BY $order $dir LIMIT $perPage OFFSET $offset", $params);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }
}
