<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Interview.php';
require_once __DIR__ . '/../../api/sessions.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = (new Database())->getConnection();
$companyId = require_company_id($db);
$interviewModel = new Interview($db);

$interviewId = intval($_GET['interview_id'] ?? 0);
if (!$interviewId) {
    echo json_encode(['success' => false, 'message' => 'Missing interview ID']);
    exit;
}
$own = $db->prepare("SELECT 1 FROM interview_schedule WHERE id = ? AND company_id = ?");
$own->execute([$interviewId, $companyId]);
if (!$own->fetchColumn()) {
    json_fail('Interview not found', 404);
}

$request = $interviewModel->getRescheduleRequest($interviewId);

echo json_encode(['success' => true, 'request' => $request]);