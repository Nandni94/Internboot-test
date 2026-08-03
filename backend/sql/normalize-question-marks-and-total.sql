UPDATE questions
SET marks = CASE
    WHEN question_type IN ('mcq', 'fill_blanks') THEN 1
    WHEN question_type IN ('descriptive', 'coding') THEN 5
    ELSE marks
END;

UPDATE questions
SET question = 'Explain how client communication supports business growth.'
WHERE id = 39 AND course_id = 11;

DELETE FROM questions
WHERE id IN (
    2,7,212,
    22,294,
    25,46,47,306,
    105,106,107,
    94,95,
    32,33,
    61,62,
    42,43,59
);

INSERT INTO questions
    (course_id, question_type, question, option1, option2, option3, option4, correct_answer, marks)
VALUES
    (1, 'mcq', 'Which attribute is used to add alternative text to an image?', 'alt', 'href', 'srcset', 'class', 'alt', 1),
    (1, 'fill_blanks', 'The CSS box model includes margin, border, padding and ______.', NULL, NULL, NULL, NULL, 'content', 1),
    (1, 'mcq', 'Which JavaScript keyword declares a block-scoped variable?', 'let', 'var only', 'echo', 'select', 'let', 1),

    (6, 'mcq', 'Which term describes a row in a dataset?', 'Record', 'Style', 'Route', 'Token', 'Record', 1),
    (6, 'fill_blanks', 'A bar chart is useful for comparing different ______.', NULL, NULL, NULL, NULL, 'categories', 1),

    (7, 'mcq', 'Which function is commonly used in Excel to add values?', 'SUM', 'JOIN', 'PRINT', 'STYLE', 'SUM', 1),
    (7, 'mcq', 'Which SQL keyword sorts query results?', 'ORDER BY', 'WHERE', 'INSERT', 'UPDATE', 'ORDER BY', 1),
    (7, 'fill_blanks', 'Data validation helps improve data ______.', NULL, NULL, NULL, NULL, 'quality', 1),
    (7, 'fill_blanks', 'A chart helps present data visually for easier ______.', NULL, NULL, NULL, NULL, 'understanding', 1),

    (8, 'descriptive', 'Explain the importance of liquidity analysis for a business.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),
    (8, 'descriptive', 'Describe how profitability ratios help evaluate company performance.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),
    (8, 'descriptive', 'Explain why cash flow analysis is important for financial analysts.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),

    (9, 'mcq', 'Which symbol is used to end many SQL statements?', 'Semicolon', 'Comma', 'Colon', 'Hash', 'Semicolon', 1),
    (9, 'fill_blanks', 'An algorithm is a step-by-step procedure to solve a ______.', NULL, NULL, NULL, NULL, 'problem', 1),

    (10, 'descriptive', 'Explain how risk tolerance affects portfolio decisions.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),
    (10, 'descriptive', 'Describe the difference between equity and debt investments.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),

    (11, 'descriptive', 'Explain how market research helps identify new business opportunities.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),
    (11, 'descriptive', 'Describe the importance of a clear value proposition in business development.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),

    (12, 'mcq', 'Which practice helps protect accounts from unauthorized access?', 'Strong passwords', 'Shared passwords', 'Public Wi-Fi only', 'No updates', 'Strong passwords', 1),
    (12, 'fill_blanks', 'Security awareness training helps employees identify online ______.', NULL, NULL, NULL, NULL, 'threats', 1),
    (12, 'mcq', 'Which tool can monitor and filter network traffic?', 'Firewall', 'Spreadsheet', 'Text editor', 'Media player', 'Firewall', 1);
