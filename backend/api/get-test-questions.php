<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

include("../config/db.php");
include("../config/candidate-source.php");
include("../config/test-assignment-schema.php");
include("../config/test-schedule-schema.php");

ensureStudentTestAssignmentTable($conn);
ensureTestScheduleTable($conn);

$studentId = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;
$requestedCourseId = isset($_GET['course_id']) ? intval($_GET['course_id']) : 0;
$weekNumber = null;

if ($requestedCourseId > 0) {
    $courseQuery = "SELECT id, course_name FROM courses WHERE id = ? LIMIT 1";
    $courseStmt = mysqli_prepare($conn, $courseQuery);
    mysqli_stmt_bind_param($courseStmt, "i", $requestedCourseId);
    mysqli_stmt_execute($courseStmt);
    $courseResult = mysqli_stmt_get_result($courseStmt);

    if (mysqli_num_rows($courseResult) === 0) {
        echo json_encode([
            "status" => false,
            "message" => "Selected course category not found"
        ]);
        exit();
    }

    $course = mysqli_fetch_assoc($courseResult);
} else {
    if ($studentId === 0) {
        echo json_encode([
            "status" => false,
            "message" => "Please login again"
        ]);
        exit();
    }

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
            "code" => "test_window_closed",
            "message" => $scheduleStatus["message"],
            "schedule" => $scheduleStatus["schedule"]
        ]);
        exit();
    }

    if (hasCurrentWeekTestSubmissionForIds($conn, $studentIdAliases)) {
        echo json_encode([
            "status" => false,
            "code" => "test_attempt_locked",
            "message" => "You have already submitted this week's test. You will be eligible again in the next Saturday test window."
        ]);
        exit();
    }

    $weeklyProgress = getWeeklyTestProgressForIds($conn, $studentIdAliases);
    if ($weeklyProgress["is_complete"]) {
        echo json_encode([
            "status" => false,
            "code" => "monthly_tests_complete",
            "message" => "You have completed all 4 weekly tests for this month."
        ]);
        exit();
    }

    $weekNumber = intval($weeklyProgress["next_week_number"]);

    $courseName = $student['question_course'];

    $courseQuery = "SELECT id, course_name FROM courses WHERE course_name = ? LIMIT 1";
    $courseStmt = mysqli_prepare($conn, $courseQuery);
    mysqli_stmt_bind_param($courseStmt, "s", $courseName);
    mysqli_stmt_execute($courseStmt);
    $courseResult = mysqli_stmt_get_result($courseStmt);

    if (mysqli_num_rows($courseResult) === 0) {
        echo json_encode([
            "status" => false,
            "message" => "No matching course found for this student"
        ]);
        exit();
    }

    $course = mysqli_fetch_assoc($courseResult);
}
$courseId = intval($course['id']);
$assignedQuestionIds = [];

if ($studentId > 0) {
    $assignedQuestionIds = getOrCreateStudentQuestionAssignment($conn, $studentId, $courseId, $weekNumber);
} else {
    $questionIdResult = mysqli_query($conn, "SELECT id FROM questions WHERE course_id = {$courseId}");
    while ($row = mysqli_fetch_assoc($questionIdResult)) {
        $assignedQuestionIds[] = intval($row["id"]);
    }
    shuffle($assignedQuestionIds);
}

$questions = [];
$questionIdList = getQuestionOrderSql($assignedQuestionIds);
if ($questionIdList !== "0") {
    $questionQuery = "SELECT id, question_type, question, option1, option2, option3, option4, marks
                      FROM questions
                      WHERE course_id = ? AND id IN ({$questionIdList})
                      ORDER BY FIELD(id, {$questionIdList})";
    $questionStmt = mysqli_prepare($conn, $questionQuery);
    mysqli_stmt_bind_param($questionStmt, "i", $courseId);
    mysqli_stmt_execute($questionStmt);
    $questionResult = mysqli_stmt_get_result($questionStmt);

    while ($row = mysqli_fetch_assoc($questionResult)) {
        $questions[] = $row;
    }
}

echo json_encode([
    "status" => true,
    "course" => $course['course_name'],
    "week_number" => $studentId > 0 ? $weekNumber : null,
    "max_weekly_tests" => defined("MAX_WEEKLY_TESTS") ? MAX_WEEKLY_TESTS : 4,
    "duration_seconds" => 3600,
    "assignment_locked" => $studentId > 0,
    "questions" => $questions
]);

?>
