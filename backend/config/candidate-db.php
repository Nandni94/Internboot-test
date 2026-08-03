<?php

// InternBoot registration database credentials go here.
// For local XAMPP testing, CANDIDATE_DB_HOST must be the Hostinger MySQL host,
// not localhost. On Hostinger live hosting, localhost may work if the portal
// and registration DB are on the same hosting account/server.
define("CANDIDATE_DB_ENABLED", true);
define("CANDIDATE_DB_HOST", "localhost");
define("CANDIDATE_DB_PORT", 3306);
define("CANDIDATE_DB_USER", "u293157276_main_db");
define("CANDIDATE_DB_PASSWORD", "NewRegistration@123");
define("CANDIDATE_DB_NAME", "u293157276_registration");

// Registration/intern tables used for student email and password verification.
define("CANDIDATE_DB_TABLES", [ "students"]);

?>
