-- =====================================================================
-- 02  CONVERT VOUCHER TABLES TO INNODB
-- REQUIRES MAINTENANCE MODE (php artisan down) AND A VERIFIED BACKUP.
-- Each ALTER rebuilds and write-locks its table; there is no transaction
-- rollback for it. Safe to run again: converted tables are skipped.
--
-- Converted: the six tables written inside transactions / row locks.
-- voucher_categories is read only there and is left as it is.
-- Data, indexes, AUTO_INCREMENT and collations are unchanged. No foreign
-- keys are added.
-- =====================================================================

-- vouchers
SET @sql = (SELECT CASE
    WHEN DATABASE() <> 'nandini_membership' THEN "SELECT '*** WRONG DATABASE - nothing changed ***' AS result"
    WHEN NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'vouchers' AND index_name = 'PRIMARY')
         THEN "SELECT 'vouchers has no primary key - NOT converted, STOP' AS result"
    WHEN (SELECT engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'vouchers') = 'InnoDB'
         THEN "SELECT 'vouchers already InnoDB - skipped' AS result"
    ELSE 'ALTER TABLE `vouchers` ENGINE=InnoDB' END);
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

-- voucher_orders
SET @sql = (SELECT CASE
    WHEN DATABASE() <> 'nandini_membership' THEN "SELECT '*** WRONG DATABASE - nothing changed ***' AS result"
    WHEN NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'voucher_orders' AND index_name = 'PRIMARY')
         THEN "SELECT 'voucher_orders has no primary key - NOT converted, STOP' AS result"
    WHEN (SELECT engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'voucher_orders') = 'InnoDB'
         THEN "SELECT 'voucher_orders already InnoDB - skipped' AS result"
    ELSE 'ALTER TABLE `voucher_orders` ENGINE=InnoDB' END);
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

-- voucher_order_items
SET @sql = (SELECT CASE
    WHEN DATABASE() <> 'nandini_membership' THEN "SELECT '*** WRONG DATABASE - nothing changed ***' AS result"
    WHEN NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'voucher_order_items' AND index_name = 'PRIMARY')
         THEN "SELECT 'voucher_order_items has no primary key - NOT converted, STOP' AS result"
    WHEN (SELECT engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'voucher_order_items') = 'InnoDB'
         THEN "SELECT 'voucher_order_items already InnoDB - skipped' AS result"
    ELSE 'ALTER TABLE `voucher_order_items` ENGINE=InnoDB' END);
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

-- voucher_payment_events
SET @sql = (SELECT CASE
    WHEN DATABASE() <> 'nandini_membership' THEN "SELECT '*** WRONG DATABASE - nothing changed ***' AS result"
    WHEN NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'voucher_payment_events' AND index_name = 'PRIMARY')
         THEN "SELECT 'voucher_payment_events has no primary key - NOT converted, STOP' AS result"
    WHEN (SELECT engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'voucher_payment_events') = 'InnoDB'
         THEN "SELECT 'voucher_payment_events already InnoDB - skipped' AS result"
    ELSE 'ALTER TABLE `voucher_payment_events` ENGINE=InnoDB' END);
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

-- issued_vouchers
SET @sql = (SELECT CASE
    WHEN DATABASE() <> 'nandini_membership' THEN "SELECT '*** WRONG DATABASE - nothing changed ***' AS result"
    WHEN NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'issued_vouchers' AND index_name = 'PRIMARY')
         THEN "SELECT 'issued_vouchers has no primary key - NOT converted, STOP' AS result"
    WHEN (SELECT engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'issued_vouchers') = 'InnoDB'
         THEN "SELECT 'issued_vouchers already InnoDB - skipped' AS result"
    ELSE 'ALTER TABLE `issued_vouchers` ENGINE=InnoDB' END);
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

-- voucher_redemptions
SET @sql = (SELECT CASE
    WHEN DATABASE() <> 'nandini_membership' THEN "SELECT '*** WRONG DATABASE - nothing changed ***' AS result"
    WHEN NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'voucher_redemptions' AND index_name = 'PRIMARY')
         THEN "SELECT 'voucher_redemptions has no primary key - NOT converted, STOP' AS result"
    WHEN (SELECT engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'voucher_redemptions') = 'InnoDB'
         THEN "SELECT 'voucher_redemptions already InnoDB - skipped' AS result"
    ELSE 'ALTER TABLE `voucher_redemptions` ENGINE=InnoDB' END);
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

SELECT table_name, engine, auto_increment FROM information_schema.tables
 WHERE table_schema = DATABASE() AND table_name IN ('voucher_categories','vouchers','voucher_orders','voucher_order_items','voucher_payment_events','issued_vouchers','voucher_redemptions') ORDER BY table_name;
