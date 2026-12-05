-- Questions the chat on a page couldn't answer, and buyers who asked for a person, for the owner's
-- list in Studio › Chat questions. The same question on the same page is one row, counted.
--   norm: the question as the chat reads it (small letters, no accents), to find it again
--   kind: miss (no answer fitted) or person (asked for a person)
--   status: open, or done once answered or dismissed (asked again: open again)
CREATE TABLE chat_questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  step_id INT UNSIGNED NOT NULL,
  variant_id INT UNSIGNED NULL,
  question VARCHAR(300) NOT NULL,
  norm VARCHAR(190) NOT NULL,
  kind VARCHAR(8) NOT NULL DEFAULT 'miss',
  times INT UNSIGNED NOT NULL DEFAULT 1,
  status VARCHAR(8) NOT NULL DEFAULT 'open',
  first_at DATETIME NOT NULL,
  last_at DATETIME NOT NULL,
  UNIQUE KEY chat_q_step (step_id, norm),
  KEY chat_q_store (store_id, status, times)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
