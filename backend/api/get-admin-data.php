<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

include("../config/db.php");
include("../config/result-schema.php");
include("../config/notification-schema.php");
include("../config/extension-schema.php");
include("../config/candidate-source.php");

ensureTestResultScoreColumns($conn);
ensureNotificationTables($conn);
ensureExtensionRequestTable($conn);

$passPercentage = 40;
$sheetStudentRows = readCandidateRows();
$sheetStudentsById = [];
foreach ($sheetStudentRows as $sheetStudent) {
    $sheetStudentsById[intval($sheetStudent["id"])] = $sheetStudent;
}
$sheetStudentsByAnyId = mapCandidatesByAnyId($sheetStudentRows);
$sheetStudents = array_values($sheetStudentsById);

$dbStudentsById = [];
$dbStudentsTableResult = mysqli_query($conn, "SHOW TABLES LIKE 'students'");
if ($dbStudentsTableResult && mysqli_num_rows($dbStudentsTableResult) > 0) {
    $dbStudentsResult = mysqli_query($conn, "SELECT id, name, email, course FROM students");
    if ($dbStudentsResult) {
        while ($row = mysqli_fetch_assoc($dbStudentsResult)) {
            $dbStudentsById[intval($row["id"])] = $row;
        }
    }
}

$statsQuery = "SELECT
                  (SELECT COUNT(*) FROM questions) AS total_questions";
$stats = mysqli_fetch_assoc(mysqli_query($conn, $statsQuery));

$totalStudents = count($sheetStudents);
$totalQuestions = intval($stats['total_questions']);
$sheetStudentIdList = getCandidateIdListSql($sheetStudents);
$completedStudentIds = [];
$completedResult = mysqli_query($conn, "SELECT DISTINCT student_id FROM test_results WHERE student_id IN ({$sheetStudentIdList})");
while ($row = mysqli_fetch_assoc($completedResult)) {
    $studentId = intval($row['student_id']);
    if (isset($sheetStudentsByAnyId[$studentId])) {
        $completedStudentIds[intval($sheetStudentsByAnyId[$studentId]["id"])] = true;
    }
}
$completedTests = count($completedStudentIds);
$pendingTests = max(0, $totalStudents - $completedTests);

$students = [];
foreach (array_reverse($sheetStudents) as $sheetStudent) {
    $students[] = [
        "id" => $sheetStudent["id"],
        "name" => $sheetStudent["name"],
        "email" => $sheetStudent["email"],
        "course" => $sheetStudent["course"]
    ];
}

$dbCoursesResult = mysqli_query($conn, "SELECT id, course_name FROM courses ORDER BY course_name ASC");
$dbCoursesByName = [];
$dbCoursesById = [];
while ($row = mysqli_fetch_assoc($dbCoursesResult)) {
    $dbCoursesByName[strtolower($row["course_name"])] = $row;
    $dbCoursesById[intval($row["id"])] = $row;
}

function getAdminStudentDisplay($studentId, $courseId, $sheetStudentsByAnyId, $dbStudentsById, $dbCoursesById) {
    $studentId = intval($studentId);
    $courseId = intval($courseId);

    if (isset($sheetStudentsByAnyId[$studentId])) {
        return [
            "name" => $sheetStudentsByAnyId[$studentId]["name"],
            "email" => $sheetStudentsByAnyId[$studentId]["email"],
            "course" => $sheetStudentsByAnyId[$studentId]["course"]
        ];
    }

    if (isset($dbStudentsById[$studentId])) {
        return [
            "name" => $dbStudentsById[$studentId]["name"] ?: "Student #" . $studentId,
            "email" => $dbStudentsById[$studentId]["email"] ?: "",
            "course" => $dbStudentsById[$studentId]["course"] ?: ($dbCoursesById[$courseId]["course_name"] ?? "")
        ];
    }

    return [
        "name" => "Student #" . $studentId,
        "email" => "",
        "course" => $dbCoursesById[$courseId]["course_name"] ?? ""
    ];
}

$courses = [];
foreach (getCandidateCourses() as $sheetCourse) {
    $courseKey = strtolower($sheetCourse["question_course"] ?: $sheetCourse["course_name"]);
    if (!isset($dbCoursesByName[$courseKey])) {
        continue;
    }

    $courses[] = [
        "id" => $dbCoursesByName[$courseKey]["id"],
        "course_name" => $sheetCourse["course_name"]
    ];
}
usort($courses, function ($a, $b) {
    return strcasecmp($a["course_name"], $b["course_name"]);
});

$questionsResult = mysqli_query($conn, "SELECT q.id, q.question_type, q.question, q.marks, c.course_name
                                        FROM questions q
                                        LEFT JOIN courses c ON c.id = q.course_id
                                        ORDER BY q.id DESC");
$questions = [];
while ($row = mysqli_fetch_assoc($questionsResult)) {
    $questions[] = $row;
}

$notificationsResult = mysqli_query($conn, "SELECT n.id, n.student_id, n.notification_type, n.title, n.message, n.created_at
                                           FROM notifications n
                                           WHERE NOT (n.notification_type = 'dashboard_alert'
                                                      AND n.title IN ('Password Reset Approved', 'Password Reset Rejected'))
                                           ORDER BY n.created_at DESC, n.id DESC
                                           LIMIT 10");
$notifications = [];
while ($row = mysqli_fetch_assoc($notificationsResult)) {
    $row['student_name'] = "";
    $studentId = intval($row['student_id'] ?? 0);

    if ($studentId > 0 && !isset($sheetStudentsByAnyId[$studentId])) {
        continue;
    }

    if ($studentId > 0) {
        $row['student_name'] = $sheetStudentsByAnyId[$studentId]["name"];
    }

    $row['student_name'] = $row['student_name'] ?: "All students";
    $notifications[] = $row;
}

$extensionRequestsResult = mysqli_query($conn, "SELECT er.id, er.student_id, er.request_type, er.requested_until, er.reason, er.status,
                                                      er.admin_note, er.created_at, er.updated_at
                                               FROM extension_requests er
                                               ORDER BY FIELD(er.status, 'pending', 'approved', 'rejected'), er.created_at DESC
                                               LIMIT 30");
$extensionRequests = [];
while ($row = mysqli_fetch_assoc($extensionRequestsResult)) {
    $row['name'] = "";
    $row['email'] = "";
    $row['course'] = "";
    if (isset($sheetStudentsByAnyId[intval($row['student_id'])])) {
        $sheetStudent = $sheetStudentsByAnyId[intval($row['student_id'])];
        $row['name'] = $sheetStudent["name"];
        $row['email'] = $sheetStudent["email"];
        $row['course'] = $sheetStudent["course"];
    }
    $extensionRequests[] = $row;
}


$pendingReviewResult = mysqli_query($conn, "SELECT COUNT(*) AS total
                                            FROM test_results tr
                                            WHERE tr.student_id IN ({$sheetStudentIdList})
                                              AND tr.evaluation_status = 'pending'");
$pendingReviewRow = mysqli_fetch_assoc($pendingReviewResult);
$pendingResultReviews = intval($pendingReviewRow["total"] ?? 0);
$pendingExtensionRequests = count(array_filter($extensionRequests, function ($request) {
    return strtolower(strval($request["status"] ?? "")) === "pending";
}));

$adminAlerts = [];
if ($pendingResultReviews > 0) {
    $adminAlerts[] = [
        "type" => "result_review",
        "title" => "Submitted tests",
        "message" => $pendingResultReviews . " test(s) need review.",
        "count" => $pendingResultReviews,
        "target" => "resultsPanel"
    ];
}
if ($pendingExtensionRequests > 0) {
    $adminAlerts[] = [
        "type" => "extension_request",
        "title" => "Extra time requests",
        "message" => $pendingExtensionRequests . " extra time request(s) pending.",
        "count" => $pendingExtensionRequests,
        "target" => "extensionRequestsPanel"
    ];
}
$adminAlertCount = $pendingResultReviews + $pendingExtensionRequests;

$resultsResult = mysqli_query($conn, "SELECT tr.id, tr.student_id, tr.total_questions, tr.total_marks, tr.obtained_marks,
                                             tr.correct_answers, tr.wrong_answers, tr.correct_percentage,
                                             tr.wrong_percentage, tr.score_percentage, tr.evaluation_status, tr.submitted_at,
                                             tr.course_id
                                      FROM test_results tr
                                      WHERE tr.student_id IN ({$sheetStudentIdList})
                                      ORDER BY tr.submitted_at DESC");
$results = [];
while ($row = mysqli_fetch_assoc($resultsResult)) {
    if (!isset($sheetStudentsByAnyId[intval($row['student_id'])])) {
        continue;
    }

    $studentDisplay = getAdminStudentDisplay($row['student_id'], $row['course_id'], $sheetStudentsByAnyId, $dbStudentsById, $dbCoursesById);
    $row['name'] = $studentDisplay["name"];
    $row['email'] = $studentDisplay["email"];
    $row['course_name'] = $studentDisplay["course"];
    $storedScorePercentage = floatval($row['score_percentage'] ?? 0);
    $obtainedMarks = intval($row['obtained_marks']);
    $row['percentage'] = $storedScorePercentage > 0 || $obtainedMarks === 0
        ? $storedScorePercentage
        : (intval($row['total_marks']) > 0
        ? round((intval($row['obtained_marks']) / intval($row['total_marks'])) * 100, 2)
        : 0);
    $row['evaluation_status'] = $row['evaluation_status'] ?: "completed";
    $row['result_status'] = intval($row['total_marks']) > 0 && floatval($row['percentage']) >= $passPercentage ? "Pass" : "Fail";
    $results[] = $row;
}

$latestResultsSql = "SELECT tr.*
                     FROM test_results tr
                     INNER JOIN (
                         SELECT student_id, MAX(id) AS latest_result_id
                         FROM test_results
                         WHERE evaluation_status = 'reviewed'
                         GROUP BY student_id
                     ) latest ON latest.latest_result_id = tr.id";

$sheetResultFilter = " WHERE tr.student_id IN ({$sheetStudentIdList}) AND tr.evaluation_status = 'reviewed'";

$rankingResult = mysqli_query($conn, $latestResultsSql . $sheetResultFilter . " ORDER BY tr.score_percentage DESC, tr.obtained_marks DESC, tr.submitted_at ASC LIMIT 10");
$candidateRanking = [];
$rank = 1;
while ($row = mysqli_fetch_assoc($rankingResult)) {
    $sheetStudent = $sheetStudentsByAnyId[intval($row["student_id"])];
    $scorePercentage = round(floatval($row["score_percentage"]), 2);
    $candidateRanking[] = [
        "rank" => $rank++,
        "name" => $sheetStudent["name"],
        "email" => $sheetStudent["email"],
        "domain" => $sheetStudent["course"],
        "score_percentage" => $scorePercentage,
        "score" => intval($row["obtained_marks"]) . "/" . intval($row["total_marks"]),
        "result_status" => intval($row["total_marks"]) > 0 && $scorePercentage >= $passPercentage ? "Pass" : "Fail"
    ];
}

$weeklyPerformanceResult = mysqli_query($conn, "SELECT YEARWEEK(submitted_at, 1) AS week_key,
                                                      MIN(DATE(submitted_at)) AS week_start,
                                                      ROUND(AVG(score_percentage), 2) AS average_score,
                                                      COUNT(*) AS attempts
                                               FROM test_results
                                               WHERE student_id IN ({$sheetStudentIdList})
                                                 AND evaluation_status = 'reviewed'
                                               GROUP BY YEARWEEK(submitted_at, 1)
                                               ORDER BY week_key DESC
                                               LIMIT 8");
$weeklyPerformance = [];
while ($row = mysqli_fetch_assoc($weeklyPerformanceResult)) {
    $weeklyPerformance[] = [
        "label" => "Week of " . $row["week_start"],
        "average_score" => floatval($row["average_score"]),
        "attempts" => intval($row["attempts"])
    ];
}
$weeklyPerformance = array_reverse($weeklyPerformance);

$domainWiseMap = [];
$domainAttemptsResult = mysqli_query($conn, "SELECT tr.student_id, tr.score_percentage
                                            FROM test_results tr
                                            WHERE tr.student_id IN ({$sheetStudentIdList})
                                              AND tr.evaluation_status = 'reviewed'");
while ($row = mysqli_fetch_assoc($domainAttemptsResult)) {
    $studentId = intval($row["student_id"]);
    $domain = $sheetStudentsByAnyId[$studentId]["course"] ?: "Unassigned";

    if (!isset($domainWiseMap[$domain])) {
        $domainWiseMap[$domain] = [
            "domain" => $domain,
            "students" => 0,
            "attempts" => 0,
            "score_total" => 0
        ];
    }

    $domainWiseMap[$domain]["students"]++;
    $domainWiseMap[$domain]["attempts"]++;
    $domainWiseMap[$domain]["score_total"] += floatval($row["score_percentage"]);
}

$domainWise = array_values(array_map(function ($row) {
    return [
        "domain" => $row["domain"],
        "students" => intval($row["students"]),
        "attempts" => intval($row["attempts"]),
        "average_score" => $row["attempts"] > 0 ? round($row["score_total"] / $row["attempts"], 2) : 0
    ];
}, $domainWiseMap));
usort($domainWise, function ($a, $b) {
    if ($a["average_score"] === $b["average_score"]) {
        return $b["students"] <=> $a["students"];
    }
    return $b["average_score"] <=> $a["average_score"];
});

$batchWiseMap = [];
$batchWiseResult = mysqli_query($conn, "SELECT DISTINCT tr.student_id
                                        FROM test_results tr
                                        WHERE tr.student_id IN ({$sheetStudentIdList})
                                          AND tr.evaluation_status = 'reviewed'");
while ($row = mysqli_fetch_assoc($batchWiseResult)) {
    $studentId = intval($row["student_id"]);
    $batch = $sheetStudentsByAnyId[$studentId]["internship_start_date"] ?: "Not set";
    if (!isset($batchWiseMap[$batch])) {
        $batchWiseMap[$batch] = 0;
    }
    $batchWiseMap[$batch]++;
}

$batchWise = [];
foreach ($batchWiseMap as $batch => $studentCount) {
    $batchWise[] = [
        "batch" => $batch,
        "students" => intval($studentCount)
    ];
}
$batchWise = array_slice($batchWise, -8);

$weeklyScoresResult = mysqli_query($conn, "SELECT tr.student_id, tr.score_percentage, tr.submitted_at
                                           FROM test_results tr
                                           WHERE tr.student_id IN ({$sheetStudentIdList})
                                             AND tr.evaluation_status = 'reviewed'
                                             AND tr.submitted_at >= DATE_SUB(CURRENT_DATE, INTERVAL 7 DAY)
                                           ORDER BY tr.score_percentage DESC, tr.submitted_at DESC
                                           LIMIT 12");
$weeklyScores = [];
while ($row = mysqli_fetch_assoc($weeklyScoresResult)) {
    $sheetStudent = $sheetStudentsByAnyId[intval($row["student_id"])];
    $scorePercentage = round(floatval($row["score_percentage"]), 2);
    $weeklyScores[] = [
        "name" => $sheetStudent["name"],
        "domain" => $sheetStudent["course"],
        "score_percentage" => $scorePercentage,
        "result_status" => $scorePercentage >= $passPercentage ? "Pass" : "Fail",
        "submitted_at" => $row["submitted_at"]
    ];
}

$notificationStatsResult = mysqli_query($conn, "SELECT notification_type, COUNT(*) AS total
                                                FROM notifications
                                                GROUP BY notification_type
                                                ORDER BY total DESC");
$notificationStats = [];
while ($row = mysqli_fetch_assoc($notificationStatsResult)) {
    $notificationStats[] = [
        "type" => $row["notification_type"],
        "total" => intval($row["total"])
    ];
}

$reports = [
    "weekly_performance" => $weeklyPerformance,
    "domain_wise" => $domainWise,
    "batch_wise" => $batchWise,
    "candidate_ranking" => $candidateRanking,
    "notification_stats" => $notificationStats,
    "weekly_scores" => $weeklyScores
];

echo json_encode([
    "status" => true,
    "totalStudents" => $totalStudents,
        "pendingReviews" => $pendingResultReviews,
"completedTests" => $completedTests,
    "pendingTests" => $pendingTests,
    "students" => $students,
    "courses" => $courses,
    "questions" => $questions,
    "notifications" => $notifications,
    "extension_requests" => $extensionRequests,
    "admin_alerts" => $adminAlerts,
    "admin_alert_count" => $adminAlertCount,
    "results" => $results,
    "reports" => $reports
]);

?>



