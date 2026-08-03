<?php

session_start();

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

include("../config/candidate-source.php");

function respond($payload) {
    echo json_encode($payload);
    exit();
}

// Get JSON Data or form data
$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput);
if (!$data) {
    $data = (object) $_POST;
}

// Check Empty Fields
if (empty($data->email)) {

    respond([
        "status" => false,
        "message" => "Email is required"
    ]);
}

$email = $data->email;

$student = findCandidateByEmail($email);

if (!$student) {
    respond([
        "status" => false,
        "message" => "Invalid Email"
    ]);
}

respond([
    "status" => true,
    "message" => "Student Login Successful",
    "student" => [
        "id" => $student['id'],
        "name" => $student['name'],
        "email" => $student['email'],
        "course" => $student['course']
    ]
]);

?>
