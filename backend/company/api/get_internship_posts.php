<?php
require_once "../../api/sessions.php";
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';

header('Content-Type: application/json');

$db = (new Database())->getConnection();
$companyId = require_company_id($db);

$stmt = $db->prepare("SELECT Internship_Id as id, title FROM internship WHERE Company_Id = ? AND is_active = 1 ORDER BY title");
$stmt->execute([$companyId]);
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
