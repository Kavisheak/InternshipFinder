<?php
declare(strict_types=1);

namespace App;

/**
 * Announcements: who receives them, which ones a user sees right now, and delivery
 * (an in-app notification for every recipient, plus email when asked) once they start.
 *
 *   platform scope (admin):   audience all | student | company | mentor
 *   company scope (HR):       audience interns | mentors | all, optionally only one posting's interns
 *   mentor scope (mentor):    audience interns (the mentor's own interns)
 */
class Announcements
{
    /** Internship statuses whose interns receive company / mentor announcements. */
    public const RUNNING = ['onboarding', 'active', 'extended', 'on_hold', 'pending_completion'];

    public static function statusOf(array $a): string
    {
        $now = now();
        if ($a['withdrawn_at']) return 'withdrawn';
        if ($a['starts_at'] > $now) return 'scheduled';
        if ($a['expires_at'] && $a['expires_at'] <= $now) return 'expired';
        return 'live';
    }

    /** User ids that receive an announcement. */
    public static function recipients(array $a): array
    {
        $in = "'" . implode("','", self::RUNNING) . "'";
        $ids = [];
        if ($a['scope'] === 'platform') {
            $roles = $a['audience'] === 'all' ? ['student', 'company', 'mentor'] : [$a['audience']];
            $marks = implode(',', array_fill(0, count($roles), '?'));
            $ids = array_column(Db::all("SELECT id FROM users WHERE role IN ($marks) AND status = 'active' AND deleted_at IS NULL", $roles), 'id');
        } elseif ($a['scope'] === 'company') {
            if (in_array($a['audience'], ['interns', 'all'], true)) {
                $sql = "SELECT DISTINCT student_id FROM internships WHERE company_id = ? AND status IN ($in)";
                $params = [$a['company_id']];
                if ($a['posting_id']) {
                    $sql .= ' AND posting_id = ?';
                    $params[] = $a['posting_id'];
                }
                $ids = array_column(Db::all($sql, $params), 'student_id');
            }
            if (in_array($a['audience'], ['mentors', 'all'], true)) {
                $ids = array_merge($ids, array_column(Db::all("SELECT s.user_id FROM staff s JOIN users u ON u.id = s.user_id
                    WHERE s.company_id = ? AND s.is_active = 1 AND u.status = 'active'", [$a['company_id']]), 'user_id'));
            }
        } else {
            $ids = array_column(Db::all("SELECT DISTINCT student_id FROM internships WHERE mentor_staff_id = ? AND status IN ($in)", [$a['staff_id']]), 'student_id');
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** Is this announcement addressed to the user? (cheap check used for the banner) */
    public static function matches(array $a, array $user, array $ctx): bool
    {
        if ($a['scope'] === 'platform') return $a['audience'] === 'all' || $a['audience'] === $user['role'];
        if ($a['scope'] === 'company') {
            if ($user['role'] === 'student') {
                if (!in_array($a['audience'], ['interns', 'all'], true)) return false;
                foreach ($ctx['internships'] as $i) {
                    if ((int)$i['company_id'] === (int)$a['company_id'] && (!$a['posting_id'] || (int)$a['posting_id'] === (int)$i['posting_id'])) return true;
                }
                return false;
            }
            return $user['role'] === 'mentor' && in_array($a['audience'], ['mentors', 'all'], true) && (int)$a['company_id'] === (int)$user['company_id'];
        }
        if ($user['role'] !== 'student') return false;
        foreach ($ctx['internships'] as $i) if ((int)$i['mentor_staff_id'] === (int)$a['staff_id']) return true;
        return false;
    }

    /** Live announcements for a user, newest first, with a dismissed flag. */
    public static function forUser(array $user): array
    {
        $ctx = ['internships' => []];
        if ($user['role'] === 'student') {
            $in = "'" . implode("','", self::RUNNING) . "'";
            $ctx['internships'] = Db::all("SELECT company_id, posting_id, mentor_staff_id FROM internships WHERE student_id = ? AND status IN ($in)", [$user['id']]);
        }
        $now = now();
        $rows = Db::all("SELECT a.*, c.name company_name, s.name staff_name, d.created_at dismissed_at
            FROM announcements a LEFT JOIN companies c ON c.id = a.company_id LEFT JOIN staff s ON s.id = a.staff_id
            LEFT JOIN announcement_dismissals d ON d.announcement_id = a.id AND d.user_id = ?
            WHERE a.withdrawn_at IS NULL AND a.starts_at <= ? AND (a.expires_at IS NULL OR a.expires_at > ?)
            ORDER BY a.starts_at DESC LIMIT 100", [$user['id'], $now, $now]);
        $out = [];
        foreach ($rows as $a) {
            if (!self::matches($a, $user, $ctx)) continue;
            $out[] = [
                'id' => (int)$a['id'], 'title' => $a['title'], 'body' => $a['body'], 'level' => $a['level'],
                'from' => match ($a['scope']) { 'platform' => 'InternFinder', 'company' => $a['company_name'] . ' HR', default => $a['staff_name'] . ' (mentor)' },
                'scope' => $a['scope'], 'starts_at' => iso($a['starts_at']), 'expires_at' => iso($a['expires_at']), 'dismissed' => (bool)$a['dismissed_at'],
            ];
        }
        return $out;
    }

    /** Send the in-app notification (and email) to every recipient. Runs once per announcement. */
    public static function deliver(int $id): int
    {
        $a = Db::one("SELECT a.*, c.name company_name, s.name staff_name FROM announcements a LEFT JOIN companies c ON c.id = a.company_id
            LEFT JOIN staff s ON s.id = a.staff_id WHERE a.id = ?", [$id]);
        if (!$a || (int)$a['delivered'] || $a['withdrawn_at'] || $a['starts_at'] > now()) return 0;
        // Claim it first so two overlapping requests never deliver twice.
        if (!Db::exec("UPDATE announcements SET delivered = 1 WHERE id = ? AND delivered = 0", [$id])) return 0;
        $from = match ($a['scope']) { 'platform' => 'InternFinder', 'company' => $a['company_name'], default => $a['staff_name'] };
        $ids = self::recipients($a);
        $roles = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (Db::all('SELECT id, role FROM users WHERE id IN (' . implode(',', $chunk) . ')') as $r) $roles[(int)$r['id']] = $r['role'];
        }
        foreach ($ids as $uid) {
            Notify::user($uid, 'announcement', "$from: {$a['title']}", mb_substr($a['body'], 0, 300), '/' . ($roles[$uid] ?? 'student') . '/announcements', (bool)$a['send_email']);
        }
        Db::update('announcements', ['recipients' => count($ids)], 'id = ?', [$id]);
        return count($ids);
    }
}
