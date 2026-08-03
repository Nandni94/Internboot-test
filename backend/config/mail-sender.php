<?php

function getMailConfig() {
    static $config = null;

    if ($config === null) {
        $config = include(__DIR__ . "/mail.php");
    }

    return is_array($config) ? $config : [];
}

function sanitizeMailHeaderValue($value) {
    return trim(str_replace(["\r", "\n"], "", strval($value ?? "")));
}

function encodeMailHeaderValue($value) {
    $value = sanitizeMailHeaderValue($value);
    return "=?UTF-8?B?" . base64_encode($value) . "?=";
}

function formatMailAddress($email, $name = "") {
    $email = sanitizeMailHeaderValue($email);
    $name = sanitizeMailHeaderValue($name);

    if ($name === "") {
        return "<" . $email . ">";
    }

    return encodeMailHeaderValue($name) . " <" . $email . ">";
}

function readSmtpResponse($socket) {
    $response = "";

    while (!feof($socket)) {
        $line = fgets($socket, 515);
        if ($line === false) {
            break;
        }

        $response .= $line;
        if (strlen($line) >= 4 && substr($line, 3, 1) === " ") {
            break;
        }
    }

    return $response;
}

function sendSmtpCommand($socket, $command, $expectedCodes) {
    if ($command !== null) {
        fwrite($socket, $command . "\r\n");
    }

    $response = readSmtpResponse($socket);
    $code = substr($response, 0, 3);
    $expectedCodes = array_map("strval", (array) $expectedCodes);

    if (!in_array($code, $expectedCodes, true)) {
        return [
            "status" => false,
            "response" => trim($response),
            "code" => $code
        ];
    }

    return [
        "status" => true,
        "response" => trim($response),
        "code" => $code
    ];
}

function normalizeSmtpMessage($message) {
    $lines = preg_split("/\r\n|\r|\n/", strval($message));
    $safeLines = [];

    foreach ($lines as $line) {
        $safeLines[] = strpos($line, ".") === 0 ? "." . $line : $line;
    }

    return implode("\r\n", $safeLines);
}

function sendConfiguredMail($toEmail, $toName, $subject, $textBody, $htmlBody = "") {
    $config = getMailConfig();

    if (empty($config["enabled"])) {
        return ["status" => false, "message" => "Email sending is disabled."];
    }

    $host = trim(strval($config["host"] ?? ""));
    $port = intval($config["port"] ?? 0);
    $secure = strtolower(trim(strval($config["secure"] ?? "ssl")));
    $username = trim(strval($config["username"] ?? ""));
    $password = strval($config["password"] ?? "");
    $fromEmail = trim(strval($config["from_email"] ?? $username));
    $fromName = trim(strval($config["from_name"] ?? "InternBoot"));
    $timeout = intval($config["timeout"] ?? 20);

    if ($host === "" || $port <= 0 || $username === "" || $password === "" || $fromEmail === "") {
        return ["status" => false, "message" => "SMTP username, password and from email are required in backend/config/mail.php."];
    }

    $toEmail = trim(strval($toEmail));
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ["status" => false, "message" => "Recipient email is invalid."];
    }

    $transportHost = $secure === "ssl" ? "ssl://" . $host : $host;
    $errno = 0;
    $errstr = "";
    $socket = @stream_socket_client($transportHost . ":" . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);

    if (!$socket) {
        return ["status" => false, "message" => "SMTP connection failed: " . $errstr];
    }

    stream_set_timeout($socket, $timeout);

    $steps = [];
    $steps[] = sendSmtpCommand($socket, null, [220]);
    $steps[] = sendSmtpCommand($socket, "EHLO localhost", [250]);

    if ($secure === "tls") {
        $steps[] = sendSmtpCommand($socket, "STARTTLS", [220]);
        $lastStep = end($steps);
        if (!empty($lastStep["status"])) {
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                return ["status" => false, "message" => "SMTP TLS negotiation failed."];
            }
            $steps[] = sendSmtpCommand($socket, "EHLO localhost", [250]);
        }
    }

    foreach ($steps as $step) {
        if (empty($step["status"])) {
            fclose($socket);
            return ["status" => false, "message" => "SMTP handshake failed: " . ($step["response"] ?? "")];
        }
    }

    $commands = [
        ["AUTH LOGIN", [334]],
        [base64_encode($username), [334]],
        [base64_encode($password), [235]],
        ["MAIL FROM:<" . $fromEmail . ">", [250]],
        ["RCPT TO:<" . $toEmail . ">", [250, 251]],
        ["DATA", [354]]
    ];

    foreach ($commands as $command) {
        $result = sendSmtpCommand($socket, $command[0], $command[1]);
        if (empty($result["status"])) {
            sendSmtpCommand($socket, "QUIT", [221]);
            fclose($socket);
            return ["status" => false, "message" => "SMTP command failed: " . ($result["response"] ?? "")];
        }
    }

    $boundary = "internboot_" . bin2hex(random_bytes(12));
    $subject = sanitizeMailHeaderValue($subject);
    $headers = [
        "Date: " . date(DATE_RFC2822),
        "From: " . formatMailAddress($fromEmail, $fromName),
        "To: " . formatMailAddress($toEmail, $toName),
        "Subject: " . encodeMailHeaderValue($subject),
        "MIME-Version: 1.0",
        "Content-Type: multipart/alternative; boundary=\"" . $boundary . "\""
    ];

    if ($htmlBody === "") {
        $htmlBody = nl2br(htmlspecialchars($textBody, ENT_QUOTES, "UTF-8"));
    }

    $body = "--" . $boundary . "\r\n" .
        "Content-Type: text/plain; charset=UTF-8\r\n" .
        "Content-Transfer-Encoding: 8bit\r\n\r\n" .
        strval($textBody) . "\r\n\r\n" .
        "--" . $boundary . "\r\n" .
        "Content-Type: text/html; charset=UTF-8\r\n" .
        "Content-Transfer-Encoding: 8bit\r\n\r\n" .
        strval($htmlBody) . "\r\n\r\n" .
        "--" . $boundary . "--";

    $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    fwrite($socket, normalizeSmtpMessage($message) . "\r\n.\r\n");

    $result = sendSmtpCommand($socket, null, [250]);
    sendSmtpCommand($socket, "QUIT", [221]);
    fclose($socket);

    if (empty($result["status"])) {
        return ["status" => false, "message" => "SMTP send failed: " . ($result["response"] ?? "")];
    }

    return ["status" => true, "message" => "Email sent successfully."];
}

?>
