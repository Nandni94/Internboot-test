<?php

date_default_timezone_set("Asia/Kolkata");

function ensureTestScheduleTable($conn) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS test_schedules (
        id INT NOT NULL AUTO_INCREMENT,
        title VARCHAR(150) NOT NULL DEFAULT 'Weekly Test Window',
        opens_at DATETIME NULL DEFAULT NULL,
        closes_at DATETIME NULL DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY is_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

function getActiveTestSchedule($conn) {
    ensureTestScheduleTable($conn);

    $result = mysqli_query($conn, "SELECT id, title, opens_at, closes_at, is_active, updated_at
                                   FROM test_schedules
                                   ORDER BY is_active DESC, updated_at DESC, id DESC
                                   LIMIT 1");

    if (!$result || mysqli_num_rows($result) === 0) {
        return null;
    }

    return mysqli_fetch_assoc($result);
}

function getTestScheduleStatus($conn) {
    $schedule = getActiveTestSchedule($conn);

    if (!$schedule || intval($schedule["is_active"]) !== 1) {
        return [
            "configured" => false,
            "is_open" => true,
            "message" => "",
            "schedule" => $schedule
        ];
    }

    $now = time();
    $opensAt = !empty($schedule["opens_at"]) ? strtotime($schedule["opens_at"]) : null;
    $closesAt = !empty($schedule["closes_at"]) ? strtotime($schedule["closes_at"]) : null;

    if ($opensAt && $now < $opensAt) {
        return [
            "configured" => true,
            "is_open" => false,
            "message" => "Test window has not opened yet. It opens at " . date("d M Y, h:i A", $opensAt) . ".",
            "schedule" => $schedule
        ];
    }

    if ($closesAt && $now > $closesAt) {
        return [
            "configured" => true,
            "is_open" => false,
            "message" => "Test window is closed. Please contact admin for the next schedule.",
            "schedule" => $schedule
        ];
    }

    return [
        "configured" => true,
        "is_open" => true,
        "message" => "",
        "schedule" => $schedule
    ];
}

?>
