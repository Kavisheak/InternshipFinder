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

    public static function query(string $key, $default = null)
    {
        return $_GET[$key] ?? $default;
    }

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }
}
