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

foreach ([
    'moderate_postings' => '0', 'max_active_applications' => '10', 'offer_acceptance_days' => '7',
] as $k => $v) {
    $pdo->prepare("INSERT INTO settings (`key`, `value`, updated_at) VALUES (?, ?, ?)")->execute([$k, $v, $now]);
}

echo "Seeded demo data. All demo accounts use password: " . DEMO_PASSWORD . "\n";
echo "  admin@internfinder.local (admin)\n  hr@techlabs.local (company, verified)\n  hr@novaanalytics.local (company, pending)\n";
echo "  student@internfinder.local (student, complete profile)\n  student2@internfinder.local (student, incomplete profile)\n";
