-- Venturi's tables. Money is in minor units (BIGINT); times are UTC; JSON is kept in TEXT columns.

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role VARCHAR(10) NOT NULL DEFAULT 'admin',
  created_at DATETIME NOT NULL,
  last_login_at DATETIME NULL,
  disabled_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE throttle (
  k VARCHAR(120) PRIMARY KEY,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  reset_at INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  k VARCHAR(100) PRIMARY KEY,
  v MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stores (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(60) NOT NULL UNIQUE,
  domain VARCHAR(190) NULL UNIQUE,
  prefix VARCHAR(60) NOT NULL DEFAULT '',
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  locale VARCHAR(10) NOT NULL DEFAULT 'en',
  country CHAR(2) NOT NULL DEFAULT 'US',
  timezone VARCHAR(60) NOT NULL DEFAULT 'UTC',
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  logo VARCHAR(255) NOT NULL DEFAULT '',
  theme TEXT NULL,
  settings TEXT NULL,
  next_order INT UNSIGNED NOT NULL DEFAULT 1001,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  deleted_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  kind VARCHAR(12) NOT NULL DEFAULT 'physical',
  price_minor BIGINT NOT NULL DEFAULT 0,
  compare_minor BIGINT NULL,
  sku VARCHAR(64) NOT NULL DEFAULT '',
  stock INT NULL,
  image VARCHAR(255) NOT NULL DEFAULT '',
  description TEXT NULL,
  file VARCHAR(255) NOT NULL DEFAULT '',
  weight_g INT UNSIGNED NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  deleted_at DATETIME NULL,
  KEY store (store_id, deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE flows (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  settings TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  deleted_at DATETIME NULL,
  KEY store (store_id, deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE steps (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  flow_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  kind VARCHAR(12) NOT NULL,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  position INT NOT NULL DEFAULT 0,
  settings TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  deleted_at DATETIME NULL,
  KEY flow (flow_id, deleted_at, position),
  KEY slug (store_id, slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  step_id INT UNSIGNED NOT NULL,
  name VARCHAR(40) NOT NULL DEFAULT 'A',
  weight INT UNSIGNED NOT NULL DEFAULT 100,
  active TINYINT(1) NOT NULL DEFAULT 1,
  doc MEDIUMTEXT NULL,
  published_doc MEDIUMTEXT NULL,
  published_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY step (step_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE uploads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  path VARCHAR(255) NOT NULL,
  mime VARCHAR(60) NOT NULL,
  width INT UNSIGNED NULL,
  height INT UNSIGNED NULL,
  bytes INT UNSIGNED NOT NULL DEFAULT 0,
  sizes TEXT NULL,
  alt VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY store (store_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  email VARCHAR(190) NULL,
  name VARCHAR(160) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  country CHAR(2) NOT NULL DEFAULT '',
  tags TEXT NULL,
  notes TEXT NULL,
  total_minor BIGINT NOT NULL DEFAULT 0,
  orders_count INT UNSIGNED NOT NULL DEFAULT 0,
  first_touch TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  last_order_at DATETIME NULL,
  UNIQUE KEY store_email (store_id, email),
  KEY store_phone (store_id, phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  kind VARCHAR(40) NOT NULL,
  data TEXT NULL,
  created_at DATETIME NOT NULL,
  KEY customer (customer_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  flow_id INT UNSIGNED NULL,
  number INT UNSIGNED NOT NULL,
  token CHAR(43) NOT NULL UNIQUE,
  status VARCHAR(16) NOT NULL DEFAULT 'pending',
  currency CHAR(3) NOT NULL,
  subtotal_minor BIGINT NOT NULL DEFAULT 0,
  discount_minor BIGINT NOT NULL DEFAULT 0,
  shipping_minor BIGINT NOT NULL DEFAULT 0,
  total_minor BIGINT NOT NULL DEFAULT 0,
  paid_minor BIGINT NOT NULL DEFAULT 0,
  customer_id INT UNSIGNED NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  name VARCHAR(160) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  address TEXT NULL,
  payment_method VARCHAR(40) NOT NULL DEFAULT '',
  coupon VARCHAR(40) NOT NULL DEFAULT '',
  attribution TEXT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  notes TEXT NULL,
  fulfillment VARCHAR(16) NOT NULL DEFAULT 'unfulfilled',
  tracking VARCHAR(120) NOT NULL DEFAULT '',
  checkout_step_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  paid_at DATETIME NULL,
  UNIQUE KEY store_number (store_id, number),
  KEY store_created (store_id, created_at),
  KEY customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  step_id INT UNSIGNED NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'main',
  name VARCHAR(190) NOT NULL,
  qty INT UNSIGNED NOT NULL DEFAULT 1,
  unit_minor BIGINT NOT NULL DEFAULT 0,
  total_minor BIGINT NOT NULL DEFAULT 0,
  payment_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  KEY ord (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  gateway VARCHAR(40) NOT NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'initial',
  reference VARCHAR(120) NULL,
  amount_minor BIGINT NOT NULL,
  currency CHAR(3) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',
  saved_method TEXT NULL,
  detail TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  paid_at DATETIME NULL,
  KEY ord (order_id),
  KEY ref (gateway, reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE packages (
  id VARCHAR(40) PRIMARY KEY,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  settings TEXT NULL,
  version VARCHAR(20) NOT NULL DEFAULT '',
  installed_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jobs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(60) NOT NULL,
  payload MEDIUMTEXT NULL,
  run_at DATETIME NOT NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  max_attempts INT UNSIGNED NOT NULL DEFAULT 6,
  locked_until DATETIME NULL,
  last_error TEXT NULL,
  done_at DATETIME NULL,
  failed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY due (done_at, failed_at, run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stats_daily (
  variant_id INT UNSIGNED NOT NULL,
  step_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  uniques INT UNSIGNED NOT NULL DEFAULT 0,
  conversions INT UNSIGNED NOT NULL DEFAULT 0,
  revenue_minor BIGINT NOT NULL DEFAULT 0,
  PRIMARY KEY (variant_id, day),
  KEY step_day (step_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE visit_seen (
  day DATE NOT NULL,
  variant_id INT UNSIGNED NOT NULL,
  visitor BINARY(8) NOT NULL,
  PRIMARY KEY (day, variant_id, visitor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE webhooks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  url VARCHAR(500) NOT NULL,
  secret TEXT NOT NULL,
  events TEXT NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  last_status VARCHAR(60) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE webhook_deliveries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  webhook_id INT UNSIGNED NOT NULL,
  msg_id VARCHAR(40) NOT NULL,
  event VARCHAR(60) NOT NULL,
  payload MEDIUMTEXT NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  response_code INT NULL,
  created_at DATETIME NOT NULL,
  delivered_at DATETIME NULL,
  KEY hook (webhook_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE api_keys (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  prefix VARCHAR(16) NOT NULL,
  hash CHAR(64) NOT NULL UNIQUE,
  scopes VARCHAR(255) NOT NULL DEFAULT 'read',
  created_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  revoked_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE coupons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL,
  kind VARCHAR(8) NOT NULL DEFAULT 'percent',
  value BIGINT NOT NULL,
  min_minor BIGINT NOT NULL DEFAULT 0,
  max_uses INT UNSIGNED NULL,
  used INT UNSIGNED NOT NULL DEFAULT 0,
  ends_at DATETIME NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  UNIQUE KEY store_code (store_id, code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  subject VARCHAR(120) NOT NULL DEFAULT '',
  data TEXT NULL,
  created_at DATETIME NOT NULL,
  KEY created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
