-- Nandini: homepage introduction, "Payangan" -> "Ubud" (MySQL / MariaDB).
-- Same change as migration 2026_12_09_000001_reposition_homepage_intro_to_ubud.
-- Select the Nandini database in phpMyAdmin before importing this file.
--
-- Updates only pages.id = 1, and only the exact old phrases, so wording already
-- changed in the CMS is left alone. Safe to rerun.
-- After import, run: php artisan optimize:clear

SET NAMES utf8mb4;

START TRANSACTION;

UPDATE `pages`
SET `subtitle` = REPLACE(`subtitle`,
        'A Luxury Jungle Resort in Payangan, Greater Ubud, Bali',
        'A Luxury Jungle Resort in Ubud, Bali'),
    `description` = REPLACE(REPLACE(`description`,
        'Banjar Susut, Desa Buahan, Payangan, within the greater Ubud area of Bali',
        'Banjar Susut, Desa Buahan, within the greater Ubud area of Bali'),
        'curated cultural and nature-led activities<br>',
        'curated cultural and nature-led activities.<br>'),
    `meta_description` = REPLACE(`meta_description`,
        'luxury jungle resort in Payangan, Ubud, Bali',
        'luxury jungle resort in Ubud, Bali')
WHERE `id` = 1;

-- Drop the cached homepage content so the change shows at once.
DELETE FROM `cache` WHERE `key` LIKE '%homepage:public-content%';

-- Record the migration so a later artisan migrate run skips it.
SET @nandini_update_batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);
SET @nandini_migration_id := (SELECT COALESCE(MAX(`id`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`id`, `migration`, `batch`)
SELECT @nandini_migration_id, '2026_12_09_000001_reposition_homepage_intro_to_ubud', @nandini_update_batch
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations`
    WHERE `migration` = '2026_12_09_000001_reposition_homepage_intro_to_ubud'
);

COMMIT;

-- Verification 1 (read-only): homepage wording. Expect still_old = 0.
SELECT `subtitle`, `meta_description`,
    (CONCAT_WS(' ', `subtitle`, `description`, `meta_description`) LIKE '%Payangan%') AS still_old
FROM `pages` WHERE `id` = 1;

-- Verification 2 (read-only): other CMS content still mentioning Payangan.
-- Nothing is changed here; review these in the admin.
SELECT 'pages' AS source, `id` FROM `pages`
 WHERE CONCAT_WS(' ', `title`, `subtitle`, `excerpt`, `description`, `meta_title`, `meta_description`) LIKE '%Payangan%'
UNION ALL SELECT 'page_sections', `id` FROM `page_sections`
 WHERE CONCAT_WS(' ', `title`, `subtitle`, `excerpt`, `description`, `items`) LIKE '%Payangan%'
UNION ALL SELECT 'blog_news', `id` FROM `blog_news`
 WHERE CONCAT_WS(' ', `title`, `subtitle`, `excerpt`, `description`, `meta_title`, `meta_description`, `card_image_alt`, `hero_image_alt`, `hero_mobile_image_alt`) LIKE '%Payangan%'
UNION ALL SELECT 'blog_news_sections', `id` FROM `blog_news_sections`
 WHERE CONCAT_WS(' ', `title`, `subtitle`, `description`, `items`) LIKE '%Payangan%'
UNION ALL SELECT 'experiences', `id` FROM `experiences`
 WHERE CONCAT_WS(' ', `title`, `excerpt`, `description`, `meta_title`, `meta_description`, `image_alt`, `card_image_alt`) LIKE '%Payangan%'
UNION ALL SELECT 'vouchers', `id` FROM `vouchers`
 WHERE CONCAT_WS(' ', `title`, `excerpt`, `description`, `meta_title`, `meta_description`, `image_alt`) LIKE '%Payangan%'
UNION ALL SELECT 'spa_settings', `id` FROM `spa_settings`
 WHERE `information_bar_items` LIKE '%Payangan%'
UNION ALL SELECT 'dining_settings', `id` FROM `dining_settings`
 WHERE CONCAT_WS(' ', `location`, `information_bar_items`) LIKE '%Payangan%';
