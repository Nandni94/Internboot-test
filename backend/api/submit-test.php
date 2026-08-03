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
include("../config/result-schema.php");
include("../config/candidate-source.php");
include("../config/test-assignment-schema.php");
include("../config/test-schedule-schema.php");

ensureTestResultScoreColumns($conn);
ensureStudentTestAssignmentTable($conn);
ensureTestScheduleTable($conn);

$data = json_decode(file_get_contents("php://input"));

if (!$data || empty($data->student_id) || !isset($data->answers) || !is_object($data->answers)) {
    echo json_encode([
        "status" => false,
        "message" => "Student ID and answers are required"
    ]);
    exit();
}

$studentId = intval($data->student_id);

$student = findCandidateById($studentId);

if (!$student) {
    echo json_encode([
        "status" => false,
        "message" => "Student not found"
    ]);
    exit();
}

$studentIdAliases = getCandidateIdAliases($student);
$studentId = intval($student["id"]);

$scheduleStatus = getTestScheduleStatus($conn);
if (!$scheduleStatus["is_open"]) {
    echo json_encode([
        "status" => false,
        "message" => $scheduleStatus["message"],
        "code" => "test_window_closed"
    ]);
    exit();
}

if (hasCurrentWeekTestSubmissionForIds($conn, $studentIdAliases)) {
    echo json_encode([
        "status" => false,
        "message" => "You have already submitted this week's test. You will be eligible again in the next Saturday test window.",
        "code" => "test_attempt_locked"
    ]);
    exit();
}

$weeklyProgress = getWeeklyTestProgressForIds($conn, $studentIdAliases);
if ($weeklyProgress["is_complete"]) {
    echo json_encode([
        "status" => false,
        "message" => "You have completed all 4 weekly tests for this month.",
        "code" => "monthly_tests_complete"
    ]);
    exit();
}

$weekNumber = intval($weeklyProgress["next_week_number"]);

$courseStmt = mysqli_prepare($conn, "SELECT id FROM courses WHERE course_name = ? LIMIT 1");
mysqli_stmt_bind_param($courseStmt, "s", $student['question_course']);
mysqli_stmt_execute($courseStmt);
$courseResult = mysqli_stmt_get_result($courseStmt);
$course = mysqli_fetch_assoc($courseResult);
$courseId = $course ? intval($course['id']) : 0;

if ($courseId === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Student course not found"
    ]);
    exit();
}

$assignedQuestionIds = getOrCreateStudentQuestionAssignment($conn, $studentId, $courseId, $weekNumber);
$questionIdList = getQuestionOrderSql($assignedQuestionIds);

if ($questionIdList === "0") {
    echo json_encode([
        "status" => false,
        "message" => "No questions are available for this course yet"
    ]);
    exit();
}

$questionStmt = mysqli_prepare($conn, "SELECT id, question_type, correct_answer, marks
                                       FROM questions
                                       WHERE course_id = ? AND id IN ({$questionIdList})
                                       ORDER BY FIELD(id, {$questionIdList})");
mysqli_stmt_bind_param($questionStmt, "i", $courseId);
mysqli_stmt_execute($questionStmt);
$questionResult = mysqli_stmt_get_result($questionStmt);

$totalQuestions = 0;
$totalMarks = 0;
$obtainedMarks = 0;
$correctAnswers = 0;
$needsManualReview = false;
$filteredAnswers = [];

while ($question = mysqli_fetch_assoc($questionResult)) {
    $totalQuestions++;
    $marks = intval($question['marks']);
    $totalMarks += $marks;

    $questionId = strval($question['id']);
    $questionType = strval($question['question_type']);
    $studentAnswer = isset($data->answers->$questionId) ? trim(strval($data->answers->$questionId)) : "";
    $filteredAnswers[$questionId] = $studentAnswer;
    $correctAnswer = trim(strval($question['correct_answer']));

    if ($questionType === "descriptive" || $questionType === "coding") {
        $needsManualReview = true;
        continue;
    }

    if ($correctAnswer !== "" && strtolower($studentAnswer) === strtolower($correctAnswer)) {
        $obtainedMarks += $marks;
        $correctAnswers++;
    }
}

$wrongAnswers = max(0, $totalQuestions - $correctAnswers);
$correctPercentage = $totalQuestions > 0 ? round(($correctAnswers / $totalQuestions) * 100, 2) : 0;
$wrongPercentage = $totalQuestions > 0 ? round(($wrongAnswers / $totalQuestions) * 100, 2) : 0;
$scorePercentage = $totalMarks > 0 ? round(($obtainedMarks / $totalMarks) * 100, 2) : 0;
$answersJson = json_encode($filteredAnswers);
$manualScoresJson = json_encode([]);
$evaluationStatus = "pending";
$insertStmt = mysqli_prepare($conn, "INSERT INTO test_results
                                     (student_id, course_id, week_number, total_questions, total_marks, obtained_marks, correct_answers, wrong_answers, correct_percentage, wrong_percentage, score_percentage, answers, manual_scores, evaluation_status)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
mysqli_stmt_bind_param(
    $insertStmt,
    "iiiiiiiidddsss",
    $studentId,
    $courseId,
    $weekNumber,
    $totalQuestions,
    $totalMarks,
    $obtainedMarks,
    $correctAnswers,
    $wrongAnswers,
    $correctPercentage,
    $wrongPercentage,
    $scorePercentage,
    $answersJson,
    $manualScoresJson,
    $evaluationStatus
);

if (mysqli_stmt_execute($insertStmt)) {
    markStudentQuestionAssignmentSubmitted($conn, $studentId, $courseId, $weekNumber);

    echo json_encode([
        "status" => true,
        "message" => "Test submitted successfully",
        "week_number" => $weekNumber,
        "max_weekly_tests" => MAX_WEEKLY_TESTS,
        "score" => $obtainedMarks,
        "total_marks" => $totalMarks,
        "correct_answers" => $correctAnswers,
        "wrong_answers" => $wrongAnswers,
        "correct_percentage" => $correctPercentage,
        "wrong_percentage" => $wrongPercentage,
        "score_percentage" => $scorePercentage,
        "evaluation_status" => $evaluationStatus
    ]);
} else {
    echo json_encode([
        "status" => false,
        "message" => "Result save failed",
        "error" => mysqli_error($conn)
    ]);
}

?>
