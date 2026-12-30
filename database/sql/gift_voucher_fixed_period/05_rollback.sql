-- =====================================================================
-- 05  ROLLBACK
-- DDL cannot be rolled back by a transaction. The only complete undo of
-- scripts 02/03 is restoring the backup, which LOSES everything written
-- after it (orders, payments, vouchers, members, enquiries).
--
-- Normal rollback = old application files + SECTION A only.
-- The InnoDB tables and new columns work with the old code and can stay.
-- =====================================================================

-- SECTION A  (ALWAYS run BEFORE putting the old files back)
-- The old code does not know "fixed_period" and would sell such a product with no expiry.
SET @sql = IF(DATABASE() = 'nandini_membership'
    AND EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'vouchers' AND column_name = 'booking_start_date'),
    "UPDATE `vouchers` SET `is_active` = 0 WHERE `validity_type` = 'fixed_period'",
    "SELECT 'Nothing to deactivate' AS result");
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

SELECT id, title, is_active FROM vouchers WHERE validity_type = 'fixed_period';
-- Every is_active above must be 0. Do not let anyone switch them on while the old code is live.

-- Orders for a Fixed Period product that are still unpaid: the old code would issue them
-- with the wrong validity if payment arrives. Review each one by hand.
SELECT o.order_number, o.payment_status, i.voucher_title
  FROM voucher_orders o JOIN voucher_order_items i ON i.voucher_order_id = o.id
 WHERE o.payment_status <> 'paid' AND i.voucher_snapshot LIKE '%fixed_period%';

-- SECTION B  (optional, rarely wanted) - return to MyISAM.
-- Removes transaction protection: duplicate vouchers become possible again.
-- Maintenance mode required. Remove the leading "-- " to use.
-- ALTER TABLE `vouchers` ENGINE=MyISAM;
-- ALTER TABLE `voucher_orders` ENGINE=MyISAM;
-- ALTER TABLE `voucher_order_items` ENGINE=MyISAM;
-- ALTER TABLE `voucher_payment_events` ENGINE=MyISAM;
-- ALTER TABLE `issued_vouchers` ENGINE=MyISAM;
-- ALTER TABLE `voucher_redemptions` ENGINE=MyISAM;

-- SECTION C  (optional, DESTROYS DATA - needs explicit approval)
-- Loses every Fixed Period setting and recorded check-in/out date.
-- ALTER TABLE `voucher_redemptions` DROP COLUMN `check_in_date`, DROP COLUMN `check_out_date`;
-- ALTER TABLE `vouchers` DROP INDEX `vouchers_expiration_index`,
--   DROP COLUMN `booking_start_date`, DROP COLUMN `booking_expiry_date`, DROP COLUMN `stay_start_date`,
--   DROP COLUMN `stay_end_date`, DROP COLUMN `minimum_stay_nights`, DROP COLUMN `sales_close_date`,
--   DROP COLUMN `auto_expired_at`, DROP COLUMN `deactivation_reason`;
-- DELETE FROM `migrations` WHERE `migration` = '2026_12_30_000001_add_fixed_period_validity_to_vouchers';

-- SECTION D  FULL RESTORE FROM BACKUP (last resort)
-- 1. php artisan down
-- 2. Export the CURRENT database first, so nothing written since the backup is lost for good.
-- 3. Export the six voucher tables from that current copy separately for reconciliation.
-- 4. phpMyAdmin > nandini_membership > Import the pre-deployment backup (.sql/.sql.gz).
--    The backup must have been exported with "Add DROP TABLE". To restore only the voucher
--    tables, import a backup that contains only those seven tables.
-- 5. Restore the old application files, remove the new cron job, php artisan optimize:clear.
-- 6. Run script 01 and compare counts with the pre-deployment output.
-- 7. Reconcile Flywire portal payments made after the backup against voucher_orders.
-- 8. php artisan up