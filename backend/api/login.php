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
include("../config/admin-schema.php");
include("../config/jwt.php");
include("../config/candidate-source.php");
include("../config/student-password-schema.php");

ensureAdminEmailColumn($conn);
ensureStudentPasswordTable($conn);

function respond($payload) {
    echo json_encode($payload);
    exit();
}

function legacyStudentPasswordMatches($conn, $studentId, $studentEmail, $password) {
    $password = strval($password ?? "");
    $studentId = intval($studentId);
    $studentEmail = normalizeCandidateEmail($studentEmail);

    if ($password === "" || $studentEmail === "") {
        return false;
    }

    $passwordStmt = mysqli_prepare($conn, "SELECT password_hash FROM student_passwords WHERE student_id = ? OR LOWER(email) = ? LIMIT 1");
    if (!$passwordStmt) {
        return false;
    }

    mysqli_stmt_bind_param($passwordStmt, "is", $studentId, $studentEmail);
    mysqli_stmt_execute($passwordStmt);
    $passwordResult = mysqli_stmt_get_result($passwordStmt);
    $passwordRow = mysqli_fetch_assoc($passwordResult);

    if (!$passwordRow || trim(strval($passwordRow["password_hash"] ?? "")) === "") {
        return false;
    }

    return candidatePasswordMatches(["password" => $passwordRow["password_hash"]], $password);
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput);
if (!$data) {
    $data = (object) $_POST;
}

if (empty($data->email)) {
    respond([
        "status" => false,
        "message" => "Email is required"
    ]);
}

$email = trim(strval($data->email));
$password = isset($data->password) ? strval($data->password) : "";
$role = isset($data->role) ? strtolower(trim(strval($data->role))) : "";

if ($role === "admin" && $password === "") {
    respond([
        "status" => false,
        "message" => "Admin password is required"
    ]);
}

if ($role !== "student" && $password !== "") {
    $adminStmt = mysqli_prepare($conn, "SELECT id, email FROM admins WHERE email = ? AND password = ? LIMIT 1");
    mysqli_stmt_bind_param($adminStmt, "ss", $email, $password);
    mysqli_stmt_execute($adminStmt);
    $adminResult = mysqli_stmt_get_result($adminStmt);

    if (mysqli_num_rows($adminResult) > 0) {
        $admin = mysqli_fetch_assoc($adminResult);
        $token = createJwtToken([
            "sub" => intval($admin['id']),
            "role" => "admin",
            "email" => $admin['email']
        ]);

        respond([
            "status" => true,
            "role" => "admin",
            "token" => $token,
            "token_type" => "Bearer",
            "expires_in" => 28800,
            "message" => "Admin Login Successful",
            "admin" => [
                "id" => $admin['id'],
                "email" => $admin['email']
            ]
        ]);
    }
}

if ($role === "admin") {
    respond([
        "status" => false,
        "message" => "Invalid admin email or password"
    ]);
}

$student = findCandidateByEmail($email);

if ($student) {
    $studentId = intval($student['id']);
    $studentEmail = $student['email'];

    if ($password === "") {
        respond([
            "status" => false,
            "message" => "Student password is required"
        ]);
    }

    $registrationPassword = normalizeCandidateText($student["password"] ?? "");
    $registrationPasswordMatches = $registrationPassword !== "" && candidatePasswordMatches($student, $password);
    $legacyPasswordMatches = legacyStudentPasswordMatches($conn, $studentId, $studentEmail, $password);

    if (!$registrationPasswordMatches && !$legacyPasswordMatches) {
        respond([
            "status" => false,
            "message" => "Invalid student email or password"
        ]);
    }

    $token = createJwtToken([
        "sub" => $studentId,
        "role" => "student",
        "email" => $studentEmail
    ]);

    respond([
        "status" => true,
        "role" => "student",
        "token" => $token,
        "token_type" => "Bearer",
        "expires_in" => 28800,
        "message" => "Student Login Successful",
        "student" => [
            "id" => $studentId,
            "name" => $student['name'],
            "email" => $studentEmail,
            "course" => $student['course']
        ]
    ]);
}

$candidateDbError = function_exists("getCandidateDbConnectionError") ? getCandidateDbConnectionError() : "";
if ($candidateDbError !== "") {
    respond([
        "status" => false,
        "message" => "Registration database connection failed. Please check candidate DB host, user, password and database name.",
        "error" => $candidateDbError
    ]);
}

respond([
    "status" => false,
    "message" => "Student email was not found in the registration database. Please check CANDIDATE_DB_NAME, CANDIDATE_DB_TABLES and the email column."
]);

?>

