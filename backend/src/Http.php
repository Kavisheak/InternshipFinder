<?php
declare(strict_types=1);

namespace App;

class Http
{
    private static ?array $body = null;

    public static function json($data, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** JSON body (or form fields for multipart requests). */
    public static function input(): array
    {
        if (self::$body !== null) return self::$body;
        $type = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($type, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $data = $raw === '' ? [] : json_decode($raw, true);
            if (!is_array($data)) fail('Request body must be valid JSON.', 400);
            self::$body = $data;
        } else {
            self::$body = $_POST;
        }
        return self::$body;
    }

    /**
     * Optimistic locking (spec J): forms send back the `_version` (the record's updated_at) they loaded.
     * If someone saved the record in between, the later save is refused and the user is told to refresh.
     */
    public static function checkVersion(?string $currentUtc): void
    {
        $sent = self::input()['_version'] ?? null;
        if ($sent === null || $sent === '' || $currentUtc === null) return;
        if ((string)$sent !== iso($currentUtc)) {
            fail('Someone else changed this record after you opened it. Refresh the page to see the latest version, then make your change again.', 409, ['code' => 'stale']);
        }
    }

    public static function query(string $key, $default = null)
    {
        return $_GET[$key] ?? $default;
    }

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }
}
