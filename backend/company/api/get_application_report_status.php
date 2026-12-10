<?php
require_once __DIR__ . '/../../api/sessions.php';
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../models/Report.php';

header('Content-Type: application/json');

$db = (new Database())->getConnection();
$companyId = require_company_id($db);

$applicationId = intval($_GET['application_id'] ?? 0);
if (!$applicationId) {
    json_fail('Missing application_id');
}

// Resolve the student from an application that belongs to this company
$stmt = $db->prepare("SELECT a.Student_Id FROM application a JOIN internship i ON a.Internship_Id = i.Internship_Id WHERE a.Application_Id = ? AND i.Company_Id = ?");
$stmt->execute([$applicationId, $companyId]);
$studentId = $stmt->fetchColumn();
if (!$studentId) {
    json_fail('Application not found', 404);
}

$report = new Report($db);
echo json_encode(['success' => true, 'alreadyReported' => (bool)$report->alreadyReported($companyId, $studentId)]);
