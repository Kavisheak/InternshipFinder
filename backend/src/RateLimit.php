<?php
declare(strict_types=1);

namespace App;

/** Fixed-window rate limiter stored in the database (works on shared XAMPP hosting without Redis). */
class RateLimit
{
    /** Count one hit for $key; fail with 429 once more than $max hits happen inside $windowSeconds. */
    public static function hit(string $key, int $max, int $windowSeconds, string $message = 'Too many attempts. Please wait a few minutes and try again.'): void
    {
        if ((string)env('RATE_LIMIT', '1') === '0') return;
        $key = substr($key, 0, 190);
        $cut = gmdate('Y-m-d H:i:s', time() - $windowSeconds);
        Db::exec("INSERT INTO rate_limits (k, hits, window_start) VALUES (?, 1, ?)
                  ON DUPLICATE KEY UPDATE hits = IF(window_start < ?, 1, hits + 1), window_start = IF(window_start < ?, VALUES(window_start), window_start)",
            [$key, now(), $cut, $cut]);
        if ((int)Db::value("SELECT hits FROM rate_limits WHERE k = ?", [$key]) > $max) {
            Audit::log('rate_limited', 'route', null, null, ['key' => preg_replace('/:[^:]*$/', ':*', $key)]);
            fail($message, 429);
        }
    }
}
