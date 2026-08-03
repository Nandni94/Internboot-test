<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

include("../config/db.php");
include("../config/notification-schema.php");
include("../config/candidate-source.php");

ensureNotificationTables($conn);

$data = json_decode(file_get_contents("php://input"));

if (!$data || empty($data->notification_type) || empty($data->title) || empty($data->message)) {
    echo json_encode([
        "status" => false,
        "message" => "Type, title and message are required"
    ]);
    exit();
}

$allowedTypes = [
    "email_notification",
    "dashboard_alert",
    "test_reminder",
    "result_notification",
    "extension_approval"
];

$type = trim(strval($data->notification_type));
$title = trim(strval($data->title));
$message = trim(strval($data->message));
$actionUrl = isset($data->action_url) ? trim(strval($data->action_url)) : "";
$targetType = isset($data->target_type) ? strtolower(trim(strval($data->target_type))) : "all";
$studentId = isset($data->student_id) && intval($data->student_id) > 0 ? intval($data->student_id) : null;
$course = isset($data->course) ? trim(strval($data->course)) : "";

if (!in_array($type, $allowedTypes, true)) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid notification type"
    ]);
    exit();
}

if (!in_array($targetType, ["all", "student", "course"], true)) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid notification target"
    ]);
    exit();
}

$targetStudentIds = [];

if ($targetType === "student") {
    if ($studentId === null || !findCandidateById($studentId)) {
        echo json_encode([
            "status" => false,
            "message" => "Selected student not found"
        ]);
        exit();
    }

    $targetStudentIds[] = $studentId;
} elseif ($targetType === "course") {
    if ($course === "") {
        echo json_encode([
            "status" => false,
            "message" => "Course is required"
        ]);
        exit();
    }

    foreach (readCandidateRows() as $candidate) {
        if (strcasecmp($candidate["course"], $course) === 0) {
            $targetStudentIds[] = intval($candidate["id"]);
        }
    }

    if (count($targetStudentIds) === 0) {
        echo json_encode([
            "status" => false,
            "message" => "No students found for selected course"
        ]);
        exit();
    }
}

$insertStmt = mysqli_prepare($conn, "INSERT INTO notifications (student_id, notification_type, title, message, action_url)
                                     VALUES (?, ?, ?, ?, ?)");

$sentCount = 0;

if ($targetType === "all") {
    mysqli_stmt_bind_param($insertStmt, "issss", $studentId, $type, $title, $message, $actionUrl);
    if (mysqli_stmt_execute($insertStmt)) {
        $sentCount = 1;
    }
} else {
    foreach ($targetStudentIds as $targetStudentId) {
        mysqli_stmt_bind_param($insertStmt, "issss", $targetStudentId, $type, $title, $message, $actionUrl);
        if (!mysqli_stmt_execute($insertStmt)) {
            echo json_encode([
                "status" => false,
                "message" => "Notification save failed",
                "error" => mysqli_error($conn)
            ]);
            exit();
        }
        $sentCount++;
    }
}

if ($sentCount > 0) {
    echo json_encode([
        "status" => true,
        "message" => $targetType === "all"
            ? "Notification sent to all students successfully"
            : "Notification sent successfully to {$sentCount} student(s)"
    ]);
} else {
    echo json_encode([
        "status" => false,
        "message" => "Notification save failed",
        "error" => mysqli_error($conn)
    ]);
}

?>
