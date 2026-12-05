-- What each campaign spent each day, from a CSV export or an ad platform's API. A new import of the
-- same day and campaign replaces the old figures (platforms keep correcting spend for a day or two).
-- campaign_key is the platform's campaign ID, or the campaign's name (as compared) while no ID is known;
-- account is the ad account the figures came from, when the export or the API said.
CREATE TABLE ad_spend (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  platform VARCHAR(16) NOT NULL,
  account VARCHAR(64) NOT NULL DEFAULT '',
  campaign_key VARCHAR(191) NOT NULL,
  campaign_id VARCHAR(64) NOT NULL DEFAULT '',
  campaign_name VARCHAR(255) NOT NULL DEFAULT '',
  day DATE NOT NULL,
  spend_minor BIGINT NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL,
  impressions BIGINT NOT NULL DEFAULT 0,
  clicks BIGINT NOT NULL DEFAULT 0,
  source VARCHAR(8) NOT NULL DEFAULT 'csv',
  imported_at DATETIME NOT NULL,
  UNIQUE KEY one_day (store_id, platform, campaign_key, day),
  KEY store_day (store_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A campaign tag on orders (utm_campaign, as compared: lower case) from a platform, that the owner said
-- belongs to a campaign ("platform|campaign key").
CREATE TABLE ad_aliases (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  store_id INT UNSIGNED NOT NULL,
  platform VARCHAR(16) NOT NULL,
  tag VARCHAR(191) NOT NULL,
  campaign_key VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY one_tag (store_id, platform, tag)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
