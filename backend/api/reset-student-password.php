<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
http_response_code(410);

echo json_encode([
    "status" => false,
    "message" => "The admin approval password reset flow has been removed. Please use the email OTP reset flow from the login page."
]);

?>
