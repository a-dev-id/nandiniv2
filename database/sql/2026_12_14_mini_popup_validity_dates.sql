-- Mini popup start and end dates. Run once.
ALTER TABLE `mini_popups`
  ADD COLUMN `valid_start_date` date NULL AFTER `is_active`,
  ADD COLUMN `valid_end_date` date NULL AFTER `valid_start_date`;

-- Tell Laravel this migration is done.
INSERT INTO `migrations` (`id`, `migration`, `batch`)
SELECT COALESCE(MAX(`id`), 0) + 1,
       '2026_12_14_000002_add_validity_dates_to_mini_popups_table',
       COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
HAVING COALESCE(SUM(`migration` = '2026_12_14_000002_add_validity_dates_to_mini_popups_table'), 0) = 0;
