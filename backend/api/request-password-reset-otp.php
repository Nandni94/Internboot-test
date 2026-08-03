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
include("../config/mail-sender.php");

ensurePasswordResetOtpTable($conn);

$data = json_decode(file_get_contents("php://input"));
if (!$data) {
    $data = (object) $_POST;
}

$email = isset($data->email) ? trim(strval($data->email)) : "";

if ($email === "") {
    echo json_encode(["status" => false, "message" => "Email is required"]);
    exit();
}

$student = findCandidateByEmail($email);
if (!$student) {
    echo json_encode(["status" => false, "message" => "Student email not found"]);
    exit();
}

$studentId = intval($student["id"]);
$studentEmail = trim(strval($student["email"]));
$studentName = trim(strval($student["name"] ?? "Student"));

$recentStmt = mysqli_prepare($conn, "SELECT id FROM password_reset_otps
                                    WHERE LOWER(email) = LOWER(?)
                                      AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
                                    LIMIT 1");
mysqli_stmt_bind_param($recentStmt, "s", $studentEmail);
mysqli_stmt_execute($recentStmt);
$recentResult = mysqli_stmt_get_result($recentStmt);

if (mysqli_num_rows($recentResult) > 0) {
    echo json_encode(["status" => false, "message" => "Please wait 1 minute before requesting another OTP."]);
    exit();
}

$otp = strval(random_int(100000, 999999));
$otpHash = password_hash($otp, PASSWORD_DEFAULT);
$expiresAt = date("Y-m-d H:i:s", time() + 10 * 60);

$insertStmt = mysqli_prepare($conn, "INSERT INTO password_reset_otps (student_id, email, otp_hash, expires_at)
                                    VALUES (?, ?, ?, ?)");
mysqli_stmt_bind_param($insertStmt, "isss", $studentId, $studentEmail, $otpHash, $expiresAt);

if (!mysqli_stmt_execute($insertStmt)) {
    echo json_encode(["status" => false, "message" => "OTP request could not be saved", "error" => mysqli_error($conn)]);
    exit();
}

$textBody = "Your InternBoot password reset OTP is " . $otp . ". It is valid for 10 minutes. If you did not request this, ignore this email.";
$htmlBody = "<p>Hello " . htmlspecialchars($studentName, ENT_QUOTES, "UTF-8") . ",</p>"
    . "<p>Your InternBoot password reset OTP is:</p>"
    . "<p style=\"font-size:24px;font-weight:700;letter-spacing:4px;\">" . htmlspecialchars($otp, ENT_QUOTES, "UTF-8") . "</p>"
    . "<p>This OTP is valid for 10 minutes. If you did not request this, you can ignore this email.</p>";

$mailResult = sendConfiguredMail($studentEmail, $studentName, "InternBoot Password Reset OTP", $textBody, $htmlBody);

if (empty($mailResult["status"])) {
    echo json_encode([
        "status" => false,
        "message" => "OTP email could not be sent. " . ($mailResult["message"] ?? "Check SMTP settings.")
    ]);
    exit();
}

echo json_encode(["status" => true, "message" => "OTP sent to your registered email. It is valid for 10 minutes."]);

?>

