ALTER TABLE test_results
  ADD COLUMN IF NOT EXISTS correct_answers INT NOT NULL DEFAULT 0 AFTER obtained_marks,
  ADD COLUMN IF NOT EXISTS wrong_answers INT NOT NULL DEFAULT 0 AFTER correct_answers,
  ADD COLUMN IF NOT EXISTS correct_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER wrong_answers,
  ADD COLUMN IF NOT EXISTS wrong_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER correct_percentage,
  ADD COLUMN IF NOT EXISTS score_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER wrong_percentage,
  ADD COLUMN IF NOT EXISTS manual_scores LONGTEXT DEFAULT NULL AFTER answers,
  ADD COLUMN IF NOT EXISTS evaluation_status VARCHAR(20) NOT NULL DEFAULT 'pending' AFTER manual_scores;

UPDATE test_results
SET score_percentage = ROUND((obtained_marks / total_marks) * 100, 2)
WHERE total_marks > 0;
