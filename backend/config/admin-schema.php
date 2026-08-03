<?php

function ensureAdminEmailColumn($conn) {
    $result = mysqli_query($conn, "SHOW COLUMNS FROM admins LIKE 'email'");

    if ($result && mysqli_num_rows($result) === 0) {
        mysqli_query($conn, "ALTER TABLE admins ADD COLUMN email VARCHAR(100) DEFAULT NULL AFTER id");
    }

    mysqli_query($conn, "UPDATE admins SET email = 'admin@example.com' WHERE email IS NULL OR email = ''");

    $usernameColumn = mysqli_query($conn, "SHOW COLUMNS FROM admins LIKE 'username'");
    if ($usernameColumn && mysqli_num_rows($usernameColumn) > 0) {
        $usernameIndex = mysqli_query($conn, "SHOW INDEX FROM admins WHERE Key_name = 'username'");
        if ($usernameIndex && mysqli_num_rows($usernameIndex) > 0) {
            mysqli_query($conn, "ALTER TABLE admins DROP INDEX username");
        }

        mysqli_query($conn, "ALTER TABLE admins DROP COLUMN username");
    }
}

?>
