<?php
require_once "../../api/sessions.php";
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../models/Internship.php';

header("Content-Type: application/json");

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? null) !== 'company') {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Only company accounts can post internships"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
if (!$data) {
    echo json_encode(["success" => false, "message" => "Invalid input"]);
    exit;
}

$isUpdate = !empty($data['id']);
$type = strtolower(trim($data['internshipType'] ?? ''));
$deadline = trim($data['deadline'] ?? '');
if (trim($data['title'] ?? '') === '') {
    echo json_encode(["success" => false, "message" => "Title is required"]);
    exit;
}
if (!in_array($type, ['on-site', 'remote', 'hybrid'], true)) {
    echo json_encode(["success" => false, "message" => "Internship type must be On-site, Remote or Hybrid"]);
    exit;
}
$d = DateTime::createFromFormat('Y-m-d', $deadline);
if (!$d || $d->format('Y-m-d') !== $deadline) {
    echo json_encode(["success" => false, "message" => "A valid deadline (YYYY-MM-DD) is required"]);
    exit;
}
if (!$isUpdate && $deadline < date('Y-m-d')) {
    echo json_encode(["success" => false, "message" => "Deadline cannot be in the past"]);
    exit;
}

try {
    $db = (new Database())->getConnection();
    $internship = new Internship($db, $_SESSION['user_id']);
    if (!$internship->hasCompany()) {
        echo json_encode(["success" => false, "message" => "Please complete your company profile before posting internships"]);
        exit;
    }
    $success = $internship->createOrUpdate($data);

    echo json_encode([
        "success" => $success,
        "message" => $isUpdate ? "Internship updated" : "Internship created"
    ]);
} catch (Exception $e) {
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}
