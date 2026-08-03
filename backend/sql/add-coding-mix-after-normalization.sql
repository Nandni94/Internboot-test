DELETE FROM questions
WHERE id IN (
    116,117,118,119,
    152,153,154,155,
    68,69,70,71,
    55,56,57,58
);

INSERT INTO questions
    (course_id, question_type, question, option1, option2, option3, option4, correct_answer, marks)
VALUES
    (8, 'coding', 'Write an Excel formula to calculate profit margin from profit and revenue.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (8, 'coding', 'Write an SQL query to fetch expenses greater than 10000 from an expenses table.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (8, 'coding', 'Write a JavaScript function to calculate ROI from gain and investment cost.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (8, 'coding', 'Write a PHP function to calculate simple interest using principal, rate and time.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),

    (10, 'coding', 'Write a JavaScript program to calculate simple interest on an investment.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (10, 'coding', 'Write an SQL query to list investments ordered by return percentage in descending order.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (10, 'coding', 'Write a PHP script to calculate total portfolio value from an array of investment amounts.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (10, 'coding', 'Write a JavaScript function to calculate the percentage allocation of one asset in a portfolio.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),

    (11, 'coding', 'Write an HTML form to collect a business inquiry with name, email, phone and message.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (11, 'coding', 'Write a JavaScript function to validate that a client inquiry form has name and email filled.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (11, 'coding', 'Write a PHP script to insert a lead record into a MySQL table.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (11, 'coding', 'Write an SQL query to count leads grouped by lead_status.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),

    (12, 'coding', 'Write a JavaScript function to check whether a password has at least 8 characters.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (12, 'coding', 'Write a PHP script to validate login input using email and password fields.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (12, 'coding', 'Write an SQL query to fetch users with more than three failed login attempts.', NULL, NULL, NULL, NULL, 'Coding Answer', 5),
    (12, 'coding', 'Write a JavaScript function to mask all but the last four characters of a phone number.', NULL, NULL, NULL, NULL, 'Coding Answer', 5);
