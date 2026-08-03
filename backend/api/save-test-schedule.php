<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit();
}

include("../config/db.php");
include("../config/test-schedule-schema.php");

ensureTestScheduleTable($conn);

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid request"
    ]);
    exit();
}

$title = trim(strval($data["title"] ?? "Weekly Test Window"));
$opensAt = trim(strval($data["opens_at"] ?? ""));
$closesAt = trim(strval($data["closes_at"] ?? ""));
$isActive = !empty($data["is_active"]) ? 1 : 0;

if ($title === "") {
    $title = "Weekly Test Window";
}

if ($isActive === 1 && ($opensAt === "" || $closesAt === "")) {
    echo json_encode([
        "status" => false,
        "message" => "Open and close date/time are required when schedule is active."
    ]);
    exit();
}

$opensAtTimestamp = $opensAt !== "" ? strtotime($opensAt) : null;
$closesAtTimestamp = $closesAt !== "" ? strtotime($closesAt) : null;

if ($isActive === 1 && ($opensAtTimestamp === false || $closesAtTimestamp === false)) {
    echo json_encode([
        "status" => false,
        "message" => "Please enter a valid Saturday open and close time."
    ]);
    exit();
}

if ($opensAtTimestamp && $closesAtTimestamp && $opensAtTimestamp >= $closesAtTimestamp) {
    echo json_encode([
        "status" => false,
        "message" => "Close time must be after open time."
    ]);
    exit();
}

if ($isActive === 1 && (date("w", $opensAtTimestamp) !== "6" || date("w", $closesAtTimestamp) !== "6")) {
    echo json_encode([
        "status" => false,
        "message" => "Weekly test schedule must start and end on Saturday."
    ]);
    exit();
}

$opensAtValue = $opensAtTimestamp ? date("Y-m-d H:i:s", $opensAtTimestamp) : null;
$closesAtValue = $closesAtTimestamp ? date("Y-m-d H:i:s", $closesAtTimestamp) : null;

mysqli_query($conn, "UPDATE test_schedules SET is_active = 0");

$stmt = mysqli_prepare($conn, "INSERT INTO test_schedules (title, opens_at, closes_at, is_active)
                               VALUES (?, ?, ?, ?)");
mysqli_stmt_bind_param($stmt, "sssi", $title, $opensAtValue, $closesAtValue, $isActive);

if (!mysqli_stmt_execute($stmt)) {
    echo json_encode([
        "status" => false,
        "message" => "Schedule save failed",
        "error" => mysqli_error($conn)
    ]);
    exit();
}

$status = getTestScheduleStatus($conn);

echo json_encode([
    "status" => true,
    "message" => "Test schedule saved successfully.",
    "configured" => $status["configured"],
    "is_open" => $status["is_open"],
    "schedule" => $status["schedule"]
]);

?>
