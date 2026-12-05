-- Invoices: one per paid order, numbered per store with no gaps (invoice_counters holds the next
-- number, locked while an invoice is written). An invoice keeps a copy of the seller, the buyer,
-- the lines and the money as they were when it was issued (data, JSON); a refund marks it.
-- The einvoice_* columns follow its e-invoice at the tax office (Malaysia's MyInvois): sent on its
-- own (the buyer asked, with their tax number) or in the month's consolidated e-invoice (batch_id).
CREATE TABLE IF NOT EXISTS invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NOT NULL,
  number VARCHAR(40) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'paid',
  currency CHAR(3) NOT NULL,
  total_minor BIGINT NOT NULL DEFAULT 0,
  tax_minor BIGINT NOT NULL DEFAULT 0,
  refunded_minor BIGINT NOT NULL DEFAULT 0,
  data MEDIUMTEXT NOT NULL,
  einvoice VARCHAR(12) NOT NULL DEFAULT '',
  einvoice_uuid VARCHAR(40) NULL,
  einvoice_long VARCHAR(100) NULL,
  einvoice_submission VARCHAR(40) NULL,
  einvoice_error TEXT NULL,
  einvoice_at DATETIME NULL,
  batch_id INT UNSIGNED NULL,
  refund_uuid VARCHAR(40) NULL,
  issued_at DATETIME NOT NULL,
  refunded_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY store_number (store_id, number),
  UNIQUE KEY one_per_order (order_id),
  KEY store_issued (store_id, issued_at),
  KEY einvoice (einvoice)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_counters (
  store_id INT UNSIGNED NOT NULL PRIMARY KEY,
  next INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A month's consolidated e-invoice: every invoice of that month that wasn't sent on its own.
CREATE TABLE IF NOT EXISTS invoice_batches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  month CHAR(7) NOT NULL,
  part SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  invoices INT UNSIGNED NOT NULL DEFAULT 0,
  total_minor BIGINT NOT NULL DEFAULT 0,
  tax_minor BIGINT NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  uuid VARCHAR(40) NULL,
  long_id VARCHAR(100) NULL,
  submission VARCHAR(40) NULL,
  error TEXT NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY store_month_part (store_id, month, part)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
