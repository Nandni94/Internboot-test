<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

include("../config/db.php");
include("../config/test-schedule-schema.php");

$status = getTestScheduleStatus($conn);

echo json_encode([
    "status" => true,
    "configured" => $status["configured"],
    "is_open" => $status["is_open"],
    "message" => $status["message"],
    "schedule" => $status["schedule"]
]);

?>
