# Visitor Photo Slideshow

Visitors scan a QR code / open a link, enter their **name** and upload **photos**. As soon as an upload completes, the photo plays full-screen on a TV or computer (the **display page**) for a fixed duration. If the visitor has been here before, their **earlier photos play again** right after the new ones.

* **Upload page** `index.php` – name, PIN (first visit only), photos, consent checkbox, previews, progress bar.
* **Display page** `display.php` – open on the TV/computer, click once for full screen. Shows an idle screen with the join link when nothing is queued.
* **My photos** `my.php` – a visitor signs in (device cookie or name + PIN) to delete a single photo or erase everything about them.
* **Admin** `admin.php` – password-protected moderation: hide/unhide/delete photos, clear the queue, run retention clean-up.

## Tech stack
PHP 8.1+ (PDO, GD, fileinfo) · MySQL 5.7+/MariaDB 10.3+ · plain HTML/CSS/JavaScript (no frameworks, no build step).
Runs on XAMPP / WAMP / Laragon / any Apache or `php -S`. See `ARCHITECTURE.md` for the reasons.

## Setup (≈5 minutes)
1. **Requirements:** PHP 8.1+ with extensions `pdo_mysql`, `gd` (with WebP/JPEG/PNG), `fileinfo`, `mbstring` (all on by default in XAMPP); MySQL/MariaDB.
2. **Copy the project** into `htdocs` (XAMPP) or any folder.
3. **Create the database:** import `database/schema.sql` (phpMyAdmin → Import) or run  
   `mysql -u root -p < database/schema.sql`
4. **Configure:** copy `.env.example` to `.env` and fill in `DB_USER`, `DB_PASS`, `ADMIN_PASSWORD`. (`.env` is git-ignored.)
5. **Make `uploads/` writable** by the web server (`chmod 775 uploads` on Linux/macOS).

### Run
* **XAMPP/WAMP:** open `http://localhost/<folder>/` (upload) and `http://localhost/<folder>/display.php` (TV).
* **Built-in server (any OS):**
  ```bash
  php -d upload_max_filesize=6M -d post_max_size=30M -S 0.0.0.0:8000
  ```
  Upload: `http://<your-LAN-IP>:8000/` · Display: `http://localhost:8000/display.php`  
  Phones on the same Wi-Fi can open the LAN address (encode it as a QR code for the venue).

### Daily retention job (privacy)
```bash
php cleanup.php        # schedule with cron / Windows Task Scheduler
```

### Tests
```bash
php tests/run.php      # uses DB_USER/DB_PASS from .env; creates & drops photo_slideshow_test (refuses to touch any other database)
```
See `docs/TEST_PLAN.md` for results and the manual checks.

## Settings (`.env`)
| Key | Default | Meaning |
|---|---|---|
| `DISPLAY_SECONDS` | 8 | How long each photo is shown |
| `PREVIOUS_PHOTOS_LIMIT` | 5 | Max earlier photos replayed for a returning visitor |
| `MAX_FILES_PER_UPLOAD` / `MAX_FILE_MB` | 5 / 5 | Upload limits |
| `RATE_LIMIT_PER_MIN` | 10 | Upload requests per IP per minute |
| `RETENTION_DAYS` | 30 | Photos auto-deleted after this |
| `DISPLAY_KEY` | empty | If set, display needs `display.php?key=…` |

## Deployed link
_Not deployed (add your link here if you host it, e.g. on a PHP host + managed MySQL)._

## Documents
`ASSUMPTIONS.md` · `ARCHITECTURE.md` · `AI_LOG.md` · `docs/TEST_PLAN.md` · `.env.example`
