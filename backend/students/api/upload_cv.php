<?php
require_once "../../api/sessions.php";
require_once __DIR__ . '/../../config/cors.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? null) !== 'student') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (!isset($_FILES['cv']) || $_FILES['cv']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'No file uploaded.']);
    exit;
}

$file = $_FILES['cv'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$allowed = ['pdf', 'doc', 'docx'];
if (!in_array($ext, $allowed, true)) {
    echo json_encode(['success' => false, 'message' => 'CV must be a PDF or Word document.']);
    exit;
}
if ($file['size'] > 5 * 1024 * 1024) {
    echo json_encode(['success' => false, 'message' => 'CV must be 5 MB or smaller.']);
    exit;
}

$targetDir = __DIR__ . "/../../uploads/student_cvs/";
if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);

$filename = "cv_" . intval($_SESSION['user_id']) . "_" . time() . "." . $ext;

if (move_uploaded_file($file['tmp_name'], $targetDir . $filename)) {
    // Relative to the backend root, like the other stored upload paths
    echo json_encode(['success' => true, 'cv_url' => "uploads/student_cvs/" . $filename]);
} else {
    echo json_encode(['success' => false, 'message' => 'Upload failed.']);
}
