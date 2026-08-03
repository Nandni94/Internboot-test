<?php

function ensurePasswordResetOtpTable($conn) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS password_reset_otps (
        id INT NOT NULL AUTO_INCREMENT,
        student_id INT NOT NULL,
        email VARCHAR(255) NOT NULL,
        otp_hash VARCHAR(255) NOT NULL,
        attempts INT NOT NULL DEFAULT 0,
        expires_at DATETIME NOT NULL,
        consumed_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY student_id (student_id),
        KEY email (email),
        KEY expires_at (expires_at),
        KEY consumed_at (consumed_at),
        KEY created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

?>
