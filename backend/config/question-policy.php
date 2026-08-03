<?php

if (!defined("QUESTION_BANK_SIZE")) {
    define("QUESTION_BANK_SIZE", 20);
}

function normalizeQuestionType($questionType) {
    return strtolower(trim(strval($questionType)));
}

function getStandardQuestionMarks($questionType) {
    $type = normalizeQuestionType($questionType);

    if ($type === "mcq" || $type === "fill_blanks") {
        return 1;
    }

    if ($type === "descriptive" || $type === "coding") {
        return 5;
    }

    return null;
}

function isAllowedQuestionType($questionType) {
    return getStandardQuestionMarks($questionType) !== null;
}

?>
