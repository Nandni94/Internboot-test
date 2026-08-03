DELETE FROM questions
WHERE id IN (
    227,228,229,
    244,245,246,
    261,262,263,
    278,279,280,
    311,312,313,314,
    315,316,317,318,
    319,320,321,322
);

INSERT INTO questions
    (course_id, question_type, question, option1, option2, option3, option4, correct_answer, marks)
VALUES
    (2, 'mcq', 'Which digital marketing channel uses newsletters?', 'Email Marketing', 'Database Backup', 'Web Hosting', 'Code Review', 'Email Marketing', 1),
    (2, 'fill_blanks', 'A call to action encourages users to take a desired ______.', NULL, NULL, NULL, NULL, 'action', 1),
    (2, 'descriptive', 'Explain how email marketing can support customer retention.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),

    (3, 'mcq', 'Which design element helps users identify clickable actions?', 'Button', 'Database', 'Server', 'Invoice', 'Button', 1),
    (3, 'fill_blanks', 'A user persona represents a target user ______.', NULL, NULL, NULL, NULL, 'profile', 1),
    (3, 'descriptive', 'Explain why consistency is important in UI design.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),

    (4, 'mcq', 'Which document is shared with a customer to describe pricing?', 'Quotation', 'Source Code', 'Wireframe', 'Backup File', 'Quotation', 1),
    (4, 'fill_blanks', 'Closing is the stage where a prospect becomes a ______.', NULL, NULL, NULL, NULL, 'customer', 1),
    (4, 'descriptive', 'Explain how a salesperson should handle customer objections professionally.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),

    (5, 'mcq', 'Which HR activity introduces new employees to the organization?', 'Onboarding', 'Forecasting', 'Debugging', 'Indexing', 'Onboarding', 1),
    (5, 'fill_blanks', 'Employee benefits are part of total ______.', NULL, NULL, NULL, NULL, 'compensation', 1),
    (5, 'descriptive', 'Explain the importance of employee training and development.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),

    (8, 'mcq', 'Which ratio compares net income with revenue?', 'Net Profit Margin', 'Current Ratio', 'Inventory Turnover', 'Debt Ratio', 'Net Profit Margin', 1),
    (8, 'mcq', 'Which activity estimates future financial performance?', 'Financial Forecasting', 'Recruitment', 'Wireframing', 'Debugging', 'Financial Forecasting', 1),
    (8, 'fill_blanks', 'Liquidity measures the ability to meet short-term ______.', NULL, NULL, NULL, NULL, 'obligations', 1),
    (8, 'descriptive', 'Explain how financial forecasting supports business planning.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),

    (10, 'mcq', 'Which strategy spreads investment across multiple assets?', 'Diversification', 'Concentration', 'Depreciation', 'Recruitment', 'Diversification', 1),
    (10, 'mcq', 'Which investor profile usually prefers lower risk?', 'Conservative', 'Aggressive', 'Speculative', 'Unknown', 'Conservative', 1),
    (10, 'fill_blanks', 'Portfolio performance is measured by return and ______.', NULL, NULL, NULL, NULL, 'risk', 1),
    (10, 'descriptive', 'Explain why investor goals are important in portfolio management.', NULL, NULL, NULL, NULL, 'Theory Answer', 5),

    (11, 'mcq', 'Which document presents a business solution to a client?', 'Proposal', 'Compiler', 'Firewall', 'Spreadsheet only', 'Proposal', 1),
    (11, 'mcq', 'Which activity helps maintain long-term client trust?', 'Relationship Management', 'Password Reset', 'Image Editing', 'File Compression', 'Relationship Management', 1),
    (11, 'fill_blanks', 'A sales pitch should clearly communicate customer ______.', NULL, NULL, NULL, NULL, 'value', 1),
    (11, 'descriptive', 'Explain how follow-up communication helps convert leads into clients.', NULL, NULL, NULL, NULL, 'Theory Answer', 5);
