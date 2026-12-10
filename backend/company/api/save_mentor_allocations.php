<?php
require_once "../../api/sessions.php";
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Method not allowed', 405);
}

$db = (new Database())->getConnection();
$companyId = require_company_id($db);

$data = json_decode(file_get_contents("php://input"), true);
if (!isset($data['allocations']) || !is_array($data['allocations'])) {
    json_fail('Invalid data');
}

// Students accepted for each of this company's posts: "studentId-post" => true
$stmt = $db->prepare("
    SELECT DISTINCT sch.student_id, i.title
    FROM interview_schedule sch
    JOIN internship i ON sch.internship_id = i.Internship_Id
    WHERE LOWER(sch.status) = 'accepted' AND i.Company_Id = ?
");
$stmt->execute([$companyId]);
$accepted = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $accepted[$row['student_id'] . '-' . $row['title']] = true;
}

$stmt = $db->prepare("SELECT id FROM mentors WHERE company_id = ?");
$stmt->execute([$companyId]);
$companyMentors = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

$upsert = $db->prepare("
    INSERT INTO mentor_allocations (student_id, mentor_id, company_id, post, mail_sent)
    VALUES (?, ?, ?, ?, 0)
    ON DUPLICATE KEY UPDATE
        mail_sent = IF(mentor_id = VALUES(mentor_id), mail_sent, 0),
        mentor_id = VALUES(mentor_id)
");
$remove = $db->prepare("DELETE FROM mentor_allocations WHERE student_id = ? AND company_id = ? AND post = ?");

$saved = 0;
$skipped = [];
try {
    $db->beginTransaction();
    foreach ($data['allocations'] as $key => $mentorId) {
        // $key is "studentId-post"
        $parts = explode('-', (string)$key, 2);
        $studentId = intval($parts[0]);
        $post = $parts[1] ?? '';

        if (!$studentId || $post === '' || !isset($accepted[$studentId . '-' . $post])) {
            $skipped[] = $key; // not an accepted student of this company
            continue;
        }
        if ($mentorId === null || $mentorId === '' || (int)$mentorId === 0) {
            $remove->execute([$studentId, $companyId, $post]); // unallocate
            continue;
        }
        if (!in_array((int)$mentorId, $companyMentors, true)) {
            $skipped[] = $key; // mentor belongs to another company
            continue;
        }
        $upsert->execute([$studentId, (int)$mentorId, $companyId, $post]);
        $saved++;
    }
    $db->commit();
} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    json_fail('Failed to save allocations', 500);
}

echo json_encode(['success' => true, 'saved' => $saved, 'skipped' => $skipped]);
