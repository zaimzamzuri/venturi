-- Affiliates: people who share a store's pages with their own link (?ref=their-code) and earn a
-- commission on the sales it brings. One level: no affiliates of affiliates.
CREATE TABLE affiliates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  phone_key VARCHAR(12) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL DEFAULT 'active',
  rate_kind VARCHAR(8) NOT NULL DEFAULT 'store',
  rate INT NOT NULL DEFAULT 0,
  token CHAR(43) NOT NULL,
  promote VARCHAR(255) NOT NULL DEFAULT '',
  payout VARCHAR(255) NOT NULL DEFAULT '',
  notes TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY store_code (store_id, code),
  UNIQUE KEY token (token),
  KEY store_email (store_id, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Clicks on affiliate links per day (UTC), counted from storage/visits/aff/*.log.
CREATE TABLE affiliate_clicks (
  affiliate_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  clicks INT UNSIGNED NOT NULL DEFAULT 0,
  visitors INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (affiliate_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One commission per order: pending until the order is paid and its return time is over, then
-- approved, then paid (in a payout). Void when the order is cancelled, refunded or returned first.
CREATE TABLE affiliate_commissions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  affiliate_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NOT NULL,
  base_minor BIGINT NOT NULL,
  amount_minor BIGINT NOT NULL,
  currency CHAR(3) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  reason VARCHAR(120) NOT NULL DEFAULT '',
  payout_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY one_per_order (order_id),
  KEY aff_status (affiliate_id, status),
  KEY store_created (store_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Money paid to an affiliate: the approved commissions it covered point at it.
CREATE TABLE affiliate_payouts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  affiliate_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  amount_minor BIGINT NOT NULL,
  currency CHAR(3) NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_by VARCHAR(120) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY aff (affiliate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
