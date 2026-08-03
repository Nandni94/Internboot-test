<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
http_response_code(410);

echo json_encode([
    "status" => false,
    "message" => "Password reset approvals have been removed. Students can reset passwords using email OTP verification."
]);

?>
