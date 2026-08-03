<?php

function base64UrlEncode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function createJwtToken($payload) {
    $secret = "internboot-local-jwt-secret-change-before-production";
    $header = [
        "typ" => "JWT",
        "alg" => "HS256"
    ];

    $payload["iat"] = time();
    $payload["exp"] = time() + (60 * 60 * 8);

    $headerEncoded = base64UrlEncode(json_encode($header));
    $payloadEncoded = base64UrlEncode(json_encode($payload));
    $signature = hash_hmac("sha256", $headerEncoded . "." . $payloadEncoded, $secret, true);

    return $headerEncoded . "." . $payloadEncoded . "." . base64UrlEncode($signature);
}

?>
