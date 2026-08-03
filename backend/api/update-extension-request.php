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
include("../config/extension-schema.php");
include("../config/notification-schema.php");

ensureExtensionRequestTable($conn);
ensureNotificationTables($conn);

$data = json_decode(file_get_contents("php://input"));

if (!$data || empty($data->request_id) || empty($data->status)) {
    echo json_encode([
        "status" => false,
        "message" => "Request ID and status are required"
    ]);
    exit();
}

$requestId = intval($data->request_id);
$status = strtolower(trim(strval($data->status)));
$adminNote = isset($data->admin_note) ? trim(strval($data->admin_note)) : "";

if (!in_array($status, ["approved", "rejected"], true)) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid request status"
    ]);
    exit();
}

$requestStmt = mysqli_prepare($conn, "SELECT er.id, er.student_id, er.request_type, s.name
                                      FROM extension_requests er
                                      LEFT JOIN students s ON s.id = er.student_id
                                      WHERE er.id = ? LIMIT 1");
mysqli_stmt_bind_param($requestStmt, "i", $requestId);
mysqli_stmt_execute($requestStmt);
$requestResult = mysqli_stmt_get_result($requestStmt);

if (mysqli_num_rows($requestResult) === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Extra time request not found"
    ]);
    exit();
}

$request = mysqli_fetch_assoc($requestResult);

$updateStmt = mysqli_prepare($conn, "UPDATE extension_requests SET status = ?, admin_note = ? WHERE id = ?");
mysqli_stmt_bind_param($updateStmt, "ssi", $status, $adminNote, $requestId);

if (!mysqli_stmt_execute($updateStmt)) {
    echo json_encode([
        "status" => false,
        "message" => "Extra time request update failed",
        "error" => mysqli_error($conn)
    ]);
    exit();
}

$title = $status === "approved" ? "Extra Time Request Approved" : "Extra Time Request Rejected";
$message = $status === "approved"
    ? "Your extra time request has been approved."
    : "Your extra time request has been rejected.";

if ($adminNote !== "") {
    $message .= " Note: " . $adminNote;
}

$notificationType = $status === "approved" ? "extension_approval" : "dashboard_alert";
$studentId = intval($request['student_id']);
$insertNotification = mysqli_prepare($conn, "INSERT INTO notifications (student_id, notification_type, title, message)
                                             VALUES (?, ?, ?, ?)");
mysqli_stmt_bind_param($insertNotification, "isss", $studentId, $notificationType, $title, $message);
mysqli_stmt_execute($insertNotification);

echo json_encode([
    "status" => true,
    "message" => "Extra time request " . $status . " successfully."
]);

?>
