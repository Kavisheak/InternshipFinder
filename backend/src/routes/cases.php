<?php
declare(strict_types=1);

/*
 * Cases.
 *   Disputes: an intern contests an evaluation, an attendance day or a termination. Company HR must
 *   respond within N working days or the dispute escalates to the admin automatically. HR resolves it
 *   or escalates it; the intern may appeal an HR decision to the admin once. The admin's decision is final.
 *   Problem reports ("issues"): anyone reports misconduct, safety concerns or a misleading posting.
 *   They are confidential: only the reporter and the admin see them.
 */

use App\{Audit, Auth, Db, Files, Http, Notify, Router, Settings, Workflow, Workspace as W};
use function App\{fail, iso, json_list, now, str, today, valid_date};

/** @var Router $router */

const CASE_OPEN = ['open', 'responded', 'escalated'];
const DISPUTE_CATEGORIES = ['evaluation' => 'Evaluation', 'attendance' => 'Attendance', 'termination' => 'Termination'];
const ISSUE_CATEGORIES = [
    'misconduct' => 'Misconduct', 'harassment' => 'Harassment', 'safety' => 'Unsafe workplace', 'absence' => 'Absence or no-show',
    'unresponsive' => 'Unresponsive company or mentor', 'misleading_posting' => 'Misleading posting', 'fraud' => 'Fraud or scam',
    'inappropriate' => 'Inappropriate content', 'other' => 'Other',
];
const CASE_OUTCOMES = ['upheld' => 'Upheld', 'partially_upheld' => 'Partially upheld', 'rejected' => 'Rejected', 'action_taken' => 'Action taken', 'no_action' => 'No action needed'];

/** The Nth working day after today for a company (weekends and company holidays skipped). */
$workingDaysFromNow = function (int $companyId, int $n): string {
    $from = (new DateTime(today()))->modify('+1 day')->format('Y-m-d');
    $to = (new DateTime(today()))->modify('+' . ($n * 3 + 14) . ' day')->format('Y-m-d');
    $days = W::workingDays($companyId, $from, $to);
    return $days[min($n, count($days)) - 1] ?? $to;
};

$caseEvent = function (int $caseId, string $body, string $type = 'comment', ?int $fileId = null, bool $system = false): void {
    $u = $system ? null : Auth::user();
    Db::insert('case_events', ['case_id' => $caseId, 'user_id' => $u['id'] ?? null, 'role' => $u['role'] ?? 'system', 'type' => $type,
        'body' => $body, 'file_id' => $fileId, 'created_at' => now()]);
};

/**
 * Load a case the current user may see. Returns [case, viewer] where viewer is
 * reporter | company | mentor | admin. Everyone else gets 404.
 */
$caseLoad = function (int $id): array {
    $u = Auth::user();
    $c = Db::one("SELECT c.*, u.name raised_by_name, co.name company_name, p.title posting_title,
            CONCAT_WS(' ', sp.first_name, sp.last_name) student_name, ip.title internship_title, i.mentor_staff_id, i.backup_mentor_staff_id, i.student_id
        FROM cases c JOIN users u ON u.id = c.raised_by LEFT JOIN companies co ON co.id = c.company_id LEFT JOIN postings p ON p.id = c.posting_id
        LEFT JOIN internships i ON i.id = c.internship_id LEFT JOIN postings ip ON ip.id = i.posting_id LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
        WHERE c.id = ?", [$id]);
    $viewer = null;
    if ($c) {
        if ($u['role'] === 'admin') $viewer = 'admin';
        elseif ((int)$c['raised_by'] === $u['id']) $viewer = 'reporter';
        elseif ($c['kind'] === 'dispute' && $u['role'] === 'company' && (int)$c['company_id'] === ($u['company_id'] ?? 0)) $viewer = 'company';
        elseif ($c['kind'] === 'dispute' && $u['role'] === 'mentor' && in_array($u['staff_id'], [(int)$c['mentor_staff_id'], (int)$c['backup_mentor_staff_id']], true)) $viewer = 'mentor';
    }
    if (!$viewer) {
        Audit::log('access_denied', 'case', $id);
        fail('Case not found.', 404);
    }
    return [$c, $viewer];
};

/** What the viewer can do with a case. */
$casePerms = function (array $c, string $viewer): array {
    $open = in_array($c['status'], CASE_OPEN, true);
    $window = Settings::int('dispute_window_days');
    $canAppeal = $viewer === 'reporter' && $c['kind'] === 'dispute' && $c['status'] === 'resolved' && $c['resolved_role'] === 'company'
        && $c['resolved_at'] && strtotime($c['resolved_at'] . ' UTC') > time() - $window * 86400;
    return [
        'can_comment' => $open,
        'can_resolve' => $open && ($viewer === 'admin' || ($viewer === 'company' && $c['handler'] === 'company')),
        'can_escalate' => ($open && $viewer === 'company' && $c['handler'] === 'company') || $canAppeal,
        'is_appeal' => $canAppeal,
        'can_withdraw' => $open && $viewer === 'reporter',
        'can_reopen_evaluation' => $c['category'] === 'evaluation' && (bool)$c['evaluation_id'],
    ];
};

$caseOut = function (array $c, ?string $viewer = null) use ($casePerms): array {
    $labels = $c['kind'] === 'dispute' ? DISPUTE_CATEGORIES : ISSUE_CATEGORIES;
    $overdue = $c['kind'] === 'dispute' && $c['status'] === 'open' && $c['handler'] === 'company' && $c['respond_by'] && $c['respond_by'] < today();
    $out = [
        'id' => (int)$c['id'], 'kind' => $c['kind'], 'category' => $c['category'], 'category_label' => $labels[$c['category']] ?? $c['category'],
        'title' => $c['title'], 'description' => $c['description'], 'status' => $c['status'], 'handler' => $c['handler'],
        'internship_id' => $c['internship_id'] ? (int)$c['internship_id'] : null, 'internship_title' => $c['internship_title'] ?? null,
        'student_name' => $c['student_name'] ?? null, 'company_name' => $c['company_name'] ?? null,
        'posting_id' => $c['posting_id'] ? (int)$c['posting_id'] : null, 'posting_title' => $c['posting_title'] ?? null,
        'evaluation_id' => $c['evaluation_id'] ? (int)$c['evaluation_id'] : null, 'subject_date' => $c['subject_date'],
        'raised_by' => $c['raised_by_name'] ?? null, 'raised_role' => $c['raised_role'],
        'respond_by' => $c['respond_by'], 'overdue' => $overdue, 'escalated_at' => iso($c['escalated_at']), 'escalation_reason' => $c['escalation_reason'],
        'outcome' => $c['outcome'], 'outcome_label' => $c['outcome'] ? CASE_OUTCOMES[$c['outcome']] : null, 'decision' => $c['decision'],
        'resolved_role' => $c['resolved_role'], 'resolved_at' => iso($c['resolved_at']),
        'file' => $c['file_id'] ? (int)$c['file_id'] : null, 'created_at' => iso($c['created_at']),
    ];
    if ($viewer) $out += ['viewer' => $viewer] + $casePerms($c, $viewer);
    return $out;
};

$notifyCase = function (array $c, string $title, string $body = '', array $except = []) {
    $me = Auth::user()['id'] ?? 0;
    $sent = [$me => true];
    foreach ($except as $e) $sent[$e] = true;
    $send = function (?int $uid, string $link) use (&$sent, $title, $body) {
        if (!$uid || isset($sent[$uid])) return;
        $sent[$uid] = true;
        Notify::user($uid, 'case', $title, $body, $link);
    };
    $send((int)$c['raised_by'], '/' . $c['raised_role'] . '/cases/' . $c['id']);
    if ($c['kind'] === 'dispute') {
        $send((int)Db::value("SELECT owner_user_id FROM companies WHERE id = ?", [$c['company_id']]), '/company/disputes/' . $c['id']);
        if ($c['handler'] === 'admin') foreach (Db::all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $a) $send((int)$a['id'], '/admin/cases/' . $c['id']);
    } else {
        foreach (Db::all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $a) $send((int)$a['id'], '/admin/cases/' . $c['id']);
    }
};

// ---------------------------------------------------------------- disputes on an internship

$router->get('/internships/{id}/disputes', function ($p) use ($caseOut) {
    $i = W::access((int)$p['id']);
    $uid = Auth::id();
    // Disputes are shared with the internship's parties; problem reports only with their reporter.
    $rows = Db::all("SELECT c.*, u.name raised_by_name FROM cases c JOIN users u ON u.id = c.raised_by
        WHERE c.internship_id = ? AND (c.kind = 'dispute' OR c.raised_by = ? OR ? = 'admin') ORDER BY c.id DESC", [$i['id'], $uid, $i['viewer']]);
    $window = Settings::int('dispute_window_days');
    $evals = [];
    $termination = null;
    if ($i['viewer'] === 'student') {
        foreach (Db::all("SELECT id, type, approved_at FROM evaluations WHERE internship_id = ? AND type IN ('mentor_mid','mentor_final') AND status = 'approved'", [$i['id']]) as $e) {
            $until = gmdate('Y-m-d', strtotime($e['approved_at'] . ' UTC') + $window * 86400);
            if ($until >= today()) $evals[] = ['id' => (int)$e['id'], 'label' => $e['type'] === 'mentor_mid' ? 'Mid-term evaluation' : 'Final evaluation', 'until' => $until];
        }
        if ($i['status'] === 'terminated') {
            $at = Db::value("SELECT created_at FROM internship_status_history WHERE internship_id = ? AND to_status = 'terminated' ORDER BY id DESC LIMIT 1", [$i['id']]);
            $until = $at ? gmdate('Y-m-d', strtotime($at . ' UTC') + $window * 86400) : null;
            if ($until && $until >= today()) $termination = ['until' => $until];
        }
    }
    return [
        'cases' => array_map(fn($c) => $caseOut($c + ['internship_title' => $i['title'], 'student_name' => $i['student_name'], 'company_name' => $i['company_name']]), $rows),
        'can_dispute' => $i['viewer'] === 'student' && !in_array($i['status'], ['cancelled', 'awaiting_mentor'], true),
        'can_report' => in_array($i['viewer'], ['student', 'mentor', 'company'], true),
        'disputable' => ['evaluations' => $evals, 'termination' => $termination, 'attendance_from' => $i['start_date']],
        'window_days' => $window,
        'issue_categories' => array_map(fn($k) => ['value' => $k, 'label' => ISSUE_CATEGORIES[$k]], ['misconduct', 'harassment', 'safety', 'absence', 'unresponsive', 'other']),
    ];
});

$router->post('/internships/{id}/disputes', function ($p) use ($workingDaysFromNow, $caseEvent, $notifyCase) {
    $i = W::access((int)$p['id']);
    W::only($i, ['student'], 'raise a dispute');
    if (in_array($i['status'], ['cancelled', 'awaiting_mentor'], true)) fail('Disputes are not available for this internship.', 409);
    $in = Http::input();
    $cat = (string)($in['category'] ?? '');
    if (!isset(DISPUTE_CATEGORIES[$cat])) fail('Choose what you are disputing.');
    $desc = str($in, 'description', 5000, true, 'Explanation');
    if (mb_strlen($desc) < 20) fail('Explain the dispute in at least 20 characters.');
    $window = Settings::int('dispute_window_days');
    $data = ['kind' => 'dispute', 'category' => $cat, 'internship_id' => $i['id'], 'company_id' => $i['company_id']];

    if ($cat === 'evaluation') {
        $e = Db::one("SELECT * FROM evaluations WHERE id = ? AND internship_id = ?", [(int)($in['evaluation_id'] ?? 0), $i['id']]);
        if (!$e || !str_starts_with($e['type'], 'mentor') || $e['status'] !== 'approved') fail('Choose a released mentor evaluation.');
        if (strtotime($e['approved_at'] . ' UTC') < time() - $window * 86400) fail("Evaluations can be disputed within $window days of being released.", 409);
        $data['evaluation_id'] = (int)$e['id'];
        $data['title'] = ($e['type'] === 'mentor_mid' ? 'Mid-term' : 'Final') . ' evaluation dispute';
        $dupe = Db::value("SELECT 1 FROM cases WHERE evaluation_id = ? AND status IN ('open','responded','escalated')", [$e['id']]);
    } elseif ($cat === 'attendance') {
        $d = (string)($in['subject_date'] ?? '');
        if (!valid_date($d) || $d < $i['start_date'] || $d > today()) fail('Choose the attendance day you are disputing.');
        $data['subject_date'] = $d;
        $data['title'] = 'Attendance dispute for ' . date('j M Y', strtotime($d));
        $dupe = Db::value("SELECT 1 FROM cases WHERE internship_id = ? AND category = 'attendance' AND subject_date = ? AND status IN ('open','responded','escalated')", [$i['id'], $d]);
    } else {
        if ($i['status'] !== 'terminated') fail('Only a termination can be disputed here.', 409);
        $at = Db::value("SELECT created_at FROM internship_status_history WHERE internship_id = ? AND to_status = 'terminated' ORDER BY id DESC LIMIT 1", [$i['id']]);
        if ($at && strtotime($at . ' UTC') < time() - $window * 86400) fail("A termination can be disputed within $window days.", 409);
        $data['title'] = 'Termination dispute';
        $dupe = Db::value("SELECT 1 FROM cases WHERE internship_id = ? AND category = 'termination' AND status IN ('open','responded','escalated')", [$i['id']]);
    }
    if ($dupe) fail('You already have an open dispute about this.', 409);

    $fileId = null;
    if (Files::has('file')) {
        $fileId = Files::uploadAny('file', 'case');
        W::attach($fileId, (int)$i['id']);
    }
    $days = Settings::int('dispute_response_days');
    $id = Db::insert('cases', $data + ['raised_by' => Auth::id(), 'raised_role' => 'student', 'description' => $desc, 'file_id' => $fileId,
        'status' => 'open', 'handler' => 'company', 'respond_by' => $workingDaysFromNow((int)$i['company_id'], $days), 'created_at' => now()]);
    $caseEvent($id, 'Dispute raised.', 'status');
    Audit::log('dispute_raised', 'internship', $i['id'], null, ['case' => $id, 'category' => $cat]);
    $c = Db::one("SELECT * FROM cases WHERE id = ?", [$id]);
    $notifyCase($c, "{$i['student_name']} raised a dispute: {$data['title']}", "Respond within $days working days or it goes to the admin.");
    if ($cat === 'evaluation') W::notifyMentor($i, 'case', "{$i['student_name']} disputed an evaluation", $desc, W::mentorLink($i, 'disputes'));
    return ['id' => $id, 'message' => "Dispute sent to HR. They have $days working days to respond."];
});

// ---------------------------------------------------------------- problem reports

$router->post('/cases', function () use ($caseEvent, $notifyCase) {
    $u = Auth::user();
    if ($u['role'] === 'admin') fail('Admins handle reports; they do not raise them.', 403);
    $in = Http::input();
    $cat = (string)($in['category'] ?? '');
    if (!isset(ISSUE_CATEGORIES[$cat])) fail('Choose what kind of problem this is.');
    $desc = str($in, 'description', 5000, true, 'Description');
    if (mb_strlen($desc) < 20) fail('Describe the problem in at least 20 characters.');
    $data = ['kind' => 'issue', 'category' => $cat];
    $iid = (int)($in['internship_id'] ?? 0);
    $pid = (int)($in['posting_id'] ?? 0);
    if ($iid) {
        $i = W::access($iid);
        $data += ['internship_id' => $i['id'], 'company_id' => $i['company_id'], 'title' => ISSUE_CATEGORIES[$cat] . ' · ' . $i['title']];
    } elseif ($pid) {
        $po = Db::one("SELECT p.id, p.title, p.company_id FROM postings p WHERE p.id = ? AND p.status IN ('published','filled','expired','closed')", [$pid]);
        if (!$po) fail('Posting not found.', 404);
        if (Db::value("SELECT 1 FROM cases WHERE posting_id = ? AND raised_by = ? AND status IN ('open','responded','escalated')", [$pid, $u['id']])) fail('You already reported this posting. The admin team is looking at it.', 409);
        $data += ['posting_id' => $po['id'], 'company_id' => $po['company_id'], 'title' => ISSUE_CATEGORIES[$cat] . ' · ' . $po['title']];
    } else {
        $data['title'] = str($in, 'title', 190, true, 'Subject');
    }
    $fileId = Files::has('file') ? Files::uploadAny('file', 'case') : null;
    $id = Db::insert('cases', $data + ['raised_by' => $u['id'], 'raised_role' => $u['role'], 'description' => $desc, 'file_id' => $fileId,
        'status' => 'open', 'handler' => 'admin', 'created_at' => now()]);
    $caseEvent($id, 'Report submitted.', 'status');
    Audit::log('issue_reported', 'case', $id, null, ['category' => $cat]);
    $c = Db::one("SELECT * FROM cases WHERE id = ?", [$id]);
    $notifyCase($c, 'New problem report: ' . $data['title'], mb_substr($desc, 0, 140));
    return ['id' => $id, 'message' => 'Report sent. Only the admin team can see it.'];
}, ['student', 'mentor', 'company']);

$router->get('/cases/mine', function () use ($caseOut) {
    $rows = Db::all("SELECT c.*, u.name raised_by_name, co.name company_name, p.title posting_title, ip.title internship_title
        FROM cases c JOIN users u ON u.id = c.raised_by LEFT JOIN companies co ON co.id = c.company_id LEFT JOIN postings p ON p.id = c.posting_id
        LEFT JOIN internships i ON i.id = c.internship_id LEFT JOIN postings ip ON ip.id = i.posting_id
        WHERE c.raised_by = ? ORDER BY c.id DESC", [Auth::id()]);
    return ['cases' => array_map(fn($c) => $caseOut($c), $rows)];
}, ['student', 'mentor', 'company']);

// ---------------------------------------------------------------- one case

$router->get('/cases/{id}', function ($p) use ($caseLoad, $caseOut) {
    [$c, $viewer] = $caseLoad((int)$p['id']);
    $events = Db::all("SELECT e.*, u.name, f.original_name file_name FROM case_events e LEFT JOIN users u ON u.id = e.user_id
        LEFT JOIN files f ON f.id = e.file_id WHERE e.case_id = ? ORDER BY e.id", [$c['id']]);
    $evaluation = null;
    if ($c['evaluation_id']) {
        $e = Db::one("SELECT type, average, recommendation, status, scores, overall_comment FROM evaluations WHERE id = ?", [$c['evaluation_id']]);
        if ($e) $evaluation = ['type' => $e['type'], 'average' => $e['average'] !== null ? (float)$e['average'] : null, 'recommendation' => $e['recommendation'],
            'status' => $e['status'], 'scores' => json_list($e['scores']), 'overall_comment' => $e['overall_comment']];
    }
    $attendance = null;
    if ($c['subject_date'] && $c['internship_id']) {
        $a = Db::one("SELECT status, check_in_at, check_out_at, note FROM attendance WHERE internship_id = ? AND att_date = ?", [$c['internship_id'], $c['subject_date']]);
        $attendance = ['date' => $c['subject_date'], 'status' => $a['status'] ?? 'absent', 'check_in_at' => iso($a['check_in_at'] ?? null),
            'check_out_at' => iso($a['check_out_at'] ?? null), 'note' => $a['note'] ?? null];
    }
    return ['case' => $caseOut($c, $viewer) + ['evaluation' => $evaluation, 'attendance' => $attendance], 'events' => array_map(fn($e) => [
        'id' => (int)$e['id'], 'type' => $e['type'], 'body' => $e['body'], 'by' => $e['name'] ?? 'System', 'role' => $e['role'],
        'mine' => (int)$e['user_id'] === Auth::id(), 'file' => $e['file_id'] ? ['id' => (int)$e['file_id'], 'name' => $e['file_name']] : null,
        'created_at' => iso($e['created_at']),
    ], $events), 'outcomes' => array_map(fn($k) => ['value' => $k, 'label' => CASE_OUTCOMES[$k]],
        $c['kind'] === 'dispute' ? ['upheld', 'partially_upheld', 'rejected'] : ['action_taken', 'no_action'])];
});

$router->post('/cases/{id}/comment', function ($p) use ($caseLoad, $casePerms, $caseEvent, $notifyCase) {
    [$c, $viewer] = $caseLoad((int)$p['id']);
    if (!$casePerms($c, $viewer)['can_comment']) fail('This case is closed.', 409);
    $body = str(Http::input(), 'body', 4000, true, 'Comment');
    $fileId = null;
    if (Files::has('file')) {
        $fileId = Files::uploadAny('file', 'case');
        if ($c['internship_id'] && $c['kind'] === 'dispute') W::attach($fileId, (int)$c['internship_id']);
    }
    $caseEvent((int)$c['id'], $body, 'comment', $fileId);
    if ($viewer === 'company' && $c['status'] === 'open') Db::update('cases', ['status' => 'responded', 'updated_at' => now()], 'id = ?', [$c['id']]);
    else Db::update('cases', ['updated_at' => now()], 'id = ?', [$c['id']]);
    $notifyCase($c, 'New comment on "' . $c['title'] . '"', mb_substr($body, 0, 140));
    return ['message' => 'Comment added.'];
});

$router->post('/cases/{id}/escalate', function ($p) use ($caseLoad, $casePerms, $caseEvent, $notifyCase) {
    [$c, $viewer] = $caseLoad((int)$p['id']);
    $perm = $casePerms($c, $viewer);
    if (!$perm['can_escalate']) fail('This case cannot be escalated.', 409);
    $reason = str(Http::input(), 'reason', 3000, true, 'Reason');
    Db::update('cases', ['status' => 'escalated', 'handler' => 'admin', 'escalated_at' => now(), 'escalated_by' => Auth::id(), 'escalation_reason' => $reason,
        'outcome' => null, 'decision' => $perm['is_appeal'] ? $c['decision'] : null, 'updated_at' => now()], 'id = ?', [$c['id']]);
    $caseEvent((int)$c['id'], ($perm['is_appeal'] ? 'Appealed to the admin: ' : 'Escalated to the admin: ') . $reason, 'status');
    Audit::log($perm['is_appeal'] ? 'dispute_appealed' : 'dispute_escalated', 'case', $c['id'], null, ['reason' => $reason]);
    $c['handler'] = 'admin';
    $notifyCase($c, 'Dispute escalated to the admin: ' . $c['title'], $reason);
    return ['message' => $perm['is_appeal'] ? 'Appeal sent to the admin.' : 'Escalated to the admin.'];
});

$router->post('/cases/{id}/withdraw', function ($p) use ($caseLoad, $casePerms, $caseEvent, $notifyCase) {
    [$c, $viewer] = $caseLoad((int)$p['id']);
    if (!$casePerms($c, $viewer)['can_withdraw']) fail('You cannot withdraw this case.', 409);
    Db::update('cases', ['status' => 'withdrawn', 'updated_at' => now()], 'id = ?', [$c['id']]);
    $caseEvent((int)$c['id'], 'Withdrawn by the reporter.', 'status');
    Audit::log('case_withdrawn', 'case', $c['id']);
    $notifyCase($c, 'Withdrawn: ' . $c['title']);
    return ['message' => 'Withdrawn.'];
});

$router->post('/cases/{id}/resolve', function ($p) use ($caseLoad, $casePerms, $caseEvent, $notifyCase) {
    [$c, $viewer] = $caseLoad((int)$p['id']);
    if (!$casePerms($c, $viewer)['can_resolve']) fail('You cannot resolve this case.', 409);
    $in = Http::input();
    $outcome = (string)($in['outcome'] ?? '');
    $allowed = $c['kind'] === 'dispute' ? ['upheld', 'partially_upheld', 'rejected'] : ['action_taken', 'no_action'];
    if (!in_array($outcome, $allowed, true)) fail('Choose an outcome.');
    $decision = str($in, 'decision', 5000, true, 'Decision');
    $reopen = !empty($in['reopen_evaluation']) && $c['category'] === 'evaluation' && $c['evaluation_id'] && $outcome !== 'rejected';
    $msg = 'Case resolved.';
    Db::tx(function () use ($c, $viewer, $outcome, $decision, $reopen, $caseEvent, &$msg) {
        Db::update('cases', ['status' => 'resolved', 'outcome' => $outcome, 'decision' => $decision, 'resolved_by' => Auth::id(),
            'resolved_role' => $viewer, 'resolved_at' => now(), 'updated_at' => now()], 'id = ?', [$c['id']]);
        $caseEvent((int)$c['id'], CASE_OUTCOMES[$outcome] . ': ' . $decision, 'status');
        if ($reopen) {
            $e = Db::one("SELECT * FROM evaluations WHERE id = ?", [$c['evaluation_id']]);
            $st = Db::value("SELECT status FROM internships WHERE id = ?", [$c['internship_id']]);
            if (!in_array($st, ['active', 'extended', 'on_hold', 'pending_completion'], true)) fail('The evaluation can only be reopened before the internship is completed.', 409);
            // Spec H: an evaluation can be reopened after a dispute only once.
            if (Db::value("SELECT 1 FROM evaluation_history WHERE evaluation_id = ? AND note LIKE 'Reopened after dispute%'", [$c['evaluation_id']])) fail('This evaluation was already reopened once after a dispute. Record the decision without reopening it.', 409);
            if ($e && $e['status'] === 'approved') {
                Db::update('evaluations', ['status' => 'returned', 'hr_comment' => "Reopened after dispute #{$c['id']}: $decision", 'approved_at' => null, 'approved_by' => null, 'updated_at' => now()], 'id = ?', [$e['id']]);
                Db::insert('evaluation_history', ['evaluation_id' => $e['id'], 'status' => 'returned', 'snapshot' => json_encode(['scores' => json_list($e['scores']), 'average' => $e['average']]),
                    'note' => "Reopened after dispute #{$c['id']}", 'changed_by' => Auth::id(), 'created_at' => now()]);
                $msg = 'Case resolved. The evaluation was returned to the mentor for revision.';
            }
        }
    });
    Audit::log('case_resolved', $c['internship_id'] ? 'internship' : 'case', $c['internship_id'] ?: $c['id'], null,
        ['case' => (int)$c['id'], 'outcome' => $outcome, 'by' => $viewer, 'reopened_evaluation' => $reopen]);
    $notifyCase($c, 'Decision on "' . $c['title'] . '": ' . CASE_OUTCOMES[$outcome], $decision);
    if ($reopen) {
        $i = W::row((int)$c['internship_id']);
        W::notifyMentor($i, 'evaluation', "Evaluation for {$i['student_name']} reopened after a dispute", $decision, W::mentorLink($i, 'evaluations'), true);
    }
    return ['message' => $msg];
});

// ---------------------------------------------------------------- queues

$caseList = function (string $where, array $params) use ($caseOut) {
    $r = Db::paginate("c.*, u.name raised_by_name, co.name company_name, p.title posting_title, ip.title internship_title, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name",
        "FROM cases c JOIN users u ON u.id = c.raised_by LEFT JOIN companies co ON co.id = c.company_id LEFT JOIN postings p ON p.id = c.posting_id
         LEFT JOIN internships i ON i.id = c.internship_id LEFT JOIN postings ip ON ip.id = i.posting_id LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
         WHERE $where", $params, ['c.title', 'u.name', 'co.name', 'sp.first_name', 'sp.last_name'],
        ['created_at' => 'c.created_at', 'status' => 'c.status', 'respond_by' => 'c.respond_by', 'title' => 'c.title'], 'c.id');
    return ['cases' => array_map(fn($c) => $caseOut($c), $r['rows']), 'total' => $r['total'], 'page' => $r['page'], 'per_page' => $r['per_page']];
};

$statusFilter = function (string $s): array {
    return match ($s) {
        'open' => ["c.status IN ('open','responded','escalated')", []],
        'resolved', 'withdrawn', 'escalated' => ['c.status = ?', [$s]],
        default => ['1=1', []],
    };
};

$router->get('/company/disputes', function () use ($caseList, $statusFilter) {
    [$w, $p] = $statusFilter((string)Http::query('status', 'open'));
    return $caseList("c.kind = 'dispute' AND c.company_id = ? AND $w", array_merge([Auth::companyId()], $p));
}, ['company']);

$router->get('/admin/cases', function () use ($caseList, $statusFilter) {
    $kind = (string)Http::query('kind', '');
    $s = (string)Http::query('status', 'action');
    if ($s === 'action') {
        $where = "c.handler = 'admin' AND c.status IN ('open','responded','escalated')";
        $params = [];
    } else {
        [$where, $params] = $statusFilter($s);
    }
    if (in_array($kind, ['dispute', 'issue'], true)) {
        $where .= ' AND c.kind = ?';
        $params[] = $kind;
    }
    return $caseList($where, $params);
}, ['admin']);
