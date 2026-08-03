<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

include("../config/db.php");
include("../config/result-schema.php");
include("../config/candidate-source.php");
include("../config/test-assignment-schema.php");
include("../config/test-schedule-schema.php");

ensureTestResultScoreColumns($conn);
ensureStudentTestAssignmentTable($conn);
ensureTestScheduleTable($conn);

$passPercentage = 40;
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid student ID"
    ]);
    exit();
}

$student = findCandidateById($id);

if ($student) {
    $studentIdList = getCandidateAliasListSql($student);

    $courseStmt = mysqli_prepare($conn, "SELECT id FROM courses WHERE course_name = ? LIMIT 1");
    mysqli_stmt_bind_param($courseStmt, "s", $student['question_course']);
    mysqli_stmt_execute($courseStmt);
    $courseResult = mysqli_stmt_get_result($courseStmt);
    $course = mysqli_fetch_assoc($courseResult);
    $courseId = $course ? intval($course['id']) : 0;

    $totalQuestions = 0;
    if ($courseId > 0) {
        $questionStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total_questions FROM questions WHERE course_id = ?");
        mysqli_stmt_bind_param($questionStmt, "i", $courseId);
        mysqli_stmt_execute($questionStmt);
        $questionResult = mysqli_stmt_get_result($questionStmt);
        $questionStats = mysqli_fetch_assoc($questionResult);
        $totalQuestions = intval($questionStats['total_questions'] ?? 0);
    }

    $latestResult = null;
    $attemptedQuestions = 0;
    $totalMarks = 0;
    $obtainedMarks = 0;
    $percentage = 0;
    $correctAnswers = 0;
    $wrongAnswers = 0;
    $correctPercentage = 0;
    $wrongPercentage = 0;
    $evaluationStatus = "pending";
    $submittedAt = null;
    $completedTests = 0;
    $weeklyProgress = null;
    $testHistory = [];
    $badges = [];
    $badgeMap = [];
    $courseResultNumbers = [];

    $countResult = mysqli_query($conn, "SELECT COUNT(*) AS completed_tests FROM test_results WHERE student_id IN ({$studentIdList})");
    $countRow = mysqli_fetch_assoc($countResult);
    $completedTests = intval($countRow['completed_tests'] ?? 0);

    $resultStmt = mysqli_prepare($conn, "SELECT total_questions, total_marks, obtained_marks, correct_answers, wrong_answers,
                                                correct_percentage, wrong_percentage, score_percentage, evaluation_status, answers, submitted_at
                                         FROM test_results
                                         WHERE student_id IN ({$studentIdList})
                                         ORDER BY submitted_at DESC, id DESC
                                         LIMIT 1");
    mysqli_stmt_execute($resultStmt);
    $latestResultData = mysqli_stmt_get_result($resultStmt);

    if (mysqli_num_rows($latestResultData) > 0) {
        $latestResult = mysqli_fetch_assoc($latestResultData);
        $answers = json_decode($latestResult['answers'], true);
        $attemptedQuestions = is_array($answers) ? count(array_filter($answers, function ($answer) {
            return trim(strval($answer)) !== "";
        })) : 0;
        $totalQuestions = intval($latestResult['total_questions']) > 0 ? intval($latestResult['total_questions']) : $totalQuestions;
        $totalMarks = intval($latestResult['total_marks']);
        $obtainedMarks = intval($latestResult['obtained_marks']);
        $storedScorePercentage = floatval($latestResult['score_percentage'] ?? 0);
        $percentage = $storedScorePercentage > 0 || $obtainedMarks === 0
            ? $storedScorePercentage
            : ($totalMarks > 0 ? round(($obtainedMarks / $totalMarks) * 100, 2) : 0);
        $correctAnswers = intval($latestResult['correct_answers'] ?? 0);
        $wrongAnswers = intval($latestResult['wrong_answers'] ?? max(0, $totalQuestions - $correctAnswers));
        $correctPercentage = floatval($latestResult['correct_percentage'] ?? 0);
        $wrongPercentage = floatval($latestResult['wrong_percentage'] ?? 0);
        $evaluationStatus = $latestResult['evaluation_status'] ?: "pending";
        $submittedAt = $latestResult['submitted_at'];
    }

    $historyStmt = mysqli_prepare($conn, "SELECT tr.id, tr.course_id, tr.week_number, tr.total_questions, tr.total_marks, tr.obtained_marks,
                                                 tr.correct_answers, tr.wrong_answers, tr.correct_percentage,
                                                 tr.wrong_percentage, tr.score_percentage, tr.evaluation_status,
                                                 tr.submitted_at, c.course_name
                                          FROM test_results tr
                                          LEFT JOIN courses c ON c.id = tr.course_id
                                          WHERE tr.student_id IN ({$studentIdList})
                                          ORDER BY tr.submitted_at ASC, tr.id ASC");
    mysqli_stmt_execute($historyStmt);
    $historyResult = mysqli_stmt_get_result($historyStmt);

    $allHistory = [];
    while ($historyRow = mysqli_fetch_assoc($historyResult)) {
        $allHistory[] = $historyRow;
    }

    $historyItems = [];
    foreach ($allHistory as $historyRow) {
        $courseId = intval($historyRow["course_id"] ?? 0);
        $courseName = $historyRow["course_name"] ?: $student["question_course"];
        $courseKey = $courseId > 0 ? "course-" . $courseId : "course-" . strtolower(trim($courseName));
        $courseResultNumbers[$courseKey] = intval($courseResultNumbers[$courseKey] ?? 0) + 1;
        $courseResultNumber = $courseResultNumbers[$courseKey];
        $storedWeekNumber = intval($historyRow["week_number"] ?? 0);
        $weekNumber = $storedWeekNumber > 1 || $courseResultNumber === 1
            ? max(1, $storedWeekNumber)
            : $courseResultNumber;
        $historyTotalMarks = intval($historyRow['total_marks'] ?? 0);
        $historyObtainedMarks = intval($historyRow['obtained_marks'] ?? 0);
        $historyScorePercentage = floatval($historyRow['score_percentage'] ?? 0);
        $historyEvaluationStatus = $historyRow['evaluation_status'] ?: "pending";
        $historyVisible = $historyEvaluationStatus === "reviewed";
        $historyPercentage = $historyScorePercentage > 0 || $historyObtainedMarks === 0
            ? $historyScorePercentage
            : ($historyTotalMarks > 0 ? round(($historyObtainedMarks / $historyTotalMarks) * 100, 2) : 0);

        $historyStatus = $historyVisible && $historyTotalMarks > 0 && $historyPercentage >= $passPercentage ? "Pass" : ($historyVisible ? "Fail" : "");
        $historyItem = [
            "id" => intval($historyRow["id"]),
            "week_number" => $weekNumber,
            "course" => $courseName,
            "total_questions" => intval($historyRow["total_questions"] ?? 0),
            "total_marks" => $historyTotalMarks,
            "obtained_marks" => $historyVisible ? $historyObtainedMarks : null,
            "score_percentage" => $historyVisible ? $historyPercentage : null,
            "correct_answers" => $historyVisible ? intval($historyRow["correct_answers"] ?? 0) : null,
            "wrong_answers" => $historyVisible ? intval($historyRow["wrong_answers"] ?? 0) : null,
            "correct_percentage" => $historyVisible ? floatval($historyRow["correct_percentage"] ?? 0) : null,
            "wrong_percentage" => $historyVisible ? floatval($historyRow["wrong_percentage"] ?? 0) : null,
            "evaluation_status" => $historyEvaluationStatus,
            "result_status" => $historyStatus,
            "score_visible" => $historyVisible,
            "submitted_at" => $historyRow["submitted_at"]
        ];

        $historyItems[] = $historyItem;

        if ($weekNumber >= 1 && $weekNumber <= 4 && $historyStatus === "Pass") {
            $badgeKey = $courseKey . "-level-" . $weekNumber;

            if (!isset($badgeMap[$badgeKey])) {
                $badgeMap[$badgeKey] = [
                    "id" => "IB-" . ($courseId > 0 ? $courseId : substr(md5($courseName), 0, 8)) . "-L" . $weekNumber . "-" . $id,
                    "course_id" => $courseId,
                    "level" => $weekNumber,
                    "week_number" => $weekNumber,
                    "title" => "Level " . $weekNumber . " Completed",
                    "student_name" => $student["name"],
                    "course" => $courseName,
                    "star_count" => $weekNumber,
                    "image" => "assets/badges/b" . $weekNumber . ".png",
                    "score_percentage" => $historyPercentage,
                    "issued_on" => $historyRow["submitted_at"],
                    "result_id" => intval($historyRow["id"])
                ];
            }
        }
    }

    $badges = array_values($badgeMap);
    usort($badges, function ($left, $right) {
        $courseCompare = strcasecmp(strval($left["course"] ?? ""), strval($right["course"] ?? ""));
        return $courseCompare !== 0 ? $courseCompare : intval($left["level"] ?? 0) - intval($right["level"] ?? 0);
    });

    $testHistory = array_slice(array_reverse($historyItems), 0, 8);

    $progress = $totalQuestions > 0 ? round(($attemptedQuestions / $totalQuestions) * 100, 2) : 0;

    $student['progress'] = $progress;
    $student['attempted_questions'] = $attemptedQuestions;
    $student['total_questions'] = $totalQuestions;
    $student['obtained_marks'] = $obtainedMarks;
    $student['total_marks'] = $totalMarks;
    $student['percentage'] = $percentage;
    $student['score_percentage'] = $percentage;
    $student['evaluation_status'] = $evaluationStatus;
    $student['score_visible'] = $evaluationStatus === "reviewed";
    $student['pass_percentage'] = $passPercentage;
    $student['result_status'] = $totalMarks > 0 && $percentage >= $passPercentage ? "Pass" : "Fail";
    $student['correct_answers'] = $correctAnswers;
    $student['wrong_answers'] = $wrongAnswers;
    $student['correct_percentage'] = $correctPercentage;
    $student['wrong_percentage'] = $wrongPercentage;
    $weeklyProgress = getWeeklyTestProgressForIds($conn, getCandidateIdAliases($student));
    $currentWeekSubmitted = hasCurrentWeekTestSubmissionForIds($conn, getCandidateIdAliases($student));
    $testLockMessage = "";
    if ($weeklyProgress["is_complete"]) {
        $testLockMessage = "You have completed all 4 weekly tests for this month.";
    } elseif ($currentWeekSubmitted) {
        $testLockMessage = "You have already submitted this week's test. You will be eligible again in the next Saturday test window.";
    }

    $student['completed_tests'] = $completedTests;
    $student['next_week_number'] = intval($weeklyProgress["next_week_number"]);
    $student['max_weekly_tests'] = intval($weeklyProgress["max_weekly_tests"]);
    $student['weekly_tests_complete'] = boolval($weeklyProgress["is_complete"]);
    $student['last_submitted_at'] = $submittedAt;
    $student['current_week_submitted'] = $currentWeekSubmitted;
    $student['test_attempt_locked'] = $currentWeekSubmitted || boolval($weeklyProgress["is_complete"]);
    $student['test_lock_message'] = $testLockMessage;
    $student['test_history'] = $testHistory;
    $student['badges'] = $badges;
    $student['badge_count'] = count($badges);
    $student['current_level'] = count($badges) > 0 ? max(array_map(function ($badge) {
        return intval($badge["level"]);
    }, $badges)) : 0;
    $student['test_schedule'] = getTestScheduleStatus($conn);

    echo json_encode([
        "status" => true,
        "student" => $student
    ]);
} else {
    echo json_encode([
        "status" => false,
        "message" => "Student not found"
    ]);
}
?>
