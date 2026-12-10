<?php
require_once "../../api/sessions.php";
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';

header('Content-Type: application/json');

$db = (new Database())->getConnection();
$companyId = require_company_id($db);

// Students whose interview was marked "accepted" for one of this company's internships
$stmt = $db->prepare("
    SELECT DISTINCT
        sch.student_id AS id,
        TRIM(CONCAT(COALESCE(s.fname, ''), ' ', COALESCE(s.lname, ''))) AS name,
        u.email AS email,
        i.title AS post,
        sch.internship_id,
        sch.status
    FROM interview_schedule sch
    JOIN student s ON sch.student_id = s.Student_Id
    JOIN users u ON s.User_Id = u.User_Id
    JOIN internship i ON sch.internship_id = i.Internship_Id
    WHERE LOWER(sch.status) = 'accepted'
      AND i.Company_Id = ?
    ORDER BY i.title, name
");
$stmt->execute([$companyId]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$skillStmt = $db->prepare("SELECT skill_name FROM skill WHERE Student_Id = ?");
foreach ($students as &$student) {
    $skillStmt->execute([$student['id']]);
    $student['skills'] = array_column($skillStmt->fetchAll(PDO::FETCH_ASSOC), 'skill_name');
}
unset($student);

echo json_encode($students);
