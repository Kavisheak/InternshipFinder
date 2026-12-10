<?php
require_once "../../api/sessions.php";
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../config/mail.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Method not allowed', 405);
}

$db = (new Database())->getConnection();
$companyId = require_company_id($db);

if (MAIL_USERNAME === '' || MAIL_PASSWORD === '') {
    json_fail('Email is not configured on the server. Set MAIL_USERNAME and MAIL_PASSWORD in backend/.env.', 500);
}

$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

// Allocations not yet emailed, with student and mentor info.
// ma.post already holds the internship title, so no join on internship is needed.
$stmt = $db->prepare("
    SELECT
        ma.student_id, ma.mentor_id, ma.post,
        TRIM(CONCAT(COALESCE(s.fname, ''), ' ', COALESCE(s.lname, ''))) AS student_name,
        u.email AS student_email,
        m.name AS mentor_name, m.email AS mentor_email
    FROM mentor_allocations ma
    JOIN student s ON ma.student_id = s.Student_Id
    JOIN users u ON s.User_Id = u.User_Id
    JOIN mentors m ON ma.mentor_id = m.id AND m.company_id = ma.company_id
    WHERE ma.company_id = ? AND ma.mail_sent = 0
");
$stmt->execute([$companyId]);
$allocs = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$allocs) {
    echo json_encode([
        'success' => true,
        'mentors_emailed' => 0,
        'students_emailed' => 0,
        'message' => 'No new allocations to email.'
    ]);
    exit;
}

// Group students by mentor and internship
$mentorMap = [];
foreach ($allocs as $row) {
    $mentorMap[$row['mentor_id']]['mentor_name'] = $row['mentor_name'];
    $mentorMap[$row['mentor_id']]['mentor_email'] = $row['mentor_email'];
    $mentorMap[$row['mentor_id']]['internships'][$row['post']][] = [
        'name' => $row['student_name'],
        'email' => $row['student_email']
    ];
}

$stmtCompany = $db->prepare("SELECT c.company_name, u.email FROM company c JOIN users u ON u.User_Id = c.User_Id WHERE c.Com_Id = ?");
$stmtCompany->execute([$companyId]);
$company = $stmtCompany->fetch(PDO::FETCH_ASSOC) ?: [];
$companyName = !empty($company['company_name']) ? $company['company_name'] : 'InternSpark';
$companyEmail = $company['email'] ?? '';

$mail = new PHPMailer(true);
$mail->isSMTP();
$mail->Host = 'smtp.gmail.com';
$mail->SMTPAuth = true;
$mail->Username = MAIL_USERNAME;
$mail->Password = MAIL_PASSWORD;
$mail->SMTPSecure = 'tls';
$mail->Port = 587;
$mail->CharSet = 'UTF-8';
// Gmail only sends as the authenticated account; replies go to the company.
$mail->setFrom(MAIL_USERNAME, $companyName);
if ($companyEmail && filter_var($companyEmail, FILTER_VALIDATE_EMAIL)) {
    $mail->addReplyTo($companyEmail, $companyName);
}
$mail->isHTML(true);

$mentorSuccess = 0;
$studentSuccess = 0;
$errors = [];

foreach ($mentorMap as $info) {
    try {
        $mail->clearAddresses();
        $mail->addAddress($info['mentor_email'], $info['mentor_name']);
        $mail->Subject = "Your Allocated Students";
        $body = "Dear {$h($info['mentor_name'])},<br><br>You have been allocated the following students for each internship:<br>";
        foreach ($info['internships'] as $internshipTitle => $students) {
            $body .= "<b>{$h($internshipTitle)}</b><ul>";
            foreach ($students as $stu) {
                $body .= "<li>{$h($stu['name'])} ({$h($stu['email'])})</li>";
            }
            $body .= "</ul>";
        }
        $body .= "<br>Regards,<br>{$h($companyName)}";
        $mail->Body = $body;
        $mail->send();
        $mentorSuccess++;
    } catch (Exception $e) {
        $errors[] = "Mentor {$info['mentor_email']}: " . $mail->ErrorInfo;
    }
}

$markSent = $db->prepare("UPDATE mentor_allocations SET mail_sent = 1 WHERE student_id = ? AND mentor_id = ? AND company_id = ? AND post = ?");
foreach ($allocs as $row) {
    try {
        $mail->clearAddresses();
        $mail->addAddress($row['student_email'], $row['student_name']);
        $mail->Subject = "Your Mentor Allocation";
        $mail->Body = "Dear {$h($row['student_name'])},<br><br>
        You have been selected for the internship <b>{$h($row['post'])}</b>.<br>
        Your mentor is <b>{$h($row['mentor_name'])}</b> ({$h($row['mentor_email'])}).<br>
        Best wishes for your internship!<br><br>Regards,<br>{$h($companyName)}";
        $mail->send();
        $studentSuccess++;
        $markSent->execute([$row['student_id'], $row['mentor_id'], $companyId, $row['post']]);
    } catch (Exception $e) {
        $errors[] = "Student {$row['student_email']}: " . $mail->ErrorInfo;
    }
}

if ($errors) {
    error_log("Mentor allocation mail errors: " . implode(' | ', $errors));
}

echo json_encode([
    'success' => $studentSuccess > 0 || $mentorSuccess > 0,
    'mentors_emailed' => $mentorSuccess,
    'students_emailed' => $studentSuccess,
    'failed' => count($errors),
    'message' => $errors ? 'Some emails could not be sent. Check the server error log.' : 'Emails sent.'
]);
