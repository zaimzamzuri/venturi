-- Reminders sent about unfinished orders: n = 1 or 2 for the emails, 0 for a WhatsApp message started
-- from Studio. "Won back" in the panel: orders with a reminder that were paid (or placed) after all.
CREATE TABLE recovery_sends (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  n TINYINT UNSIGNED NOT NULL DEFAULT 0,
  channel VARCHAR(10) NOT NULL,
  code VARCHAR(40) NOT NULL DEFAULT '',
  sent_at DATETIME NOT NULL,
  KEY order_n (order_id, n),
  KEY store_sent (store_id, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
