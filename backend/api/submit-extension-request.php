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
include("../config/candidate-source.php");

ensureExtensionRequestTable($conn);

$data = json_decode(file_get_contents("php://input"));

if (!$data || empty($data->student_id) || empty($data->reason)) {
    echo json_encode([
        "status" => false,
        "message" => "Student ID and reason are required"
    ]);
    exit();
}

$studentId = intval($data->student_id);
$requestType = isset($data->request_type) ? trim(strval($data->request_type)) : "test_extension";
$requestedUntil = isset($data->requested_until) && trim(strval($data->requested_until)) !== ""
    ? trim(strval($data->requested_until))
    : null;
$reason = trim(strval($data->reason));

if (!findCandidateById($studentId)) {
    echo json_encode([
        "status" => false,
        "message" => "Student not found"
    ]);
    exit();
}

$pendingStmt = mysqli_prepare($conn, "SELECT id FROM extension_requests WHERE student_id = ? AND status = 'pending' LIMIT 1");
mysqli_stmt_bind_param($pendingStmt, "i", $studentId);
mysqli_stmt_execute($pendingStmt);
$pendingResult = mysqli_stmt_get_result($pendingStmt);

if (mysqli_num_rows($pendingResult) > 0) {
    echo json_encode([
        "status" => false,
        "message" => "Aapki ek extra time request already pending hai."
    ]);
    exit();
}

$insertStmt = mysqli_prepare($conn, "INSERT INTO extension_requests (student_id, request_type, requested_until, reason)
                                     VALUES (?, ?, ?, ?)");
mysqli_stmt_bind_param($insertStmt, "isss", $studentId, $requestType, $requestedUntil, $reason);

if (mysqli_stmt_execute($insertStmt)) {
    echo json_encode([
        "status" => true,
        "message" => "Extra time request submitted successfully."
    ]);
} else {
    echo json_encode([
        "status" => false,
        "message" => "Extra time request save failed",
        "error" => mysqli_error($conn)
    ]);
}

?>
