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

if (!$data || empty($data->student_id) || empty($data->notification_id)) {
    echo json_encode([
        "status" => false,
        "message" => "Student ID and notification ID are required"
    ]);
    exit();
}

$studentId = intval($data->student_id);
$notificationId = intval($data->notification_id);
$student = findCandidateById($studentId);
if ($student) {
    $studentId = intval($student["id"]);
}
$studentIdList = $student ? getCandidateAliasListSql($student) : strval($studentId);

$notificationStmt = mysqli_prepare($conn, "SELECT id FROM notifications WHERE id = ? AND (student_id IS NULL OR student_id IN ({$studentIdList})) LIMIT 1");
mysqli_stmt_bind_param($notificationStmt, "i", $notificationId);
mysqli_stmt_execute($notificationStmt);
$notificationResult = mysqli_stmt_get_result($notificationStmt);

if (mysqli_num_rows($notificationResult) === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Notification not found"
    ]);
    exit();
}

$readStmt = mysqli_prepare($conn, "INSERT IGNORE INTO notification_reads (notification_id, student_id) VALUES (?, ?)");
mysqli_stmt_bind_param($readStmt, "ii", $notificationId, $studentId);

echo json_encode([
    "status" => mysqli_stmt_execute($readStmt),
    "message" => "Notification marked as read"
]);

?>
