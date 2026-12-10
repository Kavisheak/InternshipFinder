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
$name = trim($data['name'] ?? '');
$email = trim($data['email'] ?? '');
$expertise = trim($data['expertise'] ?? '');

if (!$name || !$email || !$expertise) {
    json_fail('Missing required fields');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_fail('Invalid mentor email');
}

// Prevent same email for different names
$stmt = $db->prepare("SELECT name FROM mentors WHERE company_id = ? AND email = ?");
$stmt->execute([$companyId, $email]);
$existing = $stmt->fetch(PDO::FETCH_ASSOC);
if ($existing && strtolower($existing['name']) !== strtolower($name)) {
    json_fail('This email is already used by another mentor name!');
}

// Prevent duplicate (same email + expertise; matches the unique key)
$stmt = $db->prepare("SELECT id FROM mentors WHERE company_id = ? AND email = ? AND expertise = ?");
$stmt->execute([$companyId, $email, $expertise]);
if ($stmt->fetch()) {
    json_fail('Mentor already exists for this expertise');
}

$stmt = $db->prepare("INSERT INTO mentors (company_id, name, email, expertise) VALUES (?, ?, ?, ?)");
$stmt->execute([$companyId, $name, $email, $expertise]);

echo json_encode(['success' => true, 'mentor' => [
    'id' => $db->lastInsertId(),
    'name' => $name,
    'email' => $email,
    'expertise' => $expertise
]]);
