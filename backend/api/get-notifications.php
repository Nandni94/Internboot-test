<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

include("../config/db.php");
include("../config/notification-schema.php");
include("../config/test-assignment-schema.php");
include("../config/candidate-source.php");

ensureNotificationTables($conn);
ensureStudentTestAssignmentTable($conn);

$studentId = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;
$student = $studentId > 0 ? findCandidateById($studentId) : null;

if ($studentId === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid student ID"
    ]);
    exit();
}

if ($student) {
    $studentId = intval($student["id"]);
}
$studentIdList = $student ? getCandidateAliasListSql($student) : strval($studentId);

$today = new DateTimeImmutable("now", new DateTimeZone("Asia/Kolkata"));
$isSaturday = $today->format("w") === "6";

$studentIdAliases = $student ? getCandidateIdAliases($student) : [$studentId];

if ($isSaturday && !hasCurrentWeekTestSubmissionForIds($conn, $studentIdAliases)) {
    $todayDate = $today->format("Y-m-d");
    $existingStmt = mysqli_prepare($conn, "SELECT id
                                           FROM notifications
                                           WHERE student_id = ?
                                             AND notification_type = 'test_reminder'
                                             AND DATE(created_at) = ?
                                           LIMIT 1");
    mysqli_stmt_bind_param($existingStmt, "is", $studentId, $todayDate);
    mysqli_stmt_execute($existingStmt);
    $existingResult = mysqli_stmt_get_result($existingStmt);

    if (mysqli_num_rows($existingResult) === 0) {
        $title = "Weekly Test Due Today";
        $message = "Your weekly test is due today. Please read the instructions and submit before the window closes.";
        $actionUrl = "#testSection";
        $createdBy = "system";
        $type = "test_reminder";

        $insertStmt = mysqli_prepare($conn, "INSERT INTO notifications
                                            (student_id, notification_type, title, message, action_url, created_by)
                                            VALUES (?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($insertStmt, "isssss", $studentId, $type, $title, $message, $actionUrl, $createdBy);
        mysqli_stmt_execute($insertStmt);
    }
}

$query = "SELECT n.id, n.student_id, n.notification_type, n.title, n.message, n.action_url, n.created_at,
                 CASE WHEN nr.id IS NULL THEN 0 ELSE 1 END AS is_read
          FROM notifications n
          LEFT JOIN notification_reads nr
            ON nr.notification_id = n.id AND nr.student_id = ?
          WHERE (n.student_id IS NULL OR n.student_id IN ({$studentIdList}))
            AND NOT (n.notification_type = 'dashboard_alert'
                     AND n.title IN ('Password Reset Approved', 'Password Reset Rejected'))
          ORDER BY n.created_at DESC, n.id DESC
          LIMIT 30";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $studentId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$notifications = [];
$unreadCount = 0;

while ($row = mysqli_fetch_assoc($result)) {
    $row['is_read'] = intval($row['is_read']);
    if ($row['is_read'] === 0) {
        $unreadCount++;
    }
    $notifications[] = $row;
}

echo json_encode([
    "status" => true,
    "unread_count" => $unreadCount,
    "notifications" => $notifications
]);

?>


