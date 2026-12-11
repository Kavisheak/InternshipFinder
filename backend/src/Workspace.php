<?php
declare(strict_types=1);

namespace App;

use DateTime;

/**
 * The running internship ("workspace"): who may see and do what, the working-day
 * calendar, progress metrics, risk flags, the completion checklist and the final score.
 * Shared by the student, mentor, company (HR) and admin views.
 */
class Workspace
{
    public const TASK = [
        'scheduled' => ['in_progress', 'submitted', 'cancelled'],
        'in_progress' => ['submitted', 'cancelled'],
        'submitted' => ['approved', 'revision_requested', 'cancelled'],
        'revision_requested' => ['in_progress', 'submitted', 'cancelled'],
        'approved' => [],
        'cancelled' => [],
    ];
    public const LOG = [
        'draft' => ['submitted'],
        'submitted' => ['approved', 'returned'],
        'returned' => ['submitted'],
        'approved' => [],
    ];
    public const LEAVE = [
        'pending' => ['approved', 'rejected', 'escalated', 'cancelled'],
        'escalated' => ['approved', 'rejected', 'cancelled'],
        'approved' => ['cancelled'],
        'rejected' => [], 'cancelled' => [],
    ];

    /** Statuses where day-to-day work (tasks, logs, check-in) happens. */
    public const WORKING = ['active', 'extended'];
    /** Statuses where the mentor may plan tasks (orientation tasks are allowed while onboarding). */
    public const PLANNING = ['onboarding', 'active', 'extended'];
    public const OPEN_TASK = ['scheduled', 'in_progress', 'revision_requested'];

    // ------------------------------------------------------------------ access

    public static function row(int $id): ?array
    {
        return Db::one("SELECT i.*, p.title, p.mode, p.department_id, d.name department, c.name company_name, c.logo_file_id,
                c.status company_status, c.owner_user_id company_owner, c.address company_address, c.city company_city, c.website,
                o.stipend_amount, o.reporting_person, o.location,
                u.email student_email, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name, sp.university, sp.degree,
                m.name mentor_name, m.email mentor_email, m.designation mentor_designation, m.availability mentor_availability, m.user_id mentor_user_id,
                b.name backup_name, b.email backup_email, b.user_id backup_user_id
            FROM internships i JOIN postings p ON p.id = i.posting_id JOIN companies c ON c.id = i.company_id
            JOIN offers o ON o.id = i.offer_id JOIN users u ON u.id = i.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = i.student_id LEFT JOIN departments d ON d.id = p.department_id
            LEFT JOIN staff m ON m.id = i.mentor_staff_id LEFT JOIN staff b ON b.id = i.backup_mentor_staff_id
            WHERE i.id = ?", [$id]);
    }

    /**
     * Load an internship the current user may see. Returns the row with 'viewer' set to
     * student | mentor | company | admin. Anyone else gets 404 (no existence leak) and an audit entry.
     */
    public static function access(int $id): array
    {
        $u = Auth::user();
        if (!$u) fail('Please sign in to continue.', 401);
        $i = self::row($id);
        $viewer = null;
        if ($i) {
            if ($u['role'] === 'admin') $viewer = 'admin';
            elseif ($u['role'] === 'student' && (int)$i['student_id'] === $u['id']) $viewer = 'student';
            elseif ($u['role'] === 'company' && (int)$i['company_id'] === ($u['company_id'] ?? 0)) $viewer = 'company';
            elseif ($u['role'] === 'mentor') {
                if ((int)$i['mentor_staff_id'] === $u['staff_id']) $viewer = 'mentor';
                // The backup mentor takes over while the main mentor is unavailable.
                elseif ((int)$i['backup_mentor_staff_id'] === $u['staff_id'] && $i['mentor_availability'] !== 'available') $viewer = 'mentor';
            }
        }
        if (!$viewer) {
            Audit::log('access_denied', 'internship', $id, null, ['path' => Router::path()]);
            fail('Internship not found.', 404);
        }
        $i['viewer'] = $viewer;
        return $i;
    }

    /** Fail unless the viewer is one of $roles. */
    public static function only(array $i, array $roles, string $what = 'do this'): void
    {
        if (!in_array($i['viewer'], $roles, true)) fail("You cannot $what.", 403);
    }

    public static function requireStatus(array $i, array $statuses, string $msg): void
    {
        if (!in_array($i['status'], $statuses, true)) fail($msg, 409);
    }

    // ------------------------------------------------------------------ calendar

    public static function holidays(int $companyId, string $from, string $to): array
    {
        $out = [];
        foreach (Db::all("SELECT holiday_date, name FROM company_holidays WHERE company_id = ? AND holiday_date BETWEEN ? AND ?", [$companyId, $from, $to]) as $h) {
            $out[$h['holiday_date']] = $h['name'];
        }
        return $out;
    }

    public static function isWeekend(string $date): bool
    {
        return (int)(new DateTime($date))->format('N') >= 6;
    }

    /** Working days (Mon–Fri minus company holidays) between two dates, inclusive. */
    public static function workingDays(int $companyId, string $from, string $to): array
    {
        if ($to < $from) return [];
        $hol = self::holidays($companyId, $from, $to);
        $out = [];
        for ($d = new DateTime($from), $end = new DateTime($to); $d <= $end; $d->modify('+1 day')) {
            $s = $d->format('Y-m-d');
            if (!self::isWeekend($s) && !isset($hol[$s])) $out[] = $s;
        }
        return $out;
    }

    /** Approved leave days of an internship: date => 1 or 0.5. */
    public static function leaveDays(int $internshipId): array
    {
        $out = [];
        foreach (Db::all("SELECT from_date, to_date, half_day FROM leave_requests WHERE internship_id = ? AND status = 'approved'", [$internshipId]) as $l) {
            for ($d = new DateTime($l['from_date']), $end = new DateTime($l['to_date']); $d <= $end; $d->modify('+1 day')) {
                $out[$d->format('Y-m-d')] = (int)$l['half_day'] ? 0.5 : 1;
            }
        }
        return $out;
    }

    /** Why a date cannot be used for work (task due date, check-in, log), or null if it can. */
    public static function dayProblem(array $i, string $date, bool $allowLeave = false): ?string
    {
        if (!valid_date($date)) return 'Choose a valid date.';
        if ($date < $i['start_date']) return 'The date is before the internship starts (' . $i['start_date'] . ').';
        if ($date > $i['end_date']) return 'The date is after the internship ends (' . $i['end_date'] . ').';
        if (self::isWeekend($date)) return "$date is a weekend.";
        $hol = self::holidays((int)$i['company_id'], $date, $date);
        if ($hol) return "$date is a company holiday ({$hol[$date]}).";
        if (!$allowLeave && (self::leaveDays((int)$i['id'])[$date] ?? 0) >= 1) return "$date is an approved leave day for this intern.";
        return null;
    }

    /** Next working day on or after $date that is not leave (for "offer the next working day"). */
    public static function nextWorkingDay(array $i, string $date): ?string
    {
        $d = new DateTime(max($date, $i['start_date']));
        for ($n = 0; $n < 60; $n++, $d->modify('+1 day')) {
            $s = $d->format('Y-m-d');
            if ($s > $i['end_date']) return null;
            if (!self::dayProblem($i, $s)) return $s;
        }
        return null;
    }

    // ------------------------------------------------------------------ metrics

    public static function metrics(array $i): array
    {
        $today = today();
        $cid = (int)$i['company_id'];
        $id = (int)$i['id'];
        $started = $i['start_date'] <= $today && !in_array($i['status'], ['awaiting_mentor', 'onboarding', 'cancelled'], true);
        $all = self::workingDays($cid, $i['start_date'], $i['end_date']);
        $yesterday = (new DateTime($today))->modify('-1 day')->format('Y-m-d');
        $upTo = min($i['end_date'], $yesterday);
        $leave = self::leaveDays($id);
        $required = $started ? array_values(array_filter(self::workingDays($cid, $i['start_date'], $upTo), fn($d) => ($leave[$d] ?? 0) < 1)) : [];
        $reqCount = 0.0;
        foreach ($required as $d) $reqCount += 1 - ($leave[$d] ?? 0);

        $att = [];
        foreach (Db::all("SELECT att_date, status FROM attendance WHERE internship_id = ?", [$id]) as $a) $att[$a['att_date']] = $a['status'];
        $attended = 0.0;
        $absentRun = 0;
        $maxRun = 0;
        foreach ($required as $d) {
            $s = $att[$d] ?? 'absent';
            $attended += in_array($s, ['present', 'late', 'wfh'], true) ? 1 : ($s === 'half_day' ? 0.5 : 0);
            $absentRun = $s === 'absent' ? $absentRun + 1 : 0;
            $maxRun = max($maxRun, $absentRun);
        }
        // Days completed in an interrupted earlier placement count as attended (spec G: hours carry over).
        $carried = (float)($i['carried_days'] ?? 0);
        $attendedOwn = $attended;
        $attendancePct = ($reqCount + $carried) > 0 ? round(min(100, ($attended + $carried) / ($reqCount + $carried) * 100), 1) : 100.0;

        $logs = [];
        foreach (Db::all("SELECT log_date, status FROM daily_logs WHERE internship_id = ?", [$id]) as $l) $logs[$l['log_date']] = $l['status'];
        $submitted = 0;
        $missing7 = 0;
        $weekAgo = (new DateTime($today))->modify('-7 day')->format('Y-m-d');
        foreach ($required as $d) {
            $ok = in_array($logs[$d] ?? 'none', ['submitted', 'approved', 'returned'], true);
            if ($ok) $submitted++;
            elseif ($d >= $weekAgo) $missing7++;
        }
        $logPct = count($required) > 0 ? round($submitted / count($required) * 100, 1) : 100.0;

        $t = Db::one("SELECT COUNT(*) total, SUM(status = 'approved') approved, AVG(CASE WHEN status = 'approved' THEN rating END) rating,
                SUM(status IN ('scheduled','in_progress','revision_requested') AND due_date < ?) overdue,
                SUM(status = 'submitted') to_review, SUM(revision_count) revisions,
                SUM(status = 'approved' AND is_late = 0) on_time
            FROM tasks WHERE internship_id = ? AND status <> 'cancelled'", [$today, $id]);
        $tasksTotal = (int)$t['total'];
        $approved = (int)$t['approved'];
        $overdue = (int)$t['overdue'];

        $elapsedAll = count(array_filter($all, fn($d) => $d <= $today));
        $progress = count($all) ? round(min(100, $elapsedAll / count($all) * 100)) : 0;

        $min = Settings::int('min_attendance_percent');
        $reasons = [];
        $risk = 'green';
        if ($started) {
            if ($attendancePct < $min) $reasons[] = "Attendance {$attendancePct}% is below {$min}%";
            if ($overdue >= 3) $reasons[] = "$overdue overdue tasks";
            if ($missing7 >= 2) $reasons[] = "$missing7 missing logs in the last 7 days";
            if ($maxRun >= 3) $reasons[] = "$maxRun consecutive absences";
            if (empty($i['start_confirmed_at']) && (int)($i['start_notice'] ?? 0) >= 2) $reasons[] = 'Start not confirmed by the intern';
            if ($reasons) $risk = 'red';
            elseif ($attendancePct < $min + 10 || $overdue > 0 || $missing7 > 0) {
                $risk = 'amber';
                if ($overdue > 0) $reasons[] = "$overdue overdue task" . ($overdue > 1 ? 's' : '');
                if ($missing7 > 0) $reasons[] = "$missing7 missing log" . ($missing7 > 1 ? 's' : '');
                if ($attendancePct < $min + 10) $reasons[] = "Attendance {$attendancePct}% is close to the minimum";
            }
        }

        $hours = (float)Db::value("SELECT COALESCE(SUM(total_hours), 0) FROM daily_logs WHERE internship_id = ? AND status IN ('submitted','approved')", [$id]);
        return [
            'started' => $started,
            'working_days_total' => count($all),
            'working_days_elapsed' => $elapsedAll,
            'working_days_remaining' => max(0, count($all) - $elapsedAll),
            'required_days' => $reqCount,
            'attended_days' => $attendedOwn + $carried,
            'carried_days' => $carried,
            'progress_percent' => $progress,
            'attendance_percent' => $attendancePct,
            'min_attendance_percent' => Settings::int('min_attendance_percent'),
            'consecutive_absences' => $maxRun,
            'leave_days_taken' => array_sum($leave),
            'log_percent' => $logPct,
            'logs_submitted' => $submitted,
            'logs_missing_7d' => $missing7,
            'logged_hours' => $hours,
            'tasks_total' => $tasksTotal,
            'tasks_approved' => $approved,
            'tasks_overdue' => $overdue,
            'tasks_to_review' => (int)$t['to_review'],
            'task_percent' => $tasksTotal ? round($approved / $tasksTotal * 100) : 0,
            'tasks_on_time_percent' => $approved ? round((int)$t['on_time'] / $approved * 100) : 0,
            'avg_task_rating' => $t['rating'] !== null ? round((float)$t['rating'], 2) : null,
            'task_revisions' => (int)$t['revisions'],
            'risk' => $risk,
            'risk_reasons' => $reasons,
        ];
    }

    // ------------------------------------------------------------------ windows

    /** Mid-term opens at 50% of the internship; final opens in the last 5 working days. */
    public static function evaluationWindow(array $i, string $kind): array
    {
        $today = today();
        if ($kind === 'mid') {
            $s = new DateTime($i['start_date']);
            $days = (int)$s->diff(new DateTime($i['end_date']))->days;
            $opens = (clone $s)->modify('+' . intdiv($days, 2) . ' day')->format('Y-m-d');
        } else {
            $wd = self::workingDays((int)$i['company_id'], $i['start_date'], $i['end_date']);
            $opens = $wd ? $wd[max(0, count($wd) - 5)] : $i['end_date'];
        }
        $open = $today >= $opens || $i['status'] === 'pending_completion';
        return ['opens' => $opens, 'open' => $open];
    }

    /** The final report opens in the last 10 working days. */
    public static function reportWindow(array $i): array
    {
        $wd = self::workingDays((int)$i['company_id'], $i['start_date'], $i['end_date']);
        $opens = $wd ? $wd[max(0, count($wd) - 10)] : $i['end_date'];
        return ['opens' => $opens, 'open' => today() >= $opens || $i['status'] === 'pending_completion'];
    }

    // ------------------------------------------------------------------ completion

    public static function checklist(array $i, ?array $m = null): array
    {
        $m = $m ?? self::metrics($i);
        $id = (int)$i['id'];
        $final = Db::one("SELECT status FROM evaluations WHERE internship_id = ? AND type = 'mentor_final'", [$id]);
        $report = Db::one("SELECT status FROM final_reports WHERE internship_id = ?", [$id]);
        $survey = Db::value("SELECT 1 FROM student_surveys WHERE internship_id = ?", [$id]);
        $open = (int)Db::value("SELECT COUNT(*) FROM internship_requests WHERE internship_id = ? AND status = 'pending' AND type IN ('extension','resignation','attendance_correction')", [$id]);
        $disputes = (int)Db::value("SELECT COUNT(*) FROM cases WHERE internship_id = ? AND kind = 'dispute' AND status IN ('open','responded','escalated')", [$id]);
        $minAtt = Settings::int('min_attendance_percent');
        $minLog = Settings::int('min_log_percent');
        $items = [
            ['key' => 'period', 'label' => 'Internship period has ended', 'met' => $i['end_date'] < today() || $i['status'] === 'pending_completion',
                'detail' => 'Ends ' . $i['end_date']],
            ['key' => 'attendance', 'label' => "Attendance at least {$minAtt}%", 'met' => $m['attendance_percent'] >= $minAtt, 'detail' => $m['attendance_percent'] . '%'],
            ['key' => 'logs', 'label' => "Daily logs submitted on at least {$minLog}% of days", 'met' => $m['log_percent'] >= $minLog, 'detail' => $m['log_percent'] . '%'],
            ['key' => 'evaluation', 'label' => 'Mentor final evaluation approved by HR', 'met' => ($final['status'] ?? '') === 'approved',
                'detail' => $final ? Workflow::label($final['status']) : 'Not started'],
            ['key' => 'report', 'label' => 'Final report approved by the mentor', 'met' => ($report['status'] ?? '') === 'approved',
                'detail' => $report ? Workflow::label($report['status']) : 'Not uploaded'],
            ['key' => 'survey', 'label' => 'Student feedback survey submitted', 'met' => (bool)$survey, 'detail' => $survey ? 'Submitted' : 'Not submitted'],
            ['key' => 'requests', 'label' => 'No open requests', 'met' => $open === 0, 'detail' => $open ? "$open open" : 'None'],
            ['key' => 'disputes', 'label' => 'No open disputes', 'met' => $disputes === 0, 'detail' => $disputes ? "$disputes open" : 'None'],
        ];
        return ['items' => $items, 'all_met' => !in_array(false, array_column($items, 'met'), true)];
    }

    /** Final score out of 100 using the configured weights; null parts count as 0. */
    public static function finalScore(array $i, ?array $m = null): array
    {
        $m = $m ?? self::metrics($i);
        $id = (int)$i['id'];
        $avg = [];
        foreach (Db::all("SELECT type, average FROM evaluations WHERE internship_id = ? AND type IN ('mentor_mid','mentor_final') AND status = 'approved'", [$id]) as $e) {
            $avg[$e['type']] = (float)$e['average'];
        }
        // Mid-term 30%, final 70% of the evaluation part (final only, if there is no mid-term).
        $eval = null;
        if (isset($avg['mentor_final'])) {
            $eval = isset($avg['mentor_mid']) ? $avg['mentor_mid'] * 0.3 + $avg['mentor_final'] * 0.7 : $avg['mentor_final'];
        }
        $reportRating = Db::value("SELECT rating FROM final_reports WHERE internship_id = ? AND status = 'approved'", [$id]);
        $wE = Settings::int('weight_mentor_evaluation');
        $wL = Settings::int('weight_logs');
        $wR = Settings::int('weight_report');
        $parts = [
            ['label' => 'Mentor evaluations', 'weight' => $wE, 'value' => $eval !== null ? round($eval, 2) . ' / 5' : '—', 'points' => $eval !== null ? $eval / 5 * $wE : 0],
            ['label' => 'Daily-log submission', 'weight' => $wL, 'value' => $m['log_percent'] . '%', 'points' => $m['log_percent'] / 100 * $wL],
            ['label' => 'Final report', 'weight' => $wR, 'value' => $reportRating !== null ? $reportRating . ' / 5' : '—', 'points' => $reportRating !== null ? (int)$reportRating / 5 * $wR : 0],
        ];
        $score = round(array_sum(array_column($parts, 'points')), 1);
        foreach ($parts as &$p) $p['points'] = round($p['points'], 1);
        $grade = $score >= 85 ? 'Distinction' : ($score >= 65 ? 'Merit' : ($score >= 50 ? 'Pass' : 'Not satisfactory'));
        return ['score' => $score, 'grade' => $grade, 'parts' => $parts, 'complete' => $eval !== null && $reportRating !== null];
    }

    // ------------------------------------------------------------------ onboarding

    public static function ensureOnboarding(array $i): void
    {
        if (in_array($i['status'], ['awaiting_mentor', 'cancelled'], true)) return;
        if (Db::value("SELECT 1 FROM onboarding_items WHERE internship_id = ?", [$i['id']])) return;
        $items = [
            ['Upload a copy of your ID', 'NIC or passport, for company records.', 'upload', 'student'],
            ['Sign and upload the internship agreement / NDA', 'Download it from your email, sign it and upload the scanned copy.', 'upload', 'student'],
        ];
        if ($i['stipend_amount'] !== null && (float)$i['stipend_amount'] > 0) {
            $items[] = ['Upload bank details for the stipend', 'A bank book copy or letter showing your account name and number.', 'upload', 'student'];
        }
        $items[] = ['System accounts and access created', 'Email, repositories, VPN or other tools the intern needs.', 'tick', 'company'];
        $items[] = ['Induction session completed', 'Company introduction, policies, health and safety.', 'tick', 'company'];
        $items[] = ['First-day instructions shared', 'Where to report, at what time, who to meet.', 'tick', 'company'];
        foreach ($items as $n => [$t, $d, $k, $o]) {
            Db::insert('onboarding_items', ['internship_id' => $i['id'], 'title' => $t, 'description' => $d, 'kind' => $k, 'owner' => $o, 'sort' => $n, 'created_at' => now()]);
        }
    }

    // ------------------------------------------------------------------ helpers

    public static function attach(int $fileId, int $internshipId): void
    {
        Db::exec("INSERT IGNORE INTO internship_files (file_id, internship_id, created_at) VALUES (?, ?, ?)", [$fileId, $internshipId, now()]);
    }

    /** Is $userId a party to the internship that owns this file? */
    public static function canReadFile(int $fileId, array $user): bool
    {
        $iid = Db::value("SELECT internship_id FROM internship_files WHERE file_id = ?", [$fileId]);
        if (!$iid) return false;
        $i = Db::one("SELECT i.student_id, i.company_id, i.mentor_staff_id, i.backup_mentor_staff_id FROM internships i WHERE i.id = ?", [$iid]);
        if (!$i) return false;
        return match ($user['role']) {
            'student' => (int)$i['student_id'] === $user['id'],
            'company' => (int)$i['company_id'] === ($user['company_id'] ?? 0),
            'mentor' => in_array($user['staff_id'] ?? 0, [(int)$i['mentor_staff_id'], (int)$i['backup_mentor_staff_id']], true),
            default => false,
        };
    }

    /** Notify the mentor (and backup if the mentor is away). */
    public static function notifyMentor(array $i, string $type, string $title, string $body = '', string $link = '', bool $email = false): void
    {
        Notify::staff($i['mentor_staff_id'] ? (int)$i['mentor_staff_id'] : null, $type, $title, $body, $link, $email);
        if ($i['backup_mentor_staff_id'] && ($i['mentor_availability'] ?? 'available') !== 'available') {
            Notify::staff((int)$i['backup_mentor_staff_id'], $type, $title, $body, $link, $email);
        }
    }

    public static function studentLink(string $tab = ''): string
    {
        return '/student/internship' . ($tab ? "?tab=$tab" : '');
    }

    public static function mentorLink(array $i, string $tab = ''): string
    {
        return '/mentor/interns/' . $i['id'] . ($tab ? "?tab=$tab" : '');
    }

    public static function companyLink(array $i, string $tab = ''): string
    {
        return '/company/interns/' . $i['id'] . ($tab ? "?tab=$tab" : '');
    }

    /** Local "now" as H:i in Asia/Colombo. */
    public static function localTime(): string
    {
        return (new DateTime('now', new \DateTimeZone(LOCAL_TZ)))->format('H:i');
    }
}
