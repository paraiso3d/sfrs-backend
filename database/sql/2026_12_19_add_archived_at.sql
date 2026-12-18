-- Archive + 30-day restore: adds `archived_at` to files and folders.
-- Same result as the Laravel migration 2026_12_19_000000_add_archived_at_to_files_and_folders.
-- Use this in phpMyAdmin (SQL tab) when you cannot run `php artisan migrate` on the server.
-- Safe to run more than once.

ALTER TABLE `files`
  ADD COLUMN IF NOT EXISTS `archived_at` TIMESTAMP NULL DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `files_archived_at_index` (`archived_at`);

ALTER TABLE `folders`
  ADD COLUMN IF NOT EXISTS `archived_at` TIMESTAMP NULL DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `folders_archived_at_index` (`archived_at`);

-- Items archived before this column existed start their 30 days from their last update.
UPDATE `files`   SET `archived_at` = COALESCE(`updated_at`, CURRENT_TIMESTAMP) WHERE `is_archived` = 1 AND `archived_at` IS NULL;
UPDATE `folders` SET `archived_at` = COALESCE(`updated_at`, CURRENT_TIMESTAMP) WHERE `is_archived` = 1 AND `archived_at` IS NULL;

-- Tell Laravel this migration has run, so `php artisan migrate` will not try it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_19_000000_add_archived_at_to_files_and_folders', `next_batch`
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS `next_batch` FROM `migrations`) AS `b`
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_19_000000_add_archived_at_to_files_and_folders'
);
