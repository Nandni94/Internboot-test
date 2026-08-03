<?php

if (file_exists(__DIR__ . "/candidate-db.php")) {
    require_once __DIR__ . "/candidate-db.php";
}

if (!defined("CANDIDATE_DB_TABLES")) {
    define("CANDIDATE_DB_TABLES", ["students", "candidates", "registrations", "interns"]);
}

function normalizeCandidateText($value) {
    return trim(strval($value ?? ""));
}

function normalizeCandidateEmail($value) {
    return strtolower(normalizeCandidateText($value));
}

function normalizeCandidatePhone($value) {
    return preg_replace("/\D+/", "", normalizeCandidateText($value));
}

function getCandidateIdFromEmail($email) {
    $hash = sprintf("%u", crc32(normalizeCandidateEmail($email)));
    return (intval($hash) % 2000000000) + 1;
}

function getCandidateIdAliases($candidate) {
    $ids = [];

    foreach (["id", "db_id", "legacy_id"] as $key) {
        $id = intval($candidate[$key] ?? 0);
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

function getCandidateIdListSql($candidates) {
    $ids = [];

    foreach ($candidates as $candidate) {
        foreach (getCandidateIdAliases($candidate) as $id) {
            $ids[$id] = $id;
        }
    }

    return count($ids) > 0 ? implode(",", array_map("intval", array_values($ids))) : "0";
}

function getCandidateAliasListSql($candidate) {
    $ids = getCandidateIdAliases($candidate);
    return count($ids) > 0 ? implode(",", array_map("intval", $ids)) : "0";
}

function mapCandidatesByAnyId($candidates) {
    $map = [];

    foreach ($candidates as $candidate) {
        $id = intval($candidate["id"] ?? 0);
        if ($id > 0) {
            $map[$id] = $candidate;
        }
    }

    foreach ($candidates as $candidate) {
        foreach (getCandidateIdAliases($candidate) as $id) {
            $id = intval($id);
            if (!isset($map[$id])) {
                $map[$id] = $candidate;
            }
        }
    }

    return $map;
}

function getQuestionCourseName($courseName) {
    $courseName = normalizeCandidateText($courseName);
    $normalizedCourseName = strtolower(trim(preg_replace("/[_-]+/", " ", $courseName)));
    $aliases = [
        "Sales And Marketing" => "Sales",
        "Human Resource" => "HR",
        "Portfolio" => "Portfolio Management",
        "Desarrollo web" => "Web Development",
        "Marketing numÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¾Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â©rique" => "Digital Marketing",
        "Recursos Humanos" => "HR",
        "sales and marketing" => "Sales",
        "human resource" => "HR",
        "hr" => "HR",
        "portfolio" => "Portfolio Management",
        "portfolio management" => "Portfolio Management",
        "web development" => "Web Development",
        "digital marketing" => "Digital Marketing",
        "data science" => "Data Science",
        "data analyst" => "Data Analyst",
        "financial analyst" => "Financial Analyst",
        "software development" => "Software Development",
        "ui ux designer" => "UI/UX Designer",
        "ui ux" => "UI/UX Designer",
        "business development" => "Business Development",
        "cyber security" => "Cyber Security",
        "cybersecurity" => "Cyber Security"
    ];

    return $aliases[$courseName] ?? $aliases[$normalizedCourseName] ?? $courseName;
}

function getCandidateDbConnection() {
    global $conn;
    global $candidateDbConnectionError;
    static $candidateConn = null;
    static $candidateConnChecked = false;

    if (defined("CANDIDATE_DB_ENABLED") && CANDIDATE_DB_ENABLED) {
        if ($candidateConnChecked) {
            return $candidateConn;
        }

        $candidateConnChecked = true;
        $host = defined("CANDIDATE_DB_HOST") ? CANDIDATE_DB_HOST : "localhost";
        $user = defined("CANDIDATE_DB_USER") ? CANDIDATE_DB_USER : "";
        $password = defined("CANDIDATE_DB_PASSWORD") ? CANDIDATE_DB_PASSWORD : "";
        $database = defined("CANDIDATE_DB_NAME") ? CANDIDATE_DB_NAME : "";
        $port = defined("CANDIDATE_DB_PORT") ? intval(CANDIDATE_DB_PORT) : 3306;

        if ($database === "") {
            $candidateDbConnectionError = "Candidate database name is empty.";
            return null;
        }

        $candidateDbConnectionError = "";
        $candidateConn = @mysqli_connect($host, $user, $password, $database, $port);

        if (!$candidateConn) {
            $candidateDbConnectionError = mysqli_connect_error();
            return null;
        }

        mysqli_set_charset($candidateConn, "utf8mb4");
        return $candidateConn;
    }

    if (isset($conn) && $conn) {
        return $conn;
    }

    require_once __DIR__ . "/db.php";
    return $conn;
}

function getCandidateDbConnectionError() {
    global $candidateDbConnectionError;
    return strval($candidateDbConnectionError ?? "");
}

function quoteCandidateIdentifier($identifier) {
    return "`" . str_replace("`", "``", $identifier) . "`";
}

function getCandidateTableColumns($conn, $tableName) {
    $columns = [];
    $table = quoteCandidateIdentifier($tableName);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM {$table}");

    if (!$result) {
        return $columns;
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $columns[strtolower($row["Field"])] = $row["Field"];
    }

    return $columns;
}

function pickCandidateColumn($columns, $names) {
    foreach ($names as $name) {
        $key = strtolower($name);
        if (isset($columns[$key])) {
            return $columns[$key];
        }
    }

    return null;
}

function pickCandidateColumns($columns, $names) {
    $matches = [];

    foreach ($names as $name) {
        $key = strtolower($name);
        if (isset($columns[$key])) {
            $matches[] = $columns[$key];
        }
    }

    return $matches;
}

function getCandidatePasswordColumnNames() {
    return [
        "password_hash",
        "hashed_password",
        "password_digest",
        "password",
        "user_password",
        "student_password",
        "intern_password",
        "candidate_password",
        "login_password",
        "registered_password",
        "registration_password",
        "reg_password",
        "pass",
        "pwd"
    ];
}

function getCandidateValue($row, $columnName) {
    if (!$columnName || !array_key_exists($columnName, $row)) {
        return "";
    }

    return $row[$columnName];
}

function getCandidateTableName($conn) {
    if (!$conn) {
        return null;
    }

    $fallbackTable = null;

    foreach (CANDIDATE_DB_TABLES as $tableName) {
        $escapedTable = mysqli_real_escape_string($conn, $tableName);
        $exists = mysqli_query($conn, "SHOW TABLES LIKE '{$escapedTable}'");

        if (!$exists || mysqli_num_rows($exists) === 0) {
            continue;
        }

        $columns = getCandidateTableColumns($conn, $tableName);
        $hasEmail = pickCandidateColumn($columns, ["email", "email_address", "email_id"]);
        $hasPassword = count(pickCandidateColumns($columns, getCandidatePasswordColumnNames())) > 0;

        if (!$hasEmail) {
            continue;
        }

        if ($fallbackTable === null) {
            $fallbackTable = $tableName;
        }

        $table = quoteCandidateIdentifier($tableName);
        $countResult = mysqli_query($conn, "SELECT COUNT(*) AS total_rows FROM {$table}");
        $countRow = $countResult ? mysqli_fetch_assoc($countResult) : null;

        if ($hasPassword && intval($countRow["total_rows"] ?? 0) > 0) {
            return $tableName;
        }
    }

    return $fallbackTable;
}

function readCandidateRows() {
    static $cachedRows = null;

    if (is_array($cachedRows)) {
        return $cachedRows;
    }

    $conn = getCandidateDbConnection();
    if (!$conn) {
        $cachedRows = [];
        return $cachedRows;
    }

    $tableName = getCandidateTableName($conn);

    if (!$tableName) {
        $cachedRows = [];
        return $cachedRows;
    }

    $columns = getCandidateTableColumns($conn, $tableName);
    $idColumn = pickCandidateColumn($columns, ["id", "student_id", "candidate_id", "intern_id"]);
    $nameColumn = pickCandidateColumn($columns, ["name", "full_name", "fullname", "student_name", "studentname", "student_full_name", "student_fullname", "candidate_name", "candidate_full_name", "candidate_fullname", "intern_name", "intern_full_name", "intern_fullname", "applicant_name", "applicant_full_name", "applicant_fullname", "display_name", "your_name", "complete_name", "person_name"]);
    $firstNameColumn = pickCandidateColumn($columns, ["first_name", "firstname", "first name", "first", "fname", "given_name", "givenname", "student_first_name", "student_firstname", "student_fname", "candidate_first_name", "candidate_firstname", "intern_first_name", "intern_firstname"]);
    $middleNameColumn = pickCandidateColumn($columns, ["middle_name", "middlename", "middle name", "middle", "mname", "student_middle_name", "student_middlename"]);
    $lastNameColumn = pickCandidateColumn($columns, ["last_name", "lastname", "last name", "last", "lname", "surname", "family_name", "familyname", "student_last_name", "student_lastname", "student_lname", "candidate_last_name", "candidate_lastname", "intern_last_name", "intern_lastname"]);
    $emailColumn = pickCandidateColumn($columns, ["email", "email_address", "email_id"]);
    $courseColumn = pickCandidateColumn($columns, ["course", "course_name", "domain", "domain_name", "internship_domain", "internship_category", "internship", "selected_course", "program", "category", "category_name"]);
    $passwordColumns = pickCandidateColumns($columns, getCandidatePasswordColumnNames());
    $phoneColumn = pickCandidateColumn($columns, ["whatsapp_number", "phone", "mobile", "contact_number"]);
    $countryColumn = pickCandidateColumn($columns, ["country"]);
    $qualificationColumn = pickCandidateColumn($columns, ["highest_qualification", "qualification"]);
    $startDateColumn = pickCandidateColumn($columns, ["internship_start_date", "start_date"]);
    $tenureColumn = pickCandidateColumn($columns, ["internship_tenure", "tenure"]);

    $table = quoteCandidateIdentifier($tableName);
    $result = mysqli_query($conn, "SELECT * FROM {$table} ORDER BY " . ($idColumn ? quoteCandidateIdentifier($idColumn) : "1") . " ASC");

    if (!$result) {
        $cachedRows = [];
        return $cachedRows;
    }

    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $email = normalizeCandidateEmail(getCandidateValue($row, $emailColumn));
        if ($email === "") {
            continue;
        }

        $course = normalizeCandidateText(getCandidateValue($row, $courseColumn));
        $nameParts = [];
        $seenNameParts = [];
        foreach ([$firstNameColumn, $middleNameColumn, $lastNameColumn] as $namePartColumn) {
            $namePart = normalizeCandidateText(getCandidateValue($row, $namePartColumn));
            $namePartKey = strtolower($namePart);
            if ($namePart !== "" && !isset($seenNameParts[$namePartKey])) {
                $nameParts[] = $namePart;
                $seenNameParts[$namePartKey] = true;
            }
        }

        $displayName = implode(" ", $nameParts);
        if ($displayName === "") {
            $displayName = normalizeCandidateText(getCandidateValue($row, $nameColumn));
        }

        $dbId = intval(getCandidateValue($row, $idColumn));
        $legacyId = getCandidateIdFromEmail($email);
        $candidateId = $dbId > 0 ? $dbId : $legacyId;
        $passwordValue = "";
        $passwordColumn = null;

        foreach ($passwordColumns as $candidatePasswordColumn) {
            $candidatePasswordValue = normalizeCandidateText(getCandidateValue($row, $candidatePasswordColumn));
            if ($candidatePasswordValue !== "") {
                $passwordValue = $candidatePasswordValue;
                $passwordColumn = $candidatePasswordColumn;
                break;
            }
        }

        $rows[] = [
            "id" => $candidateId,
            "db_id" => $dbId,
            "legacy_id" => $legacyId,
            "name" => $displayName,
            "email" => $email,
            "course" => $course,
            "question_course" => getQuestionCourseName($course),
            "password" => $passwordValue,
            "password_column" => $passwordColumn ?: "",
            "candidate_table" => $tableName,
            "whatsapp_number" => normalizeCandidateText(getCandidateValue($row, $phoneColumn)),
            "country" => normalizeCandidateText(getCandidateValue($row, $countryColumn)),
            "highest_qualification" => normalizeCandidateText(getCandidateValue($row, $qualificationColumn)),
            "internship_start_date" => normalizeCandidateText(getCandidateValue($row, $startDateColumn)),
            "internship_tenure" => normalizeCandidateText(getCandidateValue($row, $tenureColumn))
        ];
    }

    $cachedRows = $rows;
    return $cachedRows;
}

function findCandidateByEmail($email) {
    $needle = normalizeCandidateEmail($email);

    foreach (readCandidateRows() as $candidate) {
        if ($candidate["email"] === $needle) {
            return $candidate;
        }
    }

    return null;
}

function findCandidateById($candidateId) {
    $candidateId = intval($candidateId);

    foreach (readCandidateRows() as $candidate) {
        if (in_array($candidateId, getCandidateIdAliases($candidate), true)) {
            return $candidate;
        }
    }

    return null;
}

function candidatePasswordMatches($candidate, $password) {
    $password = strval($password ?? "");
    $candidatePassword = normalizeCandidateText($candidate["password"] ?? "");

    if ($password === "" || $candidatePassword === "") {
        return false;
    }

    $passwordInfo = password_get_info($candidatePassword);
    if (($passwordInfo["algoName"] ?? "unknown") !== "unknown" || intval($passwordInfo["algo"] ?? 0) > 0) {
        return password_verify($password, $candidatePassword);
    }

    $normalizedHash = strtolower($candidatePassword);
    $hashAlgorithmsByLength = [
        32 => "md5",
        40 => "sha1",
        64 => "sha256",
        128 => "sha512"
    ];

    if (ctype_xdigit($normalizedHash) && isset($hashAlgorithmsByLength[strlen($normalizedHash)])) {
        return hash_equals($normalizedHash, hash($hashAlgorithmsByLength[strlen($normalizedHash)], $password));
    }

    return hash_equals($candidatePassword, $password);
}

function updateCandidatePassword($candidate, $passwordValue) {
    $passwordValue = normalizeCandidateText($passwordValue);

    if ($passwordValue === "") {
        return [
            "status" => false,
            "message" => "Password value is empty."
        ];
    }

    $conn = getCandidateDbConnection();
    if (!$conn) {
        return [
            "status" => false,
            "message" => "Registration database connection failed.",
            "error" => getCandidateDbConnectionError()
        ];
    }

    $tableName = getCandidateTableName($conn);
    if (!$tableName) {
        return [
            "status" => false,
            "message" => "Registration table was not found."
        ];
    }

    $columns = getCandidateTableColumns($conn, $tableName);
    $passwordColumn = normalizeCandidateText($candidate["password_column"] ?? "");
    if ($passwordColumn === "" || !in_array($passwordColumn, $columns, true)) {
        $passwordColumn = pickCandidateColumn($columns, getCandidatePasswordColumnNames());
    }
    $emailColumn = pickCandidateColumn($columns, ["email", "email_address", "email_id"]);
    $idColumn = pickCandidateColumn($columns, ["id", "student_id", "candidate_id", "intern_id"]);

    if (!$passwordColumn) {
        return [
            "status" => false,
            "message" => "Registration table does not have a password column."
        ];
    }

    $table = quoteCandidateIdentifier($tableName);
    $passwordSql = quoteCandidateIdentifier($passwordColumn);
    $dbId = intval($candidate["db_id"] ?? 0);
    $stmt = null;

    if ($idColumn && $dbId > 0) {
        $idSql = quoteCandidateIdentifier($idColumn);
        $stmt = mysqli_prepare($conn, "UPDATE {$table} SET {$passwordSql} = ? WHERE {$idSql} = ? LIMIT 1");

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "si", $passwordValue, $dbId);
        }
    } elseif ($emailColumn) {
        $emailSql = quoteCandidateIdentifier($emailColumn);
        $email = normalizeCandidateEmail($candidate["email"] ?? "");
        $stmt = mysqli_prepare($conn, "UPDATE {$table} SET {$passwordSql} = ? WHERE LOWER({$emailSql}) = ? LIMIT 1");

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $passwordValue, $email);
        }
    }

    if (!$stmt) {
        return [
            "status" => false,
            "message" => "Registration password update query could not be prepared.",
            "error" => mysqli_error($conn)
        ];
    }

    if (!mysqli_stmt_execute($stmt)) {
        return [
            "status" => false,
            "message" => "Registration password update failed.",
            "error" => mysqli_error($conn)
        ];
    }

    return [
        "status" => true,
        "message" => "Registration password updated."
    ];
}

function getCandidateCourses() {
    $courseMap = [];

    foreach (readCandidateRows() as $candidate) {
        if ($candidate["course"] !== "") {
            $courseMap[$candidate["course"]] = $candidate["course"];
        }
    }

    $courses = array_values($courseMap);
    sort($courses);

    $conn = getCandidateDbConnection();
    $dbCoursesByName = [];
    $coursesResult = $conn ? mysqli_query($conn, "SELECT id, course_name FROM courses") : false;

    if ($coursesResult) {
        while ($row = mysqli_fetch_assoc($coursesResult)) {
            $dbCoursesByName[strtolower($row["course_name"])] = $row;
        }
    }

    return array_map(function ($courseName) use ($dbCoursesByName) {
        $questionCourse = getQuestionCourseName($courseName);
        $dbCourse = $dbCoursesByName[strtolower($questionCourse)] ?? null;

        return [
            "id" => $dbCourse ? intval($dbCourse["id"]) : getCandidateIdFromEmail("course:" . $courseName),
            "course_name" => $courseName,
            "question_course" => $questionCourse
        ];
    }, $courses);
}

?>

