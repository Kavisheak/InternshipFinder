<?php
declare(strict_types=1);

/*
 * The internship workspace, shared by every role. Each endpoint loads the internship through
 * Workspace::access(), which works out whether the caller is the intern, their mentor, company HR
 * or an admin (anyone else gets 404), then checks what that viewer may do.
 */

use App\{Audit, Auth, Db, Files, Http, Notify, Router, Settings, Workflow, Workspace as W};
use function App\{fail, int_or_null, iso, json_list, now, str, today, valid_date};

/** @var Router $router */

$load = fn($p) => W::access((int)$p['id']);
$uid = fn() => Auth::id();

/** Load a child record and its internship, checking access. */
$child = function (string $table, int $id, string $what): array {
    $row = Db::one("SELECT * FROM `$table` WHERE id = ?", [$id]);
    if (!$row) fail("$what not found.", 404);
    $i = W::access((int)$row['internship_id']);
    return [$row, $i];
};

$taskOut = function (array $t): array {
    $open = in_array($t['status'], W::OPEN_TASK, true);
    return [
        'id' => (int)$t['id'], 'version' => iso($t['updated_at'] ?? $t['created_at']), 'internship_id' => (int)$t['internship_id'], 'title' => $t['title'], 'description' => $t['description'],
        'category' => $t['category'], 'priority' => $t['priority'], 'scheduled_date' => $t['scheduled_date'], 'due_date' => $t['due_date'],
        'est_hours' => $t['est_hours'] !== null ? (float)$t['est_hours'] : null, 'acceptance_criteria' => $t['acceptance_criteria'],
        'links' => json_list($t['links']), 'mandatory' => (bool)$t['mandatory'], 'submission_type' => $t['submission_type'],
        'status' => $t['status'], 'overdue' => $open && $t['due_date'] < today(), 'is_blocked' => (bool)$t['is_blocked'],
        'blocked_reason' => $t['blocked_reason'], 'submission_text' => $t['submission_text'], 'submission_link' => $t['submission_link'],
        'submission_file' => $t['submission_file_id'] ? (int)$t['submission_file_id'] : null, 'submitted_at' => iso($t['submitted_at']),
        'is_late' => (bool)$t['is_late'], 'rating' => $t['rating'] !== null ? (int)$t['rating'] : null, 'review_comment' => $t['review_comment'],
        'revision_count' => (int)$t['revision_count'], 'reviewed_at' => iso($t['reviewed_at']), 'cancel_reason' => $t['cancel_reason'],
        'student_name' => $t['student_name'] ?? null, 'created_at' => iso($t['created_at']),
    ];
};

$taskMove = function (array $t, string $to, ?string $note = null, array $extra = []): void {
    W::requireStatus(['status' => $t['status']], array_keys(array_filter(W::TASK, fn($n) => in_array($to, $n, true))),
        'This task cannot move from "' . Workflow::label($t['status']) . '" to "' . Workflow::label($to) . '".');
    Db::update('tasks', ['status' => $to, 'updated_at' => now()] + $extra, 'id = ?', [$t['id']]);
    Db::insert('task_history', ['task_id' => $t['id'], 'from_status' => $t['status'], 'to_status' => $to, 'note' => $note, 'changed_by' => Auth::id(), 'created_at' => now()]);
};

$logOut = function (array $l): array {
    return [
        'id' => (int)$l['id'], 'date' => $l['log_date'], 'entries' => json_list($l['entries']), 'summary' => $l['summary'],
        'blockers' => $l['blockers'], 'learnings' => $l['learnings'], 'plan_tomorrow' => $l['plan_tomorrow'],
        'total_hours' => (float)$l['total_hours'], 'status' => $l['status'], 'is_late' => (bool)$l['is_late'],
        'auto_approved' => (bool)$l['auto_approved'], 'review_comment' => $l['review_comment'],
        'submitted_at' => iso($l['submitted_at']), 'reviewed_at' => iso($l['reviewed_at']),
    ];
};

/** Last date a log for $date may be submitted (local calendar). */
$logDeadline = fn(string $date) => (new DateTime($date))->modify('+' . Settings::int('log_grace_days') . ' day')->format('Y-m-d');

$leaveBalance = function (array $i): array {
    $weeks = max(1, (int)ceil(((new DateTime($i['start_date']))->diff(new DateTime($i['end_date']))->days + 1) / 7));
    $allowance = (int)ceil($weeks / 4) * Settings::int('leave_days_per_4_weeks');
    $used = (float)Db::value("SELECT COALESCE(SUM(days), 0) FROM leave_requests WHERE internship_id = ? AND status = 'approved'", [$i['id']]);
    return ['allowance' => $allowance, 'used' => $used, 'remaining' => max(0, $allowance - $used), 'mentor_limit' => Settings::int('mentor_leave_limit_days')];
};

// ====================================================================== overview

$router->get('/internships/{id}', function ($p) use ($load) {
    $i = $load($p);
    W::ensureOnboarding($i);
    $m = W::metrics($i);
    $today = today();
    $att = Db::one("SELECT * FROM attendance WHERE internship_id = ? AND att_date = ?", [$i['id'], $today]);
    $hist = Db::all("SELECT h.from_status, h.to_status, h.reason, h.created_at, u.name FROM internship_status_history h
        LEFT JOIN users u ON u.id = h.changed_by WHERE h.internship_id = ? ORDER BY h.id", [$i['id']]);
    $start = new DateTime($i['start_date']);
    $total = (int)$start->diff(new DateTime($i['end_date']))->days + 1;
    $elapsed = $today < $i['start_date'] ? 0 : min($total, (int)$start->diff(new DateTime($today))->days + 1);
    $dayProblem = W::dayProblem($i, $today);
    $onbOpen = (int)Db::value("SELECT COUNT(*) FROM onboarding_items WHERE internship_id = ? AND done_at IS NULL", [$i['id']]);
    $showCompletion = in_array($i['status'], ['pending_completion', 'completed', 'certified', 'incomplete', 'active', 'extended'], true);
    $certificate = Db::one("SELECT id, number, status, kind FROM certificates WHERE internship_id = ? AND status IN ('issued','generated') ORDER BY id DESC LIMIT 1", [$i['id']]);
    if ($certificate && $i['viewer'] === 'student' && $certificate['status'] !== 'issued') $certificate = null;
    return ['internship' => [
        'id' => (int)$i['id'], 'status' => $i['status'], 'viewer' => $i['viewer'], 'title' => $i['title'], 'mode' => $i['mode'],
        'department' => $i['department'], 'company_name' => $i['company_name'], 'company_logo' => $i['logo_file_id'] ? (int)$i['logo_file_id'] : null,
        'company_address' => trim(($i['company_address'] ?? '') . ', ' . ($i['company_city'] ?? ''), ', '), 'website' => $i['website'],
        'student' => ['id' => (int)$i['student_id'], 'name' => $i['student_name'] ?: $i['student_email'], 'email' => $i['student_email'], 'university' => $i['university'], 'degree' => $i['degree']],
        'mentor' => $i['mentor_staff_id'] ? ['id' => (int)$i['mentor_staff_id'], 'name' => $i['mentor_name'], 'email' => $i['mentor_email'], 'designation' => $i['mentor_designation'], 'availability' => $i['mentor_availability']] : null,
        'backup_mentor' => $i['backup_mentor_staff_id'] ? ['id' => (int)$i['backup_mentor_staff_id'], 'name' => $i['backup_name'], 'email' => $i['backup_email']] : null,
        'start_date' => $i['start_date'], 'end_date' => $i['end_date'], 'original_end_date' => $i['original_end_date'],
        'days_total' => $total, 'days_elapsed' => $elapsed, 'days_remaining' => max(0, $total - $elapsed),
        'stipend_amount' => $i['stipend_amount'] !== null ? (float)$i['stipend_amount'] : null,
        'reporting_person' => $i['reporting_person'], 'location' => $i['location'],
        'final_score' => $i['final_score'] !== null ? (float)$i['final_score'] : null, 'outcome_reason' => $i['outcome_reason'],
        'completed_at' => iso($i['completed_at']),
        'today' => [
            'date' => $today, 'working_day' => $dayProblem === null, 'problem' => $dayProblem,
            'attendance' => $att ? ['status' => $att['status'], 'check_in_at' => iso($att['check_in_at']), 'check_out_at' => iso($att['check_out_at']), 'note' => $att['note']] : null,
            'can_check_in' => $i['viewer'] === 'student' && in_array($i['status'], W::WORKING, true) && $dayProblem === null && !$att,
            'can_check_out' => $i['viewer'] === 'student' && $att && $att['check_in_at'] && !$att['check_out_at'] && $att['source'] === 'checkin',
            'requires_note' => $i['mode'] === 'remote',
            'tasks' => array_map(fn($t) => ['id' => (int)$t['id'], 'title' => $t['title'], 'status' => $t['status'], 'due_date' => $t['due_date'], 'priority' => $t['priority']],
                Db::all("SELECT id, title, status, due_date, priority FROM tasks WHERE internship_id = ? AND status <> 'cancelled' AND (scheduled_date = ? OR (due_date <= ? AND status IN ('scheduled','in_progress','revision_requested'))) ORDER BY due_date, FIELD(priority,'high','medium','low')", [$i['id'], $today, $today])),
            'log_status' => Db::value("SELECT status FROM daily_logs WHERE internship_id = ? AND log_date = ?", [$i['id'], $today]) ?: null,
        ],
        'metrics' => $m,
        'onboarding_open' => $onbOpen,
        'start_confirmed_at' => iso($i['start_confirmed_at']), 'start_change_pending' => (bool)(int)$i['start_change_pending'],
        'manual' => (bool)(int)$i['manual'], 'interrupted' => (bool)(int)$i['interrupted'], 'carried_days' => (float)$i['carried_days'],
        'open_disputes' => (int)Db::value("SELECT COUNT(*) FROM cases WHERE internship_id = ? AND kind = 'dispute' AND status IN ('open','responded','escalated')", [$i['id']]),
        'unread_messages' => in_array($i['viewer'], ['student', 'mentor', 'company'], true) ? (int)Db::value(
            "SELECT COUNT(*) FROM messages m WHERE m.internship_id = ? AND m.thread IN (" . ($i['viewer'] === 'student' ? "'mentor','hr'" : ($i['viewer'] === 'mentor' ? "'mentor'" : "'hr'")) . ")
             AND m.sender_id <> ? AND m.id > COALESCE((SELECT r.last_read_id FROM message_reads r WHERE r.internship_id = m.internship_id AND r.thread = m.thread AND r.user_id = ?), 0)",
            [$i['id'], Auth::id(), Auth::id()]) : 0,
        'show_onboarding' => !in_array($i['status'], ['awaiting_mentor'], true) && $today <= (new DateTime($i['start_date']))->modify('+14 day')->format('Y-m-d'),
        'checklist' => $showCompletion ? W::checklist($i, $m) : null,
        'score' => in_array($i['viewer'], ['company', 'admin', 'mentor'], true) || in_array($i['status'], ['completed', 'certified'], true) ? W::finalScore($i, $m) : null,
        'windows' => ['mid' => W::evaluationWindow($i, 'mid'), 'final' => W::evaluationWindow($i, 'final'), 'report' => W::reportWindow($i)],
        'certificate' => $certificate ? ['id' => (int)$certificate['id'], 'number' => $certificate['number'], 'status' => $certificate['status'], 'kind' => $certificate['kind']] : null,
        'history' => array_map(fn($h) => ['from' => $h['from_status'], 'to' => $h['to_status'], 'reason' => $h['reason'], 'by' => $h['name'], 'at' => iso($h['created_at'])], $hist),
    ]];
});

// ====================================================================== onboarding

$router->get('/internships/{id}/onboarding', function ($p) use ($load) {
    $i = $load($p);
    W::ensureOnboarding($i);
    $rows = Db::all("SELECT o.*, f.original_name, u.name done_by_name FROM onboarding_items o LEFT JOIN files f ON f.id = o.file_id
        LEFT JOIN users u ON u.id = o.done_by WHERE o.internship_id = ? ORDER BY o.sort, o.id", [$i['id']]);
    return ['items' => array_map(fn($o) => [
        'id' => (int)$o['id'], 'title' => $o['title'], 'description' => $o['description'], 'kind' => $o['kind'], 'owner' => $o['owner'],
        'file' => $o['file_id'] ? ['id' => (int)$o['file_id'], 'name' => $o['original_name']] : null,
        'done' => (bool)$o['done_at'], 'done_at' => iso($o['done_at']), 'done_by' => $o['done_by_name'],
    ], $rows)];
});

$router->post('/internships/{id}/onboarding/{item}', function ($p) use ($load) {
    $i = $load($p);
    $o = Db::one("SELECT * FROM onboarding_items WHERE id = ? AND internship_id = ?", [(int)$p['item'], $i['id']]);
    if (!$o) fail('Checklist item not found.', 404);
    if (in_array($i['status'], ['cancelled', 'terminated', 'certified', 'completed'], true)) fail('Onboarding is closed for this internship.', 409);
    if ($o['kind'] === 'upload') {
        W::only($i, ['student'], 'upload documents for this intern');
        $fid = Files::upload('file', 'document', 'onboarding');
        W::attach($fid, (int)$i['id']);
        Db::update('onboarding_items', ['file_id' => $fid, 'done_at' => now(), 'done_by' => Auth::id()], 'id = ?', [$o['id']]);
        W::notifyMentor($i, 'onboarding', "{$i['student_name']} uploaded: {$o['title']}", '', W::mentorLink($i, 'onboarding'));
        Notify::company((int)$i['company_id'], 'onboarding', "{$i['student_name']} uploaded: {$o['title']}", '', W::companyLink($i, 'onboarding'));
        return ['message' => 'Document uploaded.'];
    }
    W::only($i, ['company', 'mentor'], 'tick this item');
    $done = !$o['done_at'];
    Db::update('onboarding_items', ['done_at' => $done ? now() : null, 'done_by' => $done ? Auth::id() : null], 'id = ?', [$o['id']]);
    Audit::log('onboarding_item', 'internship', $i['id'], null, ['item' => $o['title'], 'done' => $done]);
    return ['message' => $done ? 'Marked as done.' : 'Marked as not done.'];
});

/** Spec F: the intern confirms they have started (HR and the mentor are told if they have not by day 1). */
$router->post('/internships/{id}/confirm-start', function ($p) use ($load) {
    $i = $load($p);
    W::only($i, ['student'], 'confirm the start');
    W::requireStatus($i, ['active', 'extended', 'onboarding'], 'There is nothing to confirm at this stage.');
    if ($i['start_date'] > today()) fail("Your internship starts on {$i['start_date']}. Confirm on or after that day.", 409);
    if ($i['start_confirmed_at']) return ['message' => 'Already confirmed.'];
    Db::update('internships', ['start_confirmed_at' => now()], 'id = ?', [$i['id']]);
    Audit::log('start_confirmed', 'internship', $i['id']);
    W::notifyMentor($i, 'internship', "{$i['student_name']} confirmed their start", '', W::mentorLink($i));
    return ['message' => 'Thanks! Your start is confirmed.'];
});

/** Spec F: the intern acknowledges a changed start date. */
$router->post('/internships/{id}/start-date/ack', function ($p) use ($load) {
    $i = $load($p);
    W::only($i, ['student'], 'acknowledge the new dates');
    if (!(int)$i['start_change_pending']) return ['message' => 'Nothing to acknowledge.'];
    Db::update('internships', ['start_change_pending' => 0], 'id = ?', [$i['id']]);
    Audit::log('start_change_acknowledged', 'internship', $i['id']);
    Notify::company((int)$i['company_id'], 'internship', "{$i['student_name']} acknowledged the new start date", "Starts {$i['start_date']}.", W::companyLink($i));
    return ['message' => 'New dates acknowledged.'];
});

// ====================================================================== attendance

$router->get('/internships/{id}/attendance', function ($p) use ($load) {
    $i = $load($p);
    $today = today();
    $to = min($i['end_date'], $today);
    $rows = [];
    foreach (Db::all("SELECT a.*, u.name corrected_by_name FROM attendance a LEFT JOIN users u ON u.id = a.corrected_by WHERE a.internship_id = ?", [$i['id']]) as $a) $rows[$a['att_date']] = $a;
    $hol = W::holidays((int)$i['company_id'], $i['start_date'], $i['end_date']);
    $leave = W::leaveDays((int)$i['id']);
    $started = !in_array($i['status'], ['awaiting_mentor', 'onboarding', 'cancelled'], true);
    $days = [];
    if ($started && $to >= $i['start_date']) {
        for ($d = new DateTime($to), $s = new DateTime($i['start_date']); $d >= $s; $d->modify('-1 day')) {
            $k = $d->format('Y-m-d');
            $a = $rows[$k] ?? null;
            if (W::isWeekend($k)) $status = 'weekend';
            elseif (isset($hol[$k])) $status = 'holiday';
            elseif ($a) $status = $a['status'];
            elseif (($leave[$k] ?? 0) >= 1) $status = 'on_leave';
            elseif ($k === $today) $status = 'pending';
            else $status = 'absent';
            $days[] = ['date' => $k, 'status' => $status, 'holiday' => $hol[$k] ?? null,
                'check_in_at' => iso($a['check_in_at'] ?? null), 'check_out_at' => iso($a['check_out_at'] ?? null), 'note' => $a['note'] ?? null,
                'location' => $a['location'] ?? null, 'source' => $a['source'] ?? null,
                'corrected_by' => $a['corrected_by_name'] ?? null, 'correction_reason' => $a['correction_reason'] ?? null];
        }
    }
    $m = W::metrics($i);
    $counts = array_count_values(array_column($days, 'status'));
    return ['days' => $days, 'summary' => ['attendance_percent' => $m['attendance_percent'], 'counts' => $counts, 'min_percent' => Settings::int('min_attendance_percent'),
        'late_after' => Settings::get('late_after'), 'correction_days' => Settings::int('attendance_correction_days')]];
});

$router->post('/internships/{id}/checkin', function ($p) use ($load) {
    $i = $load($p);
    W::only($i, ['student'], 'check in for this intern');
    W::requireStatus($i, W::WORKING, 'You can check in only while your internship is active.');
    $today = today();
    if ($prob = W::dayProblem($i, $today)) fail("You cannot check in today: $prob");
    if (Db::value("SELECT 1 FROM attendance WHERE internship_id = ? AND att_date = ?", [$i['id'], $today])) fail('You have already checked in today.', 409);
    $in = Http::input();
    $note = str($in, 'note', 255);
    if ($i['mode'] === 'remote' && !$note) fail('Add a short note on what you are working on today.');
    $wfh = !empty($in['wfh']) || $i['mode'] === 'remote';
    $late = W::localTime() > (string)Settings::get('late_after');
    $status = $late ? 'late' : ($wfh ? 'wfh' : 'present');
    Db::insert('attendance', ['internship_id' => $i['id'], 'att_date' => $today, 'status' => $status, 'check_in_at' => now(),
        'note' => $note, 'location' => str($in, 'location', 255), 'source' => 'checkin', 'created_at' => now()]);
    return ['message' => $late ? 'Checked in. You are after ' . Settings::get('late_after') . ', so today is marked Late.' : 'Checked in. Have a great day!'];
});

$router->post('/internships/{id}/checkout', function ($p) use ($load) {
    $i = $load($p);
    W::only($i, ['student'], 'check out for this intern');
    $a = Db::one("SELECT * FROM attendance WHERE internship_id = ? AND att_date = ?", [$i['id'], today()]);
    if (!$a || !$a['check_in_at']) fail('Check in first.', 409);
    if ($a['check_out_at']) fail('You have already checked out today.', 409);
    Db::update('attendance', ['check_out_at' => now(), 'updated_at' => now()], 'id = ?', [$a['id']]);
    return ['message' => 'Checked out. Remember to submit today\'s daily log.'];
});

$router->post('/internships/{id}/attendance/correct', function ($p) use ($load) {
    $i = $load($p);
    W::only($i, ['mentor', 'company', 'admin'], 'correct attendance');
    $in = Http::input();
    $date = (string)($in['date'] ?? '');
    $status = (string)($in['status'] ?? '');
    if (!in_array($status, ['present', 'late', 'half_day', 'absent', 'wfh'], true)) fail('Choose Present, Late, Half day, Absent or Work from home.');
    $reason = str($in, 'reason', 1000, true);
    if (!valid_date($date) || $date > today() || $date < $i['start_date'] || $date > $i['end_date']) fail('Choose a date within the internship, not in the future.');
    if (W::isWeekend($date) || W::holidays((int)$i['company_id'], $date, $date)) fail('That date is a weekend or holiday.');
    $limit = Settings::int('attendance_correction_days');
    if ($i['viewer'] === 'mentor' && $date < (new DateTime(today()))->modify("-$limit day")->format('Y-m-d')) {
        fail("Corrections older than $limit days need HR. Ask your company HR to make this change.", 403);
    }
    $old = Db::one("SELECT * FROM attendance WHERE internship_id = ? AND att_date = ?", [$i['id'], $date]);
    if ($old) {
        Db::update('attendance', ['status' => $status, 'source' => 'correction', 'corrected_by' => Auth::id(), 'correction_reason' => $reason, 'updated_at' => now()], 'id = ?', [$old['id']]);
    } else {
        Db::insert('attendance', ['internship_id' => $i['id'], 'att_date' => $date, 'status' => $status, 'source' => 'correction',
            'corrected_by' => Auth::id(), 'correction_reason' => $reason, 'created_at' => now()]);
    }
    Audit::log('attendance_corrected', 'internship', $i['id'], ['date' => $date, 'status' => $old['status'] ?? 'absent'], ['status' => $status, 'reason' => $reason]);
    Notify::user((int)$i['student_id'], 'attendance', "Attendance for $date set to " . Workflow::label($status), $reason, W::studentLink('attendance'));
    return ['message' => 'Attendance corrected.'];
});

// ====================================================================== leave

$router->get('/internships/{id}/leave', function ($p) use ($load, $leaveBalance) {
    $i = $load($p);
    $rows = Db::all("SELECT l.*, f.original_name, u.name decided_by_name FROM leave_requests l LEFT JOIN files f ON f.id = l.file_id
        LEFT JOIN users u ON u.id = l.decided_by WHERE l.internship_id = ? ORDER BY l.id DESC", [$i['id']]);
    return ['balance' => $leaveBalance($i), 'requests' => array_map(fn($l) => [
        'id' => (int)$l['id'], 'type' => $l['type'], 'from_date' => $l['from_date'], 'to_date' => $l['to_date'], 'half_day' => (bool)$l['half_day'],
        'days' => (float)$l['days'], 'reason' => $l['reason'], 'file' => $l['file_id'] ? ['id' => (int)$l['file_id'], 'name' => $l['original_name']] : null,
        'status' => $l['status'], 'decided_by' => $l['decided_by_name'], 'decision_reason' => $l['decision_reason'], 'decided_at' => iso($l['decided_at']),
        'created_at' => iso($l['created_at']),
        'can_cancel' => $i['viewer'] === 'student' && (in_array($l['status'], ['pending', 'escalated'], true) || ($l['status'] === 'approved' && $l['from_date'] > today())),
    ], $rows)];
});

$router->post('/internships/{id}/leave', function ($p) use ($load, $leaveBalance) {
    $i = $load($p);
    W::only($i, ['student'], 'request leave for this intern');
    W::requireStatus($i, ['onboarding', 'active', 'extended'], 'Leave can be requested only for an upcoming or active internship.');
    $in = Http::input();
    $type = (string)($in['type'] ?? '');
    if (!in_array($type, ['sick', 'personal', 'academic', 'emergency'], true)) fail('Choose the type of leave.');
    $from = (string)($in['from_date'] ?? '');
    $to = (string)($in['to_date'] ?? '') ?: $from;
    if (!valid_date($from) || !valid_date($to) || $to < $from) fail('Choose valid from and to dates.');
    if ($from < $i['start_date'] || $to > $i['end_date']) fail('Leave must be within your internship dates.');
    $today = today();
    if ($from < $today) {
        if (!in_array($type, ['sick', 'emergency'], true)) fail('Leave in the past is allowed only for sick or emergency leave.');
        if ($from < (new DateTime($today))->modify('-2 day')->format('Y-m-d')) fail('Past sick or emergency leave must be requested within 2 days.');
    }
    $half = !empty($in['half_day']) && $from === $to;
    $wd = W::workingDays((int)$i['company_id'], $from, $to);
    if (!$wd) fail('There are no working days in that range.');
    $days = $half ? 0.5 : count($wd);
    $reason = str($in, 'reason', 2000, true);
    $overlap = Db::value("SELECT 1 FROM leave_requests WHERE internship_id = ? AND status IN ('pending','escalated','approved') AND from_date <= ? AND to_date >= ?", [$i['id'], $to, $from]);
    if ($overlap) fail('You already have a leave request covering some of these days.');
    $fid = null;
    if (Files::has('file')) {
        $fid = Files::upload('file', 'document', 'leave');
        W::attach($fid, (int)$i['id']);
    } elseif ($type === 'sick' && $days > 2) {
        fail('Sick leave of more than 2 days needs a medical certificate.');
    }
    $bal = $leaveBalance($i);
    // Over the mentor's limit or over the allowance goes straight to HR.
    $escalate = $days > $bal['mentor_limit'] || $days > $bal['remaining'];
    $id = Db::insert('leave_requests', ['internship_id' => $i['id'], 'type' => $type, 'from_date' => $from, 'to_date' => $to, 'half_day' => $half ? 1 : 0,
        'days' => $days, 'reason' => $reason, 'file_id' => $fid, 'status' => $escalate ? 'escalated' : 'pending', 'created_at' => now()]);
    Audit::log('leave_requested', 'leave', $id, null, ['days' => $days, 'escalated' => $escalate]);
    $msg = "{$i['student_name']} requested $days day(s) of " . $type . " leave ($from to $to)";
    W::notifyMentor($i, 'leave', $msg, $reason, W::mentorLink($i, 'leave'));
    if ($escalate) Notify::company((int)$i['company_id'], 'leave', $msg . ' — needs HR approval', $reason, '/company/approvals');
    return ['id' => $id, 'message' => $escalate ? 'Leave requested. Because it is over the mentor\'s limit or your balance, HR will decide.' : 'Leave requested. Your mentor will decide.'];
});

$router->post('/leave/{id}/decide', function ($p) use ($child, $leaveBalance) {
    [$l, $i] = $child('leave_requests', (int)$p['id'], 'Leave request');
    W::only($i, ['mentor', 'company', 'admin'], 'decide on leave');
    $in = Http::input();
    $decision = (string)($in['decision'] ?? '');
    $reason = str($in, 'reason', 1000);
    $map = ['approve' => 'approved', 'reject' => 'rejected', 'escalate' => 'escalated'];
    if (!isset($map[$decision])) fail('Choose approve, reject or escalate.');
    $to = $map[$decision];
    W::requireStatus(['status' => $l['status']], array_keys(array_filter(W::LEAVE, fn($n) => in_array($to, $n, true))), 'This leave request has already been decided.');
    if ($i['viewer'] === 'mentor') {
        if ($l['status'] === 'escalated') fail('This request is with HR.', 403);
        $bal = $leaveBalance($i);
        if ($to === 'approved' && ((float)$l['days'] > $bal['mentor_limit'] || (float)$l['days'] > $bal['remaining'])) {
            fail('This is over your approval limit or the intern\'s balance. Escalate it to HR instead.', 409);
        }
    } elseif ($to === 'escalated') {
        fail('HR decides escalated requests directly.');
    }
    if ($to === 'rejected' && !$reason) fail('Give a reason for rejecting this leave.');

    $clashes = [];
    Db::tx(function () use ($l, $i, $to, $reason, &$clashes) {
        Db::update('leave_requests', ['status' => $to, 'decided_by' => $to === 'escalated' ? null : Auth::id(), 'decision_reason' => $reason,
            'decided_at' => $to === 'escalated' ? null : now(), 'updated_at' => now()], 'id = ?', [$l['id']]);
        if ($to === 'approved') {
            foreach (W::workingDays((int)$i['company_id'], $l['from_date'], $l['to_date']) as $d) {
                if ((int)$l['half_day']) continue; // half day: the intern still checks in
                Db::exec("INSERT INTO attendance (internship_id, att_date, status, source, created_at) VALUES (?, ?, 'on_leave', 'leave', ?)
                    ON DUPLICATE KEY UPDATE status = 'on_leave', source = 'leave', updated_at = VALUES(created_at)", [$i['id'], $d, now()]);
            }
            $clashes = Db::all("SELECT id, title, due_date FROM tasks WHERE internship_id = ? AND status IN ('scheduled','in_progress','revision_requested') AND due_date BETWEEN ? AND ?",
                [$i['id'], $l['from_date'], $l['to_date']]);
        }
    });
    Audit::log('leave_' . $to, 'leave', $l['id'], ['status' => $l['status']], ['status' => $to, 'reason' => $reason]);
    if ($to === 'escalated') {
        Notify::company((int)$i['company_id'], 'leave', "Leave request from {$i['student_name']} needs HR approval", $reason ?? '', '/company/approvals');
        Notify::user((int)$i['student_id'], 'leave', 'Your leave request was sent to HR', $reason ?? '', W::studentLink('leave'));
        return ['message' => 'Sent to HR.'];
    }
    Notify::user((int)$i['student_id'], 'leave', 'Your leave request was ' . ($to === 'approved' ? 'approved' : 'rejected'), $reason ?? '', W::studentLink('leave'), true);
    if ($i['viewer'] !== 'mentor') W::notifyMentor($i, 'leave', "HR {$to} leave for {$i['student_name']}", '', W::mentorLink($i, 'leave'));
    $msg = $to === 'approved' ? 'Leave approved.' : 'Leave rejected.';
    if ($clashes) $msg .= ' ' . count($clashes) . ' task(s) fall on these days — reschedule them in the task planner.';
    return ['message' => $msg, 'clashing_tasks' => array_map(fn($t) => ['id' => (int)$t['id'], 'title' => $t['title'], 'due_date' => $t['due_date']], $clashes)];
});

$router->post('/leave/{id}/cancel', function ($p) use ($child) {
    [$l, $i] = $child('leave_requests', (int)$p['id'], 'Leave request');
    W::only($i, ['student'], 'cancel this leave');
    if (!(in_array($l['status'], ['pending', 'escalated'], true) || ($l['status'] === 'approved' && $l['from_date'] > today()))) {
        fail('Only pending or future approved leave can be cancelled.', 409);
    }
    Db::tx(function () use ($l, $i) {
        Db::update('leave_requests', ['status' => 'cancelled', 'updated_at' => now()], 'id = ?', [$l['id']]);
        if ($l['status'] === 'approved') {
            Db::exec("DELETE FROM attendance WHERE internship_id = ? AND source = 'leave' AND att_date BETWEEN ? AND ?", [$i['id'], $l['from_date'], $l['to_date']]);
        }
    });
    Audit::log('leave_cancelled', 'leave', $l['id']);
    W::notifyMentor($i, 'leave', "{$i['student_name']} cancelled a leave request", "{$l['from_date']} to {$l['to_date']}", W::mentorLink($i, 'leave'));
    return ['message' => 'Leave cancelled.'];
});

// ====================================================================== tasks

$router->get('/internships/{id}/tasks', function ($p) use ($load, $taskOut) {
    $i = $load($p);
    $rows = Db::all("SELECT * FROM tasks WHERE internship_id = ? ORDER BY scheduled_date DESC, FIELD(priority,'high','medium','low'), id DESC", [$i['id']]);
    return ['tasks' => array_map($taskOut, $rows), 'can_plan' => $i['viewer'] === 'mentor' && in_array($i['status'], W::PLANNING, true)];
});

$router->get('/tasks/{id}', function ($p) use ($child, $taskOut) {
    [$t, $i] = $child('tasks', (int)$p['id'], 'Task');
    $hist = Db::all("SELECT h.*, u.name FROM task_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.task_id = ? ORDER BY h.id", [$t['id']]);
    $out = $taskOut($t);
    $out['history'] = array_map(fn($h) => ['from' => $h['from_status'], 'to' => $h['to_status'], 'note' => $h['note'], 'by' => $h['name'], 'at' => iso($h['created_at'])], $hist);
    $out['viewer'] = $i['viewer'];
    return ['task' => $out];
});

/** Validate task fields from input; returns [data, warnings]. Used by create (mentor.php) and edit. */
$GLOBALS['taskFields'] = function (array $in, array $i, bool $partial = false): array {
    $data = [];
    $data['title'] = str($in, 'title', 190, true);
    $data['description'] = str($in, 'description', 5000);
    $cat = (string)($in['category'] ?? 'development');
    if (!in_array($cat, ['learning', 'development', 'research', 'documentation', 'meeting', 'review'], true)) fail('Choose a valid category.');
    $data['category'] = $cat;
    $pri = (string)($in['priority'] ?? 'medium');
    if (!in_array($pri, ['low', 'medium', 'high'], true)) fail('Choose a valid priority.');
    $data['priority'] = $pri;
    $sched = (string)($in['scheduled_date'] ?? '');
    $due = (string)($in['due_date'] ?? '') ?: $sched;
    if (!valid_date($sched) || !valid_date($due)) fail('Choose the scheduled date and due date.');
    if ($due < $sched) fail('The due date cannot be before the scheduled date.');
    $editing = (int)($in['_task_id'] ?? 0) > 0;
    if (!$editing && $sched < today()) fail('New tasks cannot be scheduled in the past.');
    if ($editing && $due < today() && $due !== ($in['_old_due'] ?? null)) fail('The new due date cannot be in the past.');
    foreach (['scheduled' => $sched, 'due' => $due] as $k => $d) {
        if ($prob = W::dayProblem($i, $d)) {
            $next = W::nextWorkingDay($i, $d);
            fail("Cannot use $d as the $k date: $prob" . ($next ? " The next working day is $next." : ''), 422, ['next_working_day' => $next]);
        }
    }
    $data['scheduled_date'] = $sched;
    $data['due_date'] = $due;
    $h = $in['est_hours'] ?? null;
    if ($h !== null && $h !== '' && (!is_numeric($h) || (float)$h <= 0 || (float)$h > 24)) fail('Estimated hours must be between 0 and 24.');
    $data['est_hours'] = $h === null || $h === '' ? null : round((float)$h, 1);
    $data['acceptance_criteria'] = str($in, 'acceptance_criteria', 3000);
    $links = array_values(array_filter(array_map('trim', is_array($in['links'] ?? null) ? $in['links'] : preg_split('/[\r\n,]+/', (string)($in['links'] ?? ''))),
        fn($l) => $l !== '' && preg_match('#^https?://#i', $l) && strlen($l) <= 500));
    $data['links'] = json_encode(array_slice($links, 0, 10));
    $data['mandatory'] = array_key_exists('mandatory', $in) ? (!empty($in['mandatory']) ? 1 : 0) : 1;
    $sub = (string)($in['submission_type'] ?? 'none');
    if (!in_array($sub, ['none', 'file', 'link', 'text'], true)) fail('Choose a valid submission type.');
    $data['submission_type'] = $sub;

    $warnings = [];
    if ($data['est_hours']) {
        $planned = (float)Db::value("SELECT COALESCE(SUM(est_hours), 0) FROM tasks WHERE internship_id = ? AND scheduled_date = ? AND status <> 'cancelled' AND id <> ?",
            [$i['id'], $sched, (int)($in['_task_id'] ?? 0)]);
        $max = Settings::int('work_hours_per_day');
        if ($planned + $data['est_hours'] > $max) $warnings[] = "{$i['student_name']} now has " . ($planned + $data['est_hours']) . " planned hours on $sched (working day is {$max}h).";
    }
    return [$data, $warnings];
};

$router->put('/tasks/{id}', function ($p) use ($child) {
    [$t, $i] = $child('tasks', (int)$p['id'], 'Task');
    W::only($i, ['mentor'], 'edit tasks');
    if (!in_array($t['status'], W::OPEN_TASK, true)) fail('Only open tasks can be edited.', 409);
    W::requireStatus($i, W::PLANNING, 'Tasks cannot be changed at this stage of the internship.');
    Http::checkVersion($t['updated_at'] ?? $t['created_at']);
    $in = Http::input();
    $in['_task_id'] = $t['id'];
    $in['_old_due'] = $t['due_date'];
    [$data, $warnings] = ($GLOBALS['taskFields'])($in, $i);
    $changes = [];
    foreach (['title', 'scheduled_date', 'due_date', 'priority'] as $k) if ((string)$t[$k] !== (string)$data[$k]) $changes[] = $k;
    Db::update('tasks', $data + ['updated_at' => now()], 'id = ?', [$t['id']]);
    Db::insert('task_history', ['task_id' => $t['id'], 'from_status' => $t['status'], 'to_status' => $t['status'],
        'note' => 'Edited' . ($changes ? ': ' . implode(', ', $changes) : ''), 'changed_by' => Auth::id(), 'created_at' => now()]);
    Notify::user((int)$i['student_id'], 'task', "Task updated: {$data['title']}", $t['due_date'] !== $data['due_date'] ? "New due date: {$data['due_date']}" : '', W::studentLink('tasks'));
    return ['message' => 'Task updated.', 'warnings' => $warnings];
});

$router->post('/tasks/{id}/cancel', function ($p) use ($child, $taskMove) {
    [$t, $i] = $child('tasks', (int)$p['id'], 'Task');
    W::only($i, ['mentor'], 'cancel tasks');
    $reason = str(Http::input(), 'reason', 1000, true);
    $taskMove($t, 'cancelled', $reason, ['cancel_reason' => $reason]);
    Notify::user((int)$i['student_id'], 'task', "Task cancelled: {$t['title']}", $reason, W::studentLink('tasks'));
    return ['message' => 'Task cancelled.'];
});

$router->post('/tasks/{id}/start', function ($p) use ($child, $taskMove) {
    [$t, $i] = $child('tasks', (int)$p['id'], 'Task');
    W::only($i, ['student'], 'start this task');
    W::requireStatus($i, W::PLANNING, 'Tasks are closed for this internship.');
    $taskMove($t, 'in_progress');
    return ['message' => 'Task started.'];
});

$router->post('/tasks/{id}/block', function ($p) use ($child) {
    [$t, $i] = $child('tasks', (int)$p['id'], 'Task');
    W::only($i, ['student'], 'flag this task');
    if (!in_array($t['status'], W::OPEN_TASK, true)) fail('Only open tasks can be flagged.', 409);
    $in = Http::input();
    $blocked = !empty($in['blocked']);
    $reason = $blocked ? str($in, 'reason', 1000, true) : null;
    Db::update('tasks', ['is_blocked' => $blocked ? 1 : 0, 'blocked_reason' => $reason, 'updated_at' => now()], 'id = ?', [$t['id']]);
    Db::insert('task_history', ['task_id' => $t['id'], 'from_status' => $t['status'], 'to_status' => $t['status'], 'note' => $blocked ? "Blocked: $reason" : 'Unblocked', 'changed_by' => Auth::id(), 'created_at' => now()]);
    if ($blocked) W::notifyMentor($i, 'task', "{$i['student_name']} is blocked on \"{$t['title']}\"", $reason, W::mentorLink($i, 'tasks'));
    return ['message' => $blocked ? 'Your mentor has been told you are blocked.' : 'Marked as unblocked.'];
});

$router->post('/tasks/{id}/submit', function ($p) use ($child, $taskMove) {
    [$t, $i] = $child('tasks', (int)$p['id'], 'Task');
    W::only($i, ['student'], 'submit this task');
    W::requireStatus($i, array_merge(W::PLANNING, ['pending_completion']), 'Tasks are closed for this internship.');
    $in = Http::input();
    $text = str($in, 'text', 10000);
    $link = str($in, 'link', 500);
    if ($link && !preg_match('#^https?://#i', $link)) fail('The link must start with http:// or https://');
    $fid = null;
    if (Files::has('file')) {
        $fid = Files::uploadAny('file', 'task');
        W::attach($fid, (int)$i['id']);
    }
    $type = $t['submission_type'];
    if ($type === 'file' && !$fid && !$t['submission_file_id']) fail('This task needs a file. Attach your work.');
    if ($type === 'link' && !$link) fail('This task needs a link to your work.');
    if ($type === 'text' && !$text) fail('Write your answer before submitting.');
    $late = today() > $t['due_date'];
    $taskMove($t, 'submitted', $late ? 'Submitted after the due date' : null, [
        'submission_text' => $text, 'submission_link' => $link, 'submission_file_id' => $fid ?? $t['submission_file_id'],
        'submitted_at' => now(), 'is_late' => $late ? 1 : 0, 'is_blocked' => 0, 'blocked_reason' => null,
    ]);
    W::notifyMentor($i, 'task', "{$i['student_name']} submitted \"{$t['title']}\"", $late ? 'Submitted after the due date.' : '', '/mentor/reviews');
    return ['message' => $late ? 'Submitted. It was after the due date, so it is flagged as late.' : 'Submitted for review.'];
});

$router->post('/tasks/{id}/review', function ($p) use ($child, $taskMove) {
    [$t, $i] = $child('tasks', (int)$p['id'], 'Task');
    W::only($i, ['mentor'], 'review tasks');
    $in = Http::input();
    $decision = (string)($in['decision'] ?? '');
    $comment = str($in, 'comment', 3000);
    if ($decision === 'approve') {
        $rating = (int)($in['rating'] ?? 0);
        if ($rating < 1 || $rating > 5) fail('Give a rating from 1 to 5.');
        $taskMove($t, 'approved', $comment, ['rating' => $rating, 'review_comment' => $comment, 'reviewed_by' => Auth::id(), 'reviewed_at' => now()]);
        Notify::user((int)$i['student_id'], 'task', "Task approved: {$t['title']}", "Rating: $rating/5" . ($comment ? ". $comment" : ''), W::studentLink('tasks'));
        return ['message' => 'Task approved.'];
    }
    if ($decision !== 'revise') fail('Choose approve or request revision.');
    if (!$comment) fail('Explain what needs to change.');
    $due = (string)($in['due_date'] ?? '');
    if ($due) {
        if ($prob = W::dayProblem($i, $due)) fail("New due date: $prob");
        if ($due < today()) fail('The new due date cannot be in the past.');
    }
    $taskMove($t, 'revision_requested', $comment, ['review_comment' => $comment, 'reviewed_by' => Auth::id(), 'reviewed_at' => now(),
        'revision_count' => (int)$t['revision_count'] + 1] + ($due ? ['due_date' => $due] : []));
    Notify::user((int)$i['student_id'], 'task', "Revision requested: {$t['title']}", $comment . ($due ? " New due date: $due." : ''), W::studentLink('tasks'), true);
    return ['message' => 'Revision requested.'];
});

// ====================================================================== daily logs

$router->get('/internships/{id}/logs', function ($p) use ($load, $logOut, $logDeadline) {
    $i = $load($p);
    $today = today();
    $logs = [];
    foreach (Db::all("SELECT * FROM daily_logs WHERE internship_id = ?", [$i['id']]) as $l) $logs[$l['log_date']] = $logOut($l);
    $started = !in_array($i['status'], ['awaiting_mentor', 'onboarding', 'cancelled'], true);
    $leave = W::leaveDays((int)$i['id']);
    $days = [];
    if ($started) {
        $wd = array_reverse(W::workingDays((int)$i['company_id'], $i['start_date'], min($i['end_date'], $today)));
        foreach ($wd as $d) {
            if (($leave[$d] ?? 0) >= 1 && !isset($logs[$d])) continue;
            $l = $logs[$d] ?? null;
            $canEdit = $i['viewer'] === 'student' && in_array($i['status'], array_merge(W::WORKING, ['pending_completion']), true)
                && (!$l || in_array($l['status'], ['draft', 'returned'], true)) && ($today <= $logDeadline($d) || ($l && $l['status'] === 'returned'));
            $days[] = ['date' => $d, 'log' => $l, 'state' => $l ? $l['status'] : ($today <= $logDeadline($d) ? ($d === $today ? 'due_today' : 'late_allowed') : 'missed'),
                'deadline' => $logDeadline($d), 'can_edit' => $canEdit];
        }
    }
    // Private: students never see logs of other interns; mentors only see their interns (access()).
    return ['days' => $days, 'grace_days' => Settings::int('log_grace_days')];
});

$router->get('/internships/{id}/logs/{date}', function ($p) use ($load, $logOut) {
    $i = $load($p);
    $date = (string)$p['date'];
    if (!valid_date($date)) fail('Invalid date.');
    $l = Db::one("SELECT * FROM daily_logs WHERE internship_id = ? AND log_date = ?", [$i['id'], $date]);
    if ($l && $l['status'] === 'draft' && $i['viewer'] !== 'student') $l = null; // drafts are private to the intern
    $tasks = Db::all("SELECT id, title, status FROM tasks WHERE internship_id = ? AND status <> 'cancelled' AND scheduled_date <= ? AND (due_date >= ? OR status IN ('scheduled','in_progress','revision_requested','submitted'))
        ORDER BY due_date", [$i['id'], $date, $date]);
    return ['log' => $l ? $logOut($l) : null, 'tasks' => array_map(fn($t) => ['id' => (int)$t['id'], 'title' => $t['title'], 'status' => $t['status']], $tasks)];
});

$router->put('/internships/{id}/logs/{date}', function ($p) use ($load, $logDeadline) {
    $i = $load($p);
    W::only($i, ['student'], 'write logs for this intern');
    W::requireStatus($i, array_merge(W::WORKING, ['pending_completion']), 'Daily logs are open only while the internship is running.');
    $date = (string)$p['date'];
    $today = today();
    if ($date > $today) fail('You cannot log a future day.');
    if ($prob = W::dayProblem($i, $date)) fail("No log is needed for this day: $prob");
    $existing = Db::one("SELECT * FROM daily_logs WHERE internship_id = ? AND log_date = ?", [$i['id'], $date]);
    if ($existing && !in_array($existing['status'], ['draft', 'returned'], true)) fail('This log has already been submitted and can only be edited if your mentor returns it.', 409);
    if ($today > $logDeadline($date) && !($existing && $existing['status'] === 'returned')) fail('The deadline for this log has passed. It is recorded as not submitted.', 409);

    $in = Http::input();
    $entries = [];
    $total = 0.0;
    foreach ((array)($in['entries'] ?? []) as $e) {
        if (!is_array($e)) continue;
        $h = (float)($e['hours'] ?? 0);
        $desc = trim((string)($e['description'] ?? ''));
        $tid = int_or_null($e['task_id'] ?? null);
        if ($desc === '' && !$tid) continue;
        if ($h < 0 || $h > 24) fail('Hours per entry must be between 0 and 24.');
        if ($tid && !Db::value("SELECT 1 FROM tasks WHERE id = ? AND internship_id = ?", [$tid, $i['id']])) fail('One of the tasks is not yours.');
        $entries[] = ['task_id' => $tid, 'description' => mb_substr($desc, 0, 1000), 'hours' => round($h, 1)];
        $total += $h;
    }
    if ($total > 24) fail('Total hours for a day cannot exceed 24.');
    $submit = !empty($in['submit']);
    $data = [
        'entries' => json_encode($entries, JSON_UNESCAPED_UNICODE), 'summary' => str($in, 'summary', 5000), 'blockers' => str($in, 'blockers', 3000),
        'learnings' => str($in, 'learnings', 3000), 'plan_tomorrow' => str($in, 'plan_tomorrow', 3000), 'total_hours' => round($total, 1), 'updated_at' => now(),
    ];
    if ($submit) {
        if (!$data['summary']) fail('Describe what you did today before submitting.');
        if ($total <= 0) fail('Add at least one entry with hours worked.');
        $data += ['status' => 'submitted', 'submitted_at' => now(), 'is_late' => $today > $date ? 1 : 0];
    }
    if ($existing) Db::update('daily_logs', $data, 'id = ?', [$existing['id']]);
    else Db::insert('daily_logs', $data + ['internship_id' => $i['id'], 'log_date' => $date, 'status' => $submit ? 'submitted' : 'draft', 'created_at' => now()]);
    if ($submit) W::notifyMentor($i, 'log', "{$i['student_name']} submitted the daily log for $date", '', '/mentor/reviews');
    return ['message' => $submit ? ($today > $date ? 'Log submitted (late).' : 'Log submitted.') : 'Draft saved.'];
});

$router->post('/logs/{id}/review', function ($p) use ($child) {
    [$l, $i] = $child('daily_logs', (int)$p['id'], 'Log');
    W::only($i, ['mentor'], 'review logs');
    if ($l['status'] !== 'submitted') fail('Only submitted logs can be reviewed.', 409);
    $in = Http::input();
    $decision = (string)($in['decision'] ?? '');
    $comment = str($in, 'comment', 2000);
    if (!in_array($decision, ['approve', 'return'], true)) fail('Choose approve or return.');
    if ($decision === 'return' && !$comment) fail('Explain what the intern should fix.');
    Db::update('daily_logs', ['status' => $decision === 'approve' ? 'approved' : 'returned', 'review_comment' => $comment,
        'reviewed_by' => Auth::id(), 'reviewed_at' => now(), 'updated_at' => now()], 'id = ?', [$l['id']]);
    Notify::user((int)$i['student_id'], 'log', $decision === 'approve' ? "Daily log for {$l['log_date']} approved" : "Daily log for {$l['log_date']} returned",
        $comment ?? '', W::studentLink('logs'), $decision === 'return');
    return ['message' => $decision === 'approve' ? 'Log approved.' : 'Log returned to the intern.'];
});

// ====================================================================== feedback & notes

$router->get('/internships/{id}/feedback', function ($p) use ($load) {
    $i = $load($p);
    $where = $i['viewer'] === 'student' ? "AND f.shared = 1 AND f.kind <> 'note'" : '';
    $rows = Db::all("SELECT f.*, u.name author FROM feedback_notes f LEFT JOIN users u ON u.id = f.author_id WHERE f.internship_id = ? $where ORDER BY COALESCE(f.week_start, f.meeting_date, DATE(f.created_at)) DESC, f.id DESC", [$i['id']]);
    return ['notes' => array_map(fn($f) => [
        'id' => (int)$f['id'], 'kind' => $f['kind'], 'week_start' => $f['week_start'], 'meeting_date' => $f['meeting_date'],
        'strengths' => $f['strengths'], 'improvements' => $f['improvements'], 'goals' => $f['goals'], 'notes' => $f['notes'],
        'action_items' => $f['action_items'], 'shared' => (bool)$f['shared'], 'author' => $f['author'], 'created_at' => iso($f['created_at']),
    ], $rows)];
});

$router->post('/internships/{id}/feedback', function ($p) use ($load) {
    $i = $load($p);
    W::only($i, ['mentor', 'company'], 'write feedback');
    $in = Http::input();
    $kind = (string)($in['kind'] ?? '');
    if (!in_array($kind, ['weekly', 'meeting', 'note'], true)) fail('Choose weekly feedback, meeting or private note.');
    if ($kind !== 'note' && $i['viewer'] !== 'mentor') fail('Only the mentor writes weekly feedback and meeting notes.', 403);
    $data = ['internship_id' => $i['id'], 'author_id' => Auth::id(), 'kind' => $kind, 'created_at' => now(),
        'strengths' => str($in, 'strengths', 3000), 'improvements' => str($in, 'improvements', 3000), 'goals' => str($in, 'goals', 3000),
        'notes' => str($in, 'notes', 5000), 'action_items' => str($in, 'action_items', 3000),
        'shared' => $kind === 'note' ? 0 : (array_key_exists('shared', $in) ? (!empty($in['shared']) ? 1 : 0) : 1)];
    if ($kind === 'weekly') {
        $w = (string)($in['week_start'] ?? '');
        if (!valid_date($w)) fail('Choose the week.');
        $data['week_start'] = (new DateTime($w))->modify('monday this week')->format('Y-m-d');
        if (!$data['strengths'] && !$data['improvements'] && !$data['goals']) fail('Write at least one of strengths, improvements or goals.');
    } elseif ($kind === 'meeting') {
        $d = (string)($in['meeting_date'] ?? '');
        if (!valid_date($d)) fail('Choose the meeting date.');
        $data['meeting_date'] = $d;
        if (!$data['notes']) fail('Add the meeting notes.');
    } elseif (!$data['notes']) {
        fail('Write the note.');
    }
    Db::insert('feedback_notes', $data);
    if ($data['shared']) Notify::user((int)$i['student_id'], 'feedback', $kind === 'weekly' ? 'New weekly feedback from your mentor' : 'Meeting notes shared by your mentor', '', W::studentLink('feedback'));
    return ['message' => $kind === 'note' ? 'Private note saved.' : 'Feedback saved' . ($data['shared'] ? ' and shared with the intern.' : '.')];
});

// ====================================================================== evaluations

$evalOut = function (array $e): array {
    return [
        'id' => (int)$e['id'], 'version' => iso($e['updated_at'] ?? $e['created_at'] ?? null), 'type' => $e['type'], 'scores' => json_list($e['scores']), 'overall_comment' => $e['overall_comment'],
        'recommendation' => $e['recommendation'], 'metrics' => json_list($e['metrics']), 'average' => $e['average'] !== null ? (float)$e['average'] : null,
        'status' => $e['status'], 'hr_comment' => $e['hr_comment'], 'author' => $e['author'] ?? null,
        'submitted_at' => iso($e['submitted_at']), 'approved_at' => iso($e['approved_at']), 'updated_at' => iso($e['updated_at'] ?? $e['created_at']),
    ];
};

$router->get('/internships/{id}/evaluations', function ($p) use ($load, $evalOut) {
    $i = $load($p);
    $rows = Db::all("SELECT e.*, u.name author FROM evaluations e LEFT JOIN users u ON u.id = e.author_id WHERE e.internship_id = ?", [$i['id']]);
    $out = [];
    foreach ($rows as $e) {
        // The intern sees mentor evaluations only after HR approves them; nobody else sees an intern's draft self-assessment.
        if ($i['viewer'] === 'student' && str_starts_with($e['type'], 'mentor') && $e['status'] !== 'approved') continue;
        if ($i['viewer'] !== 'student' && str_starts_with($e['type'], 'self') && $e['status'] === 'draft') continue;
        if ($i['viewer'] !== 'mentor' && str_starts_with($e['type'], 'mentor') && $e['status'] === 'draft' && $i['viewer'] !== 'admin') continue;
        $out[$e['type']] = $evalOut($e);
    }
    $m = W::metrics($i);
    return [
        'criteria' => Settings::criteria(),
        'evaluations' => (object)$out,
        'windows' => ['mid' => W::evaluationWindow($i, 'mid'), 'final' => W::evaluationWindow($i, 'final')],
        'prefill' => ['attendance_percent' => $m['attendance_percent'], 'tasks_on_time_percent' => $m['tasks_on_time_percent'],
            'avg_task_rating' => $m['avg_task_rating'], 'log_percent' => $m['log_percent'], 'task_revisions' => $m['task_revisions']],
        'score' => $i['viewer'] !== 'student' || in_array($i['status'], ['completed', 'certified'], true) ? W::finalScore($i, $m) : null,
    ];
});

$router->put('/internships/{id}/evaluations/{type}', function ($p) use ($load) {
    $i = $load($p);
    $type = (string)$p['type'];
    if (!in_array($type, ['mentor_mid', 'mentor_final', 'self_mid', 'self_final'], true)) fail('Unknown evaluation.', 404);
    $isMentor = str_starts_with($type, 'mentor');
    W::only($i, [$isMentor ? 'mentor' : 'student'], $isMentor ? 'write the mentor evaluation' : 'write a self-assessment');
    W::requireStatus($i, ['active', 'extended', 'on_hold', 'pending_completion'], 'Evaluations are not open at this stage.');
    $win = W::evaluationWindow($i, str_ends_with($type, 'mid') ? 'mid' : 'final');
    if (!$win['open']) fail(($isMentor ? 'This evaluation' : 'This self-assessment') . " opens on {$win['opens']}.", 409);
    $e = Db::one("SELECT * FROM evaluations WHERE internship_id = ? AND type = ?", [$i['id'], $type]);
    if ($e && !in_array($e['status'], ['draft', 'returned'], true)) fail('This evaluation has been submitted and is locked.', 409);
    if ($e) Http::checkVersion($e['updated_at'] ?? $e['created_at']);

    $in = Http::input();
    $submit = !empty($in['submit']);
    $criteria = Settings::criteria();
    $given = [];
    foreach ((array)($in['scores'] ?? []) as $s) if (is_array($s) && isset($s['criterion'])) $given[(string)$s['criterion']] = $s;
    $scores = [];
    $sum = 0;
    $n = 0;
    foreach ($criteria as $c) {
        $s = $given[$c] ?? [];
        $v = isset($s['score']) && $s['score'] !== '' && $s['score'] !== null ? (int)$s['score'] : null;
        if ($v !== null && ($v < 1 || $v > 5)) fail("Score for $c must be 1 to 5.");
        $comment = mb_substr(trim((string)($s['comment'] ?? '')), 0, 1000);
        if ($submit && $v === null) fail("Give a score for $c.");
        if ($submit && $isMentor && $comment === '') fail("Add a comment for $c.");
        $scores[] = ['criterion' => $c, 'score' => $v, 'comment' => $comment];
        if ($v !== null) { $sum += $v; $n++; }
    }
    $rec = $in['recommendation'] ?? null;
    if ($isMentor && $submit && !in_array($rec, ['pass_distinction', 'pass', 'not_satisfactory'], true)) fail('Choose an overall recommendation.');
    if ($rec !== null && !in_array($rec, ['pass_distinction', 'pass', 'not_satisfactory'], true)) $rec = null;
    $m = W::metrics($i);
    $data = ['scores' => json_encode($scores, JSON_UNESCAPED_UNICODE), 'overall_comment' => str($in, 'overall_comment', 5000),
        'recommendation' => $isMentor ? $rec : null, 'average' => $n ? round($sum / $n, 2) : null, 'updated_at' => now(),
        'metrics' => json_encode(['attendance_percent' => $m['attendance_percent'], 'tasks_on_time_percent' => $m['tasks_on_time_percent'],
            'avg_task_rating' => $m['avg_task_rating'], 'log_percent' => $m['log_percent']])];
    if ($submit) $data += ['status' => 'submitted', 'submitted_at' => now()];
    elseif (!$e) $data['status'] = 'draft';
    $id = Db::tx(function () use ($e, $data, $i, $type, $submit) {
        if ($e) {
            Db::update('evaluations', $data, 'id = ?', [$e['id']]);
            $id = (int)$e['id'];
        } else {
            $id = Db::insert('evaluations', $data + ['internship_id' => $i['id'], 'type' => $type, 'author_id' => Auth::id(), 'created_at' => now()]);
        }
        if ($submit) Db::insert('evaluation_history', ['evaluation_id' => $id, 'status' => 'submitted', 'snapshot' => json_encode($data, JSON_UNESCAPED_UNICODE), 'changed_by' => Auth::id(), 'created_at' => now()]);
        return $id;
    });
    if ($submit) {
        Audit::log('evaluation_submitted', 'evaluation', $id, null, ['type' => $type, 'average' => $data['average']]);
        $label = ['mentor_mid' => 'Mid-term evaluation', 'mentor_final' => 'Final evaluation', 'self_mid' => 'Mid-term self-assessment', 'self_final' => 'Final self-assessment'][$type];
        if ($isMentor) Notify::company((int)$i['company_id'], 'evaluation', "$label for {$i['student_name']} needs approval", '', W::companyLink($i, 'evaluations'));
        else W::notifyMentor($i, 'evaluation', "{$i['student_name']} submitted a $label", '', W::mentorLink($i, 'evaluations'));
    }
    return ['message' => $submit ? 'Evaluation submitted.' : 'Draft saved.'];
});

$router->post('/evaluations/{id}/decide', function ($p) use ($child) {
    [$e, $i] = $child('evaluations', (int)$p['id'], 'Evaluation');
    W::only($i, ['company', 'admin'], 'approve evaluations');
    if (!str_starts_with($e['type'], 'mentor')) fail('Self-assessments do not need approval.');
    if ($e['status'] !== 'submitted') fail('Only submitted evaluations can be approved or returned.', 409);
    $in = Http::input();
    $decision = (string)($in['decision'] ?? '');
    $comment = str($in, 'comment', 2000);
    if (!in_array($decision, ['approve', 'return'], true)) fail('Choose approve or return.');
    if ($decision === 'return' && !$comment) fail('Explain what the mentor should revise.');
    $to = $decision === 'approve' ? 'approved' : 'returned';
    Db::tx(function () use ($e, $to, $comment) {
        Db::update('evaluations', ['status' => $to, 'hr_comment' => $comment, 'approved_at' => $to === 'approved' ? now() : null,
            'approved_by' => $to === 'approved' ? Auth::id() : null, 'updated_at' => now()], 'id = ?', [$e['id']]);
        Db::insert('evaluation_history', ['evaluation_id' => $e['id'], 'status' => $to, 'snapshot' => json_encode(['scores' => json_list($e['scores']), 'average' => $e['average']]),
            'note' => $comment, 'changed_by' => Auth::id(), 'created_at' => now()]);
    });
    Audit::log('evaluation_' . $to, 'evaluation', $e['id'], null, ['comment' => $comment]);
    $label = $e['type'] === 'mentor_mid' ? 'mid-term evaluation' : 'final evaluation';
    if ($to === 'approved') {
        Notify::user((int)$i['student_id'], 'evaluation', "Your $label is available", 'Your mentor\'s evaluation has been released.', W::studentLink('evaluations'), true);
        W::notifyMentor($i, 'evaluation', "HR approved your $label for {$i['student_name']}", '', W::mentorLink($i, 'evaluations'));
    } else {
        W::notifyMentor($i, 'evaluation', "HR returned your $label for {$i['student_name']}", $comment ?? '', W::mentorLink($i, 'evaluations'), true);
    }
    return ['message' => $to === 'approved' ? 'Evaluation approved and released to the intern.' : 'Evaluation returned to the mentor.'];
});

// ====================================================================== final report & survey

$router->get('/internships/{id}/report', function ($p) use ($load) {
    $i = $load($p);
    $r = Db::one("SELECT r.*, f.original_name, pf.original_name pres_name, u.name reviewer FROM final_reports r JOIN files f ON f.id = r.file_id
        LEFT JOIN files pf ON pf.id = r.presentation_file_id LEFT JOIN users u ON u.id = r.reviewed_by WHERE r.internship_id = ?", [$i['id']]);
    $s = Db::one("SELECT * FROM student_surveys WHERE internship_id = ?", [$i['id']]);
    $win = W::reportWindow($i);
    $canUpload = $i['viewer'] === 'student' && $win['open'] && in_array($i['status'], ['active', 'extended', 'pending_completion'], true)
        && (!$r || $r['status'] !== 'approved');
    return [
        'window' => $win, 'can_upload' => $canUpload,
        'report' => $r ? ['id' => (int)$r['id'], 'file' => ['id' => (int)$r['file_id'], 'name' => $r['original_name']],
            'presentation' => $r['presentation_file_id'] ? ['id' => (int)$r['presentation_file_id'], 'name' => $r['pres_name']] : null,
            'notes' => $r['notes'], 'status' => $r['status'], 'rating' => $r['rating'] !== null ? (int)$r['rating'] : null,
            'review_comment' => $r['review_comment'], 'reviewer' => $r['reviewer'], 'submitted_at' => iso($r['submitted_at']), 'reviewed_at' => iso($r['reviewed_at'])] : null,
        // Survey answers about the company and mentor are shown to HR; the mentor sees only that it was submitted.
        'survey' => $s ? ($i['viewer'] === 'mentor' ? ['submitted' => true] : ['submitted' => true, 'company_rating' => (int)$s['company_rating'], 'mentor_rating' => (int)$s['mentor_rating'],
            'learning_rating' => (int)$s['learning_rating'], 'would_recommend' => (bool)$s['would_recommend'], 'comments' => $s['comments'], 'created_at' => iso($s['created_at'])]) : null,
    ];
});

$router->post('/internships/{id}/report', function ($p) use ($load) {
    $i = $load($p);
    W::only($i, ['student'], 'upload the final report');
    W::requireStatus($i, ['active', 'extended', 'pending_completion'], 'The final report cannot be uploaded at this stage.');
    $win = W::reportWindow($i);
    if (!$win['open']) fail("The final report opens on {$win['opens']} (the last 10 working days).", 409);
    $r = Db::one("SELECT * FROM final_reports WHERE internship_id = ?", [$i['id']]);
    if ($r && $r['status'] === 'approved') fail('Your final report has already been approved.', 409);
    $fid = Files::upload('file', 'document', 'final_report');
    W::attach($fid, (int)$i['id']);
    $pid = null;
    if (Files::has('presentation')) {
        $pid = Files::uploadAny('presentation', 'final_presentation');
        W::attach($pid, (int)$i['id']);
    }
    $data = ['file_id' => $fid, 'presentation_file_id' => $pid ?? ($r['presentation_file_id'] ?? null), 'notes' => str(Http::input(), 'notes', 3000),
        'status' => 'submitted', 'rating' => null, 'review_comment' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'submitted_at' => now(), 'updated_at' => now()];
    if ($r) Db::update('final_reports', $data, 'id = ?', [$r['id']]);
    else Db::insert('final_reports', $data + ['internship_id' => $i['id'], 'created_at' => now()]);
    W::notifyMentor($i, 'report', "{$i['student_name']} uploaded the final report", '', W::mentorLink($i, 'report'));
    return ['message' => 'Final report uploaded. Your mentor will review it.'];
});

$router->post('/internships/{id}/report/review', function ($p) use ($load) {
    $i = $load($p);
    W::only($i, ['mentor'], 'review the final report');
    $r = Db::one("SELECT * FROM final_reports WHERE internship_id = ?", [$i['id']]);
    if (!$r || $r['status'] !== 'submitted') fail('There is no report waiting for review.', 409);
    $in = Http::input();
    $decision = (string)($in['decision'] ?? '');
    $comment = str($in, 'comment', 3000);
    if ($decision === 'approve') {
        $rating = (int)($in['rating'] ?? 0);
        if ($rating < 1 || $rating > 5) fail('Rate the report from 1 to 5.');
        Db::update('final_reports', ['status' => 'approved', 'rating' => $rating, 'review_comment' => $comment, 'reviewed_by' => Auth::id(), 'reviewed_at' => now(), 'updated_at' => now()], 'id = ?', [$r['id']]);
    } elseif ($decision === 'return') {
        if (!$comment) fail('Explain what should change.');
        Db::update('final_reports', ['status' => 'returned', 'review_comment' => $comment, 'reviewed_by' => Auth::id(), 'reviewed_at' => now(), 'updated_at' => now()], 'id = ?', [$r['id']]);
    } else {
        fail('Choose approve or return.');
    }
    Audit::log('final_report_' . $decision, 'internship', $i['id']);
    Notify::user((int)$i['student_id'], 'report', $decision === 'approve' ? 'Your final report was approved' : 'Your final report needs changes', $comment ?? '', W::studentLink('report'), true);
    return ['message' => $decision === 'approve' ? 'Report approved.' : 'Report returned to the intern.'];
});

$router->post('/internships/{id}/survey', function ($p) use ($load) {
    $i = $load($p);
    W::only($i, ['student'], 'submit the survey');
    W::requireStatus($i, ['active', 'extended', 'pending_completion'], 'The survey is not open at this stage.');
    if (!W::reportWindow($i)['open']) fail('The feedback survey opens with the final report.', 409);
    if (Db::value("SELECT 1 FROM student_surveys WHERE internship_id = ?", [$i['id']])) fail('You have already submitted the survey.', 409);
    $in = Http::input();
    $r = [];
    foreach (['company_rating', 'mentor_rating', 'learning_rating'] as $k) {
        $r[$k] = (int)($in[$k] ?? 0);
        if ($r[$k] < 1 || $r[$k] > 5) fail('Answer every rating from 1 to 5.');
    }
    Db::insert('student_surveys', $r + ['internship_id' => $i['id'], 'would_recommend' => !empty($in['would_recommend']) ? 1 : 0, 'comments' => str($in, 'comments', 3000), 'created_at' => now()]);
    return ['message' => 'Thank you for your feedback.'];
});

// ====================================================================== requests & recommendations

$reqLabel = ['extension' => 'Extension request', 'resignation' => 'Resignation', 'attendance_correction' => 'Attendance correction', 'document' => 'Document request',
    'recommend_completion' => 'Mentor recommends completion', 'recommend_extension' => 'Mentor recommends extension', 'recommend_termination' => 'Mentor recommends termination',
    'cancellation' => 'Cancellation before start'];

$router->get('/internships/{id}/requests', function ($p) use ($load, $reqLabel) {
    $i = $load($p);
    $rows = Db::all("SELECT r.*, a.name requester, d.name decider FROM internship_requests r LEFT JOIN users a ON a.id = r.requested_by
        LEFT JOIN users d ON d.id = r.decided_by WHERE r.internship_id = ? ORDER BY r.id DESC", [$i['id']]);
    $uid = Auth::id();
    return ['requests' => array_map(fn($r) => [
        'id' => (int)$r['id'], 'type' => $r['type'], 'label' => $reqLabel[$r['type']], 'requested_by' => $r['requester'], 'requested_role' => $r['requested_role'],
        'proposed_date' => $r['proposed_date'], 'attendance_status' => $r['attendance_status'], 'document_type' => $r['document_type'],
        'reason' => $r['reason'], 'status' => $r['status'], 'decided_by' => $r['decider'], 'decision_reason' => $r['decision_reason'],
        'decided_at' => iso($r['decided_at']), 'created_at' => iso($r['created_at']),
        'can_cancel' => $r['status'] === 'pending' && (int)$r['requested_by'] === $uid,
        'can_decide' => $r['status'] === 'pending' && ($r['type'] === 'attendance_correction' ? in_array($i['viewer'], ['mentor', 'company', 'admin'], true)
            : ($r['type'] === 'cancellation' ? $i['viewer'] === 'admin' : in_array($i['viewer'], ['company', 'admin'], true))),
    ], $rows)];
});

$router->post('/internships/{id}/requests', function ($p) use ($load, $reqLabel) {
    $i = $load($p);
    W::only($i, ['student', 'mentor'], 'make requests');
    $in = Http::input();
    $type = (string)($in['type'] ?? '');
    $allowed = $i['viewer'] === 'student' ? ['extension', 'resignation', 'attendance_correction', 'document', 'cancellation'] : ['recommend_completion', 'recommend_extension', 'recommend_termination'];
    if (!in_array($type, $allowed, true)) fail('Choose a valid request type.');
    $stages = match ($type) {
        'document' => ['onboarding', 'active', 'extended', 'on_hold', 'pending_completion', 'completed', 'certified'],
        'cancellation' => ['awaiting_mentor', 'onboarding'], // spec F: cancel before the start, admin approves
        default => ['active', 'extended', 'on_hold', 'pending_completion'],
    };
    W::requireStatus($i, $stages, $type === 'cancellation' ? 'You can only ask to cancel before the internship starts. After that, ask to resign.' : 'This request is not available at this stage.');
    $reason = str($in, 'reason', 3000, true);
    $data = ['internship_id' => $i['id'], 'type' => $type, 'requested_by' => Auth::id(), 'requested_role' => $i['viewer'], 'reason' => $reason, 'created_at' => now()];
    if (in_array($type, ['extension', 'recommend_extension'], true)) {
        $d = (string)($in['proposed_date'] ?? '');
        if (!valid_date($d) || $d <= $i['end_date']) fail('Choose a new end date after ' . $i['end_date'] . '.');
        $data['proposed_date'] = $d;
    }
    if ($type === 'resignation') {
        $d = (string)($in['proposed_date'] ?? '');
        if (!valid_date($d) || $d < today()) fail('Choose your last working day (today or later).');
        $data['proposed_date'] = min($d, $i['end_date']);
    }
    if ($type === 'attendance_correction') {
        $d = (string)($in['proposed_date'] ?? '');
        $s = (string)($in['attendance_status'] ?? '');
        if (!valid_date($d) || $d > today() || $d < $i['start_date']) fail('Choose the day to correct.');
        if (!in_array($s, ['present', 'late', 'half_day', 'wfh'], true)) fail('Choose what the day should be.');
        $data['proposed_date'] = $d;
        $data['attendance_status'] = $s;
    }
    if ($type === 'document') {
        $doc = (string)($in['document_type'] ?? '');
        if (!in_array($doc, ['stipend_letter', 'reference_letter', 'experience_letter'], true)) fail('Choose the document you need.');
        $data['document_type'] = $doc;
    }
    if (Db::value("SELECT 1 FROM internship_requests WHERE internship_id = ? AND type = ? AND status = 'pending'", [$i['id'], $type])) fail('You already have a pending request of this type.');
    $id = Db::insert('internship_requests', $data);
    Audit::log('request_created', 'internship', $i['id'], null, ['request' => $id, 'type' => $type]);
    $who = $i['viewer'] === 'student' ? $i['student_name'] : $i['mentor_name'];
    if ($type === 'attendance_correction') W::notifyMentor($i, 'request', "{$reqLabel[$type]} from $who", $reason, W::mentorLink($i, 'requests'));
    elseif ($type === 'cancellation') {
        Notify::role('admin', 'request', "Cancellation before start: {$i['student_name']}", $reason, '/admin/internships/' . $i['id'] . '?tab=requests');
        Notify::company((int)$i['company_id'], 'request', "{$i['student_name']} asked to cancel before starting", $reason . ' The InternFinder admin will decide.', W::companyLink($i, 'requests'));
    } else {
        Notify::company((int)$i['company_id'], 'request', "{$reqLabel[$type]}: {$i['student_name']}", $reason, '/company/approvals');
        if ($i['viewer'] === 'student') W::notifyMentor($i, 'request', "{$reqLabel[$type]} from $who", $reason, W::mentorLink($i, 'requests'));
    }
    return ['id' => $id, 'message' => 'Request sent.'];
});

$router->post('/requests/{id}/cancel', function ($p) use ($child) {
    [$r, $i] = $child('internship_requests', (int)$p['id'], 'Request');
    if ($r['status'] !== 'pending' || (int)$r['requested_by'] !== Auth::id()) fail('You cannot cancel this request.', 409);
    Db::update('internship_requests', ['status' => 'cancelled', 'updated_at' => now()], 'id = ?', [$r['id']]);
    return ['message' => 'Request cancelled.'];
});

/** HR / admin actions on an internship (hold, resume, extend, end early, terminate, resign, complete, incomplete). */
$hrAction = function (array $i, string $action, ?string $reason, array $in = []): string {
    $sid = (int)$i['student_id'];
    $id = (int)$i['id'];
    $tell = function (string $title, string $body = '') use ($i, $sid) {
        Notify::user($sid, 'internship', $title, $body, W::studentLink(), true);
        W::notifyMentor($i, 'internship', $title . " ({$i['student_name']})", $body, W::mentorLink($i));
    };
    switch ($action) {
        case 'hold':
            if (!$reason) fail('Give a reason for putting the internship on hold.');
            Db::tx(function () use ($id, $reason) {
                Workflow::internship($id, 'on_hold', $reason);
                Db::update('internships', ['held_at' => now()], 'id = ?', [$id]);
            });
            $tell('Your internship is on hold', $reason);
            return 'Internship put on hold. Task scheduling and log deadlines are paused.';
        case 'resume':
            // The end date moves by the number of days the internship was on hold.
            $held = $i['held_at'] ? (int)floor((time() - strtotime($i['held_at'] . ' UTC')) / 86400) : 0;
            $newEnd = (new DateTime($i['end_date']))->modify("+$held day")->format('Y-m-d');
            Db::tx(function () use ($id, $reason, $held, $newEnd, $i) {
                Workflow::internship($id, 'active', $reason ?: 'Resumed');
                Db::update('internships', ['held_at' => null, 'end_date' => $newEnd, 'original_end_date' => $i['original_end_date'] ?? $i['end_date']] , 'id = ?', [$id]);
            });
            $tell('Your internship has resumed', $held ? "The end date moved to $newEnd." : '');
            return 'Internship resumed' . ($held ? " and the end date moved $held day(s) to $newEnd." : '.');
        case 'extend':
            $d = (string)($in['end_date'] ?? '');
            if (!valid_date($d) || $d <= $i['end_date']) fail('Choose a new end date after ' . $i['end_date'] . '.');
            if (!$reason) fail('Give a reason for the extension.');
            Db::tx(function () use ($id, $reason, $d, $i) {
                Workflow::internship($id, 'extended', $reason);
                Db::update('internships', ['end_date' => $d, 'original_end_date' => $i['original_end_date'] ?? $i['end_date'], 'final_eval_notified' => 0], 'id = ?', [$id]);
            });
            $tell('Your internship has been extended', "New end date: $d. $reason");
            return "Internship extended to $d.";
        case 'end_early':
            if (!$reason) fail('Give a reason for ending the internship early.');
            Db::tx(fn() => Workflow::internship($id, 'pending_completion', 'Ended early: ' . $reason));
            $tell('Your internship moved to completion review', $reason);
            return 'The internship moved to Pending completion.';
        case 'terminate':
            if (!$reason) fail('Give a reason for terminating the internship.');
            Db::tx(function () use ($id, $reason) {
                Workflow::internship($id, 'terminated', $reason);
                Db::update('internships', ['outcome_reason' => $reason], 'id = ?', [$id]);
                Db::exec("UPDATE tasks SET status = 'cancelled', cancel_reason = 'Internship terminated', updated_at = ? WHERE internship_id = ? AND status IN ('scheduled','in_progress','revision_requested','submitted')", [now(), $id]);
            });
            $tell('Your internship has been terminated', $reason);
            // Spec G: a company termination is reviewed by the admin within N working days; the outcome is recorded on the case.
            if ($i['viewer'] === 'company') {
                $days = Settings::int('termination_review_days');
                $respond = today();
                for ($k = 0; $k < $days;) { $respond = (new DateTime($respond))->modify('+1 day')->format('Y-m-d'); if ((int)date('N', strtotime($respond)) < 6) $k++; }
                $cid = Db::insert('cases', ['kind' => 'issue', 'category' => 'termination_review', 'internship_id' => $id, 'company_id' => $i['company_id'],
                    'raised_by' => Auth::id(), 'raised_role' => 'company', 'title' => "Termination review: {$i['student_name']}", 'description' => $reason,
                    'status' => 'open', 'handler' => 'admin', 'respond_by' => $respond, 'created_at' => now(), 'updated_at' => now()]);
                Notify::role('admin', 'case', "Review a termination: {$i['student_name']}", "{$i['company_name']} terminated the internship. Review by $respond.", "/admin/cases/$cid");
            }
            return 'Internship terminated. The InternFinder admin will review the termination.';
        case 'resign':
            Db::tx(function () use ($id, $reason) {
                Workflow::internship($id, 'resigned', $reason ?: 'Resignation approved');
                Db::update('internships', ['outcome_reason' => $reason], 'id = ?', [$id]);
                Db::exec("UPDATE tasks SET status = 'cancelled', cancel_reason = 'Intern resigned', updated_at = ? WHERE internship_id = ? AND status IN ('scheduled','in_progress','revision_requested','submitted')", [now(), $id]);
            });
            $tell('Your resignation has been approved', $reason ?? '');
            return 'Resignation approved.';
        case 'complete':
            $m = W::metrics($i);
            $c = W::checklist($i, $m);
            if (!$c['all_met'] && !$reason) {
                $missing = implode('; ', array_column(array_filter($c['items'], fn($x) => !$x['met']), 'label'));
                fail("Not every completion requirement is met ($missing). Give an override reason to complete anyway.", 409, ['code' => 'checklist']);
            }
            $score = W::finalScore($i, $m);
            Db::tx(function () use ($id, $reason, $c, $score) {
                Workflow::internship($id, 'completed', $c['all_met'] ? 'All requirements met' : 'Override: ' . $reason);
                Db::update('internships', ['completed_at' => now(), 'final_score' => $score['score'], 'outcome_reason' => $c['all_met'] ? null : $reason], 'id = ?', [$id]);
            });
            Audit::log('completion_approved', 'internship', $id, null, ['override' => !$c['all_met'], 'reason' => $reason, 'score' => $score['score']]);
            $tell('Congratulations! Your internship is complete', "Final score: {$score['score']} ({$score['grade']}). Your certificate will be issued soon.");
            return 'Completion approved. You can now generate the certificate.';
        case 'cancel':
            // Spec F: cancelled before the start (admin only); the seat reopens.
            if ($i['viewer'] !== 'admin') fail('Only the InternFinder admin can cancel a placement.', 403);
            if (!$reason) fail('Give a reason for cancelling.');
            Db::tx(function () use ($id, $reason, $i) {
                Workflow::internship($id, 'cancelled', $reason);
                Db::update('internships', ['outcome_reason' => $reason], 'id = ?', [$id]);
                Db::exec("UPDATE offers SET status = 'revoked', updated_at = ? WHERE id = ? AND status = 'accepted'", [now(), $i['offer_id']]);
                Workflow::application((int)$i['application_id'], 'offer_revoked', $reason);
                Db::exec("UPDATE tasks SET status = 'cancelled', cancel_reason = 'Placement cancelled', updated_at = ? WHERE internship_id = ? AND status IN ('scheduled','in_progress','revision_requested','submitted')", [now(), $id]);
                Workflow::syncFilled((int)$i['posting_id']);
            });
            $tell('Your placement was cancelled', $reason);
            Notify::company((int)$i['company_id'], 'internship', "Placement cancelled: {$i['student_name']}", "$reason The seat is open again.", W::companyLink($i), true);
            return 'Placement cancelled and the seat reopened.';
        case 'interrupt':
            // Spec G: the company shut down or stopped responding. The admin interrupts the placement; completed
            // days carry over when the student is placed again (manual placement).
            if ($i['viewer'] !== 'admin') fail('Only the InternFinder admin can interrupt a placement.', 403);
            if (!$reason) fail('Give a reason for interrupting the placement.');
            $m = W::metrics($i);
            Db::tx(function () use ($id, $reason, $m) {
                Workflow::internship($id, 'terminated', 'Interrupted: ' . $reason);
                Db::update('internships', ['interrupted' => 1, 'outcome_reason' => 'Interrupted: ' . $reason, 'carried_days' => $m['attended_days'] ?? 0], 'id = ?', [$id]);
                Db::exec("UPDATE tasks SET status = 'cancelled', cancel_reason = 'Placement interrupted', updated_at = ? WHERE internship_id = ? AND status IN ('scheduled','in_progress','revision_requested','submitted')", [now(), $id]);
            });
            Notify::user($sid, 'internship', 'Your placement was interrupted', "$reason The InternFinder team will help you find a new placement. Your completed days carry over.", W::studentLink(), true);
            Notify::company((int)$i['company_id'], 'internship', "Placement interrupted: {$i['student_name']}", $reason, W::companyLink($i));
            return 'Placement interrupted. Create a manual placement to reassign the student; completed days carry over.';
        case 'change_start':
            // Spec F: the company changes the start date before the internship starts; tasks shift and the intern acknowledges.
            if (!in_array($i['status'], ['awaiting_mentor', 'onboarding'], true)) fail('The start date can only change before the internship starts.', 409);
            $d = (string)($in['start_date'] ?? '');
            if (!valid_date($d) || $d < today()) fail('Choose a new start date (today or later).');
            if ($d === $i['start_date']) fail('That is already the start date.');
            if (!$reason) fail('Give a reason for changing the start date.');
            $shift = (int)(new DateTime($i['start_date']))->diff(new DateTime($d))->format('%r%a');
            $end = (new DateTime($i['end_date']))->modify(($shift >= 0 ? '+' : '') . $shift . ' day')->format('Y-m-d');
            Db::tx(function () use ($id, $d, $end, $shift) {
                Db::update('internships', ['start_date' => $d, 'end_date' => $end, 'start_change_pending' => 1, 'updated_at' => now()], 'id = ?', [$id]);
                Db::exec("UPDATE tasks SET scheduled_date = DATE_ADD(scheduled_date, INTERVAL ? DAY), due_date = DATE_ADD(due_date, INTERVAL ? DAY), updated_at = ? WHERE internship_id = ? AND status IN ('scheduled','in_progress')", [$shift, $shift, now(), $id]);
            });
            $tell('Your start date changed', "New dates: $d to $end. Reason: $reason. Please acknowledge on the Onboarding tab.");
            Notify::role('admin', 'internship', "Start date changed: {$i['student_name']}", "{$i['company_name']} moved the start to $d. Reason: $reason", '/admin/internships/' . $id);
            return "Start date moved to $d (end $end). The intern has been asked to acknowledge.";
        case 'incomplete':
            if (!$reason) fail('Give a reason for marking the internship incomplete.');
            Db::tx(function () use ($id, $reason) {
                Workflow::internship($id, 'incomplete', $reason);
                Db::update('internships', ['outcome_reason' => $reason], 'id = ?', [$id]);
            });
            $tell('Your internship was closed as incomplete', $reason);
            return 'Marked as incomplete.';
    }
    fail('Unknown action.');
    return '';
};
$GLOBALS['hrAction'] = $hrAction;

$router->post('/internships/{id}/action', function ($p) use ($load, $hrAction) {
    $i = $load($p);
    W::only($i, ['company', 'admin'], 'change the internship status');
    if ($i['viewer'] === 'company') Auth::companyId(true);
    $in = Http::input();
    $action = (string)($in['action'] ?? '');
    $reason = str($in, 'reason', 2000);
    $msg = $hrAction($i, $action, $reason, $in);
    Audit::log('internship_' . $action, 'internship', $i['id'], ['status' => $i['status']], ['reason' => $reason, 'end_date' => $in['end_date'] ?? null]);
    return ['message' => $msg];
});

$router->post('/requests/{id}/decide', function ($p) use ($child, $hrAction, $reqLabel) {
    [$r, $i] = $child('internship_requests', (int)$p['id'], 'Request');
    if ($r['status'] !== 'pending') fail('This request has already been decided.', 409);
    $isCorrection = $r['type'] === 'attendance_correction';
    W::only($i, $isCorrection ? ['mentor', 'company', 'admin'] : ($r['type'] === 'cancellation' ? ['admin'] : ['company', 'admin']), 'decide on this request');
    $in = Http::input();
    $decision = (string)($in['decision'] ?? '');
    $reason = str($in, 'reason', 2000);
    if (!in_array($decision, ['approve', 'reject'], true)) fail('Choose approve or reject.');
    if ($decision === 'reject' && !$reason) fail('Give a reason for rejecting the request.');
    $msg = Db::tx(function () use ($r, $i, $decision, $reason, $hrAction) {
        $msg = '';
        if ($decision === 'approve') {
            switch ($r['type']) {
                case 'extension':
                case 'recommend_extension':
                    $msg = $hrAction($i, 'extend', $reason ?: $r['reason'], ['end_date' => $r['proposed_date']]);
                    break;
                case 'resignation':
                    $msg = $hrAction($i, 'resign', $r['reason']);
                    break;
                case 'recommend_termination':
                    $msg = $hrAction($i, 'terminate', $reason ?: $r['reason']);
                    break;
                case 'recommend_completion':
                    $msg = in_array($i['status'], ['active', 'extended'], true) ? $hrAction($i, 'end_early', 'Mentor recommended completion: ' . $r['reason']) : 'Recommendation noted.';
                    break;
                case 'attendance_correction':
                    Db::exec("INSERT INTO attendance (internship_id, att_date, status, source, corrected_by, correction_reason, created_at) VALUES (?, ?, ?, 'correction', ?, ?, ?)
                        ON DUPLICATE KEY UPDATE status = VALUES(status), source = 'correction', corrected_by = VALUES(corrected_by), correction_reason = VALUES(correction_reason), updated_at = VALUES(created_at)",
                        [$i['id'], $r['proposed_date'], $r['attendance_status'], Auth::id(), 'Student request: ' . $r['reason'], now()]);
                    $msg = 'Attendance corrected.';
                    break;
                case 'document':
                    $msg = 'Request approved. Send the document to the intern.';
                    break;
                case 'cancellation':
                    $msg = $hrAction($i, 'cancel', 'Student cancelled before the start: ' . $r['reason']);
                    break;
            }
        }
        Db::update('internship_requests', ['status' => $decision === 'approve' ? 'approved' : 'rejected', 'decided_by' => Auth::id(), 'decision_reason' => $reason,
            'decided_at' => now(), 'updated_at' => now()], 'id = ?', [$r['id']]);
        return $msg ?: 'Request rejected.';
    });
    Audit::log('request_' . $decision, 'internship', $i['id'], null, ['request' => $r['id'], 'type' => $r['type'], 'reason' => $reason]);
    $to = (int)$r['requested_by'];
    Notify::user($to, 'request', "{$reqLabel[$r['type']]} " . ($decision === 'approve' ? 'approved' : 'rejected'), $reason ?? '',
        $r['requested_role'] === 'student' ? W::studentLink('requests') : W::mentorLink($i, 'requests'));
    return ['message' => $msg];
});
