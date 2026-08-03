<?php

function ensureTestResultScoreColumns($conn) {
    static $checked = false;

    if ($checked) {
        return;
    }

    $checked = true;

    $columns = [
        "week_number" => "ALTER TABLE test_results ADD COLUMN week_number INT NOT NULL DEFAULT 1 AFTER course_id",
        "correct_answers" => "ALTER TABLE test_results ADD COLUMN correct_answers INT NOT NULL DEFAULT 0 AFTER obtained_marks",
        "wrong_answers" => "ALTER TABLE test_results ADD COLUMN wrong_answers INT NOT NULL DEFAULT 0 AFTER correct_answers",
        "correct_percentage" => "ALTER TABLE test_results ADD COLUMN correct_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER wrong_answers",
        "wrong_percentage" => "ALTER TABLE test_results ADD COLUMN wrong_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER correct_percentage",
        "score_percentage" => "ALTER TABLE test_results ADD COLUMN score_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER wrong_percentage",
        "manual_scores" => "ALTER TABLE test_results ADD COLUMN manual_scores LONGTEXT DEFAULT NULL AFTER answers",
        "evaluation_status" => "ALTER TABLE test_results ADD COLUMN evaluation_status VARCHAR(20) NOT NULL DEFAULT 'pending' AFTER manual_scores"
    ];

    foreach ($columns as $column => $alterSql) {
        $columnName = mysqli_real_escape_string($conn, $column);
        $result = mysqli_query($conn, "SHOW COLUMNS FROM test_results LIKE '{$columnName}'");

        if ($result && mysqli_num_rows($result) === 0) {
            mysqli_query($conn, $alterSql);
        }
    }

    mysqli_query($conn, "UPDATE test_results
                         SET score_percentage = ROUND((obtained_marks / total_marks) * 100, 2)
                         WHERE total_marks > 0 AND obtained_marks > 0 AND score_percentage = 0");
}

?>
