<?php
declare(strict_types=1);

namespace App;

class Settings
{
    /** key => [default, type, label] */
    public const DEFAULTS = [
        'student_registration_open' => ['1', 'bool', 'Allow student self-registration'],
        'company_registration_open' => ['1', 'bool', 'Allow company self-registration'],
        'require_email_verification' => ['0', 'bool', 'Require email verification before login'],
        'moderate_postings' => ['0', 'bool', 'Postings need admin approval before publishing'],
        'max_active_applications' => ['10', 'int', 'Max active applications per student'],
        'offer_acceptance_days' => ['7', 'int', 'Default offer acceptance window (days)'],
        'min_profile_completeness' => ['80', 'int', 'Minimum profile completeness to apply (%)'],
        'max_failed_logins' => ['5', 'int', 'Failed logins before lockout'],
        'lockout_minutes' => ['15', 'int', 'Lockout duration (minutes)'],
        'default_mentor_capacity' => ['3', 'int', 'Default max interns per mentor'],
        'min_attendance_percent' => ['80', 'int', 'Minimum attendance for completion (%)'],
        'max_cv_mb' => ['5', 'int', 'Max CV / document size (MB)'],
        'max_image_mb' => ['2', 'int', 'Max image size (MB)'],
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Db::all("SELECT `key`, `value` FROM settings") as $r) self::$cache[$r['key']] = $r['value'];
        }
        $out = [];
        foreach (self::DEFAULTS as $k => [$def]) $out[$k] = self::$cache[$k] ?? $def;
        foreach (self::$cache as $k => $v) if (!isset($out[$k])) $out[$k] = $v;
        return $out;
    }

    public static function get(string $key)
    {
        $all = self::all();
        return $all[$key] ?? (self::DEFAULTS[$key][0] ?? null);
    }

    public static function int(string $key): int
    {
        return (int)self::get($key);
    }

    public static function bool(string $key): bool
    {
        return (string)self::get($key) === '1';
    }

    public static function set(string $key, string $value): void
    {
        Db::exec("INSERT INTO settings (`key`, `value`, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), updated_at = VALUES(updated_at)", [$key, $value, now()]);
        self::$cache = null;
    }
}
