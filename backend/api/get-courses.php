<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

include("../config/candidate-source.php");

$courses = getCandidateCourses();

echo json_encode([
    "status" => true,
    "courses" => $courses
]);

?>
