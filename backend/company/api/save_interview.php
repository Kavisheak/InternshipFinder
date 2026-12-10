<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Interview.php';
require_once __DIR__ . '/../../api/sessions.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Invalid request', 405);
}

$db = (new Database())->getConnection();
$companyId = require_company_id($db);

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$applicationId = intval($data['candidate']['Application_Id'] ?? 0);
$type = $data['type'] ?? '';
$date = $data['date'] ?? '';
$time = $data['time'] ?? '';
$meetingLink = trim($data['meetingLink'] ?? '') ?: null;
$location = trim($data['location'] ?? '') ?: null;

if (!$applicationId || !in_array($type, ['online', 'onsite'], true)) {
    json_fail('Missing or invalid interview details');
}
$dt = DateTime::createFromFormat('Y-m-d H:i', "$date " . substr($time, 0, 5));
if (!$dt) {
    json_fail('Invalid interview date or time');
}
if ($dt < new DateTime()) {
    json_fail('Interview date and time must be in the future');
}
if ($type === 'online' && !$meetingLink) {
    json_fail('Meeting link is required for online interviews');
}
if ($type === 'onsite' && !$location) {
    json_fail('Location is required for onsite interviews');
}

// Load the application from the DB: it must belong to this company and be shortlisted.
// Student and internship ids come from here, not from the request.
$stmt = $db->prepare("
    SELECT a.Application_Id, a.Student_Id, a.Internship_Id, a.status,
           s.fname, s.lname, c.company_name, i.title
    FROM application a
    JOIN internship i ON a.Internship_Id = i.Internship_Id
    JOIN company c ON i.Company_Id = c.Com_Id
    JOIN student s ON a.Student_Id = s.Student_Id
    WHERE a.Application_Id = ? AND i.Company_Id = ?
");
$stmt->execute([$applicationId, $companyId]);
$info = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$info) {
    json_fail('Application not found', 404);
}
if (strcasecmp($info['status'], 'Shortlisted') !== 0) {
    json_fail('Only shortlisted candidates can be scheduled for an interview');
}

$interview = new Interview($db);

// Was there already an interview (i.e. this is a reschedule)?
$stmtCheck = $db->prepare("SELECT id FROM interview_schedule WHERE application_id = ?");
$stmtCheck->execute([$applicationId]);
$existingInterviewId = $stmtCheck->fetchColumn();

$pendingRequestId = false;
if ($existingInterviewId) {
    $stmtReq = $db->prepare("SELECT id FROM reschedule_requests WHERE interview_id = ? AND status = 'pending' ORDER BY requested_at DESC LIMIT 1");
    $stmtReq->execute([$existingInterviewId]);
    $pendingRequestId = $stmtReq->fetchColumn();
}

$success = $interview->upsertInterview(
    $applicationId,
    $info['Student_Id'],
    $companyId,
    $info['Internship_Id'],
    $type,
    $date,
    $dt->format('H:i:s'),
    $meetingLink,
    $location
);

if (!$success) {
    json_fail('Failed to schedule/update interview', 500);
}

require_once __DIR__ . '/../../students/models/StudentNotification.php';
$notif = new StudentNotification($db);
$studentName = trim($info['fname'] . " " . $info['lname']);

if ($existingInterviewId) {
    if ($pendingRequestId) {
        // Rescheduling answers the student's pending request
        $interview->updateRescheduleStatus($pendingRequestId, 'accepted');
        $notif->notifyRescheduleAccepted($info['Student_Id'], $studentName, $info['title'], $info['company_name'], $date, $time);
    } else {
        $notif->notifyInterviewReschedule($info['Student_Id'], $studentName, $info['title'], $info['company_name'], $date, $time);
    }
} else {
    $notif->notifyInterviewSchedule($info['Student_Id'], $studentName, $info['title'], $info['company_name'], $date, $time);
}

echo json_encode(['success' => true, 'message' => 'Interview scheduled/updated successfully']);
