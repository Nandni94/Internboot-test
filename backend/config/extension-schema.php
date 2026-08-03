<?php

function ensureExtensionRequestTable($conn) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS extension_requests (
        id INT NOT NULL AUTO_INCREMENT,
        student_id INT NOT NULL,
        request_type VARCHAR(50) NOT NULL DEFAULT 'test_extension',
        requested_until DATE DEFAULT NULL,
        reason TEXT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        admin_note TEXT DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY student_id (student_id),
        KEY status (status),
        KEY created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

?>
