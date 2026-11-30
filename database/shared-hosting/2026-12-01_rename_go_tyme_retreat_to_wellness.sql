-- Nandini: rename "Go Tyme" to "Wellness" in the retreat article (MySQL / MariaDB).
-- Same change as migration 2026_12_01_000001_rename_go_tyme_retreat_to_wellness.
-- Select the Nandini database in phpMyAdmin before importing this file.
-- Deploy the matching code at the same time (php artisan release). Old code only
-- serves the article under /blog-news/... and sends old go-tyme links to the list.
-- After deployment, run: php artisan optimize:clear
--
-- The article URL changes to /blog/wellness-group-retreat-bali-2026. Deploy
-- routes/web.php with this SQL: it redirects both old go-tyme URLs (301).
-- Image file paths keep "go-tyme" so the photos keep loading.
-- A missing Published Date is restored to the article's import date; without it
-- the article sorts after every other post, on the last Blog & News list page.
-- Migration history is recorded so a later artisan migrate run skips this change.
-- Safe to rerun.

SET NAMES utf8mb4;

START TRANSACTION;

SET @nandini_blog_id := (
    SELECT `id` FROM `blog_news`
    WHERE `slug` IN ('go-tyme-group-retreat-bali-2026', 'wellness-group-retreat-bali-2026')
    ORDER BY `slug` = 'go-tyme-group-retreat-bali-2026' DESC
    LIMIT 1
);

-- 1. Article fields.
UPDATE `blog_news`
SET `slug`             = 'wellness-group-retreat-bali-2026',
    `title`            = REPLACE(`title`, 'Go Tyme', 'Wellness'),
    `subtitle`         = REPLACE(`subtitle`, 'Go Tyme', 'Wellness'),
    `excerpt`          = REPLACE(`excerpt`, 'Go Tyme', 'Wellness'),
    `description`      = REPLACE(`description`, 'Go Tyme', 'Wellness'),
    `hero_image_alt`   = REPLACE(`hero_image_alt`, 'Go Tyme', 'Wellness'),
    `card_image_alt`   = REPLACE(`card_image_alt`, 'Go Tyme', 'Wellness'),
    `meta_title`       = REPLACE(`meta_title`, 'Go Tyme', 'Wellness'),
    `meta_description` = REPLACE(`meta_description`, 'Go Tyme', 'Wellness'),
    `published_at`     = COALESCE(`published_at`, DATE(`created_at`), CURDATE())
WHERE `id` = @nandini_blog_id;

-- 2. Story sections.
UPDATE `blog_news_sections`
SET `title`       = REPLACE(`title`, 'Go Tyme', 'Wellness'),
    `subtitle`    = REPLACE(`subtitle`, 'Go Tyme', 'Wellness'),
    `description` = REPLACE(`description`, 'Go Tyme', 'Wellness'),
    `items`       = REPLACE(`items`, 'Go Tyme', 'Wellness')
WHERE `blog_news_id` = @nandini_blog_id;

-- 3. Photo descriptions (alt text). The `image` path column is not touched.
UPDATE `blog_news_section_images` AS i
JOIN `blog_news_sections` AS s ON s.`id` = i.`blog_news_section_id`
SET i.`image_alt` = REPLACE(i.`image_alt`, 'Go Tyme', 'Wellness')
WHERE s.`blog_news_id` = @nandini_blog_id;

-- 4. Record the migration.
SET @nandini_update_batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);
SET @nandini_migration_id := (SELECT COALESCE(MAX(`id`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`id`, `migration`, `batch`)
SELECT @nandini_migration_id, '2026_12_01_000001_rename_go_tyme_retreat_to_wellness', @nandini_update_batch
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations`
    WHERE `migration` = '2026_12_01_000001_rename_go_tyme_retreat_to_wellness'
);

COMMIT;

-- 5. Verification: expect 0 remaining mentions and a Published Date.
SELECT b.`id`, b.`slug`, b.`title`, b.`published_at`, b.`is_active`,
    (SELECT COUNT(*) FROM `blog_news_sections` s
        WHERE s.`blog_news_id` = b.`id`
          AND CONCAT_WS(' ', s.`title`, s.`subtitle`, s.`description`, s.`items`) LIKE '%Go Tyme%') AS sections_still_mentioning,
    (SELECT COUNT(*) FROM `blog_news_section_images` i
        JOIN `blog_news_sections` s ON s.`id` = i.`blog_news_section_id`
        WHERE s.`blog_news_id` = b.`id` AND i.`image_alt` LIKE '%Go Tyme%') AS photos_still_mentioning
FROM `blog_news` AS b
WHERE b.`id` = @nandini_blog_id;
