<?php

$host = "localhost";
$user = "root";
$password = "";
$database = "internboottest";

mysqli_report(MYSQLI_REPORT_OFF);
$conn = mysqli_connect($host, $user, $password, $database);

if (!$conn) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Database connection failed. Please start MySQL in XAMPP and check database settings.",
        "error" => mysqli_connect_error()
    ]);
    exit();
}

?>
