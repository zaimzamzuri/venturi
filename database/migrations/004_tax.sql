-- Tax. A product's own rate in hundredths of a percent (NULL: the store's rate, 0: no tax), the rate
-- each order line was taxed at, and an order's tax: the amount (part of the total when prices include
-- it, added to the total when they don't) and how it was worked out (the tax's name, included or
-- added, and one line per rate with what it was charged on).
ALTER TABLE products ADD COLUMN tax_bp INT UNSIGNED NULL AFTER compare_minor;
ALTER TABLE order_items ADD COLUMN tax_bp INT UNSIGNED NOT NULL DEFAULT 0 AFTER total_minor;
ALTER TABLE orders ADD COLUMN tax_minor BIGINT NOT NULL DEFAULT 0 AFTER shipping_minor, ADD COLUMN tax TEXT NULL AFTER tax_minor;
