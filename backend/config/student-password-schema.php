<?php

function ensureStudentPasswordTable($conn) {
    static $checked = false;

    if ($checked) {
        return;
    }

    $checked = true;

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS student_passwords (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        email VARCHAR(255) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_student_id (student_id),
        UNIQUE KEY unique_email (email)
    )");
}

?>
