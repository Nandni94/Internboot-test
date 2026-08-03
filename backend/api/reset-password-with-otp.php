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
include("../config/candidate-source.php");
include("../config/password-reset-otp-schema.php");

ensurePasswordResetOtpTable($conn);

$data = json_decode(file_get_contents("php://input"));
if (!$data) {
    $data = (object) $_POST;
}

$email = isset($data->email) ? trim(strval($data->email)) : "";
$otp = isset($data->otp) ? trim(strval($data->otp)) : "";
$password = isset($data->password) ? trim(strval($data->password)) : "";
$confirmPassword = isset($data->confirm_password) ? trim(strval($data->confirm_password)) : "";

if ($email === "" || $otp === "" || $password === "" || $confirmPassword === "") {
    echo json_encode(["status" => false, "message" => "Email, OTP, password and confirm password are required"]);
    exit();
}

if (!preg_match("/^\d{6}$/", $otp)) {
    echo json_encode(["status" => false, "message" => "Please enter a valid 6 digit OTP"]);
    exit();
}

if ($password !== $confirmPassword) {
    echo json_encode(["status" => false, "message" => "Password and confirm password do not match"]);
    exit();
}

if (strlen($password) < 6) {
    echo json_encode(["status" => false, "message" => "Password must be at least 6 characters"]);
    exit();
}

$student = findCandidateByEmail($email);
if (!$student) {
    echo json_encode(["status" => false, "message" => "Student email not found"]);
    exit();
}

$studentEmail = trim(strval($student["email"]));
$otpStmt = mysqli_prepare($conn, "SELECT id, otp_hash, attempts, expires_at
                                  FROM password_reset_otps
                                  WHERE LOWER(email) = LOWER(?)
                                    AND consumed_at IS NULL
                                  ORDER BY id DESC
                                  LIMIT 1");
mysqli_stmt_bind_param($otpStmt, "s", $studentEmail);
mysqli_stmt_execute($otpStmt);
$otpResult = mysqli_stmt_get_result($otpStmt);

if (mysqli_num_rows($otpResult) === 0) {
    echo json_encode(["status" => false, "message" => "OTP not found. Please request a new OTP."]);
    exit();
}

$otpRow = mysqli_fetch_assoc($otpResult);
$otpId = intval($otpRow["id"]);
$attempts = intval($otpRow["attempts"]);

if (strtotime($otpRow["expires_at"]) < time()) {
    echo json_encode(["status" => false, "message" => "OTP expired. Please request a new OTP."]);
    exit();
}

if ($attempts >= 5) {
    echo json_encode(["status" => false, "message" => "Too many wrong OTP attempts. Please request a new OTP."]);
    exit();
}

if (!password_verify($otp, $otpRow["otp_hash"])) {
    $attemptStmt = mysqli_prepare($conn, "UPDATE password_reset_otps SET attempts = attempts + 1 WHERE id = ?");
    mysqli_stmt_bind_param($attemptStmt, "i", $otpId);
    mysqli_stmt_execute($attemptStmt);

    echo json_encode(["status" => false, "message" => "Invalid OTP"]);
    exit();
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$passwordUpdate = updateCandidatePassword($student, $passwordHash);

if (empty($passwordUpdate["status"])) {
    $error = isset($passwordUpdate["error"]) && $passwordUpdate["error"] !== "" ? " (" . $passwordUpdate["error"] . ")" : "";
    echo json_encode([
        "status" => false,
        "message" => "Password reset failed. " . ($passwordUpdate["message"] ?? "") . $error
    ]);
    exit();
}

$consumeStmt = mysqli_prepare($conn, "UPDATE password_reset_otps
                                     SET consumed_at = CURRENT_TIMESTAMP
                                     WHERE LOWER(email) = LOWER(?) AND consumed_at IS NULL");
mysqli_stmt_bind_param($consumeStmt, "s", $studentEmail);
mysqli_stmt_execute($consumeStmt);

echo json_encode(["status" => true, "message" => "Password reset successfully. You can now log in with your new password."]);

?>
