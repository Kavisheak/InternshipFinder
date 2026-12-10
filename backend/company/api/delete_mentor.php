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

$data = json_decode(file_get_contents("php://input"), true) ?: [];
$mentorId = isset($data['mentor_id']) ? intval($data['mentor_id']) : 0;
if (!$mentorId) {
    json_fail('Invalid request');
}

$db->beginTransaction();
$db->prepare("DELETE FROM mentor_allocations WHERE mentor_id = ? AND company_id = ?")->execute([$mentorId, $companyId]);
$stmt = $db->prepare("DELETE FROM mentors WHERE id = ? AND company_id = ?");
$stmt->execute([$mentorId, $companyId]);
$deleted = $stmt->rowCount() > 0;
$db->commit();

echo json_encode(['success' => $deleted, 'message' => $deleted ? 'Mentor removed' : 'Mentor not found']);
