<?php
declare(strict_types=1);

use App\{Audit, Auth, Db, Domain, Files, Http, Mailer, Notify, Router, Settings, Workflow, Workspace};
use function App\{fail, int_or_null, iso, json_list, now, skills_list, str, to_utc, today, valid_date};

/** @var Router $router */
$C = ['company'];

// ---------------------------------------------------------------- helpers

$ownPosting = function (int $id): array {
    $p = Db::one("SELECT * FROM postings WHERE id = ? AND company_id = ? AND deleted_at IS NULL", [$id, Auth::companyId()]);
    if (!$p) fail('Posting not found.', 404);
    return $p;
};

$ownApplication = function (int $id): array {
    $a = Db::one("SELECT a.*, p.title, p.seats, p.company_id, p.status posting_status FROM applications a JOIN postings p ON p.id = a.posting_id
        WHERE a.id = ? AND p.company_id = ?", [$id, Auth::companyId()]);
    if (!$a) fail('Application not found.', 404);
    return $a;
};

$ownInternship = function (int $id): array {
    $i = Db::one("SELECT * FROM internships WHERE id = ? AND company_id = ?", [$id, Auth::companyId()]);
    if (!$i) fail('Internship not found.', 404);
    return $i;
};

$staffRow = function (array $s): array {
    return [
        'id' => (int)$s['id'], 'name' => $s['name'], 'email' => $s['email'], 'designation' => $s['designation'],
        'department_id' => $s['department_id'] ? (int)$s['department_id'] : null, 'department' => $s['department_name'] ?? null,
        'skills' => json_list($s['skills']), 'can_mentor' => (bool)$s['can_mentor'], 'max_interns' => (int)$s['max_interns'],
        'availability' => $s['availability'], 'unavailable_until' => $s['unavailable_until'], 'is_active' => (bool)$s['is_active'],
        'load' => Domain::mentorLoad((int)$s['id']),
        'has_account' => !empty($s['user_id']),
    ];
};

$applicantRow = function (array $a): array {
    return [
        'id' => (int)$a['id'], 'posting_id' => (int)$a['posting_id'], 'posting_title' => $a['title'],
        'student_id' => (int)$a['student_id'], 'student_name' => trim(($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? '')) ?: $a['user_name'],
        'email' => $a['email'], 'university' => $a['university'], 'degree' => $a['degree'],
        'year_of_study' => $a['year_of_study'] !== null ? (int)$a['year_of_study'] : null,
        'gpa' => $a['gpa'] !== null ? (float)$a['gpa'] : null, 'skills' => json_list($a['skills']),
        'status' => $a['status'], 'rating' => $a['rating'] !== null ? (int)$a['rating'] : null,
        'applied_at' => iso($a['created_at']), 'updated_at' => iso($a['updated_at']),
    ];
};

$applicantSelect = "a.*, p.title, u.email, u.name user_name, sp.first_name, sp.last_name, sp.university, sp.degree, sp.year_of_study, sp.gpa, sp.skills
    FROM applications a JOIN postings p ON p.id = a.posting_id JOIN users u ON u.id = a.student_id LEFT JOIN student_profiles sp ON sp.user_id = a.student_id";

$interviewRow = function (array $i): array {
    return [
        'id' => (int)$i['id'], 'application_id' => (int)$i['application_id'], 'scheduled_at' => iso($i['scheduled_at']),
        'duration_minutes' => (int)$i['duration_minutes'], 'mode' => $i['mode'], 'meeting_link' => $i['meeting_link'], 'venue' => $i['venue'],
        'panel' => array_map('intval', json_list($i['panel'])), 'panel_names' => $i['panel_names'] ?? null,
        'status' => $i['status'], 'student_confirmed' => (bool)$i['student_confirmed'],
        'reschedule_status' => $i['reschedule_status'], 'reschedule_reason' => $i['reschedule_reason'],
        'reschedule_slots' => json_list($i['reschedule_slots']), 'result' => $i['result'],
        'score' => $i['score'] !== null ? (int)$i['score'] : null, 'notes' => $i['notes'], 'cancel_reason' => $i['cancel_reason'],
        'student_name' => $i['student_name'] ?? null, 'posting_title' => $i['title'] ?? null, 'application_status' => $i['app_status'] ?? null,
    ];
};

$offerRow = function (array $o): array {
    return [
        'id' => (int)$o['id'], 'application_id' => (int)$o['application_id'], 'status' => $o['status'],
        'start_date' => $o['start_date'], 'end_date' => $o['end_date'],
        'stipend_amount' => $o['stipend_amount'] !== null ? (float)$o['stipend_amount'] : null,
        'reporting_person' => $o['reporting_person'], 'location' => $o['location'], 'terms' => $o['terms'],
        'acceptance_deadline' => iso($o['acceptance_deadline']), 'responded_at' => iso($o['responded_at']),
        'response_reason' => $o['response_reason'], 'created_at' => iso($o['created_at']),
        'student_name' => $o['student_name'] ?? null, 'posting_title' => $o['title'] ?? null,
    ];
};

$notifyStudent = function (array $a, string $to, ?string $reason = null): void {
    $msgs = [
        'under_review' => ['Your application is under review', 'The company has started reviewing your application.'],
        'shortlisted' => ['You have been shortlisted!', 'You made the shortlist. Watch for an interview invitation.'],
        'rejected' => ['Application update', 'The company decided not to move forward.' . ($reason ? " Reason: $reason" : '')],
        'selected' => ['You have been selected!', 'The company selected you. An offer letter will follow.'],
        'waitlisted' => ['You are on the waitlist', 'All seats are currently taken. You will be considered if a seat opens.'],
        'interviewed' => ['Interview completed', 'Thanks for interviewing. The company will share a decision soon.'],
    ];
    if (!isset($msgs[$to])) return;
    [$t, $b] = $msgs[$to];
    Notify::user((int)$a['student_id'], 'application', "$t: {$a['title']}", $b, '/student/applications', in_array($to, ['shortlisted', 'selected', 'rejected'], true));
};

/** Local date + time string (no zone) -> UTC. */
$localDeadline = function (string $date): string {
    $d = new DateTime($date . ' 23:59:59', new DateTimeZone(LOCAL_TZ));
    $d->setTimezone(new DateTimeZone('UTC'));
    return $d->format('Y-m-d H:i:s');
};

// ---------------------------------------------------------------- dashboard

$router->get('/company/dashboard', function () use ($interviewRow) {
    $cid = Auth::companyId();
    $postings = [];
    foreach (Db::all("SELECT status, COUNT(*) n FROM postings WHERE company_id = ? AND deleted_at IS NULL GROUP BY status", [$cid]) as $r) $postings[$r['status']] = (int)$r['n'];
    $apps = [];
    foreach (Db::all("SELECT a.status, COUNT(*) n FROM applications a JOIN postings p ON p.id = a.posting_id WHERE p.company_id = ? GROUP BY a.status", [$cid]) as $r) $apps[$r['status']] = (int)$r['n'];
    $interviews = Db::all("SELECT i.*, p.title, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name, a.status app_status
        FROM interviews i JOIN applications a ON a.id = i.application_id JOIN postings p ON p.id = a.posting_id
        LEFT JOIN student_profiles sp ON sp.user_id = a.student_id
        WHERE p.company_id = ? AND i.status = 'scheduled' AND i.scheduled_at >= ? ORDER BY i.scheduled_at LIMIT 5", [$cid, now()]);
    $recent = Db::all("SELECT a.id, a.status, a.created_at, p.title, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name
        FROM applications a JOIN postings p ON p.id = a.posting_id LEFT JOIN student_profiles sp ON sp.user_id = a.student_id
        WHERE p.company_id = ? ORDER BY a.created_at DESC LIMIT 6", [$cid]);
    return [
        'posting_counts' => $postings,
        'application_counts' => $apps,
        'upcoming_interviews' => array_map($interviewRow, $interviews),
        'recent_applications' => array_map(fn($r) => ['id' => (int)$r['id'], 'status' => $r['status'], 'posting_title' => $r['title'], 'student_name' => $r['student_name'], 'applied_at' => iso($r['created_at'])], $recent),
        'pending_offers' => (int)Db::value("SELECT COUNT(*) FROM offers o JOIN applications a ON a.id = o.application_id JOIN postings p ON p.id = a.posting_id WHERE p.company_id = ? AND o.status = 'issued'", [$cid]),
        'awaiting_mentor' => (int)Db::value("SELECT COUNT(*) FROM internships WHERE company_id = ? AND status = 'awaiting_mentor'", [$cid]),
        'active_interns' => (int)Db::value("SELECT COUNT(*) FROM internships WHERE company_id = ? AND status IN ('onboarding','active','on_hold','extended')", [$cid]),
        'at_risk' => count(array_filter(array_map(fn($r) => Workspace::metrics(Workspace::row((int)$r['id']))['risk'],
            Db::all("SELECT id FROM internships WHERE company_id = ? AND status IN ('active','extended')", [$cid])), fn($r) => $r === 'red')),
        'pending_completion' => (int)Db::value("SELECT COUNT(*) FROM internships WHERE company_id = ? AND status = 'pending_completion'", [$cid]),
        'certificates_to_issue' => (int)Db::value("SELECT COUNT(*) FROM internships WHERE company_id = ? AND status = 'completed'", [$cid]),
        'reviews_overdue' => (int)Db::value("SELECT (SELECT COUNT(*) FROM daily_logs l JOIN internships i ON i.id = l.internship_id WHERE i.company_id = ? AND l.status = 'submitted' AND l.submitted_at < ?)
            + (SELECT COUNT(*) FROM tasks t JOIN internships i ON i.id = t.internship_id WHERE i.company_id = ? AND t.status = 'submitted' AND t.submitted_at < ?)",
            [$cid, gmdate('Y-m-d H:i:s', time() - Settings::int('review_reminder_hours') * 3600), $cid, gmdate('Y-m-d H:i:s', time() - Settings::int('review_reminder_hours') * 3600)]),
        'open_disputes' => (int)Db::value("SELECT COUNT(*) FROM cases WHERE company_id = ? AND kind = 'dispute' AND status IN ('open','responded') AND handler = 'company'", [$cid]),
        'disputes_due' => (int)Db::value("SELECT COUNT(*) FROM cases WHERE company_id = ? AND kind = 'dispute' AND status = 'open' AND handler = 'company' AND respond_by <= ?", [$cid, \App\today()]),
        'approvals' => (int)Db::value("SELECT (SELECT COUNT(*) FROM leave_requests l JOIN internships i ON i.id = l.internship_id WHERE i.company_id = ? AND l.status = 'escalated')
            + (SELECT COUNT(*) FROM internship_requests r JOIN internships i ON i.id = r.internship_id WHERE i.company_id = ? AND r.status = 'pending' AND r.type <> 'attendance_correction')
            + (SELECT COUNT(*) FROM evaluations e JOIN internships i ON i.id = e.internship_id WHERE i.company_id = ? AND e.status = 'submitted' AND e.type LIKE 'mentor%')", [$cid, $cid, $cid]),
        'reschedule_requests' => (int)Db::value("SELECT COUNT(*) FROM interviews i JOIN applications a ON a.id = i.application_id JOIN postings p ON p.id = a.posting_id WHERE p.company_id = ? AND i.reschedule_status = 'requested' AND i.status = 'scheduled'", [$cid]),
    ];
}, $C);

// ---------------------------------------------------------------- profile

$companyOut = function (int $cid): array {
    $c = Db::one("SELECT c.*, f.original_name doc_name FROM companies c LEFT JOIN files f ON f.id = c.registration_doc_file_id WHERE c.id = ?", [$cid]);
    return [
        'id' => (int)$c['id'], 'version' => iso($c['updated_at'] ?? $c['created_at']), 'name' => $c['name'], 'registration_no' => $c['registration_no'], 'industry' => $c['industry'],
        'company_size' => $c['company_size'], 'address' => $c['address'], 'city' => $c['city'], 'website' => $c['website'],
        'phone' => $c['phone'], 'about' => $c['about'], 'logo_file_id' => $c['logo_file_id'] ? (int)$c['logo_file_id'] : null,
        'registration_doc_file_id' => $c['registration_doc_file_id'] ? (int)$c['registration_doc_file_id'] : null, 'doc_name' => $c['doc_name'],
        'status' => $c['status'], 'status_reason' => $c['status_reason'], 'verified_at' => iso($c['verified_at']),
    ];
};

$router->get('/company/profile', fn() => ['company' => $companyOut(Auth::companyId())], $C);

$router->put('/company/profile', function () use ($companyOut) {
    $cid = Auth::companyId();
    $in = Http::input();
    $old = Db::one("SELECT * FROM companies WHERE id = ?", [$cid]);
    Http::checkVersion($old['updated_at'] ?? $old['created_at']);
    $web = str($in, 'website', 255);
    if ($web !== null && !filter_var($web, FILTER_VALIDATE_URL)) fail('Website must be a full link starting with https://');
    $data = [
        'name' => str($in, 'name', 190, true, 'Company name'),
        'industry' => str($in, 'industry', 120), 'company_size' => str($in, 'company_size', 40),
        'address' => str($in, 'address', 255), 'city' => str($in, 'city', 120), 'website' => $web,
        'phone' => str($in, 'phone', 30), 'about' => str($in, 'about', 4000), 'updated_at' => now(),
    ];
    // Verified details (legal name / registration no.) can only change while not verified
    if ($old['status'] !== 'verified') {
        $reg = str($in, 'registration_no', 80, true, 'Business registration number');
        if (Db::value("SELECT 1 FROM companies WHERE registration_no = ? AND id <> ?", [$reg, $cid])) fail('Another company already uses this registration number.');
        $data['registration_no'] = $reg;
    } elseif ($data['name'] !== $old['name']) {
        fail('Your company is verified. Contact the administrator to change the company name.');
    }
    Db::update('companies', $data, 'id = ?', [$cid]);
    Audit::log('company_profile_updated', 'company', $cid);
    return ['company' => $companyOut($cid), 'message' => 'Company profile saved.'];
}, $C);

$router->post('/company/profile/resubmit', function () use ($companyOut) {
    $cid = Auth::companyId();
    $c = Db::one("SELECT status, name FROM companies WHERE id = ?", [$cid]);
    Workflow::assert(Workflow::COMPANY, $c['status'], 'pending', 'company');
    Db::update('companies', ['status' => 'pending', 'updated_at' => now()], 'id = ?', [$cid]);
    Audit::log('company_resubmitted', 'company', $cid, ['status' => $c['status']], ['status' => 'pending']);
    Notify::role('admin', 'company', "Company resubmitted for verification: {$c['name']}", '', '/admin/companies');
    return ['company' => $companyOut($cid), 'message' => 'Resubmitted for verification.'];
}, $C);

$router->post('/company/profile/logo', function () use ($companyOut) {
    $cid = Auth::companyId();
    $fid = Files::upload('file', 'image', 'logo');
    Db::update('companies', ['logo_file_id' => $fid, 'updated_at' => now()], 'id = ?', [$cid]);
    return ['company' => $companyOut($cid), 'message' => 'Logo updated.'];
}, $C);

$router->post('/company/profile/document', function () use ($companyOut) {
    $cid = Auth::companyId();
    $fid = Files::upload('file', 'document', 'registration_doc');
    Db::update('companies', ['registration_doc_file_id' => $fid, 'updated_at' => now()], 'id = ?', [$cid]);
    return ['company' => $companyOut($cid), 'message' => 'Registration document uploaded.'];
}, $C);

// ---------------------------------------------------------------- departments & staff

$router->get('/company/departments', function () {
    $rows = Db::all("SELECT d.*, (SELECT COUNT(*) FROM staff s WHERE s.department_id = d.id AND s.is_active = 1) staff_count
        FROM departments d WHERE d.company_id = ? ORDER BY d.name", [Auth::companyId()]);
    return ['departments' => array_map(fn($d) => ['id' => (int)$d['id'], 'name' => $d['name'], 'is_active' => (bool)$d['is_active'], 'staff_count' => (int)$d['staff_count']], $rows)];
}, $C);

$router->post('/company/departments', function () {
    $cid = Auth::companyId();
    $name = str(Http::input(), 'name', 120, true, 'Department name');
    if (Db::value("SELECT 1 FROM departments WHERE company_id = ? AND name = ?", [$cid, $name])) fail('A department with this name already exists.');
    $id = Db::insert('departments', ['company_id' => $cid, 'name' => $name, 'created_at' => now()]);
    return ['id' => $id, 'message' => 'Department added.'];
}, $C);

$router->put('/company/departments/{id}', function ($p) {
    $cid = Auth::companyId();
    $d = Db::one("SELECT * FROM departments WHERE id = ? AND company_id = ?", [(int)$p['id'], $cid]);
    if (!$d) fail('Department not found.', 404);
    $in = Http::input();
    $name = str($in, 'name', 120, true, 'Department name');
    if (Db::value("SELECT 1 FROM departments WHERE company_id = ? AND name = ? AND id <> ?", [$cid, $name, $d['id']])) fail('A department with this name already exists.');
    Db::update('departments', ['name' => $name, 'is_active' => !empty($in['is_active']) ? 1 : 0], 'id = ?', [$d['id']]);
    return ['message' => 'Department saved.'];
}, $C);

$router->get('/company/staff', function () use ($staffRow) {
    $rows = Db::all("SELECT s.*, d.name department_name FROM staff s LEFT JOIN departments d ON d.id = s.department_id WHERE s.company_id = ? ORDER BY s.is_active DESC, s.name", [Auth::companyId()]);
    return ['staff' => array_map($staffRow, $rows)];
}, $C);

$saveStaff = function (?array $existing) {
    $cid = Auth::companyId();
    $in = Http::input();
    $email = strtolower((string)str($in, 'email', 190, true));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.');
    if (Db::value("SELECT 1 FROM staff WHERE company_id = ? AND email = ? AND id <> ?", [$cid, $email, $existing['id'] ?? 0])) fail('A staff member with this email already exists.');
    $dept = int_or_null($in['department_id'] ?? null);
    if ($dept && !Db::value("SELECT 1 FROM departments WHERE id = ? AND company_id = ?", [$dept, $cid])) fail('Choose a valid department.');
    $cap = int_or_null($in['max_interns'] ?? null) ?? Settings::int('default_mentor_capacity');
    if ($cap < 1 || $cap > 20) fail('Max interns must be between 1 and 20.');
    $avail = in_array($in['availability'] ?? '', ['available', 'on_leave', 'unavailable'], true) ? $in['availability'] : 'available';
    $until = $in['unavailable_until'] ?? null;
    if ($until && !valid_date($until)) fail('Unavailable-until must be a valid date.');
    $data = [
        'name' => str($in, 'name', 150, true), 'email' => $email, 'designation' => str($in, 'designation', 120),
        'department_id' => $dept, 'skills' => json_encode(skills_list($in['skills'] ?? [])),
        'can_mentor' => !empty($in['can_mentor']) ? 1 : 0, 'max_interns' => $cap, 'availability' => $avail,
        'unavailable_until' => $avail === 'available' ? null : ($until ?: null),
        'is_active' => array_key_exists('is_active', $in) ? (!empty($in['is_active']) ? 1 : 0) : 1, 'updated_at' => now(),
    ];
    if ($existing) {
        if (!$data['is_active'] && Domain::mentorLoad((int)$existing['id']) > 0) fail('Reassign this mentor\'s interns before deactivating them.');
        if ($existing['user_id'] && $email !== $existing['email']) fail('This staff member already has a mentor login, so the email cannot be changed.');
        Db::update('staff', $data, 'id = ?', [$existing['id']]);
        if ($existing['user_id']) Db::update('users', ['status' => $data['is_active'] ? 'active' : 'disabled', 'name' => $data['name'], 'updated_at' => now()], 'id = ?', [$existing['user_id']]);
        Audit::log('staff_updated', 'staff', $existing['id']);
        return ['message' => 'Staff member saved.'];
    }
    $id = Db::insert('staff', $data + ['company_id' => $cid, 'created_at' => now()]);
    Audit::log('staff_created', 'staff', $id);
    return ['id' => $id, 'message' => 'Staff member added.'];
};

$router->post('/company/staff', fn() => $saveStaff(null), $C);
$router->put('/company/staff/{id}', function ($p) use ($saveStaff) {
    $s = Db::one("SELECT * FROM staff WHERE id = ? AND company_id = ?", [(int)$p['id'], Auth::companyId()]);
    if (!$s) fail('Staff member not found.', 404);
    return $saveStaff($s);
}, $C);

$router->post('/company/staff/{id}/invite', function ($p) {
    Auth::companyId(true);
    $s = Db::one("SELECT * FROM staff WHERE id = ? AND company_id = ?", [(int)$p['id'], Auth::companyId()]);
    if (!$s) fail('Staff member not found.', 404);
    if (!(int)$s['is_active'] || !(int)$s['can_mentor']) fail('Only active staff who can mentor get a mentor login.');
    $uid = $s['user_id'] ? (int)$s['user_id'] : null;
    if (!$uid) {
        if (Db::value("SELECT 1 FROM users WHERE email = ?", [$s['email']])) fail('Another account already uses this email address. Use a different work email for this staff member.');
        $uid = Db::insert('users', ['email' => $s['email'], 'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'role' => 'mentor',
            'name' => $s['name'], 'status' => 'active', 'email_verified_at' => now(), 'created_at' => now()]);
        Db::update('staff', ['user_id' => $uid, 'updated_at' => now()], 'id = ?', [$s['id']]);
    }
    $token = bin2hex(random_bytes(24));
    // The invitation link lets the mentor choose a password; valid for 7 days.
    Db::update('users', ['reset_token' => hash('sha256', $token), 'reset_expires' => gmdate('Y-m-d H:i:s', time() + 7 * 86400)], 'id = ?', [$uid]);
    $company = Db::value("SELECT name FROM companies WHERE id = ?", [$s['company_id']]);
    $link = "/reset-password?token=$token&invite=1";
    $sent = Mailer::send($s['email'], $s['name'], "You're invited to mentor interns at $company",
        "$company added you as an internship mentor on InternFinder. Use the link below to choose your password (valid for 7 days). Then sign in with this email address.", $link);
    Audit::log('mentor_invited', 'staff', $s['id']);
    $out = ['message' => $sent ? "Invitation emailed to {$s['email']}." : 'Mentor login created. Email is not configured, so share this invitation link with them yourself.'];
    if (!$sent) $out['invite_link'] = rtrim((string)\env('APP_URL', 'http://localhost:5173'), '/') . $link;
    return $out;
}, $C);

// ---------------------------------------------------------------- holidays (working-day calendar)

$router->get('/company/holidays', function () {
    $rows = Db::all("SELECT id, holiday_date, name FROM company_holidays WHERE company_id = ? AND holiday_date >= ? ORDER BY holiday_date", [Auth::companyId(), (new DateTime(today()))->modify('-60 day')->format('Y-m-d')]);
    return ['holidays' => array_map(fn($h) => ['id' => (int)$h['id'], 'date' => $h['holiday_date'], 'name' => $h['name']], $rows)];
}, $C);

$router->post('/company/holidays', function () {
    $cid = Auth::companyId();
    $in = Http::input();
    $date = (string)($in['date'] ?? '');
    if (!valid_date($date)) fail('Choose a date.');
    $name = str($in, 'name', 120, true);
    if (Db::value("SELECT 1 FROM company_holidays WHERE company_id = ? AND holiday_date = ?", [$cid, $date])) fail('There is already a holiday on that date.');
    Db::insert('company_holidays', ['company_id' => $cid, 'holiday_date' => $date, 'name' => $name, 'created_at' => now()]);
    // Open tasks due that day need to move: tell the mentors.
    $clash = Db::all("SELECT t.id, t.internship_id FROM tasks t JOIN internships i ON i.id = t.internship_id WHERE i.company_id = ? AND t.due_date = ? AND t.status IN ('scheduled','in_progress','revision_requested')", [$cid, $date]);
    foreach (array_unique(array_column($clash, 'internship_id')) as $iid) {
        $i = Workspace::row((int)$iid);
        Workspace::notifyMentor($i, 'task', "Tasks for {$i['student_name']} fall on a new holiday ($date)", 'Please reschedule them.', Workspace::mentorLink($i, 'tasks'));
    }
    Audit::log('holiday_added', 'company', $cid, null, ['date' => $date, 'name' => $name]);
    return ['message' => 'Holiday added.' . ($clash ? ' ' . count($clash) . ' open task(s) fall on that day; their mentors were told.' : '')];
}, $C);

$router->delete('/company/holidays/{id}', function ($p) {
    $cid = Auth::companyId();
    $h = Db::one("SELECT * FROM company_holidays WHERE id = ? AND company_id = ?", [(int)$p['id'], $cid]);
    if (!$h) fail('Holiday not found.', 404);
    Db::exec("DELETE FROM company_holidays WHERE id = ?", [$h['id']]);
    Audit::log('holiday_removed', 'company', $cid, ['date' => $h['holiday_date'], 'name' => $h['name']]);
    return ['message' => 'Holiday removed.'];
}, $C);

// ---------------------------------------------------------------- approvals queue (leave, requests, evaluations)

$router->get('/company/approvals', function () {
    $cid = Auth::companyId();
    $name = "CONCAT_WS(' ', sp.first_name, sp.last_name)";
    $join = "JOIN internships i ON i.id = x.internship_id LEFT JOIN student_profiles sp ON sp.user_id = i.student_id";
    $leave = Db::all("SELECT x.*, $name student_name, f.original_name FROM leave_requests x $join LEFT JOIN files f ON f.id = x.file_id WHERE i.company_id = ? AND x.status = 'escalated' ORDER BY x.created_at", [$cid]);
    $reqs = Db::all("SELECT x.*, $name student_name, u.name requester FROM internship_requests x $join LEFT JOIN users u ON u.id = x.requested_by
        WHERE i.company_id = ? AND x.status = 'pending' AND x.type <> 'attendance_correction' ORDER BY x.created_at", [$cid]);
    $evals = Db::all("SELECT x.id, x.internship_id, x.type, x.average, x.recommendation, x.submitted_at, $name student_name FROM evaluations x $join
        WHERE i.company_id = ? AND x.status = 'submitted' AND x.type LIKE 'mentor%' ORDER BY x.submitted_at", [$cid]);
    $completions = Db::all("SELECT i.id internship_id, i.end_date, $name student_name FROM internships i LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
        WHERE i.company_id = ? AND i.status IN ('pending_completion','completed') ORDER BY i.end_date", [$cid]);
    return [
        'leave' => array_map(fn($l) => ['id' => (int)$l['id'], 'internship_id' => (int)$l['internship_id'], 'student_name' => $l['student_name'], 'type' => $l['type'],
            'from_date' => $l['from_date'], 'to_date' => $l['to_date'], 'days' => (float)$l['days'], 'reason' => $l['reason'],
            'file' => $l['file_id'] ? ['id' => (int)$l['file_id'], 'name' => $l['original_name']] : null, 'created_at' => iso($l['created_at'])], $leave),
        'requests' => array_map(fn($r) => ['id' => (int)$r['id'], 'internship_id' => (int)$r['internship_id'], 'student_name' => $r['student_name'], 'type' => $r['type'],
            'requested_by' => $r['requester'], 'requested_role' => $r['requested_role'], 'proposed_date' => $r['proposed_date'], 'document_type' => $r['document_type'],
            'reason' => $r['reason'], 'created_at' => iso($r['created_at'])], $reqs),
        'evaluations' => array_map(fn($e) => ['id' => (int)$e['id'], 'internship_id' => (int)$e['internship_id'], 'student_name' => $e['student_name'], 'type' => $e['type'],
            'average' => $e['average'] !== null ? (float)$e['average'] : null, 'recommendation' => $e['recommendation'], 'submitted_at' => iso($e['submitted_at'])], $evals),
        'completions' => array_map(function ($c) {
            $i = Workspace::row((int)$c['internship_id']);
            return ['internship_id' => (int)$c['internship_id'], 'student_name' => $c['student_name'], 'end_date' => $c['end_date'], 'status' => $i['status'],
                'checklist_met' => $i['status'] === 'completed' ? true : Workspace::checklist($i)['all_met']];
        }, $completions),
    ];
}, $C);

// ---------------------------------------------------------------- postings

$router->get('/company/postings', function () {
    $cid = Auth::companyId();
    $rows = Db::all("SELECT " . Domain::postingSelect() . " WHERE p.company_id = ? AND p.deleted_at IS NULL ORDER BY p.created_at DESC", [$cid]);
    $stats = [];
    foreach (Db::all("SELECT a.posting_id, COUNT(*) total, SUM(a.status = 'offer_accepted') accepted, SUM(a.status IN ('submitted','under_review')) new_count
        FROM applications a JOIN postings p ON p.id = a.posting_id WHERE p.company_id = ? GROUP BY a.posting_id", [$cid]) as $s) $stats[(int)$s['posting_id']] = $s;
    return ['postings' => array_map(function ($r) use ($stats) {
        $s = $stats[(int)$r['id']] ?? ['total' => 0, 'accepted' => 0, 'new_count' => 0];
        return Domain::postingRow($r) + ['applications' => (int)$s['total'], 'accepted' => (int)$s['accepted'], 'new_applications' => (int)$s['new_count']];
    }, $rows)];
}, $C);

$router->get('/company/postings/{id}', function ($p) use ($ownPosting) {
    $row = $ownPosting((int)$p['id']);
    $full = Db::one("SELECT " . Domain::postingSelect() . " WHERE p.id = ?", [$row['id']]);
    return ['posting' => Domain::postingRow($full), 'seats' => Workflow::seatsTaken((int)$row['id']),
        'has_applications' => (bool)Db::value("SELECT 1 FROM applications WHERE posting_id = ?", [$row['id']])];
}, $C);

$postingData = function (array $in, ?array $existing): array {
    $cid = Auth::companyId();
    $title = str($in, 'title', 190, true, 'Title');
    $deadline = (string)($in['deadline'] ?? '');
    if (!valid_date($deadline)) fail('Application deadline is required.');
    $start = $in['start_date'] ?? null;
    if ($start !== null && $start !== '' && !valid_date($start)) fail('Start date must be a valid date.');
    if ($start && $start < $deadline) fail('The internship start date must be on or after the application deadline.');
    $seats = (int)($in['seats'] ?? 1);
    if ($seats < 1 || $seats > 100) fail('Seats must be between 1 and 100.');
    if ($existing) {
        $accepted = Workflow::seatsTaken((int)$existing['id'])['accepted'];
        if ($seats < $accepted) fail("You cannot reduce seats below the $accepted already accepted.");
    }
    $dept = int_or_null($in['department_id'] ?? null);
    if ($dept && !Db::value("SELECT 1 FROM departments WHERE id = ? AND company_id = ?", [$dept, $cid])) fail('Choose a valid department.');
    $gpa = $in['eligibility_min_gpa'] ?? null;
    if ($gpa !== null && $gpa !== '' && (!is_numeric($gpa) || $gpa < 0 || $gpa > 4)) fail('Minimum GPA must be between 0 and 4.');
    $stipend = $in['stipend_amount'] ?? null;
    if ($stipend !== null && $stipend !== '' && (!is_numeric($stipend) || $stipend < 0)) fail('Stipend must be a positive amount.');
    $weeks = int_or_null($in['duration_weeks'] ?? null);
    if ($weeks !== null && ($weeks < 1 || $weeks > 104)) fail('Duration must be between 1 and 104 weeks.');
    $required = skills_list($in['required_skills'] ?? []);
    if (!$required) fail('Add at least one required skill.');
    $questions = array_values(array_filter(array_map(fn($q) => mb_substr(trim((string)$q), 0, 300), (array)($in['screening_questions'] ?? [])), 'strlen'));
    if (count($questions) > 5) fail('Add at most 5 screening questions.');
    return [
        'title' => $title, 'department_id' => $dept, 'description' => str($in, 'description', 8000, true, 'Description'),
        'responsibilities' => str($in, 'responsibilities', 4000), 'required_skills' => json_encode($required),
        'preferred_skills' => json_encode(skills_list($in['preferred_skills'] ?? [])),
        'eligibility_degree' => str($in, 'eligibility_degree', 150),
        'eligibility_min_year' => int_or_null($in['eligibility_min_year'] ?? null),
        'eligibility_min_gpa' => ($gpa === null || $gpa === '') ? null : $gpa,
        'seats' => $seats, 'mode' => in_array($in['mode'] ?? '', ['onsite', 'remote', 'hybrid'], true) ? $in['mode'] : 'onsite',
        'location' => str($in, 'location', 190), 'duration_weeks' => $weeks, 'start_date' => $start ?: null,
        'stipend_amount' => ($stipend === null || $stipend === '') ? null : $stipend, 'working_hours' => str($in, 'working_hours', 60),
        'deadline' => $deadline, 'screening_questions' => json_encode($questions, JSON_UNESCAPED_UNICODE), 'updated_at' => now(),
    ];
};

$router->post('/company/postings', function () use ($postingData) {
    $cid = Auth::companyId();
    $in = Http::input();
    $data = $postingData($in, null);
    if ($data['deadline'] < today()) fail('The deadline cannot be in the past.');
    $id = Db::insert('postings', $data + ['company_id' => $cid, 'status' => 'draft', 'created_by' => Auth::id(), 'created_at' => now()]);
    Audit::log('posting_created', 'posting', $id, null, ['title' => $data['title']]);
    return ['id' => $id, 'message' => 'Draft saved.'];
}, $C);

$router->put('/company/postings/{id}', function ($p) use ($ownPosting, $postingData) {
    $row = $ownPosting((int)$p['id']);
    if (in_array($row['status'], ['archived', 'closed'], true)) fail('Closed or archived postings cannot be edited.', 409);
    Http::checkVersion($row['updated_at'] ?? $row['created_at']);
    $data = $postingData(Http::input(), $row);
    $deadlineMoved = $row['deadline'] !== $data['deadline'];
    if ($data['deadline'] < today() && $deadlineMoved) fail('The deadline cannot be in the past.');
    // Spec B: the deadline can be extended only while Published or Expired (not Filled).
    if ($deadlineMoved && in_array($row['status'], ['filled', 'paused'], true)) fail('The deadline can only be changed while the posting is live or expired, not while it is ' . Workflow::label($row['status']) . '.', 409);
    if ($deadlineMoved) $data['expiry_reminded'] = 0;
    // Spec B: material changes notify every applicant and allow free withdrawal.
    $material = [];
    foreach (['duration_weeks' => 'duration', 'stipend_amount' => 'stipend', 'location' => 'location', 'mode' => 'work mode', 'start_date' => 'start date'] as $k => $label) {
        if ((string)($row[$k] ?? '') !== (string)($data[$k] ?? '') && !($k === 'stipend_amount' && (float)$row[$k] === (float)$data[$k] && $row[$k] !== null && $data[$k] !== null)) $material[] = $label;
    }
    Db::update('postings', $data, 'id = ?', [$row['id']]);
    $open = "'" . implode("','", Workflow::OPEN_APPLICATION) . "'";
    $applicants = in_array($row['status'], ['draft'], true) ? [] : Db::all("SELECT id, student_id FROM applications WHERE posting_id = ? AND status IN ($open)", [$row['id']]);
    if ($material && $applicants) {
        Db::exec("UPDATE applications SET free_withdrawal = 1 WHERE posting_id = ? AND status IN ($open)", [$row['id']]);
        foreach ($applicants as $a) Notify::user((int)$a['student_id'], 'application', "\"{$data['title']}\" has changed", 'The company changed the ' . implode(', ', $material) . '. Check the details. You can withdraw your application without penalty, even if you have an offer.', '/student/applications', true);
    } elseif ($deadlineMoved && $data['deadline'] > $row['deadline'] && $applicants) {
        foreach ($applicants as $a) Notify::user((int)$a['student_id'], 'application', "Deadline extended: {$data['title']}", "Applications now close on {$data['deadline']}.", '/student/applications');
    }
    Audit::log('posting_updated', 'posting', $row['id'], ['deadline' => $row['deadline'], 'seats' => $row['seats']], ['deadline' => $data['deadline'], 'seats' => $data['seats']]);
    if ($row['status'] === 'published' || $row['status'] === 'filled') Workflow::syncFilled((int)$row['id']);
    return ['message' => 'Posting saved.' . ($material && $applicants ? ' ' . count($applicants) . ' applicant(s) were told about the change.' : '')];
}, $C);

/**
 * Company-side posting actions: submit (draft/returned -> published or pending_review), pause, resume, close,
 * archive, reopen (expired/filled -> published, needs a future deadline / free seat), delete (draft only, no applications).
 */
$router->post('/company/postings/{id}/action', function ($p) use ($ownPosting) {
    $row = $ownPosting((int)$p['id']);
    $in = Http::input();
    $action = (string)($in['action'] ?? '');
    $reason = str($in, 'reason', 1000);
    $to = match ($action) {
        'submit' => Settings::bool('moderate_postings') ? 'pending_review' : 'published',
        'pause' => 'paused', 'resume', 'reopen' => 'published', 'close' => 'closed', 'archive' => 'archived', 'delete' => 'deleted',
        default => null,
    };
    if (!$to) fail('Unknown action.');
    if (in_array($to, ['published', 'pending_review'], true)) {
        Auth::companyId(true); // only verified companies can publish
        if ($row['deadline'] < today()) fail('Extend the deadline to a future date first.');
        if ($row['status'] === 'filled' && Workflow::seatsTaken((int)$row['id'])['accepted'] >= (int)$row['seats']) fail('All seats are filled. Add seats first.');
        if (!json_list($row['required_skills']) || !$row['description']) fail('Complete the posting details before publishing.');
    }
    if ($action === 'delete' && Db::value("SELECT 1 FROM applications WHERE posting_id = ?", [$row['id']])) fail('Postings with applications cannot be deleted. Close or archive it instead.', 409);
    if ($action === 'submit' && !in_array($row['status'], ['draft', 'returned'], true)) fail('Only drafts can be submitted.', 409);
    $closed = Db::tx(function () use ($row, $to, $reason) {
        Workflow::posting((int)$row['id'], $to, $reason);
        return $to === 'closed' ? Workflow::closeApplications((int)$row['id'], 'The company closed this posting.') : 0;
    });
    if ($to === 'pending_review') Notify::role('admin', 'posting', "Posting awaiting approval: {$row['title']}", '', '/admin/postings');
    $msg = ['published' => 'Posting is live.', 'pending_review' => 'Sent to the administrator for approval.', 'paused' => 'Posting paused.',
        'closed' => 'Posting closed.' . ($closed ? " $closed open application(s) were closed and the students told." : ''), 'archived' => 'Posting archived.', 'deleted' => 'Draft deleted.'][$to];
    return ['message' => $msg, 'status' => $to];
}, $C);

// ---------------------------------------------------------------- applications pipeline

$router->get('/company/applications', function () use ($applicantSelect, $applicantRow) {
    $cid = Auth::companyId();
    $where = "WHERE p.company_id = ?";
    $params = [$cid];
    if ($pid = (int)Http::query('posting', 0)) { $where .= " AND a.posting_id = ?"; $params[] = $pid; }
    $rows = Db::all("SELECT $applicantSelect $where ORDER BY a.created_at DESC", $params);
    return ['applications' => array_map($applicantRow, $rows)];
}, $C);

$router->get('/company/applications/{id}', function ($p) use ($ownApplication, $applicantSelect, $applicantRow, $interviewRow, $offerRow) {
    $a = $ownApplication((int)$p['id']);
    // Opening a new application moves it to Under review
    if ($a['status'] === 'submitted' && Auth::user()['company_status'] === 'verified') {
        Db::tx(fn() => Workflow::application((int)$a['id'], 'under_review', 'Opened by HR'));
        Notify::user((int)$a['student_id'], 'application', "Your application is under review: {$a['title']}", 'The company has started reviewing your application.', '/student/applications');
    }
    $row = Db::one("SELECT $applicantSelect WHERE a.id = ?", [$a['id']]);
    $sp = Db::one("SELECT sp.*, f.original_name cv_name FROM student_profiles sp LEFT JOIN files f ON f.id = sp.cv_file_id WHERE sp.user_id = ?", [$a['student_id']]);
    $hist = Db::all("SELECT h.*, u.name by_name FROM application_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.application_id = ? ORDER BY h.id", [$a['id']]);
    $ivs = Db::all("SELECT * FROM interviews WHERE application_id = ? ORDER BY id DESC", [$a['id']]);
    $offers = Db::all("SELECT * FROM offers WHERE application_id = ? ORDER BY id DESC", [$a['id']]);
    $cvName = $row['cv_file_id'] ? Db::value("SELECT original_name FROM files WHERE id = ?", [$row['cv_file_id']]) : null;
    return [
        'application' => $applicantRow($row) + [
            'cover_letter' => $row['cover_letter'], 'answers' => json_list($row['answers']), 'hr_notes' => $row['hr_notes'],
            'rejection_reason' => $row['rejection_reason'], 'cv_file_id' => $row['cv_file_id'] ? (int)$row['cv_file_id'] : null, 'cv_name' => $cvName,
            'phone' => $sp['phone'] ?? null, 'bio' => $sp['bio'] ?? null, 'projects' => $sp['projects'] ?? null,
            'github' => $sp['github'] ?? null, 'linkedin' => $sp['linkedin'] ?? null, 'portfolio' => $sp['portfolio'] ?? null,
            'photo_file_id' => !empty($sp['photo_file_id']) ? (int)$sp['photo_file_id'] : null,
            'no_show_count' => (int)($sp['no_show_count'] ?? 0),
            'seats' => (int)$a['seats'], 'seats_taken' => Workflow::seatsTaken((int)$a['posting_id']),
            'allowed' => array_values(array_intersect(Workflow::APPLICATION[$row['status']] ?? [], ['under_review', 'shortlisted', 'selected', 'waitlisted', 'rejected'])),
        ],
        'history' => array_map(fn($h) => ['from' => $h['from_status'], 'to' => $h['to_status'], 'reason' => $h['reason'], 'by' => $h['by_name'], 'at' => iso($h['created_at'])], $hist),
        'interviews' => array_map($interviewRow, $ivs),
        'offers' => array_map($offerRow, $offers),
    ];
}, $C);

$router->post('/company/applications/{id}/status', function ($p) use ($ownApplication, $notifyStudent) {
    Auth::companyId(true);
    $a = $ownApplication((int)$p['id']);
    $in = Http::input();
    $to = (string)($in['status'] ?? '');
    $reason = str($in, 'reason', 1000);
    if (!in_array($to, ['under_review', 'shortlisted', 'selected', 'waitlisted', 'rejected'], true)) fail('Choose a valid status.');
    Workflow::requireReason($to, $reason);
    $message = null;
    $final = Db::tx(function () use ($a, $to, $reason, &$message) {
        $to2 = $to;
        if ($to === 'selected') {
            $seats = Workflow::seatsTaken((int)$a['posting_id']);
            if ($seats['accepted'] + $seats['issued'] + $seats['selected'] >= (int)$a['seats']) {
                $to2 = 'waitlisted';
                $message = 'All seats are taken, so the candidate was added to the waitlist.';
                if ($a['status'] === 'waitlisted') fail('All seats are taken. The candidate stays on the waitlist until a seat opens.', 409);
            }
        }
        Workflow::application((int)$a['id'], $to2, $reason);
        if ($to2 === 'rejected') {
            Db::exec("UPDATE interviews SET status = 'cancelled', cancel_reason = 'Application rejected', updated_at = ? WHERE application_id = ? AND status = 'scheduled'", [now(), $a['id']]);
        }
        return $to2;
    });
    Audit::log('application_status', 'application', $a['id'], ['status' => $a['status']], ['status' => $final, 'reason' => $reason]);
    $notifyStudent($a, $final, $reason);
    return ['status' => $final, 'message' => $message ?? 'Moved to ' . Workflow::label($final) . '.'];
}, $C);

$router->post('/company/applications/bulk-status', function () use ($ownApplication, $notifyStudent) {
    Auth::companyId(true);
    $in = Http::input();
    $to = (string)($in['status'] ?? '');
    $reason = str($in, 'reason', 1000);
    if (!in_array($to, ['under_review', 'shortlisted', 'rejected'], true)) fail('Bulk actions support review, shortlist and reject only.');
    Workflow::requireReason($to, $reason);
    $ok = 0;
    $skipped = 0;
    foreach (array_slice((array)($in['ids'] ?? []), 0, 200) as $id) {
        $a = $ownApplication((int)$id);
        if (!in_array($to, Workflow::APPLICATION[$a['status']] ?? [], true)) { $skipped++; continue; }
        Db::tx(function () use ($a, $to, $reason) {
            Workflow::application((int)$a['id'], $to, $reason);
            if ($to === 'rejected') Db::exec("UPDATE interviews SET status = 'cancelled', cancel_reason = 'Application rejected', updated_at = ? WHERE application_id = ? AND status = 'scheduled'", [now(), $a['id']]);
        });
        Audit::log('application_status', 'application', $a['id'], ['status' => $a['status']], ['status' => $to, 'reason' => $reason, 'bulk' => true]);
        $notifyStudent($a, $to, $reason);
        $ok++;
    }
    return ['message' => "$ok updated" . ($skipped ? ", $skipped skipped (not allowed from their current status)" : '') . '.'];
}, $C);

$router->put('/company/applications/{id}/notes', function ($p) use ($ownApplication) {
    $a = $ownApplication((int)$p['id']);
    $in = Http::input();
    $rating = int_or_null($in['rating'] ?? null);
    if ($rating !== null && ($rating < 1 || $rating > 5)) fail('Rating must be 1 to 5.');
    Db::update('applications', ['hr_notes' => str($in, 'hr_notes', 4000), 'rating' => $rating], 'id = ?', [$a['id']]);
    return ['message' => 'Notes saved.'];
}, $C);

// ---------------------------------------------------------------- interviews

$router->get('/company/interviews', function () use ($interviewRow) {
    $rows = Db::all("SELECT i.*, p.title, a.status app_status, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name,
            (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') FROM staff s WHERE JSON_CONTAINS(i.panel, CONCAT(s.id))) panel_names
        FROM interviews i JOIN applications a ON a.id = i.application_id JOIN postings p ON p.id = a.posting_id
        LEFT JOIN student_profiles sp ON sp.user_id = a.student_id
        WHERE p.company_id = ? ORDER BY i.scheduled_at DESC", [Auth::companyId()]);
    return ['interviews' => array_map($interviewRow, $rows)];
}, $C);

/** Validates a slot and blocks double-booking for the student and panel members. */
$checkSlot = function (string $startUtc, int $minutes, int $studentId, array $panel, int $ignoreId = 0): void {
    if (strtotime($startUtc . ' UTC') <= time()) fail('Pick a time in the future.');
    $end = gmdate('Y-m-d H:i:s', strtotime($startUtc . ' UTC') + $minutes * 60);
    $overlap = "i.status = 'scheduled' AND i.id <> ? AND i.scheduled_at < ? AND DATE_ADD(i.scheduled_at, INTERVAL i.duration_minutes MINUTE) > ?";
    if (Db::value("SELECT 1 FROM interviews i JOIN applications a ON a.id = i.application_id WHERE a.student_id = ? AND $overlap LIMIT 1", [$studentId, $ignoreId, $end, $startUtc])) {
        fail('The student already has an interview at that time. Choose another slot.', 409);
    }
    foreach ($panel as $sid) {
        if (Db::value("SELECT 1 FROM interviews i WHERE JSON_CONTAINS(i.panel, ?) AND $overlap LIMIT 1", [(string)$sid, $ignoreId, $end, $startUtc])) {
            $n = Db::value("SELECT name FROM staff WHERE id = ?", [$sid]);
            fail("$n is already on another interview panel at that time.", 409);
        }
    }
};

$readSlot = function (array $in): array {
    $cid = Auth::companyId();
    $start = to_utc(is_string($in['scheduled_at'] ?? null) ? $in['scheduled_at'] : null);
    if (!$start) fail('Choose the interview date and time.');
    $dur = (int)($in['duration_minutes'] ?? 45);
    if ($dur < 10 || $dur > 240) fail('Duration must be between 10 and 240 minutes.');
    $mode = $in['mode'] ?? '';
    if (!in_array($mode, ['online', 'onsite', 'phone'], true)) fail('Choose the interview mode.');
    $link = str($in, 'meeting_link', 255);
    $venue = str($in, 'venue', 255);
    if ($mode === 'online' && (!$link || !filter_var($link, FILTER_VALIDATE_URL))) fail('Online interviews need a valid meeting link.');
    if ($mode === 'onsite' && !$venue) fail('On-site interviews need a venue.');
    $panel = array_values(array_unique(array_map('intval', (array)($in['panel'] ?? []))));
    foreach ($panel as $sid) if (!Db::value("SELECT 1 FROM staff WHERE id = ? AND company_id = ? AND is_active = 1", [$sid, $cid])) fail('Choose valid panel members.');
    return ['scheduled_at' => $start, 'duration_minutes' => $dur, 'mode' => $mode, 'meeting_link' => $link, 'venue' => $venue, 'panel' => json_encode($panel)];
};

$router->post('/company/interviews', function () use ($ownApplication, $checkSlot, $readSlot) {
    Auth::companyId(true);
    $in = Http::input();
    $a = $ownApplication((int)($in['application_id'] ?? 0));
    if (!in_array($a['status'], ['shortlisted', 'no_show'], true)) fail('Only shortlisted candidates can be invited to an interview.', 409);
    if ($a['status'] === 'no_show' && (int)Db::value("SELECT COUNT(*) FROM interviews WHERE application_id = ? AND status = 'no_show'", [$a['id']]) >= 2) {
        fail('This candidate has already been given a second chance.', 409);
    }
    $slot = $readSlot($in);
    $checkSlot($slot['scheduled_at'], $slot['duration_minutes'], (int)$a['student_id'], json_list($slot['panel']));
    $id = Db::tx(function () use ($a, $slot) {
        $id = Db::insert('interviews', $slot + ['application_id' => $a['id'], 'created_by' => Auth::id(), 'created_at' => now()]);
        Workflow::application((int)$a['id'], 'interview_scheduled', 'Interview scheduled');
        return $id;
    });
    Audit::log('interview_scheduled', 'interview', $id, null, ['at' => $slot['scheduled_at']]);
    Notify::user((int)$a['student_id'], 'interview', "Interview invitation: {$a['title']}", 'Open My interviews to see the time and confirm your attendance.', '/student/interviews', true);
    return ['id' => $id, 'message' => 'Interview scheduled and the student was notified.'];
}, $C);

$ownInterview = function (int $id): array {
    $i = Db::one("SELECT i.*, a.student_id, a.status app_status, a.posting_id, p.title FROM interviews i JOIN applications a ON a.id = i.application_id
        JOIN postings p ON p.id = a.posting_id WHERE i.id = ? AND p.company_id = ?", [$id, Auth::companyId()]);
    if (!$i) fail('Interview not found.', 404);
    return $i;
};

$router->post('/company/interviews/{id}/reschedule', function ($p) use ($ownInterview, $checkSlot, $readSlot) {
    Auth::companyId(true);
    $i = $ownInterview((int)$p['id']);
    if ($i['status'] !== 'scheduled') fail('Only scheduled interviews can be rescheduled.', 409);
    $slot = $readSlot(Http::input() + ['mode' => $i['mode'], 'meeting_link' => $i['meeting_link'], 'venue' => $i['venue'], 'panel' => json_list($i['panel'])]);
    $checkSlot($slot['scheduled_at'], $slot['duration_minutes'], (int)$i['student_id'], json_list($slot['panel']), (int)$i['id']);
    $wasRequest = $i['reschedule_status'] === 'requested';
    Db::update('interviews', $slot + ['student_confirmed' => 0, 'reschedule_status' => $wasRequest ? 'accepted' : $i['reschedule_status'], 'updated_at' => now()], 'id = ?', [$i['id']]);
    Audit::log('interview_rescheduled', 'interview', $i['id'], ['at' => $i['scheduled_at']], ['at' => $slot['scheduled_at']]);
    Notify::user((int)$i['student_id'], 'interview', "Interview rescheduled: {$i['title']}", 'Your interview has a new time. Please confirm your attendance again.', '/student/interviews', true);
    return ['message' => 'Interview rescheduled.'];
}, $C);

$router->post('/company/interviews/{id}/decline-reschedule', function ($p) use ($ownInterview) {
    $i = $ownInterview((int)$p['id']);
    if ($i['reschedule_status'] !== 'requested') fail('There is no pending reschedule request.', 409);
    $reason = str(Http::input(), 'reason', 1000, true, 'Reason');
    Db::update('interviews', ['reschedule_status' => 'declined', 'updated_at' => now()], 'id = ?', [$i['id']]);
    Notify::user((int)$i['student_id'], 'interview', "Reschedule request declined: {$i['title']}", "The original time stands. $reason", '/student/interviews', true);
    return ['message' => 'Request declined. The original time stands.'];
}, $C);

$router->post('/company/interviews/{id}/cancel', function ($p) use ($ownInterview) {
    $i = $ownInterview((int)$p['id']);
    if ($i['status'] !== 'scheduled') fail('Only scheduled interviews can be cancelled.', 409);
    $reason = str(Http::input(), 'reason', 1000, true, 'Reason');
    Db::tx(function () use ($i, $reason) {
        Db::update('interviews', ['status' => 'cancelled', 'cancel_reason' => $reason, 'updated_at' => now()], 'id = ?', [$i['id']]);
        // back to shortlisted so a new interview can be scheduled
        if ($i['app_status'] === 'interview_scheduled') {
            Db::update('applications', ['status' => 'shortlisted', 'updated_at' => now()], 'id = ?', [$i['application_id']]);
            Db::insert('application_status_history', ['application_id' => $i['application_id'], 'from_status' => 'interview_scheduled',
                'to_status' => 'shortlisted', 'reason' => "Interview cancelled: $reason", 'changed_by' => Auth::id(), 'created_at' => now()]);
        }
    });
    Audit::log('interview_cancelled', 'interview', $i['id'], null, ['reason' => $reason]);
    Notify::user((int)$i['student_id'], 'interview', "Interview cancelled: {$i['title']}", $reason, '/student/interviews', true);
    return ['message' => 'Interview cancelled.'];
}, $C);

/** Record the outcome: attended (pass/fail/hold + score) or no-show. */
$router->post('/company/interviews/{id}/outcome', function ($p) use ($ownInterview) {
    Auth::companyId(true);
    $i = $ownInterview((int)$p['id']);
    if ($i['status'] !== 'scheduled') fail('The outcome has already been recorded.', 409);
    if (strtotime($i['scheduled_at'] . ' UTC') > time()) fail('You can record the outcome once the interview has started.', 409);
    $in = Http::input();
    $outcome = $in['outcome'] ?? '';
    if ($outcome === 'no_show') {
        $count = Db::tx(function () use ($i) {
            Db::update('interviews', ['status' => 'no_show', 'updated_at' => now()], 'id = ?', [$i['id']]);
            Workflow::application((int)$i['application_id'], 'no_show', 'Did not attend the interview');
            Db::exec("UPDATE student_profiles SET no_show_count = no_show_count + 1 WHERE user_id = ?", [$i['student_id']]);
            return (int)Db::value("SELECT no_show_count FROM student_profiles WHERE user_id = ?", [$i['student_id']]);
        });
        Notify::user((int)$i['student_id'], 'interview', "Missed interview: {$i['title']}", 'You were marked as not attending. Contact the company if this is a mistake.', '/student/interviews', true);
        if ($count >= 3) Notify::role('admin', 'student', 'Student flagged for repeated no-shows', Domain::studentName((int)$i['student_id']) . " has missed $count interviews.", '/admin/users');
        return ['message' => 'Marked as no-show. You can reschedule once or reject.'];
    }
    $result = $in['result'] ?? '';
    if (!in_array($result, ['pass', 'fail', 'hold'], true)) fail('Choose pass, fail or hold.');
    $score = int_or_null($in['score'] ?? null);
    if ($score !== null && ($score < 1 || $score > 10)) fail('Score must be 1 to 10.');
    Db::tx(function () use ($i, $result, $score, $in) {
        Db::update('interviews', ['status' => 'completed', 'result' => $result, 'score' => $score, 'notes' => str($in, 'notes', 4000), 'updated_at' => now()], 'id = ?', [$i['id']]);
        Workflow::application((int)$i['application_id'], 'interviewed', 'Interview completed');
    });
    Audit::log('interview_completed', 'interview', $i['id'], null, ['result' => $result, 'score' => $score]);
    Notify::user((int)$i['student_id'], 'interview', "Interview completed: {$i['title']}", 'Thanks for interviewing. The company will share a decision soon.', '/student/applications');
    return ['message' => 'Outcome saved. Now select, waitlist or reject the candidate.'];
}, $C);

// ---------------------------------------------------------------- offers

$router->get('/company/offers', function () use ($offerRow) {
    $rows = Db::all("SELECT o.*, p.title, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name FROM offers o
        JOIN applications a ON a.id = o.application_id JOIN postings p ON p.id = a.posting_id LEFT JOIN student_profiles sp ON sp.user_id = a.student_id
        WHERE p.company_id = ? ORDER BY o.created_at DESC", [Auth::companyId()]);
    $ready = Db::all("SELECT a.id, a.posting_id, p.title, p.start_date, p.duration_weeks, p.stipend_amount, p.location, p.seats,
            CONCAT_WS(' ', sp.first_name, sp.last_name) student_name
        FROM applications a JOIN postings p ON p.id = a.posting_id LEFT JOIN student_profiles sp ON sp.user_id = a.student_id
        WHERE p.company_id = ? AND a.status = 'selected' ORDER BY a.updated_at", [Auth::companyId()]);
    return [
        'offers' => array_map($offerRow, $rows),
        'ready' => array_map(fn($r) => ['application_id' => (int)$r['id'], 'posting_id' => (int)$r['posting_id'], 'posting_title' => $r['title'],
            'student_name' => $r['student_name'], 'start_date' => $r['start_date'], 'duration_weeks' => $r['duration_weeks'] ? (int)$r['duration_weeks'] : null,
            'stipend_amount' => $r['stipend_amount'] !== null ? (float)$r['stipend_amount'] : null, 'location' => $r['location']], $ready),
        'default_days' => Settings::int('offer_acceptance_days'),
    ];
}, $C);

$router->post('/company/offers', function () use ($ownApplication, $localDeadline) {
    Auth::companyId(true);
    $in = Http::input();
    $a = $ownApplication((int)($in['application_id'] ?? 0));
    if ($a['status'] !== 'selected') fail('Offers can only be issued to selected candidates.', 409);
    $start = (string)($in['start_date'] ?? '');
    $end = (string)($in['end_date'] ?? '');
    if (!valid_date($start) || !valid_date($end)) fail('Start and end dates are required.');
    if ($start < today()) fail('The start date cannot be in the past.');
    if ($end <= $start) fail('The end date must be after the start date.');
    $deadlineDate = (string)($in['acceptance_deadline'] ?? '');
    if (!valid_date($deadlineDate)) $deadlineDate = (new DateTime(today()))->modify('+' . Settings::int('offer_acceptance_days') . ' days')->format('Y-m-d');
    if ($deadlineDate < today()) fail('The acceptance deadline cannot be in the past.');
    if ($deadlineDate >= $start) fail('The acceptance deadline must be before the start date.');
    $stipend = $in['stipend_amount'] ?? null;
    if ($stipend !== null && $stipend !== '' && (!is_numeric($stipend) || $stipend < 0)) fail('Stipend must be a positive amount.');
    $seats = Workflow::seatsTaken((int)$a['posting_id']);
    if ($seats['accepted'] + $seats['issued'] >= (int)$a['seats']) fail('All seats already have offers out or accepted. Wait for a response or add seats.', 409);

    $id = Db::tx(function () use ($a, $in, $start, $end, $stipend, $deadlineDate, $localDeadline) {
        $id = Db::insert('offers', [
            'application_id' => $a['id'], 'start_date' => $start, 'end_date' => $end,
            'stipend_amount' => ($stipend === null || $stipend === '') ? null : $stipend,
            'reporting_person' => str($in, 'reporting_person', 150), 'location' => str($in, 'location', 190),
            'acceptance_deadline' => $localDeadline($deadlineDate), 'terms' => str($in, 'terms', 8000),
            'status' => 'issued', 'created_by' => Auth::id(), 'created_at' => now(),
        ]);
        Workflow::application((int)$a['id'], 'offer_issued', 'Offer issued');
        return $id;
    });
    Audit::log('offer_issued', 'offer', $id, null, ['application_id' => $a['id']]);
    Notify::user((int)$a['student_id'], 'offer', "You received an offer: {$a['title']}", "Respond before $deadlineDate.", '/student/offers', true);
    return ['id' => $id, 'message' => 'Offer sent to the student.'];
}, $C);

$ownOffer = function (int $id): array {
    $o = Db::one("SELECT o.*, a.student_id, a.posting_id, p.title FROM offers o JOIN applications a ON a.id = o.application_id
        JOIN postings p ON p.id = a.posting_id WHERE o.id = ? AND p.company_id = ?", [$id, Auth::companyId()]);
    if (!$o) fail('Offer not found.', 404);
    return $o;
};

$router->post('/company/offers/{id}/withdraw', function ($p) use ($ownOffer) {
    $o = $ownOffer((int)$p['id']);
    if ($o['status'] !== 'issued') fail('Only pending offers can be withdrawn. Use revoke for accepted offers.', 409);
    $reason = str(Http::input(), 'reason', 1000, true, 'Reason');
    Db::tx(function () use ($o, $reason) {
        Db::update('offers', ['status' => 'withdrawn', 'response_reason' => $reason, 'updated_at' => now()], 'id = ?', [$o['id']]);
        Workflow::application((int)$o['application_id'], 'offer_withdrawn', $reason);
    });
    Audit::log('offer_withdrawn', 'offer', $o['id'], null, ['reason' => $reason]);
    Notify::user((int)$o['student_id'], 'offer', "Offer withdrawn: {$o['title']}", "The company withdrew the offer. Reason: $reason", '/student/offers', true);
    return ['message' => 'Offer withdrawn.'];
}, $C);

$router->post('/company/offers/{id}/revoke', function ($p) use ($ownOffer) {
    $o = $ownOffer((int)$p['id']);
    if ($o['status'] !== 'accepted') fail('Only accepted offers can be revoked.', 409);
    if ($o['start_date'] <= today()) fail('The internship has already started. Use termination instead.', 409);
    $reason = str(Http::input(), 'reason', 1000, true, 'Reason');
    Db::tx(function () use ($o, $reason) {
        Db::update('offers', ['status' => 'revoked', 'response_reason' => $reason, 'updated_at' => now()], 'id = ?', [$o['id']]);
        Workflow::application((int)$o['application_id'], 'offer_revoked', $reason);
        $int = Db::one("SELECT id, mentor_staff_id FROM internships WHERE offer_id = ?", [$o['id']]);
        if ($int) {
            Workflow::internship((int)$int['id'], 'cancelled', "Offer revoked: $reason");
            Db::exec("UPDATE mentor_assignments SET ended_at = ? WHERE internship_id = ? AND ended_at IS NULL", [now(), $int['id']]);
        }
    });
    Audit::log('offer_revoked', 'offer', $o['id'], null, ['reason' => $reason]);
    Notify::user((int)$o['student_id'], 'offer', "Offer revoked: {$o['title']}", "The company revoked your accepted offer. Reason: $reason", '/student/offers', true);
    Notify::role('admin', 'offer', 'Accepted offer revoked', "\"{$o['title']}\": $reason", '/admin/internships');
    Workflow::syncFilled((int)$o['posting_id']);
    return ['message' => 'Offer revoked.'];
}, $C);

// ---------------------------------------------------------------- internships & mentor allocation

$internRow = function (array $i): array {
    return [
        'id' => (int)$i['id'], 'status' => $i['status'], 'student_id' => (int)$i['student_id'], 'student_name' => $i['student_name'],
        'student_email' => $i['student_email'], 'university' => $i['university'], 'posting_id' => (int)$i['posting_id'], 'posting_title' => $i['title'],
        'department' => $i['department'], 'start_date' => $i['start_date'], 'end_date' => $i['end_date'],
        'mentor' => $i['mentor_staff_id'] ? ['id' => (int)$i['mentor_staff_id'], 'name' => $i['mentor_name']] : null,
        'backup_mentor' => $i['backup_mentor_staff_id'] ? ['id' => (int)$i['backup_mentor_staff_id'], 'name' => $i['backup_name']] : null,
        'accepted_at' => iso($i['created_at']),
    ];
};

$internSelect = "i.*, p.title, d.name department, u.email student_email, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name, sp.university,
        m.name mentor_name, b.name backup_name
    FROM internships i JOIN postings p ON p.id = i.posting_id LEFT JOIN departments d ON d.id = p.department_id
    JOIN users u ON u.id = i.student_id LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
    LEFT JOIN staff m ON m.id = i.mentor_staff_id LEFT JOIN staff b ON b.id = i.backup_mentor_staff_id";

$router->get('/company/internships', function () use ($internSelect, $internRow) {
    $rows = Db::all("SELECT $internSelect WHERE i.company_id = ? ORDER BY FIELD(i.status, 'awaiting_mentor') DESC, i.start_date", [Auth::companyId()]);
    $withMetrics = Http::query('metrics') === '1';
    return ['internships' => array_map(function ($r) use ($internRow, $withMetrics) {
        $out = $internRow($r);
        if ($withMetrics && in_array($r['status'], ['active', 'extended', 'on_hold', 'pending_completion', 'completed', 'certified'], true)) {
            $m = Workspace::metrics(Workspace::row((int)$r['id']));
            $out['metrics'] = ['attendance_percent' => $m['attendance_percent'], 'task_percent' => $m['task_percent'], 'log_percent' => $m['log_percent'],
                'progress_percent' => $m['progress_percent'], 'risk' => $m['risk'], 'risk_reasons' => $m['risk_reasons'], 'tasks_overdue' => $m['tasks_overdue']];
            $out['final_score'] = $r['final_score'] !== null ? (float)$r['final_score'] : null;
        }
        return $out;
    }, $rows)];
}, $C);

$router->get('/company/internships/{id}/suggestions', function ($p) use ($ownInternship) {
    $i = $ownInternship((int)$p['id']);
    return ['suggestions' => Domain::mentorSuggestions($i), 'current' => $i['mentor_staff_id'] ? (int)$i['mentor_staff_id'] : null];
}, $C);

$router->post('/company/internships/{id}/mentor', function ($p) use ($ownInternship) {
    Auth::companyId(true);
    $i = $ownInternship((int)$p['id']);
    if (!in_array($i['status'], ['awaiting_mentor', 'onboarding', 'active', 'on_hold', 'extended'], true)) fail('A mentor cannot be assigned at this stage.', 409);
    $in = Http::input();
    $staffId = (int)($in['staff_id'] ?? 0);
    $backupId = int_or_null($in['backup_staff_id'] ?? null);
    $reason = str($in, 'reason', 1000);
    $override = !empty($in['override_capacity']);
    $cid = Auth::companyId();
    $s = Db::one("SELECT * FROM staff WHERE id = ? AND company_id = ? AND is_active = 1 AND can_mentor = 1", [$staffId, $cid]);
    if (!$s) fail('Choose an active staff member who can mentor.');
    if ($backupId !== null) {
        if ($backupId === $staffId) fail('The backup mentor must be a different person.');
        if (!Db::value("SELECT 1 FROM staff WHERE id = ? AND company_id = ? AND is_active = 1 AND can_mentor = 1", [$backupId, $cid])) fail('Choose a valid backup mentor.');
    }
    $isChange = $i['mentor_staff_id'] !== null;
    if ($isChange && (int)$i['mentor_staff_id'] === $staffId && (int)($i['backup_mentor_staff_id'] ?? 0) === (int)($backupId ?? 0)) fail('This mentor is already assigned.');
    if ($isChange && !$reason) fail('Give a reason for changing the mentor.');
    $load = Domain::mentorLoad($staffId) - ((int)$i['mentor_staff_id'] === $staffId ? 1 : 0);
    if ($load >= (int)$s['max_interns']) {
        if (!$override) fail("{$s['name']} is at capacity ({$load}/{$s['max_interns']}). Tick override and give a reason to assign anyway.", 409, ['code' => 'capacity']);
        if (!$reason) fail('A reason is required to override mentor capacity.');
    }

    Db::tx(function () use ($i, $staffId, $backupId, $reason, $override, $load, $s) {
        Db::exec("UPDATE mentor_assignments SET ended_at = ? WHERE internship_id = ? AND ended_at IS NULL", [now(), $i['id']]);
        Db::insert('mentor_assignments', ['internship_id' => $i['id'], 'staff_id' => $staffId, 'is_backup' => 0, 'reason' => $reason,
            'capacity_override' => ($override && $load >= (int)$s['max_interns']) ? 1 : 0, 'assigned_by' => Auth::id(), 'created_at' => now()]);
        if ($backupId) Db::insert('mentor_assignments', ['internship_id' => $i['id'], 'staff_id' => $backupId, 'is_backup' => 1, 'reason' => $reason, 'assigned_by' => Auth::id(), 'created_at' => now()]);
        Db::update('internships', ['mentor_staff_id' => $staffId, 'backup_mentor_staff_id' => $backupId, 'updated_at' => now()], 'id = ?', [$i['id']]);
        if ($i['status'] === 'awaiting_mentor') {
            Workflow::internship((int)$i['id'], $i['start_date'] <= today() ? 'active' : 'onboarding', 'Mentor assigned');
        }
    });
    Workspace::ensureOnboarding(Workspace::row((int)$i['id']));
    $studentName = Domain::studentName((int)$i['student_id']);
    Notify::staff($staffId, 'internship', $isChange ? "You are now mentoring $studentName" : "New intern assigned: $studentName",
        "Starts {$i['start_date']}. Open the intern to plan their first tasks." . ($isChange && $reason ? " Handover note: $reason" : ''), '/mentor/interns/' . $i['id'], true);
    if ($isChange && $i['mentor_staff_id'] && (int)$i['mentor_staff_id'] !== $staffId) {
        Notify::staff((int)$i['mentor_staff_id'], 'internship', "$studentName has been reassigned to {$s['name']}", $reason ?? '', '/mentor/interns');
    }
    Audit::log($isChange ? 'mentor_changed' : 'mentor_assigned', 'internship', $i['id'],
        ['mentor' => $i['mentor_staff_id']], ['mentor' => $staffId, 'backup' => $backupId, 'override' => $override, 'reason' => $reason]);
    $title = Db::value("SELECT title FROM postings WHERE id = ?", [$i['posting_id']]);
    Notify::user((int)$i['student_id'], 'internship', $isChange ? 'Your mentor has changed' : 'Welcome aboard! Your mentor is assigned',
        "{$s['name']} ({$s['designation']}) will mentor you for \"$title\" starting {$i['start_date']}.", '/student/internship', true);
    $warn = $s['availability'] !== 'available' ? " Note: {$s['name']} is marked as " . str_replace('_', ' ', $s['availability']) . '.' : '';
    return ['message' => ($isChange ? 'Mentor changed.' : 'Mentor assigned and the student was notified.') . $warn];
}, $C);
