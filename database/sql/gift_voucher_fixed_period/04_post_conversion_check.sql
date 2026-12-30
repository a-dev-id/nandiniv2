-- =====================================================================
-- 04  POST-CONVERSION CHECK  (read only)
-- Compare with the saved output of script 01.
-- =====================================================================

SELECT DATABASE() AS selected_database, VERSION() AS server_version;

-- 1. The six transactional tables must be InnoDB
SELECT COUNT(*) AS innodb_tables, IF(COUNT(*) = 6, 'OK', '*** FAIL ***') AS result
  FROM information_schema.tables WHERE table_schema = DATABASE() AND engine = 'InnoDB' AND table_name IN ('vouchers','voucher_orders','voucher_order_items','voucher_payment_events','issued_vouchers','voucher_redemptions');
SELECT table_name, engine, row_format, table_collation, auto_increment,
       ROUND((data_length + index_length) / 1024 / 1024, 2) AS size_mb
  FROM information_schema.tables
 WHERE table_schema = DATABASE() AND table_name IN ('voucher_categories','vouchers','voucher_orders','voucher_order_items','voucher_payment_events','issued_vouchers','voucher_redemptions')
 ORDER BY table_name;

-- 2. Row counts (same as script 01)
SELECT 'voucher_categories' AS table_name, COUNT(*) AS rows_now, 11 AS rows_reported_2026_12_30, MIN(id) AS min_id, MAX(id) AS max_id FROM `voucher_categories`
UNION ALL
SELECT 'vouchers' AS table_name, COUNT(*) AS rows_now, 54 AS rows_reported_2026_12_30, MIN(id) AS min_id, MAX(id) AS max_id FROM `vouchers`
UNION ALL
SELECT 'voucher_orders' AS table_name, COUNT(*) AS rows_now, 4 AS rows_reported_2026_12_30, MIN(id) AS min_id, MAX(id) AS max_id FROM `voucher_orders`
UNION ALL
SELECT 'voucher_order_items' AS table_name, COUNT(*) AS rows_now, 5 AS rows_reported_2026_12_30, MIN(id) AS min_id, MAX(id) AS max_id FROM `voucher_order_items`
UNION ALL
SELECT 'voucher_payment_events' AS table_name, COUNT(*) AS rows_now, 10 AS rows_reported_2026_12_30, MIN(id) AS min_id, MAX(id) AS max_id FROM `voucher_payment_events`
UNION ALL
SELECT 'issued_vouchers' AS table_name, COUNT(*) AS rows_now, 3 AS rows_reported_2026_12_30, MIN(id) AS min_id, MAX(id) AS max_id FROM `issued_vouchers`
UNION ALL
SELECT 'voucher_redemptions' AS table_name, COUNT(*) AS rows_now, 0 AS rows_reported_2026_12_30, MIN(id) AS min_id, MAX(id) AS max_id FROM `voucher_redemptions`;

-- 3. Fingerprint (identical to script 01)
-- Engine-independent content fingerprint of the ORIGINAL columns.
-- It must be identical before and after scripts 02 and 03 (unless real activity happened in between).
SELECT 'voucher_categories' AS table_name, COUNT(*) AS `rows`, COALESCE(SUM(CRC32(CONCAT_WS('|', IFNULL(`id`, '~'), IFNULL(`name`, '~'), IFNULL(`slug`, '~'), IFNULL(`description`, '~'), IFNULL(`image`, '~'), IFNULL(`image_alt`, '~'), IFNULL(`is_active`, '~'), IFNULL(`sort_order`, '~'), IFNULL(`created_at`, '~'), IFNULL(`updated_at`, '~')))), 0) AS fingerprint FROM `voucher_categories`
UNION ALL
SELECT 'vouchers' AS table_name, COUNT(*) AS `rows`, COALESCE(SUM(CRC32(CONCAT_WS('|', IFNULL(`id`, '~'), IFNULL(`voucher_category_id`, '~'), IFNULL(`experience_id`, '~'), IFNULL(`title`, '~'), IFNULL(`slug`, '~'), IFNULL(`sku`, '~'), IFNULL(`excerpt`, '~'), IFNULL(`description`, '~'), IFNULL(`inclusions`, '~'), IFNULL(`terms_conditions`, '~'), IFNULL(`image`, '~'), IFNULL(`card_image`, '~'), IFNULL(`gallery_images`, '~'), IFNULL(`image_alt`, '~'), IFNULL(`voucher_type`, '~'), IFNULL(`face_value`, '~'), IFNULL(`selling_price`, '~'), IFNULL(`price_options`, '~'), IFNULL(`discount_percentage`, '~'), IFNULL(`currency`, '~'), IFNULL(`price_type`, '~'), IFNULL(`unit_type`, '~'), IFNULL(`validity_type`, '~'), IFNULL(`validity_days`, '~'), IFNULL(`fixed_valid_from`, '~'), IFNULL(`fixed_valid_until`, '~'), IFNULL(`minimum_quantity`, '~'), IFNULL(`maximum_quantity`, '~'), IFNULL(`purchase_limit_per_order`, '~'), IFNULL(`allow_partial_redemption`, '~'), IFNULL(`is_featured`, '~'), IFNULL(`is_active`, '~'), IFNULL(`sort_order`, '~'), IFNULL(`meta_title`, '~'), IFNULL(`meta_description`, '~'), IFNULL(`created_at`, '~'), IFNULL(`updated_at`, '~'), IFNULL(`deleted_at`, '~')))), 0) AS fingerprint FROM `vouchers`
UNION ALL
SELECT 'voucher_orders' AS table_name, COUNT(*) AS `rows`, COALESCE(SUM(CRC32(CONCAT_WS('|', IFNULL(`id`, '~'), IFNULL(`member_id`, '~'), IFNULL(`order_number`, '~'), IFNULL(`access_token_hash`, '~'), IFNULL(`purchaser_first_name`, '~'), IFNULL(`purchaser_last_name`, '~'), IFNULL(`purchaser_email`, '~'), IFNULL(`purchaser_phone`, '~'), IFNULL(`billing_country_code`, '~'), IFNULL(`currency`, '~'), IFNULL(`subtotal`, '~'), IFNULL(`discount_amount`, '~'), IFNULL(`total_amount`, '~'), IFNULL(`payment_gateway`, '~'), IFNULL(`payment_status`, '~'), IFNULL(`order_status`, '~'), IFNULL(`flywire_checkout_session_id`, '~'), IFNULL(`flywire_payment_id`, '~'), IFNULL(`flywire_payment_reference`, '~'), IFNULL(`flywire_status`, '~'), IFNULL(`flywire_hosted_form_url`, '~'), IFNULL(`paid_at`, '~'), IFNULL(`completed_at`, '~'), IFNULL(`cancelled_at`, '~'), IFNULL(`metadata`, '~'), IFNULL(`created_at`, '~'), IFNULL(`updated_at`, '~')))), 0) AS fingerprint FROM `voucher_orders`
UNION ALL
SELECT 'voucher_order_items' AS table_name, COUNT(*) AS `rows`, COALESCE(SUM(CRC32(CONCAT_WS('|', IFNULL(`id`, '~'), IFNULL(`voucher_order_id`, '~'), IFNULL(`voucher_id`, '~'), IFNULL(`voucher_title`, '~'), IFNULL(`voucher_sku`, '~'), IFNULL(`voucher_type`, '~'), IFNULL(`quantity`, '~'), IFNULL(`unit_price`, '~'), IFNULL(`line_total`, '~'), IFNULL(`currency`, '~'), IFNULL(`recipient_name`, '~'), IFNULL(`recipient_email`, '~'), IFNULL(`personal_message`, '~'), IFNULL(`delivery_method`, '~'), IFNULL(`scheduled_delivery_at`, '~'), IFNULL(`voucher_snapshot`, '~'), IFNULL(`created_at`, '~'), IFNULL(`updated_at`, '~')))), 0) AS fingerprint FROM `voucher_order_items`
UNION ALL
SELECT 'voucher_payment_events' AS table_name, COUNT(*) AS `rows`, COALESCE(SUM(CRC32(CONCAT_WS('|', IFNULL(`id`, '~'), IFNULL(`voucher_order_id`, '~'), IFNULL(`gateway`, '~'), IFNULL(`gateway_payment_id`, '~'), IFNULL(`event_fingerprint`, '~'), IFNULL(`event_type`, '~'), IFNULL(`gateway_status`, '~'), IFNULL(`signature_valid`, '~'), IFNULL(`payload`, '~'), IFNULL(`processed_at`, '~'), IFNULL(`processing_error`, '~'), IFNULL(`created_at`, '~'), IFNULL(`updated_at`, '~')))), 0) AS fingerprint FROM `voucher_payment_events`
UNION ALL
SELECT 'issued_vouchers' AS table_name, COUNT(*) AS `rows`, COALESCE(SUM(CRC32(CONCAT_WS('|', IFNULL(`id`, '~'), IFNULL(`voucher_order_item_id`, '~'), IFNULL(`voucher_id`, '~'), IFNULL(`member_id`, '~'), IFNULL(`voucher_code`, '~'), IFNULL(`verification_token_hash`, '~'), IFNULL(`recipient_name`, '~'), IFNULL(`recipient_email`, '~'), IFNULL(`title`, '~'), IFNULL(`description_snapshot`, '~'), IFNULL(`terms_snapshot`, '~'), IFNULL(`original_value`, '~'), IFNULL(`remaining_value`, '~'), IFNULL(`currency`, '~'), IFNULL(`issued_at`, '~'), IFNULL(`valid_from`, '~'), IFNULL(`expires_at`, '~'), IFNULL(`status`, '~'), IFNULL(`pdf_path`, '~'), IFNULL(`delivered_at`, '~'), IFNULL(`redeemed_at`, '~'), IFNULL(`cancelled_at`, '~'), IFNULL(`metadata`, '~'), IFNULL(`created_at`, '~'), IFNULL(`updated_at`, '~')))), 0) AS fingerprint FROM `issued_vouchers`
UNION ALL
SELECT 'voucher_redemptions' AS table_name, COUNT(*) AS `rows`, COALESCE(SUM(CRC32(CONCAT_WS('|', IFNULL(`id`, '~'), IFNULL(`issued_voucher_id`, '~'), IFNULL(`redeemed_by_user_id`, '~'), IFNULL(`redemption_location`, '~'), IFNULL(`department`, '~'), IFNULL(`reference_number`, '~'), IFNULL(`amount`, '~'), IFNULL(`balance_before`, '~'), IFNULL(`balance_after`, '~'), IFNULL(`notes`, '~'), IFNULL(`redeemed_at`, '~'), IFNULL(`created_at`, '~'), IFNULL(`updated_at`, '~')))), 0) AS fingerprint FROM `voucher_redemptions`;

-- 4. Keys and indexes: same as script 01 plus vouchers_expiration_index
SELECT 'voucher_categories' AS table_name, 'PRIMARY KEY (id)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'voucher_categories'
                 AND s.column_name = 'id' AND s.non_unique = 0 AND s.seq_in_index = 1 AND s.index_name = 'PRIMARY'), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'voucher_categories' AS table_name, 'UNIQUE (slug)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'voucher_categories'
                 AND s.column_name = 'slug' AND s.non_unique = 0 AND s.seq_in_index = 1 ), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'voucher_categories', 'AUTO_INCREMENT on id',
       IF(EXISTS(SELECT 1 FROM information_schema.columns c WHERE c.table_schema = DATABASE() AND c.table_name = 'voucher_categories'
                 AND c.column_name = 'id' AND c.extra LIKE '%auto_increment%'), 'OK', '*** MISSING - STOP ***')
UNION ALL
SELECT 'vouchers' AS table_name, 'PRIMARY KEY (id)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'vouchers'
                 AND s.column_name = 'id' AND s.non_unique = 0 AND s.seq_in_index = 1 AND s.index_name = 'PRIMARY'), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'vouchers' AS table_name, 'UNIQUE (slug)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'vouchers'
                 AND s.column_name = 'slug' AND s.non_unique = 0 AND s.seq_in_index = 1 ), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'vouchers' AS table_name, 'UNIQUE (sku)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'vouchers'
                 AND s.column_name = 'sku' AND s.non_unique = 0 AND s.seq_in_index = 1 ), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'vouchers' AS table_name, 'UNIQUE (experience_id)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'vouchers'
                 AND s.column_name = 'experience_id' AND s.non_unique = 0 AND s.seq_in_index = 1 ), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'vouchers', 'AUTO_INCREMENT on id',
       IF(EXISTS(SELECT 1 FROM information_schema.columns c WHERE c.table_schema = DATABASE() AND c.table_name = 'vouchers'
                 AND c.column_name = 'id' AND c.extra LIKE '%auto_increment%'), 'OK', '*** MISSING - STOP ***')
UNION ALL
SELECT 'voucher_orders' AS table_name, 'PRIMARY KEY (id)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'voucher_orders'
                 AND s.column_name = 'id' AND s.non_unique = 0 AND s.seq_in_index = 1 AND s.index_name = 'PRIMARY'), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'voucher_orders' AS table_name, 'UNIQUE (order_number)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'voucher_orders'
                 AND s.column_name = 'order_number' AND s.non_unique = 0 AND s.seq_in_index = 1 ), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'voucher_orders', 'AUTO_INCREMENT on id',
       IF(EXISTS(SELECT 1 FROM information_schema.columns c WHERE c.table_schema = DATABASE() AND c.table_name = 'voucher_orders'
                 AND c.column_name = 'id' AND c.extra LIKE '%auto_increment%'), 'OK', '*** MISSING - STOP ***')
UNION ALL
SELECT 'voucher_order_items' AS table_name, 'PRIMARY KEY (id)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'voucher_order_items'
                 AND s.column_name = 'id' AND s.non_unique = 0 AND s.seq_in_index = 1 AND s.index_name = 'PRIMARY'), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'voucher_order_items', 'AUTO_INCREMENT on id',
       IF(EXISTS(SELECT 1 FROM information_schema.columns c WHERE c.table_schema = DATABASE() AND c.table_name = 'voucher_order_items'
                 AND c.column_name = 'id' AND c.extra LIKE '%auto_increment%'), 'OK', '*** MISSING - STOP ***')
UNION ALL
SELECT 'voucher_payment_events' AS table_name, 'PRIMARY KEY (id)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'voucher_payment_events'
                 AND s.column_name = 'id' AND s.non_unique = 0 AND s.seq_in_index = 1 AND s.index_name = 'PRIMARY'), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'voucher_payment_events' AS table_name, 'UNIQUE (event_fingerprint)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'voucher_payment_events'
                 AND s.column_name = 'event_fingerprint' AND s.non_unique = 0 AND s.seq_in_index = 1 ), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'voucher_payment_events', 'AUTO_INCREMENT on id',
       IF(EXISTS(SELECT 1 FROM information_schema.columns c WHERE c.table_schema = DATABASE() AND c.table_name = 'voucher_payment_events'
                 AND c.column_name = 'id' AND c.extra LIKE '%auto_increment%'), 'OK', '*** MISSING - STOP ***')
UNION ALL
SELECT 'issued_vouchers' AS table_name, 'PRIMARY KEY (id)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'issued_vouchers'
                 AND s.column_name = 'id' AND s.non_unique = 0 AND s.seq_in_index = 1 AND s.index_name = 'PRIMARY'), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'issued_vouchers' AS table_name, 'UNIQUE (voucher_code)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'issued_vouchers'
                 AND s.column_name = 'voucher_code' AND s.non_unique = 0 AND s.seq_in_index = 1 ), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'issued_vouchers' AS table_name, 'UNIQUE (verification_token_hash)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'issued_vouchers'
                 AND s.column_name = 'verification_token_hash' AND s.non_unique = 0 AND s.seq_in_index = 1 ), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'issued_vouchers', 'AUTO_INCREMENT on id',
       IF(EXISTS(SELECT 1 FROM information_schema.columns c WHERE c.table_schema = DATABASE() AND c.table_name = 'issued_vouchers'
                 AND c.column_name = 'id' AND c.extra LIKE '%auto_increment%'), 'OK', '*** MISSING - STOP ***')
UNION ALL
SELECT 'voucher_redemptions' AS table_name, 'PRIMARY KEY (id)' AS required_key,
       IF(EXISTS(SELECT 1 FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = 'voucher_redemptions'
                 AND s.column_name = 'id' AND s.non_unique = 0 AND s.seq_in_index = 1 AND s.index_name = 'PRIMARY'), 'OK', '*** MISSING - STOP ***') AS result
UNION ALL
SELECT 'voucher_redemptions', 'AUTO_INCREMENT on id',
       IF(EXISTS(SELECT 1 FROM information_schema.columns c WHERE c.table_schema = DATABASE() AND c.table_name = 'voucher_redemptions'
                 AND c.column_name = 'id' AND c.extra LIKE '%auto_increment%'), 'OK', '*** MISSING - STOP ***');

SELECT table_name, index_name, IF(non_unique = 0, 'UNIQUE', '') AS uniq,
       GROUP_CONCAT(column_name ORDER BY seq_in_index) AS columns_in_index
  FROM information_schema.statistics
 WHERE table_schema = DATABASE() AND table_name IN ('voucher_categories','vouchers','voucher_orders','voucher_order_items','voucher_payment_events','issued_vouchers','voucher_redemptions')
 GROUP BY table_name, index_name, non_unique
 ORDER BY table_name, index_name;

-- 5. Relationships and duplicates (orphans unchanged from script 01; duplicates 0)
SELECT 'vouchers.voucher_category_id' AS orphan_check, COUNT(*) AS orphaned_rows FROM `vouchers` x LEFT JOIN `voucher_categories` p ON p.id = x.`voucher_category_id` WHERE x.`voucher_category_id` IS NOT NULL AND p.id IS NULL
UNION ALL
SELECT 'voucher_order_items.voucher_order_id' AS orphan_check, COUNT(*) AS orphaned_rows FROM `voucher_order_items` x LEFT JOIN `voucher_orders` p ON p.id = x.`voucher_order_id` WHERE x.`voucher_order_id` IS NOT NULL AND p.id IS NULL
UNION ALL
SELECT 'voucher_order_items.voucher_id' AS orphan_check, COUNT(*) AS orphaned_rows FROM `voucher_order_items` x LEFT JOIN `vouchers` p ON p.id = x.`voucher_id` WHERE x.`voucher_id` IS NOT NULL AND p.id IS NULL
UNION ALL
SELECT 'issued_vouchers.voucher_order_item_id' AS orphan_check, COUNT(*) AS orphaned_rows FROM `issued_vouchers` x LEFT JOIN `voucher_order_items` p ON p.id = x.`voucher_order_item_id` WHERE x.`voucher_order_item_id` IS NOT NULL AND p.id IS NULL
UNION ALL
SELECT 'issued_vouchers.voucher_id' AS orphan_check, COUNT(*) AS orphaned_rows FROM `issued_vouchers` x LEFT JOIN `vouchers` p ON p.id = x.`voucher_id` WHERE x.`voucher_id` IS NOT NULL AND p.id IS NULL
UNION ALL
SELECT 'voucher_redemptions.issued_voucher_id' AS orphan_check, COUNT(*) AS orphaned_rows FROM `voucher_redemptions` x LEFT JOIN `issued_vouchers` p ON p.id = x.`issued_voucher_id` WHERE x.`issued_voucher_id` IS NOT NULL AND p.id IS NULL
UNION ALL
SELECT 'voucher_payment_events.voucher_order_id' AS orphan_check, COUNT(*) AS orphaned_rows FROM `voucher_payment_events` x LEFT JOIN `voucher_orders` p ON p.id = x.`voucher_order_id` WHERE x.`voucher_order_id` IS NOT NULL AND p.id IS NULL;

SELECT 'voucher_categories.id' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `id` FROM `voucher_categories` WHERE `id` IS NOT NULL GROUP BY `id` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'voucher_categories.slug' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `slug` FROM `voucher_categories` WHERE `slug` IS NOT NULL GROUP BY `slug` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'vouchers.id' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `id` FROM `vouchers` WHERE `id` IS NOT NULL GROUP BY `id` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'vouchers.slug' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `slug` FROM `vouchers` WHERE `slug` IS NOT NULL GROUP BY `slug` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'vouchers.sku' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `sku` FROM `vouchers` WHERE `sku` IS NOT NULL GROUP BY `sku` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'vouchers.experience_id' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `experience_id` FROM `vouchers` WHERE `experience_id` IS NOT NULL GROUP BY `experience_id` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'voucher_orders.id' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `id` FROM `voucher_orders` WHERE `id` IS NOT NULL GROUP BY `id` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'voucher_orders.order_number' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `order_number` FROM `voucher_orders` WHERE `order_number` IS NOT NULL GROUP BY `order_number` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'voucher_order_items.id' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `id` FROM `voucher_order_items` WHERE `id` IS NOT NULL GROUP BY `id` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'voucher_payment_events.id' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `id` FROM `voucher_payment_events` WHERE `id` IS NOT NULL GROUP BY `id` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'voucher_payment_events.event_fingerprint' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `event_fingerprint` FROM `voucher_payment_events` WHERE `event_fingerprint` IS NOT NULL GROUP BY `event_fingerprint` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'issued_vouchers.id' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `id` FROM `issued_vouchers` WHERE `id` IS NOT NULL GROUP BY `id` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'issued_vouchers.voucher_code' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `voucher_code` FROM `issued_vouchers` WHERE `voucher_code` IS NOT NULL GROUP BY `voucher_code` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'issued_vouchers.verification_token_hash' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `verification_token_hash` FROM `issued_vouchers` WHERE `verification_token_hash` IS NOT NULL GROUP BY `verification_token_hash` HAVING COUNT(*) > 1) d
UNION ALL
SELECT 'voucher_redemptions.id' AS duplicate_check, COUNT(*) AS duplicate_values FROM (SELECT `id` FROM `voucher_redemptions` WHERE `id` IS NOT NULL GROUP BY `id` HAVING COUNT(*) > 1) d;

SELECT i.id AS order_item_id, i.quantity, COUNT(v.id) AS vouchers_issued
  FROM voucher_order_items i JOIN issued_vouchers v ON v.voucher_order_item_id = i.id
 GROUP BY i.id, i.quantity HAVING COUNT(v.id) > i.quantity;

-- 6. Fixed Period schema: expect 10 columns, 1 index, 1 migration row
SELECT COUNT(*) AS new_columns, IF(COUNT(*) = 10, 'OK', '*** FAIL ***') AS result
  FROM information_schema.columns WHERE table_schema = DATABASE()
   AND ((table_name = 'vouchers' AND column_name IN ('booking_start_date','booking_expiry_date','stay_start_date','stay_end_date','minimum_stay_nights','sales_close_date','auto_expired_at','deactivation_reason'))
     OR (table_name = 'voucher_redemptions' AND column_name IN ('check_in_date','check_out_date')));
SELECT COUNT(DISTINCT index_name) AS expiration_index FROM information_schema.statistics
 WHERE table_schema = DATABASE() AND table_name = 'vouchers' AND index_name = 'vouchers_expiration_index';
SELECT * FROM migrations WHERE migration = '2026_12_30_000001_add_fixed_period_validity_to_vouchers';

-- 7. Existing products and issued vouchers
--    Right after deployment: fixed_period = 0 and columns_filled = 0.
SELECT validity_type, is_active, COUNT(*) AS products, SUM(booking_start_date IS NOT NULL OR deactivation_reason IS NOT NULL) AS columns_filled
  FROM vouchers GROUP BY validity_type, is_active;
SELECT id, status, valid_from, expires_at, remaining_value FROM issued_vouchers ORDER BY id;
