-- Cash on delivery: when the buyer (or the team) confirmed the order before it was sent, and how.
-- phone_key is the phone number's last 9 digits, so "+60 12-345 6789" and "012 345 6789" are found as
-- one number when warning about parcels sent back before.
ALTER TABLE orders ADD COLUMN confirmed_at DATETIME NULL AFTER paid_at, ADD COLUMN confirmed_by VARCHAR(40) NOT NULL DEFAULT '' AFTER confirmed_at,
  ADD COLUMN phone_key VARCHAR(12) NOT NULL DEFAULT '' AFTER phone, ADD KEY phone_key (phone_key);
UPDATE orders SET phone_key = RIGHT(REGEXP_REPLACE(phone, '[^0-9]', ''), 9) WHERE CHAR_LENGTH(REGEXP_REPLACE(phone, '[^0-9]', '')) >= 7;

-- Two-step sign-in: the authenticator app's key (sealed), when it was turned on, the last code
-- used (a code works once), and the single-use recovery codes (only their hashes).
ALTER TABLE users ADD COLUMN totp_secret TEXT NULL, ADD COLUMN totp_enabled_at DATETIME NULL,
  ADD COLUMN totp_last_step BIGINT NULL, ADD COLUMN recovery_codes TEXT NULL;
