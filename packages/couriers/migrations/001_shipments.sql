-- Couriers: one row per booking of an order's parcel (a cancelled one stays, and the order can be
-- booked again). ref is the service's own id for it (EasyParcel's shipment number, Delyva's order
-- id), ref2 a second one some need (EasyParcel's order number), awb the tracking number. events
-- keeps the courier's scans (JSON, newest first) for the buyer's tracking page. next_check is when
-- the next look at the service is due, for parcels whose updates don't arrive on their own.
CREATE TABLE IF NOT EXISTS shipments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NOT NULL,
  carrier VARCHAR(20) NOT NULL,
  service_id VARCHAR(40) NOT NULL DEFAULT '',
  service VARCHAR(120) NOT NULL DEFAULT '',
  courier VARCHAR(80) NOT NULL DEFAULT '',
  ref VARCHAR(80) NOT NULL DEFAULT '',
  ref2 VARCHAR(80) NOT NULL DEFAULT '',
  awb VARCHAR(60) NOT NULL DEFAULT '',
  label_url VARCHAR(500) NOT NULL DEFAULT '',
  tracking_url VARCHAR(500) NOT NULL DEFAULT '',
  price_minor BIGINT NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'MYR',
  cod_minor BIGINT NOT NULL DEFAULT 0,
  weight_g INT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'booked',
  status_text VARCHAR(190) NOT NULL DEFAULT '',
  status_at DATETIME NULL,
  events TEXT NULL,
  error VARCHAR(500) NULL,
  booked_by VARCHAR(120) NOT NULL DEFAULT '',
  emailed_at DATETIME NULL,
  next_check DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY ord (order_id),
  KEY store_id (store_id, id),
  KEY ref (carrier, ref),
  KEY awb (awb),
  KEY open_ones (status, next_check)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
