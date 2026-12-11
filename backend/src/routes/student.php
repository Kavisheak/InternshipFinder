<?php
declare(strict_types=1);

use App\{Audit, Auth, Db, Domain, Files, Http, Notify, Router, Workflow};
use function App\{client_ip, fail, iso, json_list, now, skills_list, str, today};

/** @var Router $router */
$S = ['student'];

// ---------------------------------------------------------------- helpers

$offerRow = function (array $o): array {
    return [
        'id' => (int)$o['id'], 'application_id' => (int)$o['application_id'], 'status' => $o['status'],
        'start_date' => $o['start_date'], 'end_date' => $o['end_date'],
        'stipend_amount' => $o['stipend_amount'] !== null ? (float)$o['stipend_amount'] : null,
        'reporting_person' => $o['reporting_person'], 'location' => $o['location'], 'terms' => $o['terms'],
        'acceptance_deadline' => iso($o['acceptance_deadline']), 'responded_at' => iso($o['responded_at']),
        'response_reason' => $o['response_reason'], 'created_at' => iso($o['created_at']),
        'posting_title' => $o['title'] ?? null, 'company_name' => $o['company_name'] ?? null,
        'posting_id' => isset($o['posting_id']) ? (int)$o['posting_id'] : null,
    ];
};

$interviewRow = function (array $i): array {
    return [
        'id' => (int)$i['id'], 'application_id' => (int)$i['application_id'], 'scheduled_at' => iso($i['scheduled_at']),
        'duration_minutes' => (int)$i['duration_minutes'], 'mode' => $i['mode'], 'meeting_link' => $i['meeting_link'],
        'venue' => $i['venue'], 'status' => $i['status'], 'student_confirmed' => (bool)$i['student_confirmed'],
        'reschedule_status' => $i['reschedule_status'], 'reschedule_reason' => $i['reschedule_reason'],
        'reschedule_slots' => json_list($i['reschedule_slots']), 'reschedule_count' => (int)$i['reschedule_count'],
        'cancel_reason' => $i['cancel_reason'],
        'posting_title' => $i['title'] ?? null, 'company_name' => $i['company_name'] ?? null,
    ];
};

$ownApplication = function (int $id): array {
    $a = Db::one("SELECT a.*, p.title, p.company_id FROM applications a JOIN postings p ON p.id = a.posting_id WHERE a.id = ? AND a.student_id = ?", [$id, Auth::id()]);
    if (!$a) fail('Application not found.', 404);
    return $a;
};

// ---------------------------------------------------------------- dashboard

$router->get('/student/dashboard', function () use ($interviewRow, $offerRow) {
    $uid = Auth::id();
    $profile = Db::one("SELECT * FROM student_profiles WHERE user_id = ?", [$uid]);
    $counts = [];
    foreach (Db::all("SELECT status, COUNT(*) n FROM applications WHERE student_id = ? GROUP BY status", [$uid]) as $r) $counts[$r['status']] = (int)$r['n'];

    $interviews = Db::all("SELECT i.*, p.title, c.name company_name FROM interviews i JOIN applications a ON a.id = i.application_id
        JOIN postings p ON p.id = a.posting_id JOIN companies c ON c.id = p.company_id
        WHERE a.student_id = ? AND i.status = 'scheduled' AND i.scheduled_at >= ? ORDER BY i.scheduled_at LIMIT 5", [$uid, now()]);
    $offers = Db::all("SELECT o.*, p.title, p.id posting_id, c.name company_name FROM offers o JOIN applications a ON a.id = o.application_id
        JOIN postings p ON p.id = a.posting_id JOIN companies c ON c.id = p.company_id
        WHERE a.student_id = ? AND o.status = 'issued' ORDER BY o.acceptance_deadline", [$uid]);

    // recommended: published postings ranked by skill overlap
    $mine = array_map('mb_strtolower', json_list($profile['skills'] ?? null));
    $rows = Db::all("SELECT " . Domain::postingSelect() . " WHERE p.status = 'published' AND c.status = 'verified' AND p.deadline >= ?
        AND p.id NOT IN (SELECT posting_id FROM applications WHERE student_id = ?) ORDER BY p.published_at DESC LIMIT 100", [today(), $uid]);
    $rec = [];
    foreach ($rows as $r) {
        $need = array_map('mb_strtolower', json_list($r['required_skills']));
        $match = $need ? (int)round(count(array_intersect($need, $mine)) / count($need) * 100) : 0;
        $rec[] = Domain::postingRow($r) + ['skill_match' => $match];
    }
    usort($rec, fn($a, $b) => $b['skill_match'] <=> $a['skill_match']);

    return [
        'completeness' => Domain::completeness($profile),
        'application_counts' => $counts,
        'upcoming_interviews' => array_map($interviewRow, $interviews),
        'pending_offers' => array_map($offerRow, $offers),
        'recommended' => array_slice($rec, 0, 4),
        'internship' => Domain::liveInternship($uid) ? true : false,
    ];
}, $S);

// ---------------------------------------------------------------- profile

$profileOut = function (int $uid): array {
    $p = Db::one("SELECT sp.*, u.email, f.original_name cv_name FROM student_profiles sp JOIN users u ON u.id = sp.user_id
                  LEFT JOIN files f ON f.id = sp.cv_file_id WHERE sp.user_id = ?", [$uid]);
    return [
        'first_name' => $p['first_name'], 'last_name' => $p['last_name'], 'email' => $p['email'], 'phone' => $p['phone'],
        'university' => $p['university'], 'degree' => $p['degree'],
        'year_of_study' => $p['year_of_study'] !== null ? (int)$p['year_of_study'] : null,
        'gpa' => $p['gpa'] !== null ? (float)$p['gpa'] : null, 'skills' => json_list($p['skills']),
        'bio' => $p['bio'], 'projects' => $p['projects'], 'github' => $p['github'], 'linkedin' => $p['linkedin'],
        'portfolio' => $p['portfolio'], 'cv_file_id' => $p['cv_file_id'] ? (int)$p['cv_file_id'] : null, 'cv_name' => $p['cv_name'],
        'photo_file_id' => $p['photo_file_id'] ? (int)$p['photo_file_id'] : null,
        'completeness' => Domain::completeness($p),
    ];
};

$router->get('/student/profile', fn() => ['profile' => $profileOut(Auth::id())], $S);

$router->put('/student/profile', function () use ($profileOut) {
    $in = Http::input();
    $url = function ($k) use ($in) {
        $v = str($in, $k, 255);
        if ($v !== null && !filter_var($v, FILTER_VALIDATE_URL)) fail(ucfirst($k) . ' must be a full link starting with https://');
        return $v;
    };
    $gpa = $in['gpa'] ?? null;
    if ($gpa !== null && $gpa !== '') {
        if (!is_numeric($gpa) || $gpa < 0 || $gpa > 4.0) fail('GPA must be between 0.00 and 4.00.');
    } else $gpa = null;
    $year = $in['year_of_study'] ?? null;
    if ($year !== null && $year !== '') {
        if (!ctype_digit((string)$year) || $year < 1 || $year > 6) fail('Year of study must be between 1 and 6.');
    } else $year = null;

    $data = [
        'first_name' => str($in, 'first_name', 80, true, 'First name'),
        'last_name' => str($in, 'last_name', 80, true, 'Last name'),
        'phone' => str($in, 'phone', 30), 'university' => str($in, 'university', 150), 'degree' => str($in, 'degree', 150),
        'year_of_study' => $year, 'gpa' => $gpa, 'skills' => json_encode(skills_list($in['skills'] ?? [])),
        'bio' => str($in, 'bio', 2000), 'projects' => str($in, 'projects', 4000),
        'github' => $url('github'), 'linkedin' => $url('linkedin'), 'portfolio' => $url('portfolio'),
        'updated_at' => now(),
    ];
    Db::update('student_profiles', $data, 'user_id = ?', [Auth::id()]);
    Db::update('users', ['name' => $data['first_name'] . ' ' . $data['last_name']], 'id = ?', [Auth::id()]);
    return ['profile' => $profileOut(Auth::id()), 'message' => 'Profile saved.'];
}, $S);

$router->post('/student/profile/cv', function () use ($profileOut) {
    $fid = Files::upload('file', 'document', 'cv');
    Db::update('student_profiles', ['cv_file_id' => $fid, 'updated_at' => now()], 'user_id = ?', [Auth::id()]);
    return ['profile' => $profileOut(Auth::id()), 'message' => 'Resume uploaded.'];
}, $S);

$router->post('/student/profile/photo', function () use ($profileOut) {
    $fid = Files::upload('file', 'image', 'photo');
    Db::update('student_profiles', ['photo_file_id' => $fid, 'updated_at' => now()], 'user_id = ?', [Auth::id()]);
    return ['profile' => $profileOut(Auth::id()), 'message' => 'Photo updated.'];
}, $S);

// ---------------------------------------------------------------- browse

$router->get('/student/postings', function () {
    $uid = Auth::id();
    $where = "WHERE p.status = 'published' AND c.status = 'verified' AND p.deadline >= ? AND p.deleted_at IS NULL";
    $params = [today()];
    if ($q = trim((string)Http::query('q', ''))) {
        $where .= " AND (p.title LIKE ? OR p.description LIKE ? OR c.name LIKE ? OR p.required_skills LIKE ?)";
        array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
    }
    if (in_array($m = Http::query('mode'), ['onsite', 'remote', 'hybrid'], true)) { $where .= " AND p.mode = ?"; $params[] = $m; }
    if ($loc = trim((string)Http::query('location', ''))) { $where .= " AND p.location LIKE ?"; $params[] = "%$loc%"; }
    if ($sk = trim((string)Http::query('skill', ''))) { $where .= " AND p.required_skills LIKE ?"; $params[] = "%$sk%"; }
    if (Http::query('paid') === '1') $where .= " AND p.stipend_amount > 0";
    if (Http::query('paid') === '0') $where .= " AND (p.stipend_amount IS NULL OR p.stipend_amount = 0)";
    if ($mw = (int)Http::query('max_weeks', 0)) { $where .= " AND p.duration_weeks <= ?"; $params[] = $mw; }
    if ($dept = trim((string)Http::query('department', ''))) { $where .= " AND d.name LIKE ?"; $params[] = "%$dept%"; }
    $order = [
        'deadline' => 'p.deadline ASC', 'stipend' => 'p.stipend_amount DESC', 'newest' => 'p.published_at DESC',
    ][Http::query('sort', 'newest')] ?? 'p.published_at DESC';

    $rows = Db::all("SELECT " . Domain::postingSelect() . " $where ORDER BY $order LIMIT 200", $params);
    $applied = array_flip(array_map('intval', Db::all("SELECT posting_id FROM applications WHERE student_id = ?", [$uid]) ? array_column(Db::all("SELECT posting_id FROM applications WHERE student_id = ?", [$uid]), 'posting_id') : []));
    $saved = array_flip(array_map('intval', array_column(Db::all("SELECT posting_id FROM bookmarks WHERE student_id = ?", [$uid]), 'posting_id')));
    return ['postings' => array_map(fn($r) => Domain::postingRow($r) + [
        'applied' => isset($applied[(int)$r['id']]), 'saved' => isset($saved[(int)$r['id']]),
    ], $rows)];
}, $S);

$router->get('/student/postings/{id}', function ($p) {
    $uid = Auth::id();
    $row = Db::one("SELECT " . Domain::postingSelect() . " WHERE p.id = ? AND p.deleted_at IS NULL", [(int)$p['id']]);
    $mine = $row ? Db::one("SELECT id, status FROM applications WHERE posting_id = ? AND student_id = ?", [$row['id'], $uid]) : null;
    // Students may view published postings, or ones they already applied to
    if (!$row || (!$mine && ($row['status'] !== 'published' || $row['company_status'] !== 'verified'))) fail('This internship is not available.', 404);
    $company = Db::one("SELECT name, industry, company_size, city, website, about, logo_file_id FROM companies WHERE id = ?", [$row['company_id']]);
    $block = Domain::applyBlockReason($uid, $row);
    return [
        'posting' => Domain::postingRow($row),
        'company' => $company,
        'can_apply' => $block === null,
        'block_reason' => $block,
        'my_application' => $mine ? ['id' => (int)$mine['id'], 'status' => $mine['status']] : null,
        'saved' => (bool)Db::value("SELECT 1 FROM bookmarks WHERE student_id = ? AND posting_id = ?", [$uid, $row['id']]),
        'has_profile_cv' => (bool)Db::value("SELECT cv_file_id FROM student_profiles WHERE user_id = ?", [$uid]),
    ];
}, $S);

$router->post('/student/postings/{id}/bookmark', function ($p) {
    $uid = Auth::id();
    $pid = (int)$p['id'];
    if (!Db::value("SELECT 1 FROM postings WHERE id = ? AND deleted_at IS NULL", [$pid])) fail('Posting not found.', 404);
    if (Db::value("SELECT 1 FROM bookmarks WHERE student_id = ? AND posting_id = ?", [$uid, $pid])) {
        Db::exec("DELETE FROM bookmarks WHERE student_id = ? AND posting_id = ?", [$uid, $pid]);
        return ['saved' => false];
    }
    Db::insert('bookmarks', ['student_id' => $uid, 'posting_id' => $pid, 'created_at' => now()]);
    return ['saved' => true];
}, $S);

$router->get('/student/bookmarks', function () {
    $rows = Db::all("SELECT " . Domain::postingSelect() . " JOIN bookmarks b ON b.posting_id = p.id WHERE b.student_id = ? AND p.deleted_at IS NULL ORDER BY b.created_at DESC", [Auth::id()]);
    return ['postings' => array_map(fn($r) => Domain::postingRow($r) + ['saved' => true, 'open' => $r['status'] === 'published' && $r['deadline'] >= today()], $rows)];
}, $S);

// ---------------------------------------------------------------- apply

$router->post('/student/postings/{id}/apply', function ($p) {
    $uid = Auth::id();
    $in = Http::input();
    return Db::tx(function () use ($p, $uid, $in) {
        $row = Db::one("SELECT p.*, c.status company_status FROM postings p JOIN companies c ON c.id = p.company_id WHERE p.id = ? AND p.deleted_at IS NULL FOR UPDATE", [(int)$p['id']]);
        if (!$row) fail('Internship not found.', 404);
        if ($reason = Domain::applyBlockReason($uid, $row)) fail($reason, 409);

        $questions = json_list($row['screening_questions']);
        $answers = $in['answers'] ?? [];
        if (is_string($answers)) $answers = json_decode($answers, true) ?: [];
        $clean = [];
        foreach ($questions as $i => $q) {
            $a = trim((string)($answers[$i] ?? ''));
            if ($a === '') fail('Please answer all screening questions.');
            $clean[] = ['question' => $q, 'answer' => mb_substr($a, 0, 2000)];
        }

        $cvId = isset($_FILES['cv']) && $_FILES['cv']['error'] !== UPLOAD_ERR_NO_FILE
            ? Files::upload('cv', 'document', 'application_cv')
            : (int)Db::value("SELECT cv_file_id FROM student_profiles WHERE user_id = ?", [$uid]);
        if (!$cvId) fail('Upload a resume to apply.');

        $appId = Db::insert('applications', [
            'posting_id' => $row['id'], 'student_id' => $uid, 'status' => 'submitted',
            'cover_letter' => str($in, 'cover_letter', 5000), 'answers' => json_encode($clean, JSON_UNESCAPED_UNICODE),
            'cv_file_id' => $cvId, 'created_at' => now(),
        ]);
        Db::insert('application_status_history', ['application_id' => $appId, 'from_status' => null, 'to_status' => 'submitted', 'changed_by' => $uid, 'created_at' => now()]);
        Audit::log('application_submitted', 'application', $appId);
        Notify::user($uid, 'application', "Application sent: {$row['title']}", 'You can follow its progress under My applications.', '/student/applications');
        Notify::company((int)$row['company_id'], 'application', "New application for \"{$row['title']}\"", Domain::studentName($uid) . ' applied.', '/company/applications?posting=' . $row['id']);
        return ['application_id' => $appId, 'message' => 'Application submitted.'];
    });
}, $S);

// ---------------------------------------------------------------- my applications

$router->get('/student/applications', function () use ($interviewRow, $offerRow) {
    $uid = Auth::id();
    $apps = Db::all("SELECT a.*, p.title, p.mode, p.location, p.deadline, c.name company_name, c.logo_file_id
        FROM applications a JOIN postings p ON p.id = a.posting_id JOIN companies c ON c.id = p.company_id
        WHERE a.student_id = ? ORDER BY a.created_at DESC", [$uid]);
    $out = [];
    foreach ($apps as $a) {
        $hist = Db::all("SELECT from_status, to_status, reason, created_at FROM application_status_history WHERE application_id = ? ORDER BY id", [$a['id']]);
        $iv = Db::one("SELECT * FROM interviews WHERE application_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$a['id']]);
        $of = Db::one("SELECT * FROM offers WHERE application_id = ? ORDER BY id DESC LIMIT 1", [$a['id']]);
        $out[] = [
            'id' => (int)$a['id'], 'posting_id' => (int)$a['posting_id'], 'posting_title' => $a['title'], 'company_name' => $a['company_name'],
            'company_logo' => $a['logo_file_id'] ? (int)$a['logo_file_id'] : null, 'mode' => $a['mode'], 'location' => $a['location'],
            'status' => $a['status'], 'rejection_reason' => $a['rejection_reason'], 'cover_letter' => $a['cover_letter'],
            'answers' => json_list($a['answers']), 'applied_at' => iso($a['created_at']),
            // Withdrawal is allowed until an offer is issued; after that the student declines instead.
            // Spec B: after a material change to the posting the student may withdraw freely, even with an offer.
            'can_withdraw' => in_array($a['status'], array_diff(Workflow::OPEN_APPLICATION, ['offer_issued']), true) || ($a['status'] === 'offer_issued' && (int)$a['free_withdrawal']),
            'posting_changed' => (bool)(int)$a['free_withdrawal'],
            'history' => array_map(fn($h) => ['from' => $h['from_status'], 'to' => $h['to_status'], 'reason' => $h['reason'], 'at' => iso($h['created_at'])], $hist),
            'interview' => $iv ? $interviewRow($iv) : null,
            'offer' => $of ? $offerRow($of) : null,
        ];
    }
    return ['applications' => $out];
}, $S);

$router->post('/student/applications/{id}/withdraw', function ($p) use ($ownApplication) {
    $a = $ownApplication((int)$p['id']);
    if ($a['status'] === 'offer_issued' && !(int)$a['free_withdrawal']) fail('You have an offer for this application. Decline the offer instead.', 409);
    $reason = str(Http::input(), 'reason', 1000);
    Db::tx(function () use ($a, $reason) {
        if ($a['status'] === 'offer_issued') {
            Db::exec("UPDATE offers SET status = 'declined', updated_at = ? WHERE application_id = ? AND status = 'issued'", [now(), $a['id']]);
            Workflow::application((int)$a['id'], 'offer_declined', 'Withdrawn after the posting changed');
            Workflow::syncFilled((int)$a['posting_id']);
            return;
        }
        Workflow::application((int)$a['id'], 'withdrawn', $reason ?: 'Withdrawn by student');
        Db::exec("UPDATE interviews SET status = 'cancelled', cancel_reason = 'Application withdrawn', updated_at = ? WHERE application_id = ? AND status = 'scheduled'", [now(), $a['id']]);
    });
    Audit::log('application_withdrawn', 'application', $a['id'], null, ['reason' => $reason]);
    Notify::company((int)$a['company_id'], 'application', "An applicant withdrew from \"{$a['title']}\"", Domain::studentName(Auth::id()) . ' withdrew their application.', '/company/applications?posting=' . $a['posting_id']);
    return ['message' => 'Application withdrawn.'];
}, $S);

// ---------------------------------------------------------------- interviews

$router->get('/student/interviews', function () use ($interviewRow) {
    $rows = Db::all("SELECT i.*, p.title, c.name company_name FROM interviews i JOIN applications a ON a.id = i.application_id
        JOIN postings p ON p.id = a.posting_id JOIN companies c ON c.id = p.company_id
        WHERE a.student_id = ? ORDER BY i.scheduled_at DESC", [Auth::id()]);
    return ['interviews' => array_map($interviewRow, $rows)];
}, $S);

$ownInterview = function (int $id): array {
    $i = Db::one("SELECT i.*, a.student_id, p.title, p.company_id, p.id posting_id FROM interviews i JOIN applications a ON a.id = i.application_id
        JOIN postings p ON p.id = a.posting_id WHERE i.id = ? AND a.student_id = ?", [$id, Auth::id()]);
    if (!$i) fail('Interview not found.', 404);
    return $i;
};

$router->post('/student/interviews/{id}/confirm', function ($p) use ($ownInterview) {
    $i = $ownInterview((int)$p['id']);
    if ($i['status'] !== 'scheduled') fail('This interview is no longer scheduled.', 409);
    Db::update('interviews', ['student_confirmed' => 1, 'updated_at' => now()], 'id = ?', [$i['id']]);
    Notify::company((int)$i['company_id'], 'interview', "Interview confirmed for \"{$i['title']}\"", Domain::studentName(Auth::id()) . ' confirmed attendance.', '/company/interviews');
    return ['message' => 'Attendance confirmed.'];
}, $S);

$router->post('/student/interviews/{id}/reschedule', function ($p) use ($ownInterview) {
    $i = $ownInterview((int)$p['id']);
    if ($i['status'] !== 'scheduled') fail('This interview is no longer scheduled.', 409);
    if ((int)$i['reschedule_count'] >= 1 || $i['reschedule_status'] !== 'none') fail('You can request a reschedule only once per interview.', 409);
    if (strtotime($i['scheduled_at'] . ' UTC') - time() < 24 * 3600) fail('Reschedule requests must be made at least 24 hours before the interview.', 409);
    $in = Http::input();
    $reason = str($in, 'reason', 1000, true, 'Reason');
    $slots = [];
    foreach (array_slice((array)($in['slots'] ?? []), 0, 3) as $s) {
        $utc = App\to_utc(is_string($s) ? $s : null);
        if (!$utc || strtotime($utc . ' UTC') <= time()) fail('Proposed times must be valid future dates.');
        $slots[] = iso($utc);
    }
    if (!$slots) fail('Propose at least one alternative time.');
    Db::update('interviews', ['reschedule_status' => 'requested', 'reschedule_reason' => $reason, 'reschedule_slots' => json_encode($slots),
        'reschedule_count' => (int)$i['reschedule_count'] + 1, 'updated_at' => now()], 'id = ?', [$i['id']]);
    Audit::log('reschedule_requested', 'interview', $i['id'], null, ['reason' => $reason]);
    Notify::company((int)$i['company_id'], 'interview', "Reschedule requested for \"{$i['title']}\"", Domain::studentName(Auth::id()) . " asked to reschedule: $reason", '/company/interviews');
    return ['message' => 'Reschedule request sent to the company.'];
}, $S);

// ---------------------------------------------------------------- offers

$router->get('/student/offers', function () use ($offerRow) {
    $rows = Db::all("SELECT o.*, p.title, p.id posting_id, c.name company_name FROM offers o JOIN applications a ON a.id = o.application_id
        JOIN postings p ON p.id = a.posting_id JOIN companies c ON c.id = p.company_id
        WHERE a.student_id = ? ORDER BY o.created_at DESC", [Auth::id()]);
    return ['offers' => array_map($offerRow, $rows)];
}, $S);

$ownOffer = function (int $id): array {
    $o = Db::one("SELECT o.*, a.student_id, a.posting_id, p.title, p.company_id FROM offers o JOIN applications a ON a.id = o.application_id
        JOIN postings p ON p.id = a.posting_id WHERE o.id = ? AND a.student_id = ?", [$id, Auth::id()]);
    if (!$o) fail('Offer not found.', 404);
    return $o;
};

/** Applications/offers that will close automatically when this offer is accepted. */
$sideEffects = function (array $offer): array {
    $open = "'" . implode("','", Workflow::OPEN_APPLICATION) . "'";
    return Db::all("SELECT a.id, a.status, p.title, c.name company_name FROM applications a JOIN postings p ON p.id = a.posting_id
        JOIN companies c ON c.id = p.company_id WHERE a.student_id = ? AND a.id <> ? AND a.status IN ($open)", [$offer['student_id'], $offer['application_id']]);
};

$router->get('/student/offers/{id}/accept-preview', function ($p) use ($ownOffer, $sideEffects) {
    $o = $ownOffer((int)$p['id']);
    return ['will_close' => array_map(fn($r) => ['id' => (int)$r['id'], 'status' => $r['status'], 'posting_title' => $r['title'], 'company_name' => $r['company_name']], $sideEffects($o))];
}, $S);

$router->post('/student/offers/{id}/accept', function ($p) use ($ownOffer, $sideEffects) {
    $o = $ownOffer((int)$p['id']);
    if (empty(Http::input()['agree'])) fail('Please confirm you accept the offer terms.');
    if ($o['status'] !== 'issued') fail('This offer can no longer be accepted.', 409);
    if (strtotime($o['acceptance_deadline'] . ' UTC') < time()) fail('The acceptance deadline has passed.', 409);
    if (Domain::liveInternship((int)$o['student_id'])) fail('You already have an active internship.', 409);

    $closed = Db::tx(function () use ($o, $sideEffects) {
        Db::update('offers', ['status' => 'accepted', 'responded_at' => now(), 'accept_ip' => client_ip(), 'updated_at' => now()], 'id = ?', [$o['id']]);
        Workflow::application((int)$o['application_id'], 'offer_accepted', 'Offer accepted');
        $intId = Db::insert('internships', [
            'offer_id' => $o['id'], 'application_id' => $o['application_id'], 'student_id' => $o['student_id'],
            'company_id' => $o['company_id'], 'posting_id' => $o['posting_id'], 'start_date' => $o['start_date'],
            'end_date' => $o['end_date'], 'status' => 'awaiting_mentor', 'created_at' => now(),
        ]);
        Db::insert('internship_status_history', ['internship_id' => $intId, 'from_status' => null, 'to_status' => 'awaiting_mentor',
            'reason' => 'Offer accepted', 'changed_by' => $o['student_id'], 'created_at' => now()]);

        // Every other open application closes; other pending offers are declined.
        $closed = [];
        foreach ($sideEffects($o) as $other) {
            if ($other['status'] === 'offer_issued') {
                Db::exec("UPDATE offers SET status = 'declined', response_reason = 'Accepted another offer', responded_at = ?, updated_at = ? WHERE application_id = ? AND status = 'issued'", [now(), now(), $other['id']]);
                Workflow::application((int)$other['id'], 'offer_declined', 'Accepted another offer');
            } else {
                Workflow::application((int)$other['id'], 'auto_closed', 'Student accepted another offer');
            }
            Db::exec("UPDATE interviews SET status = 'cancelled', cancel_reason = 'Student accepted another offer', updated_at = ? WHERE application_id = ? AND status = 'scheduled'", [now(), $other['id']]);
            $closed[] = $other;
        }
        return $closed;
    });

    Audit::log('offer_accepted', 'offer', $o['id'], null, ['ip' => client_ip()]);
    $name = Domain::studentName((int)$o['student_id']);
    Notify::company((int)$o['company_id'], 'offer', "$name accepted your offer for \"{$o['title']}\"", 'Assign a mentor to start onboarding.', '/company/mentors', true);
    Notify::role('admin', 'offer', "Offer accepted: $name", "$name accepted an offer for \"{$o['title']}\".", '/admin/internships');
    foreach ($closed as $c) {
        $cid = (int)Db::value("SELECT p.company_id FROM applications a JOIN postings p ON p.id = a.posting_id WHERE a.id = ?", [$c['id']]);
        Notify::company($cid, 'application', "An applicant is no longer available for \"{$c['title']}\"", "$name accepted another offer, so their application was closed.", '/company/applications');
    }
    Workflow::syncFilled((int)$o['posting_id']);
    foreach ($closed as $c) Workflow::syncFilled((int)Db::value("SELECT posting_id FROM applications WHERE id = ?", [$c['id']]));
    Notify::user((int)$o['student_id'], 'offer', 'Offer accepted. Congratulations!', 'The company will assign you a mentor next.', '/student/internship');
    return ['message' => 'Offer accepted. Congratulations!', 'closed' => count($closed)];
}, $S);

$router->post('/student/offers/{id}/decline', function ($p) use ($ownOffer) {
    $o = $ownOffer((int)$p['id']);
    if ($o['status'] !== 'issued') fail('This offer can no longer be declined.', 409);
    $reason = str(Http::input(), 'reason', 1000);
    Db::tx(function () use ($o, $reason) {
        Db::update('offers', ['status' => 'declined', 'response_reason' => $reason, 'responded_at' => now(), 'updated_at' => now()], 'id = ?', [$o['id']]);
        Workflow::application((int)$o['application_id'], 'offer_declined', $reason ?: 'Offer declined');
    });
    Audit::log('offer_declined', 'offer', $o['id'], null, ['reason' => $reason]);
    Notify::company((int)$o['company_id'], 'offer', "Offer declined for \"{$o['title']}\"", Domain::studentName(Auth::id()) . ' declined the offer. The seat is free for a waitlisted candidate.', '/company/offers', true);
    Workflow::syncFilled((int)$o['posting_id']);
    return ['message' => 'Offer declined.'];
}, $S);

// ---------------------------------------------------------------- my internship

$router->get('/student/internship', function () {
    $uid = Auth::id();
    $i = Db::one("SELECT i.*, p.title, c.name company_name, c.address, c.city, c.website, c.logo_file_id, d.name department,
            m.name mentor_name, m.email mentor_email, m.designation mentor_designation,
            b.name backup_name, b.email backup_email, o.stipend_amount, o.reporting_person, o.location
        FROM internships i JOIN postings p ON p.id = i.posting_id JOIN companies c ON c.id = i.company_id
        JOIN offers o ON o.id = i.offer_id LEFT JOIN departments d ON d.id = p.department_id
        LEFT JOIN staff m ON m.id = i.mentor_staff_id LEFT JOIN staff b ON b.id = i.backup_mentor_staff_id
        WHERE i.student_id = ? AND i.status <> 'cancelled' ORDER BY i.id DESC LIMIT 1", [$uid]);
    if (!$i) return ['internship' => null];
    $start = new DateTime($i['start_date']);
    $end = new DateTime($i['end_date']);
    $today = new DateTime(today());
    $total = max(1, (int)$start->diff($end)->days + 1);
    $elapsed = $today < $start ? 0 : min($total, (int)$start->diff($today)->days + 1);
    $hist = Db::all("SELECT from_status, to_status, reason, created_at FROM internship_status_history WHERE internship_id = ? ORDER BY id", [$i['id']]);
    return ['internship' => [
        'id' => (int)$i['id'], 'status' => $i['status'], 'title' => $i['title'], 'company_name' => $i['company_name'],
        'company_logo' => $i['logo_file_id'] ? (int)$i['logo_file_id'] : null, 'company_address' => trim(($i['address'] ?? '') . ', ' . ($i['city'] ?? ''), ', '),
        'website' => $i['website'], 'department' => $i['department'], 'start_date' => $i['start_date'], 'end_date' => $i['end_date'],
        'days_total' => $total, 'days_elapsed' => $elapsed, 'days_remaining' => max(0, $total - $elapsed),
        'stipend_amount' => $i['stipend_amount'] !== null ? (float)$i['stipend_amount'] : null,
        'reporting_person' => $i['reporting_person'], 'location' => $i['location'],
        'mentor' => $i['mentor_name'] ? ['name' => $i['mentor_name'], 'email' => $i['mentor_email'], 'designation' => $i['mentor_designation']] : null,
        'backup_mentor' => $i['backup_name'] ? ['name' => $i['backup_name'], 'email' => $i['backup_email']] : null,
        'history' => array_map(fn($h) => ['from' => $h['from_status'], 'to' => $h['to_status'], 'reason' => $h['reason'], 'at' => iso($h['created_at'])], $hist),
    ]];
}, $S);
