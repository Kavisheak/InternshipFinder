<?php
declare(strict_types=1);

/*
 * Demo data for local development. Included by migrate.php --seed.
 * Every demo account uses the password below. Change or remove them before going live.
 */

/** @var PDO $pdo */
const DEMO_PASSWORD = 'Password123';

$now = gmdate('Y-m-d H:i:s');
$today = (new DateTime('now', new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
$d = fn(string $mod) => (new DateTime($today))->modify($mod)->format('Y-m-d');

if ((int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() > 0) {
    echo "Seed skipped: users already exist (use --fresh --seed to reset).\n";
    return;
}

$ins = function (string $table, array $row) use ($pdo): int {
    $cols = array_keys($row);
    $st = $pdo->prepare("INSERT INTO `$table` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")");
    $st->execute(array_values($row));
    return (int)$pdo->lastInsertId();
};
$hash = password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT);
$mkUser = fn(string $email, string $role, string $name) => $ins('users', [
    'email' => $email, 'password_hash' => $hash, 'role' => $role, 'name' => $name,
    'status' => 'active', 'email_verified_at' => $now, 'created_at' => $now,
]);

// --- accounts
$admin = $mkUser('admin@internfinder.local', 'admin', 'Platform Admin');
$hr = $mkUser('hr@techlabs.local', 'company', 'Nimali Perera');
$hrPending = $mkUser('hr@novaanalytics.local', 'company', 'Kasun Silva');
$stu = $mkUser('student@internfinder.local', 'student', 'Amaya Fernando');
$stu2 = $mkUser('student2@internfinder.local', 'student', 'Ravindu Jayasinghe');

// --- a small valid PDF used as the demo CV
$storage = dirname(__DIR__) . '/storage/uploads/seed';
if (!is_dir($storage)) mkdir($storage, 0750, true);
$pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
    . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 144]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n"
    . "4 0 obj<</Length 55>>stream\nBT /F1 18 Tf 40 70 Td (Demo CV - Amaya Fernando) Tj ET\nendstream endobj\n"
    . "5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
file_put_contents("$storage/demo-cv.pdf", $pdf);
$cv = $ins('files', ['owner_user_id' => $stu, 'purpose' => 'cv', 'original_name' => 'Amaya-Fernando-CV.pdf',
    'stored_name' => 'seed/demo-cv.pdf', 'mime' => 'application/pdf', 'size' => strlen($pdf), 'created_at' => $now]);

$ins('student_profiles', [
    'user_id' => $stu, 'first_name' => 'Amaya', 'last_name' => 'Fernando', 'phone' => '+94 77 123 4567',
    'university' => 'Uva Wellassa University', 'degree' => 'BSc Computer Science & Technology', 'year_of_study' => 3,
    'gpa' => 3.45, 'skills' => json_encode(['React', 'JavaScript', 'PHP', 'MySQL', 'Git']),
    'bio' => 'Third-year CS student who enjoys building web apps.', 'github' => 'https://github.com/amaya-demo',
    'linkedin' => 'https://linkedin.com/in/amaya-demo', 'cv_file_id' => $cv, 'updated_at' => $now,
]);
$ins('student_profiles', [
    'user_id' => $stu2, 'first_name' => 'Ravindu', 'last_name' => 'Jayasinghe',
    'university' => 'Uva Wellassa University', 'degree' => 'BSc Computer Science & Technology', 'year_of_study' => 2,
    'skills' => json_encode(['Python']), 'updated_at' => $now,
]);

// --- companies
$tech = $ins('companies', [
    'owner_user_id' => $hr, 'name' => 'TechLabs Lanka', 'registration_no' => 'PV-00123', 'industry' => 'Software',
    'company_size' => '51-200', 'city' => 'Colombo', 'address' => '42 Galle Road, Colombo 03', 'website' => 'https://techlabs.example',
    'about' => 'We build cloud products for South Asian businesses.', 'status' => 'verified', 'verified_at' => $now, 'created_at' => $now,
]);
$ins('companies', [
    'owner_user_id' => $hrPending, 'name' => 'Nova Analytics', 'registration_no' => 'PV-00456', 'industry' => 'Data & AI',
    'city' => 'Kandy', 'about' => 'Analytics consultancy.', 'status' => 'pending', 'created_at' => $now,
]);

$eng = $ins('departments', ['company_id' => $tech, 'name' => 'Engineering', 'created_at' => $now]);
$qa = $ins('departments', ['company_id' => $tech, 'name' => 'Quality Assurance', 'created_at' => $now]);
$ins('departments', ['company_id' => $tech, 'name' => 'Data', 'created_at' => $now]);

foreach ([
    ['Dilan Wickramasinghe', 'dilan@techlabs.local', 'Senior Software Engineer', $eng, ['React', 'JavaScript', 'Node.js'], 3, 'available'],
    ['Sachini Gunawardena', 'sachini@techlabs.local', 'Tech Lead', $eng, ['PHP', 'MySQL', 'Laravel'], 2, 'available'],
    ['Tharindu Bandara', 'tharindu@techlabs.local', 'QA Lead', $qa, ['Selenium', 'Testing'], 3, 'on_leave'],
] as [$n, $e, $des, $dept, $sk, $cap, $av]) {
    $ins('staff', ['company_id' => $tech, 'name' => $n, 'email' => $e, 'designation' => $des, 'department_id' => $dept,
        'skills' => json_encode($sk), 'can_mentor' => 1, 'max_interns' => $cap, 'availability' => $av, 'created_at' => $now]);
}

// --- postings
$posting = fn(array $p) => $ins('postings', $p + [
    'company_id' => $tech, 'status' => 'published', 'published_at' => $now, 'created_at' => $now, 'created_by' => $hr,
    'seats' => 2, 'mode' => 'hybrid', 'location' => 'Colombo', 'duration_weeks' => 12, 'working_hours' => '9:00 - 17:00',
]);
$posting(['title' => 'Frontend Developer Intern', 'department_id' => $eng,
    'description' => 'Build product UI with React and Tailwind alongside our web team.',
    'responsibilities' => "Implement UI components\nWrite unit tests\nJoin code reviews",
    'required_skills' => json_encode(['React', 'JavaScript']), 'preferred_skills' => json_encode(['Tailwind']),
    'eligibility_min_year' => 2, 'eligibility_min_gpa' => 2.75, 'stipend_amount' => 40000,
    'deadline' => $d('+14 days'), 'start_date' => $d('+30 days'),
    'screening_questions' => json_encode(['Share a link to a project you built with React.'])]);
$posting(['title' => 'Backend (PHP) Intern', 'department_id' => $eng, 'seats' => 1, 'mode' => 'onsite',
    'description' => 'Work on REST APIs in PHP and MySQL.', 'required_skills' => json_encode(['PHP', 'MySQL']),
    'stipend_amount' => 35000, 'deadline' => $d('+10 days'), 'start_date' => $d('+21 days')]);
$posting(['title' => 'QA Automation Intern', 'department_id' => $qa, 'mode' => 'remote',
    'description' => 'Automate regression tests with Selenium.', 'required_skills' => json_encode(['Testing']),
    'stipend_amount' => null, 'deadline' => $d('+20 days'), 'start_date' => $d('+35 days')]);
$posting(['title' => 'Data Analyst Intern (draft)', 'status' => 'draft', 'published_at' => null,
    'description' => 'Draft posting.', 'required_skills' => json_encode(['SQL', 'Excel']),
    'deadline' => $d('+25 days'), 'start_date' => $d('+40 days')]);

// --- mentor logins (staff linked to user accounts with role "mentor")
$staffId = fn(string $email) => (int)$pdo->query("SELECT id FROM staff WHERE email = " . $pdo->quote($email))->fetchColumn();
$dilan = $staffId('dilan@techlabs.local');
$sachini = $staffId('sachini@techlabs.local');
foreach ([[$dilan, 'dilan@techlabs.local', 'Dilan Wickramasinghe'], [$sachini, 'sachini@techlabs.local', 'Sachini Gunawardena']] as [$sid, $e, $n]) {
    $uid = $mkUser($e, 'mentor', $n);
    $pdo->prepare("UPDATE staff SET user_id = ? WHERE id = ?")->execute([$uid, $sid]);
}

// --- company holidays (one in the past inside the running internship, one upcoming)
$weekday = function (string $date, int $dir = 1) {
    $x = new DateTime($date);
    while ((int)$x->format('N') >= 6) $x->modify(($dir > 0 ? '+' : '-') . '1 day');
    return $x->format('Y-m-d');
};
$pastHoliday = $weekday($d('-17 days'));
$ins('company_holidays', ['company_id' => $tech, 'holiday_date' => $pastHoliday, 'name' => 'Poya Day', 'created_at' => $now]);
$ins('company_holidays', ['company_id' => $tech, 'holiday_date' => $weekday($d('+12 days')), 'name' => 'Company Foundation Day', 'created_at' => $now]);

// --- two interns already working, so the mentor, attendance, task and certificate screens have data
$workingDays = function (string $from, string $to) use ($pastHoliday) {
    $out = [];
    for ($x = new DateTime($from); $x->format('Y-m-d') <= $to; $x->modify('+1 day')) {
        $k = $x->format('Y-m-d');
        if ((int)$x->format('N') < 6 && $k !== $pastHoliday) $out[] = $k;
    }
    return $out;
};
$mkIntern = function (string $email, string $first, string $last, int $postingId, int $mentor, string $start, string $end, string $status)
    use ($ins, $mkUser, $now, $hr, $tech) {
    $u = $mkUser($email, 'student', "$first $last");
    $ins('student_profiles', ['user_id' => $u, 'first_name' => $first, 'last_name' => $last, 'university' => 'University of Moratuwa',
        'degree' => 'BSc Information Technology', 'year_of_study' => 3, 'gpa' => 3.2, 'skills' => json_encode(['PHP', 'MySQL', 'Testing']), 'updated_at' => $now]);
    $app = $ins('applications', ['posting_id' => $postingId, 'student_id' => $u, 'status' => 'offer_accepted', 'created_at' => $now]);
    $offer = $ins('offers', ['application_id' => $app, 'start_date' => $start, 'end_date' => $end, 'stipend_amount' => 35000, 'reporting_person' => 'Nimali Perera',
        'location' => 'Colombo', 'acceptance_deadline' => $now, 'status' => 'accepted', 'responded_at' => $now, 'created_by' => $hr, 'created_at' => $now]);
    $iid = $ins('internships', ['offer_id' => $offer, 'application_id' => $app, 'student_id' => $u, 'company_id' => $tech, 'posting_id' => $postingId,
        'mentor_staff_id' => $mentor, 'start_date' => $start, 'end_date' => $end, 'status' => $status, 'created_at' => $now,
        'mid_eval_notified' => 1, 'final_eval_notified' => $status === 'pending_completion' ? 1 : 0, 'start_confirmed_at' => $now]);
    $ins('mentor_assignments', ['internship_id' => $iid, 'staff_id' => $mentor, 'assigned_by' => $hr, 'created_at' => $now]);
    foreach ([['awaiting_mentor', 'Offer accepted'], ['active', 'Mentor assigned']] as [$st, $why]) {
        $ins('internship_status_history', ['internship_id' => $iid, 'from_status' => null, 'to_status' => $st, 'reason' => $why, 'changed_by' => $hr, 'created_at' => $now]);
    }
    if ($status === 'pending_completion') $ins('internship_status_history', ['internship_id' => $iid, 'from_status' => 'active', 'to_status' => 'pending_completion', 'reason' => 'End date reached', 'created_at' => $now]);
    return [$u, $iid];
};
$sachiniUser = (int)$pdo->query("SELECT user_id FROM staff WHERE id = $sachini")->fetchColumn();
$dilanUser = (int)$pdo->query("SELECT user_id FROM staff WHERE id = $dilan")->fetchColumn();
$fill = function (int $iid, int $mentorUser, array $days, bool $everything) use ($ins, $now, $today) {
    $titles = ['Set up the local development environment', 'Read the API style guide', 'Build the login endpoint', 'Write unit tests for the auth module',
        'Document the leave API', 'Fix pagination bug in reports', 'Pair-review a pull request', 'Add input validation to the profile form',
        'Research caching options', 'Weekly demo to the team'];
    $cats = ['learning', 'learning', 'development', 'development', 'documentation', 'development', 'review', 'development', 'research', 'meeting'];
    $n = 0;
    foreach ($days as $k => $day) {
        if ($day >= $today) break;
        $absent = !$everything && $k % 11 === 7;
        $late = !$everything && $k % 9 === 4;
        if (!$absent) {
            $ins('attendance', ['internship_id' => $iid, 'att_date' => $day, 'status' => $late ? 'late' : 'present', 'check_in_at' => "$day 03:" . ($late ? '55' : '20') . ':00',
                'check_out_at' => "$day 11:40:00", 'source' => 'checkin', 'created_at' => $now]);
            $missingLog = !$everything && $k % 7 === 5;
            if (!$missingLog) {
                $recent = $k >= count(array_filter($days, fn($x) => $x < $today)) - 2;
                $ins('daily_logs', ['internship_id' => $iid, 'log_date' => $day, 'entries' => json_encode([['task_id' => null, 'description' => 'Worked on assigned tasks and stand-up', 'hours' => 7.5]]),
                    'summary' => 'Worked on the planned tasks, attended stand-up and noted questions for my mentor.', 'learnings' => 'Learned more about the codebase conventions.',
                    'plan_tomorrow' => 'Continue with the next task.', 'total_hours' => 7.5, 'status' => $recent ? 'submitted' : 'approved', 'submitted_at' => "$day 12:00:00",
                    'reviewed_by' => $recent ? null : $mentorUser, 'reviewed_at' => $recent ? null : "$day 13:00:00", 'created_at' => $now]);
            }
        }
        if ($k % 3 === 0) {
            $t = $titles[$n % count($titles)];
            $due = $days[min($k + 2, count($days) - 1)];
            $done = $everything || $due < $today;
            $status = $done ? ($n % 4 === 3 && !$everything ? 'submitted' : 'approved') : ($day <= $today ? 'in_progress' : 'scheduled');
            $ins('tasks', ['internship_id' => $iid, 'created_by' => $mentorUser, 'title' => $t, 'description' => "Complete: $t.", 'category' => $cats[$n % count($cats)],
                'priority' => ['medium', 'high', 'low'][$n % 3], 'scheduled_date' => $day, 'due_date' => $due, 'est_hours' => 6, 'mandatory' => 1,
                'submission_type' => 'text', 'status' => $status, 'submission_text' => $done ? 'Done — see the merged pull request.' : null,
                'submitted_at' => $done ? "$due 10:00:00" : null, 'rating' => $status === 'approved' ? 4 + ($n % 2) : null,
                'review_comment' => $status === 'approved' ? 'Good work.' : null, 'reviewed_by' => $status === 'approved' ? $mentorUser : null,
                'reviewed_at' => $status === 'approved' ? "$due 12:00:00" : null, 'created_at' => $now]);
            $n++;
        }
    }
};

// Nethmi: started 6 weeks ago on the Backend posting, mentor Sachini (mid-term evaluation is open).
$start = (new DateTime($d('-42 days')))->modify('monday this week')->format('Y-m-d');
$end = (new DateTime($start))->modify('+11 weeks +4 days')->format('Y-m-d');
[$nethmi, $nethmiInt] = $mkIntern('intern@internfinder.local', 'Nethmi', 'Perera', 2, $sachini, $start, $end, 'active');
$days = $workingDays($start, $end);
$fill($nethmiInt, $sachiniUser, $days, false);
// a few upcoming tasks for this week
foreach ([['Build the leave request endpoint', 0, 2, 'high'], ['Write API docs for leave', 1, 3, 'medium']] as [$t, $s0, $s1, $pri]) {
    $fut = array_values(array_filter($days, fn($x) => $x >= $today));
    if (count($fut) > $s1) $ins('tasks', ['internship_id' => $nethmiInt, 'created_by' => $sachiniUser, 'title' => $t, 'description' => $t . '.', 'category' => 'development',
        'priority' => $pri, 'scheduled_date' => $fut[$s0], 'due_date' => $fut[$s1], 'est_hours' => 5, 'mandatory' => 1, 'submission_type' => 'link',
        'status' => 'scheduled', 'acceptance_criteria' => 'Endpoint works, has tests, and is reviewed.', 'created_at' => $now]);
}
$ins('feedback_notes', ['internship_id' => $nethmiInt, 'author_id' => $sachiniUser, 'kind' => 'weekly', 'week_start' => (new DateTime($d('-7 days')))->modify('monday this week')->format('Y-m-d'),
    'strengths' => 'Quick learner, writes clean code.', 'improvements' => 'Ask for help earlier when blocked.', 'goals' => 'Finish the auth module tests.', 'shared' => 1, 'created_at' => $now]);
$ins('leave_requests', ['internship_id' => $nethmiInt, 'type' => 'academic', 'from_date' => $fut[min(3, count($fut) - 1)] ?? $today, 'to_date' => $fut[min(3, count($fut) - 1)] ?? $today,
    'half_day' => 0, 'days' => 1, 'reason' => 'University exam.', 'status' => 'pending', 'created_at' => $now]);

// Kavindu: finished yesterday on the QA posting, mentor Dilan, everything submitted and approved -> ready for completion and a certificate.
$end2 = $weekday($d('-1 day'), -1);
$start2 = (new DateTime($end2))->modify('-11 weeks -4 days')->format('Y-m-d');
[$kavindu, $kavInt] = $mkIntern('intern2@internfinder.local', 'Kavindu', 'Rajapaksha', 3, $dilan, $start2, $end2, 'pending_completion');
$fill($kavInt, $dilanUser, $workingDays($start2, $end2), true);
$scores = fn(int $base) => json_encode(array_map(fn($c, $k) => ['criterion' => $c, 'score' => min(5, $base + ($k % 2)), 'comment' => 'Consistently good.'],
    ['Technical skills', 'Problem solving', 'Communication', 'Teamwork', 'Punctuality', 'Initiative', 'Professionalism', 'Learning growth'], range(0, 7)));
foreach ([['mentor_mid', 4, $dilanUser], ['mentor_final', 4, $dilanUser], ['self_mid', 4, $kavindu], ['self_final', 4, $kavindu]] as [$type, $b, $author]) {
    $isM = str_starts_with($type, 'mentor');
    $ins('evaluations', ['internship_id' => $kavInt, 'type' => $type, 'author_id' => $author, 'scores' => $scores($b), 'overall_comment' => 'Strong internship overall.',
        'recommendation' => $isM ? 'pass_distinction' : null, 'average' => 4.5, 'status' => $isM ? 'approved' : 'submitted', 'submitted_at' => $now,
        'approved_at' => $isM ? $now : null, 'approved_by' => $isM ? $hr : null, 'metrics' => '{}', 'created_at' => $now]);
}
file_put_contents("$storage/final-report.pdf", str_replace('Demo CV - Amaya Fernando', 'Final report - Kavindu R.', $pdf));
$rep = $ins('files', ['owner_user_id' => $kavindu, 'purpose' => 'final_report', 'original_name' => 'Kavindu-Final-Report.pdf',
    'stored_name' => 'seed/final-report.pdf', 'mime' => 'application/pdf', 'size' => strlen($pdf), 'created_at' => $now]);
$ins('internship_files', ['file_id' => $rep, 'internship_id' => $kavInt, 'created_at' => $now]);
$ins('final_reports', ['internship_id' => $kavInt, 'file_id' => $rep, 'status' => 'approved', 'rating' => 5, 'review_comment' => 'Excellent report.',
    'reviewed_by' => $dilanUser, 'reviewed_at' => $now, 'submitted_at' => $now, 'created_at' => $now]);
$ins('student_surveys', ['internship_id' => $kavInt, 'company_rating' => 5, 'mentor_rating' => 5, 'learning_rating' => 4, 'would_recommend' => 1,
    'comments' => 'Great team.', 'created_at' => $now]);

// ---- Phase 3: messages, a dispute, announcements
$ago = fn(string $rel) => gmdate('Y-m-d H:i:s', strtotime($rel));
$msgs = [
    ['mentor', $nethmi, 'student', 'Hi Sachini, I pushed the leave endpoint to my branch. Could you take a look when you have time?', '-2 days'],
    ['mentor', $sachiniUser, 'mentor', 'Thanks Nethmi! Looks good overall. Please add validation for overlapping dates before you submit.', '-2 days +1 hour'],
    ['mentor', $nethmi, 'student', 'Done, I added the overlap check and two tests.', '-1 day'],
    ['mentor', $sachiniUser, 'mentor', 'Great. Let us go through the evaluation form together on Friday.', '-3 hours'],
    ['hr', $hr, 'company', 'Hi Nethmi, please remember to upload your university letter in the onboarding tab.', '-5 days'],
];
$last = ['mentor' => 0, 'hr' => 0];
foreach ($msgs as [$thread, $from, $role, $body, $when]) {
    $last[$thread] = $ins('messages', ['internship_id' => $nethmiInt, 'thread' => $thread, 'sender_id' => $from, 'sender_role' => $role, 'body' => $body, 'created_at' => $ago($when)]);
}
foreach ([[$nethmiInt, 'mentor', $nethmi, $last['mentor'] - 1], [$nethmiInt, 'mentor', $sachiniUser, $last['mentor']], [$nethmiInt, 'hr', $nethmi, $last['hr']], [$nethmiInt, 'hr', $hr, $last['hr']]] as [$iid, $th, $uid, $rid]) {
    $ins('message_reads', ['internship_id' => $iid, 'thread' => $th, 'user_id' => $uid, 'last_read_id' => $rid]);
}
// An attendance day recorded as absent that Nethmi disputes (open, waiting for HR).
$absent = null;
foreach (array_reverse($days) as $day) {
    if ($day >= $d('-1 day')) continue;
    $st = $pdo->prepare("SELECT status FROM attendance WHERE internship_id = ? AND att_date = ?");
    $st->execute([$nethmiInt, $day]);
    $row = $st->fetchColumn();
    if ($row === false || $row === 'absent') { $absent = $day; break; }
}
if ($absent) {
    $case = $ins('cases', ['kind' => 'dispute', 'category' => 'attendance', 'internship_id' => $nethmiInt, 'company_id' => $tech, 'subject_date' => $absent,
        'raised_by' => $nethmi, 'raised_role' => 'student', 'title' => 'Attendance dispute for ' . date('j M Y', strtotime($absent)),
        'description' => 'I was at the office this day but the check-in failed because the site was down in the morning. My mentor saw me at stand-up.',
        'status' => 'open', 'handler' => 'company', 'respond_by' => $d('+5 days'), 'created_at' => $ago('-1 day')]);
    $ins('case_events', ['case_id' => $case, 'user_id' => $nethmi, 'role' => 'student', 'type' => 'status', 'body' => 'Dispute raised.', 'created_at' => $ago('-1 day')]);
}
$ins('announcements', ['scope' => 'platform', 'audience' => 'all', 'title' => 'Welcome to the new InternFinder',
    'body' => 'Messages, disputes and reports are now available. Use Messages in the side menu to talk to your mentor or HR.', 'level' => 'info',
    'starts_at' => $ago('-1 day'), 'expires_at' => $ago('+30 days'), 'delivered' => 1, 'recipients' => 0, 'created_by' => $admin, 'created_at' => $ago('-1 day')]);
$ins('announcements', ['scope' => 'company', 'company_id' => $tech, 'audience' => 'interns', 'title' => 'Office closed on Company Foundation Day',
    'body' => 'The office is closed on Company Foundation Day. No check-in or daily log is needed that day.', 'level' => 'important',
    'starts_at' => $ago('-2 hours'), 'expires_at' => null, 'delivered' => 1, 'recipients' => 1, 'created_by' => $hr, 'created_at' => $ago('-2 hours')]);

foreach ([
    'moderate_postings' => '0', 'max_active_applications' => '10', 'offer_acceptance_days' => '7',
] as $k => $v) {
    $pdo->prepare("INSERT INTO settings (`key`, `value`, updated_at) VALUES (?, ?, ?)")->execute([$k, $v, $now]);
}

echo "Seeded demo data. All demo accounts use password: " . DEMO_PASSWORD . "\n";
echo "  admin@internfinder.local (admin)\n  hr@techlabs.local (company, verified)\n  hr@novaanalytics.local (company, pending)\n";
echo "  student@internfinder.local (student, complete profile)\n  student2@internfinder.local (student, incomplete profile)\n";
echo "  intern@internfinder.local (student, active internship)\n  intern2@internfinder.local (student, internship ended - ready to complete)\n";
echo "  sachini@techlabs.local, dilan@techlabs.local (mentors)\n";
