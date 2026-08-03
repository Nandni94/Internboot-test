<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

include("../config/db.php");
include("../config/admin-schema.php");

ensureAdminEmailColumn($conn);

// Get JSON Data
$data = json_decode(file_get_contents("php://input"));

// Check Empty Fields
if (
    empty($data->email) ||
    empty($data->password)
) {

    echo json_encode([
        "status" => false,
        "message" => "All fields are required"
    ]);

    exit();
}

$email = $data->email;
$password = $data->password;

if (
    strlen($password) < 8 ||
    !preg_match('/[A-Za-z]/', $password) ||
    !preg_match('/\d/', $password) ||
    !preg_match('/[^A-Za-z0-9]/', $password)
) {
    echo json_encode([
        "status" => false,
        "message" => "Password must be at least 8 characters and include a letter, number, and symbol."
    ]);
    exit();
}

$query = "SELECT id, email FROM admins
          WHERE email = ?
          AND password = ?
          LIMIT 1";
$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "ss", $email, $password);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// Check Login
if (mysqli_num_rows($result) > 0) {

    $admin = mysqli_fetch_assoc($result);

    echo json_encode([
        "status" => true,
        "message" => "Admin Login Successful",
        "admin" => [
            "id" => $admin['id'],
            "email" => $admin['email']
        ]
    ]);

} else {

    echo json_encode([
        "status" => false,
        "message" => "Invalid Email or Password"
    ]);
}

?>
