-- AI answers: requests turned away by a limit (per visitor, answers a day, or the spend limit), per
-- store and day, so Studio's Use table shows when someone tries to use up the owner's key.
ALTER TABLE ai_usage ADD COLUMN limited INT UNSIGNED NOT NULL DEFAULT 0;
