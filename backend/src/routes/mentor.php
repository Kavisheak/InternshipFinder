<?php
declare(strict_types=1);

use App\{Audit, Auth, Db, Http, Notify, Router, Settings, Workspace as W};
use function App\{fail, iso, json_list, now, skills_list, str, today, valid_date};

/** @var Router $router */
$M = ['mentor'];

/** Internships this mentor may work on (main mentor, or backup while the main mentor is away). */
$mine = function (string $extra = '', array $params = []): array {
    $sid = Auth::user()['staff_id'];
    return Db::all("SELECT i.id FROM internships i LEFT JOIN staff m ON m.id = i.mentor_staff_id
        WHERE (i.mentor_staff_id = ? OR (i.backup_mentor_staff_id = ? AND m.availability <> 'available')) $extra ORDER BY i.start_date",
        array_merge([$sid, $sid], $params));
};

$card = function (array $i, bool $withMetrics = true): array {
    $m = $withMetrics ? W::metrics($i) : null;
    $today = today();
    $yesterday = W::workingDays((int)$i['company_id'], (new DateTime($today))->modify('-7 day')->format('Y-m-d'), (new DateTime($today))->modify('-1 day')->format('Y-m-d'));
    $prevDay = $yesterday ? end($yesterday) : null;
    return [
        'id' => (int)$i['id'], 'status' => $i['status'], 'student_name' => $i['student_name'] ?: $i['student_email'], 'student_email' => $i['student_email'],
        'university' => $i['university'], 'title' => $i['title'], 'department' => $i['department'], 'start_date' => $i['start_date'], 'end_date' => $i['end_date'],
        'is_backup' => (int)$i['mentor_staff_id'] !== Auth::user()['staff_id'],
        'checked_in_today' => Db::value("SELECT status FROM attendance WHERE internship_id = ? AND att_date = ?", [$i['id'], $today]) ?: null,
        'tasks_today' => (int)Db::value("SELECT COUNT(*) FROM tasks WHERE internship_id = ? AND scheduled_date = ? AND status <> 'cancelled'", [$i['id'], $today]),
        'last_working_day' => $prevDay,
        'last_log_status' => $prevDay ? (Db::value("SELECT status FROM daily_logs WHERE internship_id = ? AND log_date = ?", [$i['id'], $prevDay]) ?: 'missing') : null,
        'metrics' => $m,
    ];
};

$router->get('/mentor/dashboard', function () use ($mine, $card) {
    $ids = array_column($mine("AND i.status IN ('onboarding','active','on_hold','extended','pending_completion')"), 'id');
    $cards = [];
    $evalsDue = [];
    foreach ($ids as $id) {
        $i = W::row((int)$id);
        $cards[] = $card($i);
        foreach (['mid', 'final'] as $k) {
            $w = W::evaluationWindow($i, $k);
            $st = Db::value("SELECT status FROM evaluations WHERE internship_id = ? AND type = ?", [$id, "mentor_$k"]);
            if ($w['open'] && in_array($st, [null, false, 'draft', 'returned'], true) && in_array($i['status'], ['active', 'extended', 'pending_completion'], true)) {
                $evalsDue[] = ['internship_id' => (int)$id, 'student_name' => $i['student_name'], 'type' => $k, 'status' => $st ?: 'not_started', 'opens' => $w['opens']];
            }
        }
    }
    $in = $ids ? implode(',', array_map('intval', $ids)) : '0';
    $old = gmdate('Y-m-d H:i:s', time() - 48 * 3600);
    $sid = Auth::user()['staff_id'];
    $starting = Db::all("SELECT i.id, i.start_date, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name FROM internships i LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
        WHERE i.mentor_staff_id = ? AND i.status = 'onboarding' AND i.start_date BETWEEN ? AND ?", [$sid, today(), (new DateTime(today()))->modify('+7 day')->format('Y-m-d')]);
    return [
        'interns' => $cards,
        'queue' => [
            'tasks_to_review' => (int)Db::value("SELECT COUNT(*) FROM tasks WHERE internship_id IN ($in) AND status = 'submitted'"),
            'tasks_overdue_review' => (int)Db::value("SELECT COUNT(*) FROM tasks WHERE internship_id IN ($in) AND status = 'submitted' AND submitted_at < ?", [$old]),
            'logs_to_review' => (int)Db::value("SELECT COUNT(*) FROM daily_logs WHERE internship_id IN ($in) AND status = 'submitted'"),
            'logs_overdue_review' => (int)Db::value("SELECT COUNT(*) FROM daily_logs WHERE internship_id IN ($in) AND status = 'submitted' AND submitted_at < ?", [$old]),
            'leave_pending' => (int)Db::value("SELECT COUNT(*) FROM leave_requests WHERE internship_id IN ($in) AND status = 'pending'"),
            'requests_pending' => (int)Db::value("SELECT COUNT(*) FROM internship_requests WHERE internship_id IN ($in) AND status = 'pending' AND type = 'attendance_correction'"),
            'reports_to_review' => (int)Db::value("SELECT COUNT(*) FROM final_reports WHERE internship_id IN ($in) AND status = 'submitted'"),
        ],
        'evaluations_due' => $evalsDue,
        'starting_this_week' => array_map(fn($s) => ['id' => (int)$s['id'], 'student_name' => $s['student_name'], 'start_date' => $s['start_date']], $starting),
    ];
}, $M);

$router->get('/mentor/interns', function () use ($mine, $card) {
    $out = [];
    foreach ($mine() as $r) {
        $i = W::row((int)$r['id']);
        $live = in_array($i['status'], ['onboarding', 'active', 'on_hold', 'extended', 'pending_completion'], true);
        $out[] = $card($i, $live);
    }
    return ['interns' => $out];
}, $M);

// ---------------------------------------------------------------- planner & tasks

$router->get('/mentor/planner', function () use ($mine) {
    $from = (string)Http::query('from', '');
    $to = (string)Http::query('to', '');
    if (!valid_date($from) || !valid_date($to) || $to < $from) {
        $from = (new DateTime(today()))->modify('monday this week')->format('Y-m-d');
        $to = (new DateTime($from))->modify('+4 day')->format('Y-m-d');
    }
    $ids = array_column($mine("AND i.status IN ('onboarding','active','extended','on_hold','pending_completion')"), 'id');
    $interns = [];
    $tasks = [];
    foreach ($ids as $id) {
        $i = W::row((int)$id);
        $leave = W::leaveDays((int)$id);
        $interns[] = ['id' => (int)$id, 'student_name' => $i['student_name'], 'status' => $i['status'], 'start_date' => $i['start_date'], 'end_date' => $i['end_date'],
            'holidays' => W::holidays((int)$i['company_id'], $from, $to), 'leave' => array_keys(array_filter($leave, fn($v, $d) => $d >= $from && $d <= $to, ARRAY_FILTER_USE_BOTH)),
            'can_plan' => in_array($i['status'], W::PLANNING, true)];
        foreach (Db::all("SELECT * FROM tasks WHERE internship_id = ? AND status <> 'cancelled' AND scheduled_date <= ? AND due_date >= ? ORDER BY scheduled_date", [$id, $to, $from]) as $t) {
            $tasks[] = ['id' => (int)$t['id'], 'internship_id' => (int)$id, 'title' => $t['title'], 'status' => $t['status'], 'priority' => $t['priority'], 'category' => $t['category'],
                'scheduled_date' => $t['scheduled_date'], 'due_date' => $t['due_date'], 'est_hours' => $t['est_hours'] !== null ? (float)$t['est_hours'] : null,
                'overdue' => in_array($t['status'], W::OPEN_TASK, true) && $t['due_date'] < today()];
        }
    }
    return ['from' => $from, 'to' => $to, 'interns' => $interns, 'tasks' => $tasks];
}, $M);

/** Create a task for one or many interns, optionally repeating daily or weekly. */
$router->post('/mentor/tasks', function () {
    $in = Http::input();
    $ids = array_values(array_unique(array_map('intval', (array)($in['internship_ids'] ?? []))));
    if (!$ids) fail('Choose at least one intern.');
    $repeat = (string)($in['repeat'] ?? 'none');
    if (!in_array($repeat, ['none', 'daily', 'weekly'], true)) fail('Choose how the task repeats.');
    $until = (string)($in['repeat_until'] ?? '');
    if ($repeat !== 'none' && (!valid_date($until) || $until < (string)($in['scheduled_date'] ?? ''))) fail('Choose the date the repeat ends.');

    $created = 0;
    $skipped = [];
    $warnings = [];
    Db::tx(function () use ($ids, $in, $repeat, $until, &$created, &$skipped, &$warnings) {
        foreach ($ids as $iid) {
            $i = W::access($iid);
            W::only($i, ['mentor'], 'plan tasks for this intern');
            W::requireStatus($i, W::PLANNING, "Tasks can be planned for {$i['student_name']} only while onboarding or active.");
            $dates = [(string)($in['scheduled_date'] ?? '')];
            if ($repeat !== 'none') {
                $dates = [];
                $step = $repeat === 'daily' ? '+1 day' : '+1 week';
                for ($d = new DateTime((string)$in['scheduled_date']), $end = new DateTime(min($until, $i['end_date'])); $d <= $end; $d->modify($step)) {
                    $s = $d->format('Y-m-d');
                    if (W::dayProblem($i, $s)) { $skipped[] = "$s ({$i['student_name']})"; continue; }
                    $dates[] = $s;
                }
                if (!$dates) fail("No working days in the repeat range for {$i['student_name']}.");
            }
            $offset = 0;
            if (valid_date((string)($in['due_date'] ?? '')) && valid_date((string)($in['scheduled_date'] ?? ''))) {
                $offset = (int)(new DateTime((string)$in['scheduled_date']))->diff(new DateTime((string)$in['due_date']))->format('%r%a');
            }
            foreach ($dates as $d) {
                $row = $in;
                $row['scheduled_date'] = $d;
                $due = (new DateTime($d))->modify("+$offset day")->format('Y-m-d');
                $row['due_date'] = $repeat === 'none' ? ($in['due_date'] ?? $d) : (W::dayProblem($i, $due) ? $d : $due);
                [$data, $warn] = ($GLOBALS['taskFields'])($row, $i);
                $warnings = array_merge($warnings, $warn);
                $tid = Db::insert('tasks', $data + ['internship_id' => $iid, 'created_by' => Auth::id(), 'status' => 'scheduled', 'created_at' => now()]);
                Db::insert('task_history', ['task_id' => $tid, 'from_status' => null, 'to_status' => 'scheduled', 'note' => 'Created', 'changed_by' => Auth::id(), 'created_at' => now()]);
                $created++;
            }
            Notify::user((int)$i['student_id'], 'task', count($dates) > 1 ? count($dates) . " new tasks: {$in['title']}" : "New task: {$in['title']}",
                'Scheduled ' . $dates[0] . (count($dates) > 1 ? ' (repeating)' : ''), W::studentLink('tasks'));
        }
    });
    Audit::log('tasks_created', 'task', null, null, ['count' => $created, 'interns' => $ids]);
    $msg = "$created task" . ($created === 1 ? '' : 's') . ' created.';
    if ($skipped) $msg .= ' Skipped non-working days: ' . implode(', ', array_slice($skipped, 0, 5)) . (count($skipped) > 5 ? '…' : '') . '.';
    return ['message' => $msg, 'created' => $created, 'warnings' => array_values(array_unique($warnings))];
}, $M);

// ---------------------------------------------------------------- reviews

$router->get('/mentor/reviews', function () use ($mine) {
    $ids = array_column($mine(), 'id');
    $in = $ids ? implode(',', array_map('intval', $ids)) : '0';
    $old = time() - 48 * 3600;
    $name = "CONCAT_WS(' ', sp.first_name, sp.last_name)";
    $tasks = Db::all("SELECT t.*, $name student_name FROM tasks t JOIN internships i ON i.id = t.internship_id LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
        WHERE t.internship_id IN ($in) AND t.status = 'submitted' ORDER BY t.submitted_at");
    $logs = Db::all("SELECT l.*, $name student_name FROM daily_logs l JOIN internships i ON i.id = l.internship_id LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
        WHERE l.internship_id IN ($in) AND l.status = 'submitted' ORDER BY l.log_date");
    $reports = Db::all("SELECT r.internship_id, r.submitted_at, $name student_name FROM final_reports r JOIN internships i ON i.id = r.internship_id LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
        WHERE r.internship_id IN ($in) AND r.status = 'submitted'");
    return [
        'tasks' => array_map(fn($t) => ['id' => (int)$t['id'], 'internship_id' => (int)$t['internship_id'], 'student_name' => $t['student_name'], 'title' => $t['title'],
            'due_date' => $t['due_date'], 'submitted_at' => iso($t['submitted_at']), 'is_late' => (bool)$t['is_late'], 'submission_type' => $t['submission_type'],
            'submission_text' => $t['submission_text'], 'submission_link' => $t['submission_link'], 'submission_file' => $t['submission_file_id'] ? (int)$t['submission_file_id'] : null,
            'acceptance_criteria' => $t['acceptance_criteria'], 'revision_count' => (int)$t['revision_count'], 'stale' => strtotime($t['submitted_at'] . ' UTC') < $old], $tasks),
        'logs' => array_map(fn($l) => ['id' => (int)$l['id'], 'internship_id' => (int)$l['internship_id'], 'student_name' => $l['student_name'], 'date' => $l['log_date'],
            'summary' => $l['summary'], 'entries' => json_list($l['entries']), 'blockers' => $l['blockers'], 'learnings' => $l['learnings'], 'plan_tomorrow' => $l['plan_tomorrow'],
            'total_hours' => (float)$l['total_hours'], 'is_late' => (bool)$l['is_late'], 'submitted_at' => iso($l['submitted_at']),
            'stale' => strtotime($l['submitted_at'] . ' UTC') < $old], $logs),
        'reports' => array_map(fn($r) => ['internship_id' => (int)$r['internship_id'], 'student_name' => $r['student_name'], 'submitted_at' => iso($r['submitted_at'])], $reports),
    ];
}, $M);

$router->post('/mentor/logs/bulk-approve', function () {
    $ids = array_values(array_unique(array_map('intval', (array)(Http::input()['ids'] ?? []))));
    if (!$ids) fail('Choose logs to approve.');
    $n = 0;
    foreach ($ids as $id) {
        $l = Db::one("SELECT * FROM daily_logs WHERE id = ?", [$id]);
        if (!$l || $l['status'] !== 'submitted') continue;
        $i = W::access((int)$l['internship_id']);
        W::only($i, ['mentor'], 'review logs');
        Db::update('daily_logs', ['status' => 'approved', 'reviewed_by' => Auth::id(), 'reviewed_at' => now(), 'updated_at' => now()], 'id = ?', [$id]);
        Notify::user((int)$i['student_id'], 'log', "Daily log for {$l['log_date']} approved", '', W::studentLink('logs'));
        $n++;
    }
    return ['message' => "$n log" . ($n === 1 ? '' : 's') . ' approved.'];
}, $M);

$router->get('/mentor/leave', function () use ($mine) {
    $ids = array_column($mine(), 'id');
    $in = $ids ? implode(',', array_map('intval', $ids)) : '0';
    $rows = Db::all("SELECT l.*, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name, f.original_name FROM leave_requests l JOIN internships i ON i.id = l.internship_id
        LEFT JOIN student_profiles sp ON sp.user_id = i.student_id LEFT JOIN files f ON f.id = l.file_id
        WHERE l.internship_id IN ($in) ORDER BY FIELD(l.status, 'pending', 'escalated') DESC, l.created_at DESC LIMIT 200");
    return ['limit' => Settings::int('mentor_leave_limit_days'), 'requests' => array_map(fn($l) => [
        'id' => (int)$l['id'], 'internship_id' => (int)$l['internship_id'], 'student_name' => $l['student_name'], 'type' => $l['type'],
        'from_date' => $l['from_date'], 'to_date' => $l['to_date'], 'half_day' => (bool)$l['half_day'], 'days' => (float)$l['days'], 'reason' => $l['reason'],
        'file' => $l['file_id'] ? ['id' => (int)$l['file_id'], 'name' => $l['original_name']] : null, 'status' => $l['status'],
        'decision_reason' => $l['decision_reason'], 'created_at' => iso($l['created_at']),
    ], $rows)];
}, $M);

// ---------------------------------------------------------------- profile

$router->get('/mentor/profile', function () {
    $s = Db::one("SELECT s.*, d.name department, c.name company_name FROM staff s LEFT JOIN departments d ON d.id = s.department_id JOIN companies c ON c.id = s.company_id WHERE s.id = ?", [Auth::user()['staff_id']]);
    return ['profile' => ['name' => $s['name'], 'email' => $s['email'], 'designation' => $s['designation'], 'department' => $s['department'], 'company_name' => $s['company_name'],
        'skills' => json_list($s['skills']), 'availability' => $s['availability'], 'unavailable_until' => $s['unavailable_until'],
        'max_interns' => (int)$s['max_interns'], 'load' => \App\Domain::mentorLoad((int)$s['id'])]];
}, $M);

$router->put('/mentor/profile', function () {
    $in = Http::input();
    $avail = (string)($in['availability'] ?? 'available');
    if (!in_array($avail, ['available', 'on_leave', 'unavailable'], true)) fail('Choose your availability.');
    $until = $avail === 'available' ? null : ((string)($in['unavailable_until'] ?? '') ?: null);
    if ($until && (!valid_date($until) || $until < today())) fail('Out-of-office end date must be today or later.');
    $sid = Auth::user()['staff_id'];
    Db::update('staff', ['designation' => str($in, 'designation', 120), 'skills' => json_encode(skills_list($in['skills'] ?? [])), 'availability' => $avail,
        'unavailable_until' => $until, 'updated_at' => now()], 'id = ?', [$sid]);
    Audit::log('mentor_profile_updated', 'staff', $sid, null, ['availability' => $avail, 'until' => $until]);
    if ($avail !== 'available') {
        // Tell the backup mentors that they now cover the queue.
        foreach (Db::all("SELECT DISTINCT backup_mentor_staff_id b FROM internships WHERE mentor_staff_id = ? AND backup_mentor_staff_id IS NOT NULL AND status IN ('onboarding','active','extended','on_hold','pending_completion')", [$sid]) as $r) {
            Notify::staff((int)$r['b'], 'mentor', 'You are covering as backup mentor', Auth::user()['name'] . ' is out of office' . ($until ? " until $until" : '') . '.', '/mentor');
        }
    }
    return ['message' => 'Profile saved.'];
}, $M);
