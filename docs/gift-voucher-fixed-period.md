# Fixed Period gift vouchers

Production: `https://voucher.nandinibali.com`, database `nandini_membership`, cPanel, `Asia/Makassar`.

## How validity works

| | Standard Validity (default) | Fixed Period |
|---|---|---|
| `validity_type` | `days_after_issue` | `fixed_period` |
| Sold | while Active | while Active and inside the booking window |
| Issued voucher `valid_from` | purchase date | Stay Start Date |
| Issued voucher `expires_at` | purchase date + Validity Days (365) | Stay End Date |
| Redemption | usable through the expiry date | check-in/check-out dates required and validated |

- All dates are calendar days in `Asia/Makassar`.
- **Booking expiry is exclusive.** Expiry 29 March 2027 means the last sale is 28 March 23:59:59. Customers see "… – 28 March 2027".
- **Sales also close early** when the minimum stay no longer fits: `sales close = min(booking expiry, stay end − minimum nights + 1)`.
- The settings are copied to the order and to the issued voucher. Editing the product later does not change vouchers already bought.
- Upcoming, expired and inactive products are not listed, their page returns 404, and cart, checkout and payment start refuse them. This does not depend on the cron.
- A payment confirmed after sales closed, for an order placed while on sale, is honoured and flagged in admin.

## Admin use

1. **Vouchers → New voucher**, fill the existing fields.
2. **Validity & Availability** → *Fixed Period*. Example: booking start 1 Jan 2027, booking expiry 29 Mar 2027, stay start 1 Jan 2027, stay end 31 Mar 2027, minimum 3.
3. Leave **Active** on. It shows *Upcoming* until the booking start date.

- To extend an expired promotion, change the dates, then switch *Active* on. It cannot be switched on before the dates are fixed.
- Terms lines that say "12 months", "one year" or "365 days" are removed for Fixed Period vouchers. Differently worded validity text is not detected, so read the product page once.
- **Redeem** appears only between Stay Start and Stay End. A voucher cannot be recorded as redeemed before the stay period opens.
- **Vouchers held: payment amount mismatch** on an order means Flywire reported a different amount. Check the Flywire portal first; an Administrator can then use *Accept payment and issue vouchers*.
- An **additional payment** note on an order means a second successful payment arrived. No second voucher is issued; refund it through Flywire if confirmed.

---

# Deployment

The order matters: **convert and migrate before uploading the new files**. The new code needs the new columns; the old code ignores them.

The package contains `files/` (upload), `sql/` (phpMyAdmin), `rollback-files/` (the originals of every replaced file, taken from the 28 Dec 2026 release zip), `docs/` and `MANIFEST.txt`.

Do **not** use `php artisan release` for this: it packages the whole working tree.

### 1. Back up the database
phpMyAdmin → `nandini_membership` → Export → Custom → all tables, format SQL, **Add DROP TABLE**, gzip.

### 2. Verify the backup
Import it into a new empty database (for example `CPANELUSER_restoretest`). It must finish without errors and `SELECT COUNT(*)` on `voucher_orders`, `issued_vouchers` and `vouchers` must match production. Delete that database afterwards. Do not continue without this.

### 3. Back up application files
Zip the project folder in File Manager, including `.env`. Store it outside `public_html`.
Then compare the files on the server with `rollback-files/` for a few entries in `MANIFEST.txt`. If production was changed after the 28 Dec zip, **stop**: uploading would overwrite those changes.

### 4. Pre-deployment checks
Run `sql/01_pre_conversion_check.sql` (read-only) and save the output. **Stop** if any of these appear:
- a row saying `*** MISSING - STOP ***` (missing primary/unique key or AUTO_INCREMENT)
- duplicate or orphan rows
- `CHECK TABLE` not `OK`
- InnoDB not supported, or too little disk space

Also review the list of admin roles: any admin-panel user can currently manage and redeem vouchers.

### 5. Maintenance mode and payment callbacks
Pick a quiet time with no pending payments (`Voucher Orders`, and the Flywire portal).

```sh
cd /home/CPANEL_USERNAME/PROJECT_FOLDER
php artisan down --retry=60
```

Without SSH/Terminal, add at the top of the public `.htaccess`, and remove it in step 17:
```
RewriteEngine On
RewriteRule ^ - [R=503,L]
```

Flywire callbacks sent during this time receive 503. **Do not assume Flywire retries them.** Note the start and end time and reconcile in step 18. The steps below take minutes.

### 6. Convert to InnoDB
Run `sql/02_convert_vouchers_to_innodb.sql`. It converts `vouchers`, `voucher_orders`, `voucher_order_items`, `voucher_payment_events`, `issued_vouchers` and `voucher_redemptions`. Already-converted tables are skipped. A table without a primary key is refused.

This is required, not optional: on MyISAM, locks and rollbacks do nothing, and simultaneous payment callbacks create duplicate vouchers.

### 7. Add the columns
Run `sql/03_fixed_period_voucher_migration.sql`. It is safe to repeat and records the migration.
(Alternative after step 8: `php artisan migrate --force --path=database/migrations/2026_12_30_000001_add_fixed_period_validity_to_vouchers.php`. Never run a bare `migrate`; other migrations may be pending.)

Then run `sql/04_post_conversion_check.sql`. Every table must be InnoDB and counts must equal step 4.

### 8. Upload files
Upload the contents of `files/` over the project folder, keeping paths. `public/build` does not change.

### 9. Environment
Add to `.env`:
```
GIFT_VOUCHER_CRON_TOKEN=<token>
VOUCHER_DOMAIN=voucher.nandinibali.com
```
Generate the token on the server; do not reuse another token or send it by email or chat:
```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```
`VOUCHER_DOMAIN` is probably already set; keep one entry.

Recommended, your decision: `FLYWIRE_ISSUE_ON_STATUSES=guaranteed,delivered`, so a missed `guaranteed` callback still issues on `delivered`.

### 10. Rebuild caches
```sh
php artisan optimize:clear
php artisan optimize
```
Without Terminal: delete `bootstrap/cache/config.php`, `bootstrap/cache/routes-v7.php` and the `*.php` files in `storage/framework/views/`.

### 11. HTTP cron
No Terminal is needed. The token goes in the URL (the web server's access log will record it, as for the other cron URLs). `Authorization: Bearer` also works.

cPanel → Cron Jobs → `*/5 * * * *`:
```sh
/usr/bin/curl --silent --show-error --fail --max-time 60 "https://voucher.nandinibali.com/cron/gift-vouchers/expire?token=YOUR_CRON_TOKEN" >/dev/null
```
**Alternative (instead of, not as well as):**
```sh
cd /home/CPANEL_USERNAME/PROJECT_FOLDER && /usr/local/bin/php artisan gift-vouchers:expire >/dev/null 2>&1
```
Replace `CPANEL_USERNAME` and `PROJECT_FOLDER`. Check the PHP 8.3 path (often `/opt/cpanel/ea-php83/root/usr/bin/php`). The command is not in the Laravel scheduler.

Manual test (after step 17; during maintenance it returns 503):
```sh
https://voucher.nandinibali.com/cron/gift-vouchers/expire                        # 401 (open in a browser)
https://voucher.nandinibali.com/cron/gift-vouchers/expire?token=YOUR_CRON_TOKEN  # 200
```
```json
{"success":true,"message":"No expired gift vouchers found.","timezone":"Asia/Makassar","execution_date":"2027-01-01","processed":0,"deactivated":0,"execution_time_ms":14}
```
`processed` counts every Fixed Period product past expiry; `deactivated` counts those this run switched off.

| Result | Cause and fix |
|---|---|
| 401 with the right token | token in `.env` differs, config cache is stale (step 10), or the server drops `Authorization`. The project `public/.htaccess` forwards it; if `public_html` has its own `.htaccess`, add: `RewriteCond %{HTTP:Authorization} .` / `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]`. Under FastCGI also try `CGIPassAuth On`. |
| 403 | plain HTTP; use `https://` |
| 404 | route cache stale, or wrong host (`VOUCHER_DOMAIN`) |
| 429 | another run is active, or more than 10 requests a minute |
| 500 | see `storage/logs` |
| 503 | site still in maintenance mode |

### 12. Database verification
Run `sql/04_post_conversion_check.sql` again. Existing products must all be `days_after_issue`.

### 13–16. Verification (run after step 17 if you cannot bypass maintenance mode)
With Terminal you can test before reopening: `php artisan down --secret=<random>`, then visit `/<random>`.

- **13 Standard:** an existing product page, price and terms look as before; it shows Active / Standard Validity in admin.
- **14 Fixed Period:** create a test product; fields appear and validate; future start shows Upcoming and the page is 404; active shows Booking Period, Stay Period and Minimum Stay on page, cart and checkout. Deactivate it afterwards.
- **15 Payment:** one small real purchase by you, if you choose to; refund it in the Flywire portal. Check one voucher, both emails, the PDF, and the order marked paid.
- **16 Redemption:** redeem that Standard test voucher; a second attempt must be impossible.

### 17. Reopen
`php artisan up` (or remove the `.htaccess` rule). Run the two cron curl checks.

### 18. Monitor (first 48 hours)
- Compare Flywire portal payments, especially during the maintenance window, with `Voucher Orders`. For a paid one still pending, the customer's order page has a **Check now** button (shown when `FLYWIRE_API_KEY` is set); otherwise ask Flywire whether the notification can be resent. There is no admin button for this.
- `storage/logs`: `payment amount`, `No matching voucher order`, `relay`, `Gift voucher`.
- Orders showing a mismatch or additional-payment note.
- Cron error mail from cPanel.

### 19. Emergency rollback
1. `php artisan down`
2. **Before any old file goes back**, run Section A of `sql/05_rollback.sql`. The old code does not know `fixed_period` and would sell those products with **no expiry**. Every Fixed Period product must show `is_active = 0`, and stay off while the old code is live.
3. Review the unpaid Fixed Period orders that Section A lists; the old code would issue them with the wrong validity.
4. Upload `rollback-files/` over the project. The added files may stay or be deleted (listed as `ADDED` in the manifest).
5. `php artisan optimize:clear`, remove the cron job, `php artisan up`.

InnoDB tables and new columns work with the old code and should stay. The old code has no amount check and weaker duplicate handling. Issued Fixed Period vouchers keep their dates, but the old code does not check minimum stay: staff must do it by hand. A full database restore (Section D) loses everything written after the backup and is a last resort.

---

## Known limits

- Tested on MySQL 8.2 and MariaDB 11.2, not on the production version (MariaDB 10.11).
- A Flywire callback without any amount field is accepted with a warning in the log.
- A cancelled, failed or reversed status after payment does not void issued vouchers (unchanged behaviour).
- Admin voucher screens have no per-role permissions (unchanged behaviour).
- The server default engine is MyISAM: any voucher table created later must be checked.
