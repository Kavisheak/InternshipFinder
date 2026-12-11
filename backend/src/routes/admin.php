<?php
declare(strict_types=1);

use App\{Audit, Auth, Db, Domain, Http, Mailer, Notify, Router, Settings, Workflow};
use function App\{fail, int_or_null, iso, json_list, now, str, today, valid_date};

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
        'registration_doc_file_id' => $c['registration_doc_file_id'] ? (int)$c['registration_doc_file_id'] : null, 'warnings' => (int)$c['warnings'],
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
        // Spec A: a suspended company's postings are hidden (browse lists verified companies only) and existing
        // placements continue. A deactivated (closed) company's live internships go on hold so the admin can
        // interrupt and reassign them; its live postings close.
        if ($to === 'deactivated') {
            foreach (Db::all("SELECT id, student_id FROM internships WHERE company_id = ? AND status IN ('active','extended')", [$c['id']]) as $i) {
                Workflow::internship((int)$i['id'], 'on_hold', "Company deactivated: $reason");
                $affected[] = (int)$i['student_id'];
            }
            foreach (Db::all("SELECT id FROM postings WHERE company_id = ? AND status IN ('published','paused')", [$c['id']]) as $p) {
                Workflow::posting((int)$p['id'], 'closed', 'Company deactivated');
                Workflow::closeApplications((int)$p['id'], 'The company is no longer on InternFinder.');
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

/**
 * Bulk student import (spec J): CSV with a header row: name,email[,university,degree]. Without `commit` it only
 * validates and returns a row-by-row report; with `commit` it creates the valid rows and emails each student a link
 * to set their password (valid 7 days).
 */
$router->post('/admin/users/import', function () {
    $in = Http::input();
    $csv = (string)($in['csv'] ?? '');
    if (trim($csv) === '') fail('Paste or upload a CSV file first.');
    if (strlen($csv) > 1_000_000) fail('The file is too large (max 1 MB).');
    $lines = preg_split('/\r\n|\n|\r/', trim($csv));
    $header = array_map(fn($h) => strtolower(trim($h)), str_getcsv(array_shift($lines)));
    foreach (['name', 'email'] as $need) if (!in_array($need, $header, true)) fail("The first row must be a header with at least: name, email (missing \"$need\").");
    if (count($lines) > 500) fail('Import at most 500 rows at a time.');
    $rows = [];
    $seen = [];
    foreach ($lines as $n => $line) {
        if (trim($line) === '') continue;
        $cells = str_getcsv($line);
        $r = [];
        foreach ($header as $k => $h) $r[$h] = trim((string)($cells[$k] ?? ''));
        $email = strtolower($r['email'] ?? '');
        $errors = [];
        if (($r['name'] ?? '') === '') $errors[] = 'Name is missing';
        elseif (mb_strlen($r['name']) > 150) $errors[] = 'Name is too long';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email is not valid';
        elseif (isset($seen[$email])) $errors[] = 'Email appears twice in the file (row ' . $seen[$email] . ')';
        elseif (Db::value("SELECT 1 FROM users WHERE email = ?", [$email])) $errors[] = 'An account with this email already exists';
        $seen[$email] = $seen[$email] ?? $n + 2;
        $rows[] = ['row' => $n + 2, 'name' => $r['name'] ?? '', 'email' => $email, 'university' => mb_substr($r['university'] ?? '', 0, 190), 'degree' => mb_substr($r['degree'] ?? '', 0, 150), 'errors' => $errors];
    }
    $valid = array_values(array_filter($rows, fn($r) => !$r['errors']));
    if (empty($in['commit'])) return ['rows' => $rows, 'valid' => count($valid), 'invalid' => count($rows) - count($valid)];
    if (!$valid) fail('There are no valid rows to import.');
    $tokens = Db::tx(function () use ($valid) {
        $out = [];
        foreach ($valid as $r) {
            $token = bin2hex(random_bytes(32));
            $uid = Db::insert('users', ['email' => $r['email'], 'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'role' => 'student',
                'name' => $r['name'], 'status' => 'active', 'email_verified_at' => now(), 'reset_token' => hash('sha256', $token),
                'reset_expires' => gmdate('Y-m-d H:i:s', time() + 7 * 86400), 'created_at' => now()]);
            $parts = preg_split('/\s+/', $r['name'], 2);
            Db::insert('student_profiles', ['user_id' => $uid, 'first_name' => $parts[0], 'last_name' => $parts[1] ?? null,
                'university' => $r['university'] ?: null, 'degree' => $r['degree'] ?: null, 'updated_at' => now()]);
            $out[] = [$uid, $r, $token];
        }
        return $out;
    });
    foreach ($tokens as [$uid, $r, $token]) {
        Mailer::send($r['email'], $r['name'], 'Your InternFinder account', 'An administrator created an InternFinder account for you. Use the link below to choose your password. It is valid for 7 days.', "/reset-password?token=$token");
    }
    Audit::log('users_imported', 'user', null, null, ['count' => count($tokens), 'skipped' => count($rows) - count($valid)]);
    return ['message' => count($tokens) . ' student account(s) created and emailed a link to set their password.' . (count($rows) > count($valid) ? ' ' . (count($rows) - count($valid)) . ' row(s) with errors were skipped.' : ''), 'created' => count($tokens)];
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
    } elseif ($action === 'approve' || $action === 'reject') {
        if ($u['status'] !== 'pending') fail('This account is not waiting for approval.', 409);
        if ($action === 'reject' && !$reason) fail('Please give a reason for this action.');
        Db::update('users', ['status' => $action === 'approve' ? 'active' : 'disabled', 'updated_at' => now()], 'id = ?', [$u['id']]);
        Mailer::send($u['email'], (string)$u['name'], $action === 'approve' ? 'Your InternFinder account is approved' : 'Your InternFinder account was not approved',
            $action === 'approve' ? 'An administrator approved your account. You can now sign in.' : "An administrator did not approve your account. Reason: $reason", $action === 'approve' ? '/login' : '');
    } else fail('Unknown action.');
    Audit::log('user_' . $action, 'user', $u['id'], ['status' => $u['status']], ['reason' => $reason]);
    return ['message' => ['disable' => 'Account disabled.', 'enable' => 'Account enabled.', 'unlock' => 'Account unlocked.',
        'approve' => 'Account approved.', 'reject' => 'Account rejected.'][$action]];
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
    $prohibited = $to === 'closed' && !empty($in['prohibited']);
    $warnings = Db::tx(function () use ($row, $to, $reason, $prohibited) {
        Workflow::posting((int)$row['id'], $to, $reason);
        if ($to === 'closed') Workflow::closeApplications((int)$row['id'], 'The posting was taken down by the administrator.');
        if (!$prohibited) return 0;
        Db::exec("UPDATE companies SET warnings = warnings + 1 WHERE id = ?", [$row['company_id']]);
        return (int)Db::value("SELECT warnings FROM companies WHERE id = ?", [$row['company_id']]);
    });
    if ($prohibited) {
        Audit::log('company_warned', 'company', $row['company_id'], null, ['posting' => $row['id'], 'warnings' => $warnings, 'reason' => $reason]);
        Notify::company((int)$row['company_id'], 'company', 'Warning: prohibited content', "\"{$row['title']}\" was taken down for breaking the posting rules: $reason. Repeated offences can lead to suspension.", '/company/postings', true);
        if ($warnings >= 2) Notify::role('admin', 'company', 'Company flagged for repeated prohibited content', Domain::companyName((int)$row['company_id']) . " now has $warnings warnings.", '/admin/companies');
    }
    $msg = ['published' => ['Posting approved', "\"{$row['title']}\" is now live."],
        'returned' => ['Posting returned for changes', "\"{$row['title']}\": $reason"],
        'closed' => ['Posting closed by the administrator', "\"{$row['title']}\": $reason"]][$to];
    Notify::company((int)$row['company_id'], 'posting', $msg[0], $msg[1], '/company/postings', true);
    return ['message' => $msg[0] . '.'];
}, $A);

// ---------------------------------------------------------------- manual placements (spec D, G)

/** Options for the manual placement form: verified companies, students without a live internship, interrupted placements. */
$router->get('/admin/placements/options', function () {
    return [
        'companies' => array_map(fn($c) => ['value' => (int)$c['id'], 'label' => $c['name']], Db::all("SELECT id, name FROM companies WHERE status = 'verified' ORDER BY name")),
        'students' => array_map(fn($u) => ['value' => (int)$u['id'], 'label' => trim($u['sname']) ?: $u['name'], 'email' => $u['email']],
            Db::all("SELECT u.id, u.name, u.email, CONCAT_WS(' ', sp.first_name, sp.last_name) sname FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id
                     WHERE u.role = 'student' AND u.status = 'active' AND u.deleted_at IS NULL
                       AND NOT EXISTS (SELECT 1 FROM internships i WHERE i.student_id = u.id AND i.status IN ('awaiting_mentor','onboarding','active','on_hold','extended','pending_completion'))
                     ORDER BY sname, u.name")),
        'interrupted' => array_map(fn($i) => ['value' => (int)$i['id'], 'student_id' => (int)$i['student_id'], 'label' => "{$i['company']} · {$i['title']} ({$i['carried_days']} days)", 'carried_days' => (float)$i['carried_days']],
            Db::all("SELECT i.id, i.student_id, i.carried_days, c.name company, p.title FROM internships i JOIN companies c ON c.id = i.company_id JOIN postings p ON p.id = i.posting_id
                     WHERE i.interrupted = 1 AND NOT EXISTS (SELECT 1 FROM internships n WHERE n.carried_from = i.id)")),
    ];
}, $A);

/**
 * Create a placement for a student who found an internship outside the platform, or reassign a student whose
 * placement was interrupted (carrying over completed days). Creates an internal closed posting, an accepted offer
 * and the internship (Awaiting mentor), so the normal workflow continues from mentor allocation.
 */
$router->post('/admin/placements', function () {
    $in = Http::input();
    $sid = (int)($in['student_id'] ?? 0);
    $cid = (int)($in['company_id'] ?? 0);
    $student = Db::one("SELECT id FROM users WHERE id = ? AND role = 'student' AND status = 'active' AND deleted_at IS NULL", [$sid]);
    if (!$student) fail('Choose an active student.');
    if (Domain::liveInternship($sid)) fail('This student already has a live internship.', 409);
    $company = Db::one("SELECT id, name FROM companies WHERE id = ? AND status = 'verified'", [$cid]);
    if (!$company) fail('Choose a verified company.');
    $title = str($in, 'title', 190, true, 'Role title');
    $start = (string)($in['start_date'] ?? '');
    $end = (string)($in['end_date'] ?? '');
    if (!valid_date($start) || !valid_date($end) || $end <= $start) fail('Choose a start date and a later end date.');
    if ($start < today()) fail('The start date cannot be in the past.');
    $verification = str($in, 'verification', 2000, true, 'How the placement was verified');
    $from = int_or_null($in['carry_from'] ?? null);
    $carried = 0.0;
    if ($from) {
        $old = Db::one("SELECT * FROM internships WHERE id = ? AND interrupted = 1", [$from]);
        if (!$old || (int)$old['student_id'] !== $sid) fail('Choose an interrupted placement of this student to carry days from.');
        if (Db::value("SELECT 1 FROM internships WHERE carried_from = ?", [$from])) fail('Days from that placement were already carried over.', 409);
        $carried = (float)$old['carried_days'];
    }
    $stipend = $in['stipend_amount'] ?? null;
    if ($stipend !== null && $stipend !== '' && (!is_numeric($stipend) || $stipend < 0)) fail('Stipend must be a positive amount.');
    $weeks = max(1, (int)ceil(((new DateTime($start))->diff(new DateTime($end))->days + 1) / 7));

    $iid = Db::tx(function () use ($sid, $cid, $title, $start, $end, $verification, $from, $carried, $stipend, $weeks) {
        $pid = Db::insert('postings', ['company_id' => $cid, 'title' => $title, 'description' => "Manual placement created by the InternFinder admin. $verification",
            'required_skills' => '[]', 'preferred_skills' => '[]', 'screening_questions' => '[]', 'seats' => 1, 'mode' => 'onsite', 'duration_weeks' => $weeks,
            'start_date' => $start, 'stipend_amount' => ($stipend === null || $stipend === '') ? null : $stipend, 'deadline' => today(),
            'status' => 'closed', 'created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
        $aid = Db::insert('applications', ['posting_id' => $pid, 'student_id' => $sid, 'status' => 'offer_accepted', 'created_at' => now(), 'updated_at' => now()]);
        Db::insert('application_status_history', ['application_id' => $aid, 'from_status' => null, 'to_status' => 'offer_accepted', 'reason' => 'Manual placement', 'changed_by' => Auth::id(), 'created_at' => now()]);
        $oid = Db::insert('offers', ['application_id' => $aid, 'start_date' => $start, 'end_date' => $end, 'stipend_amount' => ($stipend === null || $stipend === '') ? null : $stipend,
            'acceptance_deadline' => now(), 'status' => 'accepted', 'responded_at' => now(), 'terms' => 'Manual placement', 'created_by' => Auth::id(), 'created_at' => now()]);
        $iid = Db::insert('internships', ['offer_id' => $oid, 'application_id' => $aid, 'student_id' => $sid, 'company_id' => $cid, 'posting_id' => $pid,
            'start_date' => $start, 'end_date' => $end, 'status' => 'awaiting_mentor', 'manual' => 1, 'carried_from' => $from, 'carried_days' => $carried, 'created_at' => now()]);
        Db::insert('internship_status_history', ['internship_id' => $iid, 'from_status' => null, 'to_status' => 'awaiting_mentor',
            'reason' => 'Manual placement: ' . $verification, 'changed_by' => Auth::id(), 'created_at' => now()]);
        return $iid;
    });
    Audit::log('manual_placement', 'internship', $iid, null, ['student' => $sid, 'company' => $cid, 'carry_from' => $from, 'carried_days' => $carried]);
    Notify::company($cid, 'internship', 'A placement was added by InternFinder', Domain::studentName($sid) . " will join as \"$title\" from $start. Assign a mentor.", '/company/mentors', true);
    Notify::user($sid, 'internship', 'Your placement is set up', "{$company['name']} · $title, $start to $end." . ($carried ? " $carried completed day(s) carried over." : ''), '/student/internship', true);
    return ['id' => $iid, 'message' => 'Placement created. The company will assign a mentor next.'];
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
            if (($v === '' && $k !== 'student_email_domains') || mb_strlen($v) > 1000) fail("$label cannot be empty.");
            if ($k === 'timezone' && !in_array($v, timezone_identifiers_list(), true)) fail('Time zone must be a name like Asia/Colombo.');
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
