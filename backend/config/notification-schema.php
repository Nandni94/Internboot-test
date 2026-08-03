<?php

function ensureNotificationTables($conn) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS notifications (
        id INT NOT NULL AUTO_INCREMENT,
        student_id INT NULL,
        notification_type VARCHAR(50) NOT NULL DEFAULT 'dashboard_alert',
        title VARCHAR(150) NOT NULL,
        message TEXT NOT NULL,
        action_url VARCHAR(255) DEFAULT NULL,
        created_by VARCHAR(50) NOT NULL DEFAULT 'admin',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY student_id (student_id),
        KEY notification_type (notification_type),
        KEY created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS notification_reads (
        id INT NOT NULL AUTO_INCREMENT,
        notification_id INT NOT NULL,
        student_id INT NOT NULL,
        read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY notification_student (notification_id, student_id),
        KEY student_id (student_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

?>
