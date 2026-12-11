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
        'student_email_domains' => ['', 'text', 'Institution email domains (comma separated). Other student emails wait for admin approval. Empty = allow all'],
        'moderate_postings' => ['0', 'bool', 'Postings need admin approval before publishing'],
        'max_active_applications' => ['10', 'int', 'Max active applications per student'],
        'offer_acceptance_days' => ['7', 'int', 'Default offer acceptance window (days)'],
        'min_profile_completeness' => ['80', 'int', 'Minimum profile completeness to apply (%)'],
        'max_failed_logins' => ['5', 'int', 'Failed logins before lockout'],
        'lockout_minutes' => ['15', 'int', 'Lockout duration (minutes)'],
        'default_mentor_capacity' => ['3', 'int', 'Default max interns per mentor'],
        'allocation_escalate_days' => ['5', 'int', 'Alert HR and the admin when no mentor is assigned after (days)'],
        'stale_application_days' => ['14', 'int', 'Remind the company about unopened applications after (days); the admin is alerted 7 days later'],
        'timezone' => ['Asia/Colombo', 'text', 'Local time zone for reminders (e.g. Asia/Colombo)'],
        'min_attendance_percent' => ['80', 'int', 'Minimum attendance for completion (%)'],
        'max_cv_mb' => ['5', 'int', 'Max CV / document size (MB)'],
        'max_image_mb' => ['2', 'int', 'Max image size (MB)'],
        // ---- running internships (Phase 2)
        'late_after' => ['09:15', 'time', 'Check-in after this time counts as Late'],
        'work_hours_per_day' => ['8', 'int', 'Working hours per day (task planning warning)'],
        'min_log_percent' => ['80', 'int', 'Minimum daily-log submission rate for completion (%)'],
        'log_grace_days' => ['3', 'int', 'Days a daily log may still be submitted late (then it is Missed)'],
        'log_reminder_time' => ['20:00', 'time', 'Evening reminder if today\'s daily log is missing'],
        'review_reminder_hours' => ['48', 'int', 'Remind the mentor about unreviewed logs and tasks after (hours)'],
        'log_auto_approve_days' => ['7', 'int', 'Unreviewed logs auto-approve after (days)'],
        'leave_days_per_4_weeks' => ['1', 'int', 'Leave allowance (days per 4 weeks of internship)'],
        'mentor_leave_limit_days' => ['2', 'int', 'Mentor can approve leave up to (days); more goes to HR'],
        'attendance_correction_days' => ['14', 'int', 'Mentor may correct attendance up to (days back)'],
        'evaluation_criteria' => ['Technical skills, Problem solving, Communication, Teamwork, Punctuality, Initiative, Professionalism, Learning growth', 'text', 'Evaluation criteria (comma separated, each scored 1-5)'],
        'weight_mentor_evaluation' => ['70', 'int', 'Final score weight: mentor evaluations (%)'],
        'weight_logs' => ['15', 'int', 'Final score weight: daily-log submission rate (%)'],
        'weight_report' => ['15', 'int', 'Final score weight: final report rating (%)'],
        // ---- disputes and announcements (Phase 3)
        'dispute_window_days' => ['7', 'int', 'Days an intern has to dispute an evaluation or termination'],
        'dispute_response_days' => ['5', 'int', 'Working days HR has to respond before a dispute escalates to the admin'],
        'termination_review_days' => ['3', 'int', 'Working days the admin has to review a termination'],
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

    /** Evaluation criteria list from the comma separated setting. */
    public static function criteria(): array
    {
        $out = array_values(array_filter(array_map('trim', explode(',', (string)self::get('evaluation_criteria')))));
        return $out ?: ['Overall performance'];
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
