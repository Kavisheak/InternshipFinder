<?php
// Session-based helpers for role checks. Include after api/sessions.php and config/Database.php.

function json_fail($message, $code = 400)
{
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

/**
 * Returns the logged-in company's Com_Id, or stops the request with 401/404.
 * The company id always comes from the session, never from the request body.
 */
function require_company_id(PDO $db)
{
    if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? null) !== 'company') {
        json_fail('Unauthorized', 401);
    }
    if (!empty($_SESSION['company_id'])) {
        return (int)$_SESSION['company_id'];
    }
    $stmt = $db->prepare("SELECT Com_Id FROM company WHERE User_Id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $companyId = $stmt->fetchColumn();
    if (!$companyId) {
        json_fail('Company profile not found', 404);
    }
    $_SESSION['company_id'] = (int)$companyId;
    return (int)$companyId;
}

/**
 * Returns the logged-in student's Student_Id, or stops the request with 401/404.
 */
function require_student_id(PDO $db)
{
    if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? null) !== 'student') {
        json_fail('Unauthorized', 401);
    }
    $stmt = $db->prepare("SELECT Student_Id FROM student WHERE User_Id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $studentId = $stmt->fetchColumn();
    if (!$studentId) {
        json_fail('Student profile not found', 404);
    }
    return (int)$studentId;
}
