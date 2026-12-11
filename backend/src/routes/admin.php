<?php
declare(strict_types=1);

use App\{Audit, Auth, Db, Domain, Http, Notify, Router, Settings, Workflow};
use function App\{fail, iso, json_list, now, str};

/** @var Router $router */
$A = ['admin'];

$router->get('/admin/dashboard', function () {
    $count = fn($sql, $p = []) => (int)Db::value($sql, $p);
    $byStatus = function (string $table) {
        $o = [];
        foreach (Db::all("SELECT status, COUNT(*) n FROM $table GROUP BY status") as $r) $o[$r['status']] = (int)$r['n'];
        return $o;
    };
    $funnel = [
        'applications' => $count("SELECT COUNT(*) FROM applications"),
        'shortlisted' => $count("SELECT COUNT(DISTINCT application_id) FROM application_status_history WHERE to_status = 'shortlisted'"),
        'interviewed' => $count("SELECT COUNT(DISTINCT application_id) FROM application_status_history WHERE to_status = 'interviewed'"),
        'offered' => $count("SELECT COUNT(*) FROM offers"),
        'accepted' => $count("SELECT COUNT(*) FROM offers WHERE status IN ('accepted','revoked')"),
        'placed' => $count("SELECT COUNT(*) FROM internships WHERE status <> 'cancelled'"),
    ];
    $recent = Db::all("SELECT l.action, l.entity, l.entity_id, l.created_at, u.name, l.role FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 8");
    return [
        'users' => ['students' => $count("SELECT COUNT(*) FROM users WHERE role = 'student' AND deleted_at IS NULL"),
            'companies' => $count("SELECT COUNT(*) FROM companies")],
        'companies' => $byStatus('companies'),
        'postings' => $byStatus('postings'),
        'internships' => $byStatus('internships'),
        'funnel' => $funnel,
        'pending_reviews' => $count("SELECT COUNT(*) FROM postings WHERE status = 'pending_review'"),
        'cases_to_handle' => $count("SELECT COUNT(*) FROM cases WHERE handler = 'admin' AND status IN ('open','responded','escalated')"),
        'open_disputes' => $count("SELECT COUNT(*) FROM cases WHERE kind = 'dispute' AND status IN ('open','responded','escalated')"),
        'certificates_issued' => $count("SELECT COUNT(*) FROM certificates WHERE status IN ('issued','superseded')"),
        'awaiting_mentor_over_7d' => $count("SELECT COUNT(*) FROM internships WHERE status = 'awaiting_mentor' AND created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)"),
        'recent_activity' => array_map(fn($r) => ['action' => $r['action'], 'entity' => $r['entity'], 'entity_id' => $r['entity_id'], 'by' => $r['name'] ?? $r['role'] ?? 'System', 'at' => iso($r['created_at'])], $recent),
    ];
}, $A);

// ---------------------------------------------------------------- companies

$router->get('/admin/companies', function () {
    $rows = Db::all("SELECT c.*, u.email owner_email, u.name owner_name,
            (SELECT COUNT(*) FROM postings p WHERE p.company_id = c.id AND p.status = 'published') live_postings,
            (SELECT COUNT(*) FROM internships i WHERE i.company_id = c.id AND i.status IN ('onboarding','active','on_hold','extended')) active_interns
        FROM companies c JOIN users u ON u.id = c.owner_user_id ORDER BY FIELD(c.status, 'pending') DESC, c.created_at DESC");
    return ['companies' => array_map(fn($c) => [
        'id' => (int)$c['id'], 'name' => $c['name'], 'registration_no' => $c['registration_no'], 'industry' => $c['industry'],
        'city' => $c['city'], 'website' => $c['website'], 'about' => $c['about'], 'status' => $c['status'], 'status_reason' => $c['status_reason'],
        'owner_name' => $c['owner_name'], 'owner_email' => $c['owner_email'],
        'registration_doc_file_id' => $c['registration_doc_file_id'] ? (int)$c['registration_doc_file_id'] : null,
        'live_postings' => (int)$c['live_postings'], 'active_interns' => (int)$c['active_interns'],
        'created_at' => iso($c['created_at']), 'verified_at' => iso($c['verified_at']),
    ], $rows)];
}, $A);

$router->post('/admin/companies/{id}/status', function ($p) {
    $c = Db::one("SELECT * FROM companies WHERE id = ?", [(int)$p['id']]);
    if (!$c) fail('Company not found.', 404);
    $in = Http::input();
    $to = (string)($in['status'] ?? '');
    $reason = str($in, 'reason', 1000);
    Workflow::assert(Workflow::COMPANY, $c['status'], $to, 'company');
    Workflow::requireReason($to, $reason);

    $affected = Db::tx(function () use ($c, $to, $reason) {
        Db::update('companies', ['status' => $to, 'status_reason' => $reason, 'updated_at' => now()] + ($to === 'verified' ? ['verified_at' => now()] : []), 'id = ?', [$c['id']]);
        $affected = [];
        if (in_array($to, ['suspended', 'deactivated'], true)) {
            // Live internships go on hold; their postings are hidden automatically (browse only lists verified companies).
            foreach (Db::all("SELECT id, student_id FROM internships WHERE company_id = ? AND status IN ('active','extended')", [$c['id']]) as $i) {
                Workflow::internship((int)$i['id'], 'on_hold', "Company $to: $reason");
                $affected[] = (int)$i['student_id'];
            }
            if ($to === 'deactivated') {
                Db::exec("UPDATE postings SET status = 'closed', updated_at = ? WHERE company_id = ? AND status IN ('published','paused')", [now(), $c['id']]);
            }
        }
        if ($to === 'verified' && $c['status'] === 'suspended') {
            foreach (Db::all("SELECT i.id, i.student_id FROM internships i WHERE i.company_id = ? AND i.status = 'on_hold'", [$c['id']]) as $i) {
                Workflow::internship((int)$i['id'], 'active', 'Company reinstated');
                $affected[] = (int)$i['student_id'];
            }
        }
        return $affected;
    });
    Audit::log('company_' . $to, 'company', $c['id'], ['status' => $c['status']], ['status' => $to, 'reason' => $reason]);
    $msg = [
        'verified' => ['Your company is verified', 'You can now publish internship postings.'],
        'rejected' => ['Company verification rejected', "Reason: $reason. Update your details and resubmit."],
        'suspended' => ['Your company account is suspended', "Reason: $reason"],
        'deactivated' => ['Your company account is deactivated', "Reason: $reason"],
        'pending' => ['Company returned to pending review', ''],
    ][$to];
    Notify::company((int)$c['id'], 'company', $msg[0], $msg[1], '/company/profile', true);
    foreach ($affected as $sid) {
        Notify::user($sid, 'internship', $to === 'verified' ? 'Your internship has resumed' : 'Your internship is on hold',
            $to === 'verified' ? "{$c['name']} has been reinstated." : "{$c['name']} has been $to by the administrator.", '/student/internship', true);
    }
    return ['message' => "Company " . Workflow::label($to) . '.'];
}, $A);

// ---------------------------------------------------------------- users

$router->get('/admin/users', function () {
    $rows = Db::all("SELECT u.id, u.email, u.name, u.role, u.status, u.created_at, u.last_login_at, u.locked_until, sp.university, sp.no_show_count, c.name company_name
        FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN companies c ON c.owner_user_id = u.id
        WHERE u.deleted_at IS NULL ORDER BY u.created_at DESC");
    return ['users' => array_map(fn($u) => [
        'id' => (int)$u['id'], 'email' => $u['email'], 'name' => $u['name'], 'role' => $u['role'], 'status' => $u['status'],
        'university' => $u['university'], 'company_name' => $u['company_name'], 'no_show_count' => (int)($u['no_show_count'] ?? 0),
        'locked' => $u['locked_until'] && strtotime($u['locked_until'] . ' UTC') > time(),
        'created_at' => iso($u['created_at']), 'last_login_at' => iso($u['last_login_at']),
    ], $rows)];
}, $A);

$router->post('/admin/users/{id}/status', function ($p) {
    $u = Db::one("SELECT * FROM users WHERE id = ? AND deleted_at IS NULL", [(int)$p['id']]);
    if (!$u) fail('User not found.', 404);
    if ((int)$u['id'] === Auth::id()) fail('You cannot change your own account status.');
    $in = Http::input();
    $action = $in['action'] ?? '';
    $reason = str($in, 'reason', 1000);
    if ($action === 'disable') {
        if (!$reason) fail('Please give a reason for this action.');
        Db::update('users', ['status' => 'disabled', 'updated_at' => now()], 'id = ?', [$u['id']]);
    } elseif ($action === 'enable') {
        Db::update('users', ['status' => 'active', 'updated_at' => now()], 'id = ?', [$u['id']]);
    } elseif ($action === 'unlock') {
        Db::update('users', ['locked_until' => null, 'failed_attempts' => 0], 'id = ?', [$u['id']]);
    } else fail('Unknown action.');
    Audit::log('user_' . $action, 'user', $u['id'], ['status' => $u['status']], ['reason' => $reason]);
    return ['message' => ['disable' => 'Account disabled.', 'enable' => 'Account enabled.', 'unlock' => 'Account unlocked.'][$action]];
}, $A);

// ---------------------------------------------------------------- postings moderation

$router->get('/admin/postings', function () {
    $rows = Db::all("SELECT " . Domain::postingSelect() . " WHERE p.deleted_at IS NULL AND p.status <> 'draft' ORDER BY FIELD(p.status, 'pending_review') DESC, p.created_at DESC");
    $counts = [];
    foreach (Db::all("SELECT posting_id, COUNT(*) n FROM applications GROUP BY posting_id") as $r) $counts[(int)$r['posting_id']] = (int)$r['n'];
    return ['postings' => array_map(fn($r) => Domain::postingRow($r) + ['applications' => $counts[(int)$r['id']] ?? 0, 'company_status' => $r['company_status']], $rows)];
}, $A);

$router->post('/admin/postings/{id}/review', function ($p) {
    $row = Db::one("SELECT p.*, c.status company_status FROM postings p JOIN companies c ON c.id = p.company_id WHERE p.id = ?", [(int)$p['id']]);
    if (!$row) fail('Posting not found.', 404);
    $in = Http::input();
    $decision = $in['decision'] ?? '';
    $reason = str($in, 'reason', 1000);
    if ($decision === 'approve') {
        if ($row['company_status'] !== 'verified') fail('The company is not verified.', 409);
        $to = 'published';
    } elseif ($decision === 'return') {
        $to = 'returned';
    } elseif ($decision === 'close') {
        // Admin takedown of a live posting
        if (!in_array($row['status'], ['published', 'paused'], true)) fail('Only live postings can be taken down.', 409);
        if (!$reason) fail('Please give a reason for this action.');
        $to = 'closed';
    } else fail('Unknown decision.');
    Workflow::requireReason($to, $reason);
    Db::tx(fn() => Workflow::posting((int)$row['id'], $to, $reason));
    $msg = ['published' => ['Posting approved', "\"{$row['title']}\" is now live."],
        'returned' => ['Posting returned for changes', "\"{$row['title']}\": $reason"],
        'closed' => ['Posting closed by the administrator', "\"{$row['title']}\": $reason"]][$to];
    Notify::company((int)$row['company_id'], 'posting', $msg[0], $msg[1], '/company/postings', true);
    return ['message' => $msg[0] . '.'];
}, $A);

// ---------------------------------------------------------------- internships (read-only oversight)

$router->get('/admin/internships', function () {
    $rows = Db::all("SELECT i.*, p.title, c.name company_name, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name, sp.university, m.name mentor_name
        FROM internships i JOIN postings p ON p.id = i.posting_id JOIN companies c ON c.id = i.company_id
        LEFT JOIN student_profiles sp ON sp.user_id = i.student_id LEFT JOIN staff m ON m.id = i.mentor_staff_id
        ORDER BY i.created_at DESC");
    return ['internships' => array_map(fn($i) => [
        'id' => (int)$i['id'], 'status' => $i['status'], 'student_name' => $i['student_name'], 'university' => $i['university'],
        'company_name' => $i['company_name'], 'posting_title' => $i['title'], 'mentor_name' => $i['mentor_name'],
        'start_date' => $i['start_date'], 'end_date' => $i['end_date'], 'accepted_at' => iso($i['created_at']),
        'days_waiting' => $i['status'] === 'awaiting_mentor' ? (int)floor((time() - strtotime($i['created_at'] . ' UTC')) / 86400) : null,
    ], $rows)];
}, $A);

// ---------------------------------------------------------------- audit log (server-side paging + CSV)

$router->get('/admin/audit', function () {
    $base = "FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id WHERE 1=1";
    $params = [];
    if ($e = Http::query('entity')) { $base .= " AND l.entity = ?"; $params[] = $e; }
    if ($from = Http::query('from')) { $base .= " AND l.created_at >= ?"; $params[] = $from . ' 00:00:00'; }
    if ($to = Http::query('to')) { $base .= " AND l.created_at <= ?"; $params[] = $to . ' 23:59:59'; }
    $r = Db::paginate("l.*, u.email, u.name", $base, $params, ['l.action', 'l.entity', 'u.email', 'u.name', 'l.ip'],
        ['created_at' => 'l.id', 'action' => 'l.action', 'entity' => 'l.entity', 'user' => 'u.email'], 'l.id DESC');
    $r['rows'] = array_map(fn($l) => [
        'id' => (int)$l['id'], 'at' => iso($l['created_at']), 'user' => $l['email'] ?? 'System', 'name' => $l['name'], 'role' => $l['role'],
        'action' => $l['action'], 'entity' => $l['entity'], 'entity_id' => $l['entity_id'],
        'old_value' => $l['old_value'], 'new_value' => $l['new_value'], 'ip' => $l['ip'],
    ], $r['rows']);
    return $r;
}, $A);

// ---------------------------------------------------------------- settings

$router->get('/admin/settings', function () {
    $out = [];
    foreach (Settings::DEFAULTS as $k => [$def, $type, $label]) {
        $v = Settings::get($k);
        $out[] = ['key' => $k, 'label' => $label, 'type' => $type, 'value' => $type === 'bool' ? $v === '1' : (in_array($type, ['text', 'time'], true) ? (string)$v : (int)$v)];
    }
    return ['settings' => $out, 'mail_configured' => App\Mailer::configured()];
}, $A);

$router->put('/admin/settings', function () {
    $in = Http::input();
    $changed = [];
    foreach (Settings::DEFAULTS as $k => [$def, $type, $label]) {
        if (!array_key_exists($k, $in)) continue;
        if ($type === 'bool') $v = !empty($in[$k]) && $in[$k] !== 'false' ? '1' : '0';
        elseif ($type === 'time') {
            $v = trim((string)$in[$k]);
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) fail("$label must be a time like 09:15.");
        } elseif ($type === 'text') {
            $v = trim((string)$in[$k]);
            if ($v === '' || mb_strlen($v) > 1000) fail("$label cannot be empty.");
        } else {
            if (!is_numeric($in[$k]) || (int)$in[$k] < 0 || (int)$in[$k] > 100000) fail("$label must be a positive number.");
            $v = (string)(int)$in[$k];
            if ($v === '0' && !in_array($k, [], true)) fail("$label must be greater than zero.");
        }
        $old = Settings::get($k);
        if ($old !== $v) {
            Settings::set($k, $v);
            $changed[$k] = [$old, $v];
        }
    }
    $w = Settings::int('weight_mentor_evaluation') + Settings::int('weight_logs') + Settings::int('weight_report');
    if ($w !== 100) {
        foreach ($changed as $k => [$old]) Settings::set($k, $old);
        fail("The three final-score weights must add up to 100 (they add up to $w).");
    }
    if ($changed) Audit::log('settings_updated', 'settings', null, array_map(fn($c) => $c[0], $changed), array_map(fn($c) => $c[1], $changed));
    return ['message' => $changed ? 'Settings saved.' : 'Nothing changed.'];
}, $A);
