-- AI answers for the chat (Studio › Modules › AI answers, on the owner's own key).
--
-- ai_usage: each store's use per day (UTC), for its limits and Studio's table.
--   answers: replies the AI wrote (including "the shop's words don't say"); blocked: replies that
--   named an amount the shop doesn't, never shown; failed: the service didn't answer.
--   spend_micro: the estimate from the prices the owner typed, in millionths of a US dollar.
CREATE TABLE IF NOT EXISTS ai_usage (
  store_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  answers INT UNSIGNED NOT NULL DEFAULT 0,
  blocked INT UNSIGNED NOT NULL DEFAULT 0,
  failed INT UNSIGNED NOT NULL DEFAULT 0,
  input_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
  cached_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
  output_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
  spend_micro BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (store_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The same first question on the same page, with the same content: answered again for free for a day.
CREATE TABLE IF NOT EXISTS ai_cache (
  store_id INT UNSIGNED NOT NULL,
  k CHAR(64) NOT NULL,
  answer MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (store_id, k),
  KEY ai_cache_age (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Search by meaning: each passage's number list (vec: 4-byte floats; "vector" is a type in MariaDB
-- 11.7+), found by a hash of its text and the model that made it (lists from different models
-- can't be compared). Unused ones are cleared.
CREATE TABLE IF NOT EXISTS ai_vectors (
  store_id INT UNSIGNED NOT NULL,
  model VARCHAR(120) NOT NULL,
  hash CHAR(64) NOT NULL,
  vec MEDIUMBLOB NOT NULL,
  used_at DATE NOT NULL,
  PRIMARY KEY (store_id, model, hash),
  KEY ai_vectors_used (used_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What the AI answered, beside the question, so the owner can check it and keep it as a fixed answer.
ALTER TABLE chat_questions ADD COLUMN answer TEXT NULL;
