<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

include("../config/db.php");
include("../config/result-schema.php");
include("../config/candidate-source.php");

ensureTestResultScoreColumns($conn);

$passPercentage = 40;

$students = [];

foreach (readCandidateRows() as $candidate) {
    $studentId = intval($candidate["id"]);
    $studentIdList = getCandidateAliasListSql($candidate);

    $historyStmt = mysqli_prepare($conn, "SELECT tr.id, tr.course_id, tr.week_number, tr.total_marks, tr.obtained_marks,
                                                  tr.score_percentage, tr.evaluation_status, tr.submitted_at,
                                                  c.course_name
                                           FROM test_results tr
                                           LEFT JOIN courses c ON c.id = tr.course_id
                                           WHERE tr.student_id IN ({$studentIdList})
                                           ORDER BY tr.submitted_at ASC, tr.id ASC");
    mysqli_stmt_execute($historyStmt);
    $historyResult = mysqli_stmt_get_result($historyStmt);

    $badgeMap = [];
    $courseResultNumbers = [];

    while ($row = mysqli_fetch_assoc($historyResult)) {
        $courseId = intval($row["course_id"] ?? 0);
        $courseName = trim(strval($row["course_name"] ?? ""));
        $courseName = $courseName !== "" ? $courseName : $candidate["course"];
        $courseKey = $courseId > 0 ? "course-" . $courseId : "course-" . strtolower($courseName);
        $courseResultNumbers[$courseKey] = intval($courseResultNumbers[$courseKey] ?? 0) + 1;
        $courseResultNumber = $courseResultNumbers[$courseKey];
        $storedWeekNumber = intval($row["week_number"] ?? 0);
        $weekNumber = $storedWeekNumber > 1 || $courseResultNumber === 1
            ? max(1, $storedWeekNumber)
            : $courseResultNumber;

        if ($weekNumber < 1 || $weekNumber > 4) {
            continue;
        }

        $totalMarks = intval($row["total_marks"] ?? 0);
        $obtainedMarks = intval($row["obtained_marks"] ?? 0);
        $scorePercentage = floatval($row["score_percentage"] ?? 0);
        $evaluationStatus = $row["evaluation_status"] ?: "pending";
        $visible = $evaluationStatus === "reviewed";
        $percentage = $scorePercentage > 0 || $obtainedMarks === 0
            ? $scorePercentage
            : ($totalMarks > 0 ? round(($obtainedMarks / $totalMarks) * 100, 2) : 0);

        $isPass = $visible && $totalMarks > 0 && $percentage >= $passPercentage;

        if ($isPass) {
            $badgeKey = $courseKey . "-level-" . $weekNumber;

            if (!isset($badgeMap[$badgeKey])) {
                $badgeMap[$badgeKey] = [
                    "id" => "IB-" . ($courseId > 0 ? $courseId : substr(md5($courseName), 0, 8)) . "-L" . $weekNumber . "-" . $studentId,
                    "course_id" => $courseId,
                    "level" => $weekNumber,
                    "week_number" => $weekNumber,
                    "title" => "Level " . $weekNumber . " Completed",
                    "course" => $courseName,
                    "star_count" => $weekNumber,
                    "image" => "assets/badges/b" . $weekNumber . ".png",
                    "score_percentage" => $percentage,
                    "issued_on" => $row["submitted_at"],
                    "result_id" => intval($row["id"])
                ];
            }
        }
    }

    $badges = array_values($badgeMap);
    usort($badges, function ($left, $right) {
        $courseCompare = strcasecmp(strval($left["course"] ?? ""), strval($right["course"] ?? ""));
        return $courseCompare !== 0 ? $courseCompare : intval($left["level"] ?? 0) - intval($right["level"] ?? 0);
    });

    $currentLevel = count($badges) > 0 ? max(array_map(function ($badge) {
        return intval($badge["level"]);
    }, $badges)) : 0;

    $students[] = [
        "id" => $studentId,
        "name" => $candidate["name"],
        "email" => $candidate["email"],
        "course" => $candidate["course"],
        "badges" => $badges,
        "badge_count" => count($badges),
        "current_level" => $currentLevel
    ];
}

echo json_encode([
    "status" => true,
    "students" => $students,
    "total" => count($students)
]);

?>
