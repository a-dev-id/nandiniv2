-- Mini popup slideshow settings. Safe to run more than once.
CREATE TABLE IF NOT EXISTS `mini_popup_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slide_seconds` decimal(4,1) NOT NULL DEFAULT '6.5',
  `pause_on_hover` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tell Laravel this migration is done. The id is set explicitly in case
-- the migrations table has no AUTO_INCREMENT.
INSERT INTO `migrations` (`id`, `migration`, `batch`)
SELECT COALESCE(MAX(`id`), 0) + 1,
       '2026_12_14_000001_create_mini_popup_settings_table',
       COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
HAVING COALESCE(SUM(`migration` = '2026_12_14_000001_create_mini_popup_settings_table'), 0) = 0;
