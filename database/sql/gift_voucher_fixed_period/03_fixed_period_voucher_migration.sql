-- =====================================================================
-- 03  FIXED PERIOD VOUCHER MIGRATION
-- Same result as: php artisan migrate --force \
--   --path=database/migrations/2026_12_30_000001_add_fixed_period_validity_to_vouchers.php
-- Use ONE of the two. This script also records the migration, so
-- "php artisan migrate:status" shows it as Ran and Laravel will not run it again.
-- Additive only: no existing row changes; every existing product stays Standard.
-- Safe to run again.
-- =====================================================================

SET @sql = (SELECT CASE
    WHEN DATABASE() <> 'nandini_membership' THEN "SELECT '*** WRONG DATABASE - nothing changed ***' AS result"
    WHEN EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'vouchers' AND column_name = 'booking_start_date')
         THEN "SELECT 'vouchers columns already present - skipped' AS result"
    ELSE 'ALTER TABLE `vouchers`
      ADD COLUMN `booking_start_date` date NULL AFTER `fixed_valid_until`,
      ADD COLUMN `booking_expiry_date` date NULL AFTER `booking_start_date`,
      ADD COLUMN `stay_start_date` date NULL AFTER `booking_expiry_date`,
      ADD COLUMN `stay_end_date` date NULL AFTER `stay_start_date`,
      ADD COLUMN `minimum_stay_nights` smallint unsigned NULL AFTER `stay_end_date`,
      ADD COLUMN `sales_close_date` date NULL AFTER `minimum_stay_nights`,
      ADD COLUMN `auto_expired_at` timestamp NULL DEFAULT NULL AFTER `is_active`,
      ADD COLUMN `deactivation_reason` varchar(20) NULL AFTER `auto_expired_at`,
      ADD INDEX `vouchers_expiration_index` (`validity_type`, `is_active`, `booking_expiry_date`)' END);
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

SET @sql = (SELECT CASE
    WHEN DATABASE() <> 'nandini_membership' THEN "SELECT '*** WRONG DATABASE - nothing changed ***' AS result"
    WHEN EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'voucher_redemptions' AND column_name = 'check_in_date')
         THEN "SELECT 'voucher_redemptions columns already present - skipped' AS result"
    ELSE 'ALTER TABLE `voucher_redemptions`
      ADD COLUMN `check_in_date` date NULL AFTER `reference_number`,
      ADD COLUMN `check_out_date` date NULL AFTER `check_in_date`' END);
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

-- Record the migration, only when both changes are really there.
SET @sql = IF(DATABASE() = 'nandini_membership'
      AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE()
           AND ((table_name = 'vouchers' AND column_name = 'booking_start_date')
             OR (table_name = 'voucher_redemptions' AND column_name = 'check_in_date'))) = 2,
    "INSERT INTO `migrations` (`id`, `migration`, `batch`)
     SELECT COALESCE(MAX(`id`), 0) + 1, '2026_12_30_000001_add_fixed_period_validity_to_vouchers', COALESCE(MAX(`batch`), 0) + 1
       FROM `migrations`
     HAVING COALESCE(SUM(`migration` = '2026_12_30_000001_add_fixed_period_validity_to_vouchers'), 0) = 0",
    "SELECT 'Migration NOT recorded - check the steps above' AS result");
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

SELECT * FROM migrations WHERE migration = '2026_12_30_000001_add_fixed_period_validity_to_vouchers';
