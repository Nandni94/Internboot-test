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

$sheetStudentRows = readCandidateRows();
$sheetStudentsByAnyId = mapCandidatesByAnyId($sheetStudentRows);
$sheetStudentIdList = getCandidateIdListSql($sheetStudentRows);

function resolveAdminResultStudent($studentId, $sheetStudentsByAnyId) {
    $studentId = intval($studentId);

    if (isset($sheetStudentsByAnyId[$studentId])) {
        return [
            "name" => $sheetStudentsByAnyId[$studentId]["name"],
            "email" => $sheetStudentsByAnyId[$studentId]["email"],
            "course_name" => $sheetStudentsByAnyId[$studentId]["course"]
        ];
    }

    return null;
}

$resultsQuery = mysqli_query($conn, "SELECT id, student_id, course_id, total_questions, total_marks, obtained_marks,
                                            correct_answers, wrong_answers, correct_percentage, wrong_percentage,
                                            score_percentage, evaluation_status, submitted_at
                                     FROM test_results
                                     WHERE student_id IN ({$sheetStudentIdList})
                                     ORDER BY submitted_at DESC, id DESC");

if (!$resultsQuery) {
    echo json_encode([
        "status" => false,
        "message" => "Results query failed",
        "error" => mysqli_error($conn)
    ]);
    exit();
}

$results = [];
while ($row = mysqli_fetch_assoc($resultsQuery)) {
    $student = resolveAdminResultStudent($row["student_id"], $sheetStudentsByAnyId);
    if (!$student) {
        continue;
    }

    $storedScorePercentage = floatval($row["score_percentage"] ?? 0);
    $obtainedMarks = intval($row["obtained_marks"]);
    $totalMarks = intval($row["total_marks"]);
    $percentage = $storedScorePercentage > 0 || $obtainedMarks === 0
        ? $storedScorePercentage
        : ($totalMarks > 0 ? round(($obtainedMarks / $totalMarks) * 100, 2) : 0);

    $row["name"] = $student["name"];
    $row["email"] = $student["email"];
    $row["course_name"] = $student["course_name"];
    $row["percentage"] = $percentage;
    $row["evaluation_status"] = $row["evaluation_status"] ?: "pending";
    $row["result_status"] = $totalMarks > 0 && $percentage >= $passPercentage ? "Pass" : "Fail";
    $results[] = $row;
}

echo json_encode([
    "status" => true,
    "results" => $results,
    "total" => count($results)
]);

?>
