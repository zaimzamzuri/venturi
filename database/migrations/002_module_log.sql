-- What modules did, for their panels in Studio (events sent to ad platforms, webhook deliveries ...).
CREATE TABLE module_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  module VARCHAR(40) NOT NULL,
  store_id INT UNSIGNED NULL,
  kind VARCHAR(40) NOT NULL,
  ref VARCHAR(80) NOT NULL DEFAULT '',
  status VARCHAR(8) NOT NULL DEFAULT 'ok',
  detail VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY module_id (module, id),
  KEY created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Webhooks can belong to one store (or every store when empty), and say what they are for.
ALTER TABLE webhooks ADD COLUMN store_id INT UNSIGNED NULL AFTER id, ADD COLUMN note VARCHAR(120) NOT NULL DEFAULT '' AFTER url;

-- API keys see one store or all of them.
ALTER TABLE api_keys ADD COLUMN store_id INT UNSIGNED NULL AFTER id;
