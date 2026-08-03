<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

include("../config/db.php");
include("../config/result-schema.php");
include("../config/candidate-source.php");

ensureTestResultScoreColumns($conn);

$resultId = isset($_GET['result_id']) ? intval($_GET['result_id']) : 0;

if ($resultId === 0) {
    echo json_encode(["status" => false, "message" => "Invalid result ID"]);
    exit();
}

$resultStmt = mysqli_prepare($conn, "SELECT tr.*, c.course_name
                                     FROM test_results tr
                                     LEFT JOIN courses c ON c.id = tr.course_id
                                     WHERE tr.id = ? LIMIT 1");
mysqli_stmt_bind_param($resultStmt, "i", $resultId);
mysqli_stmt_execute($resultStmt);
$resultData = mysqli_stmt_get_result($resultStmt);

if (mysqli_num_rows($resultData) === 0) {
    echo json_encode(["status" => false, "message" => "Result not found"]);
    exit();
}

$result = mysqli_fetch_assoc($resultData);
$student = findCandidateById(intval($result["student_id"]));
if (!$student) {
    echo json_encode(["status" => false, "message" => "Result not found for sheet candidate"]);
    exit();
}

$result["name"] = $student["name"];
$result["email"] = $student["email"];
$result["course_name"] = $student["course"] ?: ($result["course_name"] ?? "");

$answers = json_decode($result['answers'] ?? "{}", true);
$manualScores = json_decode($result['manual_scores'] ?? "{}", true);
$answers = is_array($answers) ? $answers : [];
$manualScores = is_array($manualScores) ? $manualScores : [];
$assignedQuestionIds = array_values(array_filter(array_map("intval", array_keys($answers)), function ($id) {
    return $id > 0;
}));
$questionIdList = count($assignedQuestionIds) > 0 ? implode(",", $assignedQuestionIds) : "0";

$questionStmt = mysqli_prepare($conn, "SELECT id, question_type, question, option1, option2, option3, option4, correct_answer, marks
                                       FROM questions
                                       WHERE course_id = ? AND id IN ({$questionIdList})
                                       ORDER BY FIELD(id, {$questionIdList})");
mysqli_stmt_bind_param($questionStmt, "i", $result['course_id']);
mysqli_stmt_execute($questionStmt);
$questionResult = mysqli_stmt_get_result($questionStmt);

$questions = [];
while ($question = mysqli_fetch_assoc($questionResult)) {
    $id = strval($question['id']);
    $studentAnswer = trim(strval($answers[$id] ?? ""));
    $questionType = strval($question['question_type']);
    $marks = intval($question['marks']);
    $correctAnswer = trim(strval($question['correct_answer']));
    $isObjective = $questionType === "mcq" || $questionType === "fill_blanks";

    $question['student_answer'] = $studentAnswer;
    $question['manual_score'] = isset($manualScores[$id]) ? floatval($manualScores[$id]) : 0;
    $question['is_auto_checked'] = $isObjective;
    $question['is_correct'] = $isObjective && $correctAnswer !== "" && strtolower($studentAnswer) === strtolower($correctAnswer);
    $question['auto_score'] = $question['is_correct'] ? $marks : 0;
    $questions[] = $question;
}

echo json_encode([
    "status" => true,
    "result" => $result,
    "questions" => $questions
]);

?>
