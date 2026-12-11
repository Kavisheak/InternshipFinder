<?php
declare(strict_types=1);

/*
 * Reports, computed from live data and filtered by a date range (?from=YYYY-MM-DD&to=YYYY-MM-DD).
 * The client exports each table to CSV and prints the page to PDF.
 *   admin:   platform-wide placements, funnel, completion, mentor workload, evaluations, dropouts, ratings
 *   company: its own funnel per posting, time to hire, offers, mentor load, intern performance
 *   mentor:  progress and risk for their interns
 */

use App\{Auth, Db, Http, Router, Workspace as W};
use function App\{today, valid_date};

/** @var Router $router */

const RPT_RUNNING = "'onboarding','active','extended','on_hold','pending_completion'";
const RPT_ENDED_BAD = "'incomplete','resigned','terminated'";

$range = function (): array {
    $to = (string)Http::query('to', '');
    $from = (string)Http::query('from', '');
    if (!valid_date($to)) $to = today();
    if (!valid_date($from)) $from = (new DateTime($to))->modify('-12 months')->modify('+1 day')->format('Y-m-d');
    if ($from > $to) [$from, $to] = [$to, $from];
    // Bounds for DATETIME columns (stored in UTC; a day of slack either side is fine for reporting).
    return [$from, $to, "$from 00:00:00", "$to 23:59:59"];
};

$pct = fn($a, $b) => $b ? round($a / $b * 100, 1) : null;
$num = fn($v, $d = 2) => $v === null ? null : round((float)$v, $d);

/** Funnel counts for applications matching $where (alias a, postings p). */
$funnel = function (string $where, array $params): array {
    $stage = fn(string $to) => (int)Db::value("SELECT COUNT(DISTINCT h.application_id) FROM application_status_history h
        JOIN applications a ON a.id = h.application_id JOIN postings p ON p.id = a.posting_id WHERE $where AND h.to_status = ?", array_merge($params, [$to]));
    return [
        'applications' => (int)Db::value("SELECT COUNT(*) FROM applications a JOIN postings p ON p.id = a.posting_id WHERE $where", $params),
        'shortlisted' => $stage('shortlisted'),
        'interviewed' => $stage('interviewed'),
        'offered' => (int)Db::value("SELECT COUNT(DISTINCT o.application_id) FROM offers o JOIN applications a ON a.id = o.application_id JOIN postings p ON p.id = a.posting_id WHERE $where", $params),
        'accepted' => (int)Db::value("SELECT COUNT(DISTINCT o.application_id) FROM offers o JOIN applications a ON a.id = o.application_id JOIN postings p ON p.id = a.posting_id WHERE $where AND o.status IN ('accepted','revoked')", $params),
    ];
};

/** Months between two dates as YYYY-MM keys. */
$months = function (string $from, string $to): array {
    $out = [];
    $d = new DateTime(substr($from, 0, 7) . '-01');
    $end = new DateTime(substr($to, 0, 7) . '-01');
    while ($d <= $end && count($out) < 36) {
        $out[] = $d->format('Y-m');
        $d->modify('+1 month');
    }
    return $out;
};

$internRow = function (array $r): array {
    $i = W::row((int)$r['id']);
    $m = W::metrics($i);
    $score = W::finalScore($i, $m);
    return [
        'internship_id' => (int)$r['id'], 'student_name' => $i['student_name'], 'title' => $i['title'], 'mentor' => $i['mentor_name'], 'status' => $i['status'],
        'start_date' => $i['start_date'], 'end_date' => $i['end_date'], 'progress_percent' => $m['progress_percent'],
        'attendance_percent' => $m['attendance_percent'], 'task_percent' => $m['task_percent'], 'tasks_overdue' => $m['tasks_overdue'],
        'log_percent' => $m['log_percent'], 'avg_task_rating' => $m['avg_task_rating'],
        'mid_average' => ($v = Db::value("SELECT average FROM evaluations WHERE internship_id = ? AND type = 'mentor_mid' AND status = 'approved'", [$r['id']])) !== null ? (float)$v : null,
        'final_average' => ($v = Db::value("SELECT average FROM evaluations WHERE internship_id = ? AND type = 'mentor_final' AND status = 'approved'", [$r['id']])) !== null ? (float)$v : null,
        'final_score' => $i['final_score'] !== null ? (float)$i['final_score'] : ($score['score'] ?? null),
        'risk' => $m['risk'], 'risk_reasons' => $m['risk_reasons'],
    ];
};

// ---------------------------------------------------------------- admin

$router->get('/admin/reports', function () use ($range, $pct, $num, $funnel, $months) {
    [$from, $to, $fromTs, $toTs] = $range();
    $completed = (int)Db::value("SELECT COUNT(*) FROM internships WHERE status IN ('completed','certified') AND completed_at BETWEEN ? AND ?", [$fromTs, $toTs]);
    $dropped = (int)Db::value("SELECT COUNT(*) FROM internships WHERE status IN (" . RPT_ENDED_BAD . ") AND updated_at BETWEEN ? AND ?", [$fromTs, $toTs]);
    $logs = Db::one("SELECT COUNT(*) n, SUM(is_late) late FROM daily_logs WHERE submitted_at BETWEEN ? AND ?", [$fromTs, $toTs]);

    $summary = [
        'applications' => (int)Db::value("SELECT COUNT(*) FROM applications WHERE created_at BETWEEN ? AND ?", [$fromTs, $toTs]),
        'placements' => (int)Db::value("SELECT COUNT(*) FROM internships WHERE status <> 'cancelled' AND start_date BETWEEN ? AND ?", [$from, $to]),
        'active_now' => (int)Db::value("SELECT COUNT(*) FROM internships WHERE status IN (" . RPT_RUNNING . ")"),
        'completed' => $completed,
        'completion_rate' => $pct($completed, $completed + $dropped),
        'certificates' => (int)Db::value("SELECT COUNT(*) FROM certificates WHERE issued_at BETWEEN ? AND ?", [$fromTs, $toTs]),
        'avg_final_score' => $num(Db::value("SELECT AVG(final_score) FROM internships WHERE final_score IS NOT NULL AND completed_at BETWEEN ? AND ?", [$fromTs, $toTs]), 1),
        'late_log_rate' => $pct((int)$logs['late'], (int)$logs['n']),
        'open_disputes' => (int)Db::value("SELECT COUNT(*) FROM cases WHERE kind = 'dispute' AND status IN ('open','responded','escalated')"),
        'open_reports' => (int)Db::value("SELECT COUNT(*) FROM cases WHERE kind = 'issue' AND status IN ('open','responded','escalated')"),
    ];

    $byMonth = [];
    foreach ($months($from, $to) as $mo) $byMonth[$mo] = ['month' => $mo, 'applications' => 0, 'placements' => 0, 'completions' => 0];
    foreach (Db::all("SELECT DATE_FORMAT(created_at, '%Y-%m') mo, COUNT(*) n FROM applications WHERE created_at BETWEEN ? AND ? GROUP BY mo", [$fromTs, $toTs]) as $r) if (isset($byMonth[$r['mo']])) $byMonth[$r['mo']]['applications'] = (int)$r['n'];
    foreach (Db::all("SELECT DATE_FORMAT(start_date, '%Y-%m') mo, COUNT(*) n FROM internships WHERE status <> 'cancelled' AND start_date BETWEEN ? AND ? GROUP BY mo", [$from, $to]) as $r) if (isset($byMonth[$r['mo']])) $byMonth[$r['mo']]['placements'] = (int)$r['n'];
    foreach (Db::all("SELECT DATE_FORMAT(completed_at, '%Y-%m') mo, COUNT(*) n FROM internships WHERE status IN ('completed','certified') AND completed_at BETWEEN ? AND ? GROUP BY mo", [$fromTs, $toTs]) as $r) if (isset($byMonth[$r['mo']])) $byMonth[$r['mo']]['completions'] = (int)$r['n'];

    $byCompany = array_map(fn($r) => [
        'company' => $r['name'], 'placements' => (int)$r['placements'], 'active' => (int)$r['active'], 'completed' => (int)$r['completed'],
        'dropped' => (int)$r['dropped'], 'avg_final_score' => $num($r['avg_score'], 1), 'avg_rating' => $num($r['rating'], 2), 'surveys' => (int)$r['surveys'],
    ], Db::all("SELECT c.name,
            SUM(i.status <> 'cancelled' AND i.start_date BETWEEN ? AND ?) placements,
            SUM(i.status IN (" . RPT_RUNNING . ")) active,
            SUM(i.status IN ('completed','certified') AND i.completed_at BETWEEN ? AND ?) completed,
            SUM(i.status IN (" . RPT_ENDED_BAD . ") AND i.updated_at BETWEEN ? AND ?) dropped,
            AVG(CASE WHEN i.completed_at BETWEEN ? AND ? THEN i.final_score END) avg_score,
            AVG(s.company_rating) rating, COUNT(s.id) surveys
        FROM companies c JOIN internships i ON i.company_id = c.id LEFT JOIN student_surveys s ON s.internship_id = i.id
        GROUP BY c.id, c.name HAVING placements > 0 OR active > 0 OR completed > 0 OR dropped > 0 ORDER BY placements DESC, c.name",
        [$from, $to, $fromTs, $toTs, $fromTs, $toTs, $fromTs, $toTs]));

    $workload = array_map(fn($r) => [
        'mentor' => $r['name'], 'company' => $r['company'], 'active_interns' => (int)$r['active'], 'capacity' => (int)$r['max_interns'],
        'load_percent' => $pct((int)$r['active'], (int)$r['max_interns']), 'availability' => $r['availability'],
        'tasks_to_review' => (int)$r['tasks'], 'logs_to_review' => (int)$r['logs'],
    ], Db::all("SELECT s.name, c.name company, s.max_interns, s.availability,
            (SELECT COUNT(*) FROM internships i WHERE i.mentor_staff_id = s.id AND i.status IN (" . RPT_RUNNING . ")) active,
            (SELECT COUNT(*) FROM tasks t JOIN internships i ON i.id = t.internship_id WHERE i.mentor_staff_id = s.id AND t.status = 'submitted') tasks,
            (SELECT COUNT(*) FROM daily_logs l JOIN internships i ON i.id = l.internship_id WHERE i.mentor_staff_id = s.id AND l.status = 'submitted') logs
        FROM staff s JOIN companies c ON c.id = s.company_id WHERE s.is_active = 1 AND s.can_mentor = 1
        HAVING active > 0 OR tasks > 0 OR logs > 0 ORDER BY active DESC, s.name"));

    $evaluations = array_map(fn($r) => [
        'company' => $r['name'], 'mid_average' => $num($r['mid']), 'final_average' => $num($r['fin']), 'evaluations' => (int)$r['n'],
        'distinction' => (int)$r['dist'], 'not_satisfactory' => (int)$r['ns'],
    ], Db::all("SELECT c.name, AVG(CASE WHEN e.type = 'mentor_mid' THEN e.average END) mid, AVG(CASE WHEN e.type = 'mentor_final' THEN e.average END) fin,
            COUNT(*) n, SUM(e.recommendation = 'pass_distinction') dist, SUM(e.recommendation = 'not_satisfactory') ns
        FROM evaluations e JOIN internships i ON i.id = e.internship_id JOIN companies c ON c.id = i.company_id
        WHERE e.type IN ('mentor_mid','mentor_final') AND e.status = 'approved' AND e.approved_at BETWEEN ? AND ?
        GROUP BY c.id, c.name ORDER BY c.name", [$fromTs, $toTs]));

    $dropouts = array_map(fn($r) => [
        'student_name' => $r['student_name'], 'company' => $r['company'], 'title' => $r['title'], 'status' => $r['status'],
        'reason' => $r['reason'], 'date' => substr((string)$r['updated_at'], 0, 10),
    ], Db::all("SELECT CONCAT_WS(' ', sp.first_name, sp.last_name) student_name, c.name company, p.title, i.status, i.updated_at,
            COALESCE(i.outcome_reason, (SELECT h.reason FROM internship_status_history h WHERE h.internship_id = i.id AND h.to_status = i.status ORDER BY h.id DESC LIMIT 1)) reason
        FROM internships i JOIN companies c ON c.id = i.company_id JOIN postings p ON p.id = i.posting_id LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
        WHERE i.status IN (" . RPT_ENDED_BAD . ") AND i.updated_at BETWEEN ? AND ? ORDER BY i.updated_at DESC", [$fromTs, $toTs]));

    $ratings = array_map(fn($r) => [
        'company' => $r['name'], 'surveys' => (int)$r['n'], 'company_rating' => $num($r['cr']), 'mentor_rating' => $num($r['mr']),
        'learning_rating' => $num($r['lr']), 'would_recommend_percent' => $pct((int)$r['rec'], (int)$r['n']),
    ], Db::all("SELECT c.name, COUNT(*) n, AVG(s.company_rating) cr, AVG(s.mentor_rating) mr, AVG(s.learning_rating) lr, SUM(s.would_recommend) rec
        FROM student_surveys s JOIN internships i ON i.id = s.internship_id JOIN companies c ON c.id = i.company_id
        WHERE s.created_at BETWEEN ? AND ? GROUP BY c.id, c.name ORDER BY cr DESC", [$fromTs, $toTs]));

    return ['range' => ['from' => $from, 'to' => $to], 'summary' => $summary, 'by_month' => array_values($byMonth),
        'funnel' => $funnel('a.created_at BETWEEN ? AND ?', [$fromTs, $toTs]), 'by_company' => $byCompany, 'mentor_workload' => $workload,
        'evaluations' => $evaluations, 'dropouts' => $dropouts, 'ratings' => $ratings];
}, ['admin']);

// ---------------------------------------------------------------- company

$router->get('/company/reports', function () use ($range, $pct, $num, $funnel, $internRow) {
    [$from, $to, $fromTs, $toTs] = $range();
    $cid = Auth::companyId();
    $offers = Db::one("SELECT COUNT(*) n, SUM(o.status IN ('accepted','revoked')) acc, SUM(o.status = 'declined') declined_n, SUM(o.status = 'expired') expired_n
        FROM offers o JOIN applications a ON a.id = o.application_id JOIN postings p ON p.id = a.posting_id WHERE p.company_id = ? AND o.created_at BETWEEN ? AND ?", [$cid, $fromTs, $toTs]);
    $decided = (int)$offers['acc'] + (int)$offers['declined_n'] + (int)$offers['expired_n'];
    $tth = Db::value("SELECT AVG(DATEDIFF(o.responded_at, a.created_at)) FROM offers o JOIN applications a ON a.id = o.application_id JOIN postings p ON p.id = a.posting_id
        WHERE p.company_id = ? AND o.status IN ('accepted','revoked') AND o.responded_at BETWEEN ? AND ?", [$cid, $fromTs, $toTs]);
    $completed = (int)Db::value("SELECT COUNT(*) FROM internships WHERE company_id = ? AND status IN ('completed','certified') AND completed_at BETWEEN ? AND ?", [$cid, $fromTs, $toTs]);
    $dropped = (int)Db::value("SELECT COUNT(*) FROM internships WHERE company_id = ? AND status IN (" . RPT_ENDED_BAD . ") AND updated_at BETWEEN ? AND ?", [$cid, $fromTs, $toTs]);

    $summary = [
        'applications' => (int)Db::value("SELECT COUNT(*) FROM applications a JOIN postings p ON p.id = a.posting_id WHERE p.company_id = ? AND a.created_at BETWEEN ? AND ?", [$cid, $fromTs, $toTs]),
        'offers' => (int)$offers['n'],
        'offer_acceptance_rate' => $pct((int)$offers['acc'], $decided),
        'avg_days_to_hire' => $num($tth, 1),
        'active_interns' => (int)Db::value("SELECT COUNT(*) FROM internships WHERE company_id = ? AND status IN (" . RPT_RUNNING . ")", [$cid]),
        'completed' => $completed,
        'completion_rate' => $pct($completed, $completed + $dropped),
        'avg_final_score' => $num(Db::value("SELECT AVG(final_score) FROM internships WHERE company_id = ? AND final_score IS NOT NULL AND completed_at BETWEEN ? AND ?", [$cid, $fromTs, $toTs]), 1),
    ];

    $byPosting = [];
    foreach (Db::all("SELECT id, title, status FROM postings WHERE company_id = ? AND status NOT IN ('draft','deleted') ORDER BY id DESC", [$cid]) as $p) {
        $f = $funnel('a.posting_id = ? AND a.created_at BETWEEN ? AND ?', [$p['id'], $fromTs, $toTs]);
        if (!$f['applications'] && !$f['offered']) continue;
        $byPosting[] = ['posting' => $p['title'], 'status' => $p['status']] + $f + ['conversion_percent' => $pct($f['accepted'], $f['applications'])];
    }

    $mentors = array_map(fn($r) => [
        'mentor' => $r['name'], 'designation' => $r['designation'], 'availability' => $r['availability'], 'active_interns' => (int)$r['active'],
        'capacity' => (int)$r['max_interns'], 'load_percent' => $pct((int)$r['active'], (int)$r['max_interns']),
        'tasks_to_review' => (int)$r['tasks'], 'logs_to_review' => (int)$r['logs'],
    ], Db::all("SELECT s.name, s.designation, s.availability, s.max_interns,
            (SELECT COUNT(*) FROM internships i WHERE i.mentor_staff_id = s.id AND i.status IN (" . RPT_RUNNING . ")) active,
            (SELECT COUNT(*) FROM tasks t JOIN internships i ON i.id = t.internship_id WHERE i.mentor_staff_id = s.id AND t.status = 'submitted') tasks,
            (SELECT COUNT(*) FROM daily_logs l JOIN internships i ON i.id = l.internship_id WHERE i.mentor_staff_id = s.id AND l.status = 'submitted') logs
        FROM staff s WHERE s.company_id = ? AND s.is_active = 1 AND s.can_mentor = 1 ORDER BY active DESC, s.name", [$cid]));

    // Interns whose internship overlaps the range.
    $interns = array_map($internRow, Db::all("SELECT id FROM internships WHERE company_id = ? AND status NOT IN ('cancelled','awaiting_mentor')
        AND start_date <= ? AND end_date >= ? ORDER BY start_date DESC LIMIT 300", [$cid, $to, $from]));
    $avg = function (string $k) use ($interns) {
        $v = array_values(array_filter(array_column($interns, $k), fn($x) => $x !== null));
        return $v ? round(array_sum($v) / count($v), 1) : null;
    };
    $summary += ['avg_attendance' => $avg('attendance_percent'), 'avg_task_completion' => $avg('task_percent'), 'avg_mid_evaluation' => $avg('mid_average'), 'avg_final_evaluation' => $avg('final_average')];

    return ['range' => ['from' => $from, 'to' => $to], 'summary' => $summary, 'funnel' => $funnel('p.company_id = ? AND a.created_at BETWEEN ? AND ?', [$cid, $fromTs, $toTs]),
        'by_posting' => $byPosting, 'mentors' => $mentors, 'interns' => $interns];
}, ['company']);

// ---------------------------------------------------------------- mentor

$router->get('/mentor/reports', function () use ($internRow) {
    $sid = (int)Auth::user()['staff_id'];
    $status = (string)Http::query('status', 'running');
    $where = $status === 'all' ? "status NOT IN ('cancelled')" : "status IN (" . RPT_RUNNING . ")";
    $rows = array_map($internRow, Db::all("SELECT id FROM internships WHERE mentor_staff_id = ? AND $where ORDER BY start_date DESC", [$sid]));
    $order = ['red' => 0, 'amber' => 1, 'green' => 2];
    usort($rows, fn($a, $b) => ($order[$a['risk']] ?? 3) <=> ($order[$b['risk']] ?? 3));
    return ['interns' => $rows, 'summary' => [
        'interns' => count($rows),
        'at_risk' => count(array_filter($rows, fn($r) => $r['risk'] === 'red')),
        'attention' => count(array_filter($rows, fn($r) => $r['risk'] === 'amber')),
    ]];
}, ['mentor']);
