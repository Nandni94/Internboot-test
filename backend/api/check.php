<?php
include("../config/db.php");
$result = mysqli_query($conn, "SELECT * FROM admins");
$admins = [];
while ($row = mysqli_fetch_assoc($result)) {
    $admins[] = $row;
}
echo json_encode($admins);
?>
