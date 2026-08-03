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
include("../config/notification-schema.php");
include("../config/candidate-source.php");

ensureTestResultScoreColumns($conn);
ensureNotificationTables($conn);

$passPercentage = 40;

function getBadgeLevelForResult($conn, $studentIdList, $courseId, $resultId) {
    $badgeLevel = null;
    $resultNumber = 0;
    $historyStmt = mysqli_prepare($conn, "SELECT id, week_number
                                          FROM test_results
                                          WHERE student_id IN ({$studentIdList}) AND course_id = ?
                                          ORDER BY submitted_at ASC, id ASC");

    if (!$historyStmt) {
        return null;
    }

    mysqli_stmt_bind_param($historyStmt, "i", $courseId);
    mysqli_stmt_execute($historyStmt);
    $historyResult = mysqli_stmt_get_result($historyStmt);

    while ($row = mysqli_fetch_assoc($historyResult)) {
        $resultNumber++;

        if (intval($row["id"]) === $resultId) {
            $storedWeekNumber = intval($row["week_number"] ?? 0);
            $level = $storedWeekNumber > 1 || $resultNumber === 1
                ? max(1, $storedWeekNumber)
                : $resultNumber;
            $badgeLevel = $level <= 4 ? $level : null;
            break;
        }
    }

    return $badgeLevel;
}

$data = json_decode(file_get_contents("php://input"));

if (!$data || empty($data->result_id) || !isset($data->manual_scores) || !is_object($data->manual_scores)) {
    echo json_encode(["status" => false, "message" => "Result ID and manual scores are required"]);
    exit();
}

$resultId = intval($data->result_id);
$resultStmt = mysqli_prepare($conn, "SELECT * FROM test_results WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($resultStmt, "i", $resultId);
mysqli_stmt_execute($resultStmt);
$resultData = mysqli_stmt_get_result($resultStmt);

if (mysqli_num_rows($resultData) === 0) {
    echo json_encode(["status" => false, "message" => "Result not found"]);
    exit();
}

$result = mysqli_fetch_assoc($resultData);
$student = findCandidateById(intval($result['student_id']));
if (!$student) {
    echo json_encode(["status" => false, "message" => "Result not found for sheet candidate"]);
    exit();
}

$answers = json_decode($result['answers'] ?? "{}", true);
$answers = is_array($answers) ? $answers : [];
$manualScores = [];
$assignedQuestionIds = array_values(array_filter(array_map("intval", array_keys($answers)), function ($id) {
    return $id > 0;
}));
$questionIdList = count($assignedQuestionIds) > 0 ? implode(",", $assignedQuestionIds) : "0";

$questionStmt = mysqli_prepare($conn, "SELECT id, question_type, correct_answer, marks
                                       FROM questions
                                       WHERE course_id = ? AND id IN ({$questionIdList})
                                       ORDER BY FIELD(id, {$questionIdList})");
mysqli_stmt_bind_param($questionStmt, "i", $result['course_id']);
mysqli_stmt_execute($questionStmt);
$questionResult = mysqli_stmt_get_result($questionStmt);

$totalQuestions = 0;
$totalMarks = 0;
$obtainedMarks = 0;
$correctAnswers = 0;

while ($question = mysqli_fetch_assoc($questionResult)) {
    $totalQuestions++;
    $questionId = strval($question['id']);
    $questionType = strval($question['question_type']);
    $marks = intval($question['marks']);
    $totalMarks += $marks;
    $studentAnswer = trim(strval($answers[$questionId] ?? ""));

    if ($questionType === "descriptive" || $questionType === "coding") {
        $score = isset($data->manual_scores->$questionId) ? floatval($data->manual_scores->$questionId) : 0;
        $score = max(0, min($marks, $score));
        $manualScores[$questionId] = $score;
        $obtainedMarks += $score;
        if ($score > 0) {
            $correctAnswers++;
        }
        continue;
    }

    $correctAnswer = trim(strval($question['correct_answer']));
    if ($correctAnswer !== "" && strtolower($studentAnswer) === strtolower($correctAnswer)) {
        $obtainedMarks += $marks;
        $correctAnswers++;
    }
}

$wrongAnswers = max(0, $totalQuestions - $correctAnswers);
$correctPercentage = $totalQuestions > 0 ? round(($correctAnswers / $totalQuestions) * 100, 2) : 0;
$wrongPercentage = $totalQuestions > 0 ? round(($wrongAnswers / $totalQuestions) * 100, 2) : 0;
$scorePercentage = $totalMarks > 0 ? round(($obtainedMarks / $totalMarks) * 100, 2) : 0;
$manualScoresJson = json_encode($manualScores);
$evaluationStatus = "reviewed";

$updateStmt = mysqli_prepare($conn, "UPDATE test_results
                                     SET obtained_marks = ?, correct_answers = ?, wrong_answers = ?,
                                         correct_percentage = ?, wrong_percentage = ?, score_percentage = ?,
                                         manual_scores = ?, evaluation_status = ?
                                     WHERE id = ?");
mysqli_stmt_bind_param($updateStmt, "iiidddssi", $obtainedMarks, $correctAnswers, $wrongAnswers, $correctPercentage, $wrongPercentage, $scorePercentage, $manualScoresJson, $evaluationStatus, $resultId);

if (mysqli_stmt_execute($updateStmt)) {
    $studentId = intval($student['id']);
    $studentIdList = getCandidateAliasListSql($student);
    $badgeLevel = $totalMarks > 0 && $scorePercentage >= $passPercentage
        ? getBadgeLevelForResult($conn, $studentIdList, intval($result['course_id']), $resultId)
        : null;
    $title = "Your result is out";
    $message = "Your test has been evaluated. Final score: " . $obtainedMarks . "/" . $totalMarks . " (" . $scorePercentage . "%).";
    $actionUrl = "student-result-history.html";

    if ($badgeLevel !== null) {
        $message .= " Your Level " . $badgeLevel . " course badge is unlocked on your Badges page.";
        $actionUrl = "student-badges.html#studentBadgeResult" . $resultId;
    }

    $notificationType = "result_notification";
    $notificationStmt = mysqli_prepare($conn, "INSERT INTO notifications (student_id, notification_type, title, message, action_url)
                                               VALUES (?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($notificationStmt, "issss", $studentId, $notificationType, $title, $message, $actionUrl);
    mysqli_stmt_execute($notificationStmt);

    echo json_encode([
        "status" => true,
        "message" => "Evaluation saved successfully",
        "obtained_marks" => $obtainedMarks,
        "total_marks" => $totalMarks,
        "score_percentage" => $scorePercentage,
        "badge_unlocked" => $badgeLevel !== null,
        "badge_level" => $badgeLevel
    ]);
} else {
    echo json_encode(["status" => false, "message" => "Evaluation save failed", "error" => mysqli_error($conn)]);
}

?>
