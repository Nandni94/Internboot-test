<?php

return [
    "enabled" => true,
    "host" => getenv("MAIL_HOST") ?: "smtp.hostinger.com",
    "port" => intval(getenv("MAIL_PORT") ?: 465),
    "secure" => getenv("MAIL_SECURE") ?: "ssl",
    "username" => getenv("MAIL_USERNAME") ?: "assessment@internboot.com",
    "password" => getenv("MAIL_PASSWORD") ?: "Asses@intern26",
    "from_email" => getenv("MAIL_FROM_EMAIL") ?: (getenv("MAIL_USERNAME") ?: "assessment@internboot.com"),
    "from_name" => getenv("MAIL_FROM_NAME") ?: "InternBoot",
    "timeout" => intval(getenv("MAIL_TIMEOUT") ?: 20),
    "imap_host" => "imap.hostinger.com",
    "imap_port" => 993
];

?>
