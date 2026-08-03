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

$data = json_decode(file_get_contents("php://input"));
if (!$data) {
    $data = (object) $_POST;
}

if (
    empty($data->course_id) ||
    empty($data->question_type) ||
    empty($data->question) ||
    !isset($data->marks)
) {
    echo json_encode([
        "status" => false,
        "message" => "Course, type, question and marks are required"
    ]);
    exit();
}

$courseId = intval($data->course_id);
$questionType = trim($data->question_type);
$question = trim($data->question);
$option1 = isset($data->option1) ? trim($data->option1) : null;
$option2 = isset($data->option2) ? trim($data->option2) : null;
$option3 = isset($data->option3) ? trim($data->option3) : null;
$option4 = isset($data->option4) ? trim($data->option4) : null;
$correctAnswer = isset($data->correct_answer) ? trim($data->correct_answer) : "";
$marks = intval($data->marks);

if (!in_array($questionType, ["mcq", "fill_blanks", "descriptive", "coding"])) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid question type"
    ]);
    exit();
}

if ($marks <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Marks must be greater than 0"
    ]);
    exit();
}

if ($questionType === "mcq" && (!$option1 || !$option2 || !$correctAnswer)) {
    echo json_encode([
        "status" => false,
        "message" => "MCQ needs at least two options and correct answer"
    ]);
    exit();
}

$query = "INSERT INTO questions (course_id, question_type, question, option1, option2, option3, option4, correct_answer, marks)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "isssssssi", $courseId, $questionType, $question, $option1, $option2, $option3, $option4, $correctAnswer, $marks);

if (mysqli_stmt_execute($stmt)) {
    echo json_encode([
        "status" => true,
        "message" => "Question added successfully"
    ]);
} else {
    echo json_encode([
        "status" => false,
        "message" => "Question add failed",
        "error" => mysqli_error($conn)
    ]);
}

?>
