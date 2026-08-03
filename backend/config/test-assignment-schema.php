<?php

require_once __DIR__ . "/question-policy.php";

if (!defined("TEST_ASSIGNMENT_QUESTION_LIMIT")) {
    define("TEST_ASSIGNMENT_QUESTION_LIMIT", QUESTION_BANK_SIZE);
}

if (!defined("MAX_WEEKLY_TESTS")) {
    define("MAX_WEEKLY_TESTS", 4);
}

function ensureStudentTestAssignmentColumn($conn, $columnName, $alterSql) {
    $columnName = mysqli_real_escape_string($conn, $columnName);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM student_test_assignments LIKE '{$columnName}'");

    if ($result && mysqli_num_rows($result) === 0) {
        mysqli_query($conn, $alterSql);
    }
}

function studentTestAssignmentIndexExists($conn, $indexName) {
    $indexName = mysqli_real_escape_string($conn, $indexName);
    $result = mysqli_query($conn, "SHOW INDEX FROM student_test_assignments WHERE Key_name = '{$indexName}'");

    return $result && mysqli_num_rows($result) > 0;
}

function ensureStudentTestAssignmentTable($conn) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS student_test_assignments (
        id INT NOT NULL AUTO_INCREMENT,
        student_id INT NOT NULL,
        course_id INT NOT NULL,
        week_number INT NOT NULL DEFAULT 1,
        question_ids LONGTEXT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'assigned',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        submitted_at TIMESTAMP NULL DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY student_course_week (student_id, course_id, week_number),
        KEY student_id (student_id),
        KEY course_id (course_id),
        KEY week_number (week_number),
        KEY status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    ensureStudentTestAssignmentColumn($conn, "week_number", "ALTER TABLE student_test_assignments ADD COLUMN week_number INT NOT NULL DEFAULT 1 AFTER course_id");

    if (studentTestAssignmentIndexExists($conn, "student_course")) {
        mysqli_query($conn, "ALTER TABLE student_test_assignments DROP INDEX student_course");
    }

    if (!studentTestAssignmentIndexExists($conn, "student_course_week")) {
        mysqli_query($conn, "ALTER TABLE student_test_assignments ADD UNIQUE KEY student_course_week (student_id, course_id, week_number)");
    }

    if (!studentTestAssignmentIndexExists($conn, "week_number")) {
        mysqli_query($conn, "ALTER TABLE student_test_assignments ADD KEY week_number (week_number)");
    }
}

function getCurrentWeeklyTestWindow() {
    $daysSinceSaturday = (intval(date("w")) - 6 + 7) % 7;
    $weekStartTimestamp = strtotime("-{$daysSinceSaturday} days", strtotime(date("Y-m-d 00:00:00")));

    return [
        "start" => date("Y-m-d 00:00:00", $weekStartTimestamp),
        "end" => date("Y-m-d 00:00:00", strtotime("+7 days", $weekStartTimestamp))
    ];
}

function normalizeStudentIdList($studentIds) {
    $ids = [];

    foreach ($studentIds as $studentId) {
        $id = intval($studentId);
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return count($ids) > 0 ? implode(",", array_map("intval", array_values($ids))) : "0";
}

function getWeeklyTestProgressForIds($conn, $studentIds) {
    $studentIdList = normalizeStudentIdList($studentIds);
    $result = mysqli_query($conn, "SELECT COUNT(*) AS completed_tests
                                   FROM test_results
                                   WHERE student_id IN ({$studentIdList})");
    $row = $result ? mysqli_fetch_assoc($result) : null;
    $completedTests = intval($row["completed_tests"] ?? 0);
    $nextWeekNumber = $completedTests + 1;
    $isComplete = $completedTests >= MAX_WEEKLY_TESTS;

    return [
        "completed_tests" => $completedTests,
        "next_week_number" => $isComplete ? MAX_WEEKLY_TESTS : $nextWeekNumber,
        "max_weekly_tests" => MAX_WEEKLY_TESTS,
        "is_complete" => $isComplete
    ];
}

function hasCurrentWeekTestSubmissionForIds($conn, $studentIds) {
    $window = getCurrentWeeklyTestWindow();
    $studentIdList = normalizeStudentIdList($studentIds);
    $stmt = mysqli_prepare($conn, "SELECT id
                                   FROM test_results
                                   WHERE student_id IN ({$studentIdList})
                                     AND submitted_at >= ?
                                     AND submitted_at < ?
                                   LIMIT 1");
    mysqli_stmt_bind_param($stmt, "ss", $window["start"], $window["end"]);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    return $result && mysqli_num_rows($result) > 0;
}

function hasCurrentWeekTestSubmission($conn, $studentId) {
    return hasCurrentWeekTestSubmissionForIds($conn, [intval($studentId)]);
}

function normalizeAssignedQuestionIds($questionIds) {
    if (!is_array($questionIds)) {
        return [];
    }

    $cleanIds = [];
    foreach ($questionIds as $questionId) {
        $id = intval($questionId);
        if ($id > 0) {
            $cleanIds[] = $id;
        }
    }

    return array_values(array_unique($cleanIds));
}

function normalizeWeeklyTestNumber($weekNumber) {
    $weekNumber = intval($weekNumber);

    if ($weekNumber < 1) {
        return 1;
    }

    return min($weekNumber, MAX_WEEKLY_TESTS);
}

function getStoredAssignmentQuestionIds($conn, $studentId, $courseId, $weekNumber = 1) {
    $weekNumber = normalizeWeeklyTestNumber($weekNumber);
    $stmt = mysqli_prepare($conn, "SELECT question_ids
                                   FROM student_test_assignments
                                   WHERE student_id = ? AND course_id = ? AND week_number = ?
                                   LIMIT 1");
    mysqli_stmt_bind_param($stmt, "iii", $studentId, $courseId, $weekNumber);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (!$result || mysqli_num_rows($result) === 0) {
        return [];
    }

    $row = mysqli_fetch_assoc($result);
    $ids = json_decode($row["question_ids"] ?? "[]", true);
    return normalizeAssignedQuestionIds($ids);
}

function createStudentQuestionAssignment($conn, $studentId, $courseId, $weekNumber = 1, $limit = TEST_ASSIGNMENT_QUESTION_LIMIT) {
    $weekNumber = normalizeWeeklyTestNumber($weekNumber);
    $questionStmt = mysqli_prepare($conn, "SELECT id FROM questions WHERE course_id = ?");
    mysqli_stmt_bind_param($questionStmt, "i", $courseId);
    mysqli_stmt_execute($questionStmt);
    $questionResult = mysqli_stmt_get_result($questionStmt);

    $questionIds = [];
    while ($row = mysqli_fetch_assoc($questionResult)) {
        $questionIds[] = intval($row["id"]);
    }

    shuffle($questionIds);

    $limit = intval($limit);
    if ($limit > 0 && count($questionIds) < $limit) {
        return [];
    }

    if ($limit > 0 && count($questionIds) > $limit) {
        $questionIds = array_slice($questionIds, 0, $limit);
    }

    $questionIds = normalizeAssignedQuestionIds($questionIds);
    $questionIdsJson = json_encode($questionIds);
    $status = "assigned";

    $insertStmt = mysqli_prepare($conn, "INSERT INTO student_test_assignments (student_id, course_id, week_number, question_ids, status)
                                         VALUES (?, ?, ?, ?, ?)
                                         ON DUPLICATE KEY UPDATE
                                            question_ids = VALUES(question_ids),
                                            status = VALUES(status),
                                            created_at = CURRENT_TIMESTAMP,
                                            submitted_at = NULL");
    mysqli_stmt_bind_param($insertStmt, "iiiss", $studentId, $courseId, $weekNumber, $questionIdsJson, $status);
    mysqli_stmt_execute($insertStmt);

    $storedIds = getStoredAssignmentQuestionIds($conn, $studentId, $courseId, $weekNumber);
    return count($storedIds) > 0 ? $storedIds : $questionIds;
}

function getOrCreateStudentQuestionAssignment($conn, $studentId, $courseId, $weekNumber = 1, $limit = TEST_ASSIGNMENT_QUESTION_LIMIT) {
    ensureStudentTestAssignmentTable($conn);

    $weekNumber = normalizeWeeklyTestNumber($weekNumber);
    $storedIds = getStoredAssignmentQuestionIds($conn, $studentId, $courseId, $weekNumber);
    if (count($storedIds) === intval($limit)) {
        return $storedIds;
    }

    return createStudentQuestionAssignment($conn, $studentId, $courseId, $weekNumber, $limit);
}

function markStudentQuestionAssignmentSubmitted($conn, $studentId, $courseId, $weekNumber = 1) {
    ensureStudentTestAssignmentTable($conn);

    $weekNumber = normalizeWeeklyTestNumber($weekNumber);
    $status = "submitted";
    $stmt = mysqli_prepare($conn, "UPDATE student_test_assignments
                                   SET status = ?, submitted_at = CURRENT_TIMESTAMP
                                   WHERE student_id = ? AND course_id = ? AND week_number = ?");
    mysqli_stmt_bind_param($stmt, "siii", $status, $studentId, $courseId, $weekNumber);
    mysqli_stmt_execute($stmt);
}

function getQuestionOrderSql($questionIds) {
    $ids = normalizeAssignedQuestionIds($questionIds);
    if (count($ids) === 0) {
        return "0";
    }

    return implode(",", array_map("intval", $ids));
}

?>
