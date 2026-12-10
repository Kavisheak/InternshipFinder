<?php
// filepath: c:\xampp\htdocs\InternBackend\company\api\updateApplicationStatus.php

require_once "../../api/sessions.php";
require_once __DIR__ . "/../../config/cors.php";
require_once __DIR__ . "/../../config/Database.php";
require_once __DIR__ . "/../../students/models/StudentNotification.php";
require_once __DIR__ . "/../models/Application.php";

header("Content-Type: application/json");

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method not allowed"]);
    exit;
}

// Check company session
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'company') {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Unauthorized"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
$appId = isset($data['application_id']) ? intval($data['application_id']) : 0;
$status = isset($data['status']) ? trim($data['status']) : "";

if ($appId <= 0 || $status === "") {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid input"]);
    exit;
}

$allowedStatuses = ['Pending', 'Reviewing', 'Shortlisted', 'Rejected'];
if (!in_array($status, $allowedStatuses, true)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid status"]);
    exit;
}

try {
    $db = (new Database())->getConnection();
    $appModel = new Application($db);

    // The application must belong to one of this company's internships
    $companyId = $appModel->getCompanyIdByUserId($_SESSION['user_id']);
    $own = $db->prepare("SELECT a.status FROM application a JOIN internship i ON a.Internship_Id = i.Internship_Id WHERE a.Application_Id = ? AND i.Company_Id = ?");
    $own->execute([$appId, $companyId]);
    $current = $own->fetchColumn();
    if ($current === false) {
        http_response_code(404);
        echo json_encode(["success" => false, "message" => "Application not found"]);
        exit;
    }
    if ($current === $status) {
        echo json_encode(["success" => true, "message" => "Status unchanged"]);
        exit;
    }

    $success = $appModel->updateStatus($appId, $status);
    if ($success) {
        $row = $appModel->getNotificationInfo($appId);
        if ($row) {
            $notif = new StudentNotification($db);
            $notif->notifyStatusUpdate(
                $row['Student_Id'],
                $row['company_name'],
                $row['internship_title'],
                $status
            );
        }
        echo json_encode(["success" => true, "message" => "Status updated and student notified"]);
    } else {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Update failed"]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Server error"]);
}