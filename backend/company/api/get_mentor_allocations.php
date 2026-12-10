<?php
require_once "../../api/sessions.php";
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';

header('Content-Type: application/json');

$db = (new Database())->getConnection();
$companyId = require_company_id($db);

$stmt = $db->prepare("SELECT student_id, mentor_id, post FROM mentor_allocations WHERE company_id = ?");
$stmt->execute([$companyId]);
$allocations = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $allocations[$row['student_id'] . '-' . $row['post']] = (int)$row['mentor_id'];
}
// Force a JSON object even when empty
echo json_encode((object)$allocations);
