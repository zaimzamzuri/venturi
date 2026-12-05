-- Subscriptions, payment plans and members-only pages.
--
-- A product is paid once, or again and again: every every_n every_unit (day, week, month, year).
-- payments: 0 until the buyer or the team cancels, or the number of payments that pay it off
-- (a payment plan). It can start with free days (trial_days) or a different first payment
-- (first_minor), never both.
ALTER TABLE products ADD COLUMN billing VARCHAR(8) NOT NULL DEFAULT 'once' AFTER compare_minor,
  ADD COLUMN every_n TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER billing,
  ADD COLUMN every_unit VARCHAR(5) NOT NULL DEFAULT 'month' AFTER every_n,
  ADD COLUMN payments SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER every_unit,
  ADD COLUMN trial_days SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER payments,
  ADD COLUMN first_minor BIGINT NULL AFTER trial_days;

-- One row per buyer and repeating product. Venturi charges each renewal itself: the card saved with
-- the first payment (Stripe, CHIP, Paystack, Flutterwave), or an emailed link to pay with any method.
--   status: trial, active, past_due (a renewal is late; access is kept for the grace days),
--           completed (a payment plan paid off), cancelled, ended (unpaid after the grace days)
--   period_end: what's paid for lasts until then; next_at: when Venturi next acts on it (charge, remind, end)
--   anchor_day: the day of the month it renews on, so 31 January renews on 28 February, then 31 March
--   cancel_at: set when it's cancelled for the end of what's paid for; it ends then
--   renewal_order_id: the renewal waiting to be paid; attempts: card tries that failed for it
--   token: the buyer's private link to manage it
CREATE TABLE subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  order_id INT UNSIGNED NOT NULL,
  order_item_id INT UNSIGNED NOT NULL,
  token CHAR(43) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'active',
  name VARCHAR(190) NOT NULL,
  qty INT UNSIGNED NOT NULL DEFAULT 1,
  amount_minor BIGINT NOT NULL,
  tax_bp INT UNSIGNED NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL,
  every_n TINYINT UNSIGNED NOT NULL DEFAULT 1,
  every_unit VARCHAR(5) NOT NULL DEFAULT 'month',
  payments_total SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  payments_made SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  gateway VARCHAR(40) NOT NULL DEFAULT '',
  saved_method TEXT NULL,
  started_at DATETIME NOT NULL,
  anchor_day TINYINT UNSIGNED NOT NULL DEFAULT 1,
  period_end DATETIME NOT NULL,
  next_at DATETIME NULL,
  cancel_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  cancelled_by VARCHAR(60) NOT NULL DEFAULT '',
  ended_at DATETIME NULL,
  renewal_order_id INT UNSIGNED NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  reminded_for DATETIME NULL,
  last_error VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY one_per_item (order_item_id),
  UNIQUE KEY token (token),
  KEY due (status, next_at),
  KEY store (store_id, status),
  KEY customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A renewal is an order of its own, paid like any other: subscription_id says which one it renews.
ALTER TABLE orders ADD COLUMN subscription_id INT UNSIGNED NULL AFTER customer_id, ADD KEY subscription (subscription_id);

-- Members sign in with a link sent to their email: the link's hash and until when it works (used once).
ALTER TABLE customers ADD COLUMN login_hash CHAR(64) NULL, ADD COLUMN login_until DATETIME NULL, ADD KEY login (login_hash);
