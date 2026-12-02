# Test plan and results

## Automated – `php tests/run.php`
Runs against a throw-away database `photo_slideshow_test` created from `database/schema.sql`.

**Result of the last run: 46 passed, 0 failed.**

| Area | Cases |
|---|---|
| Validation | name trim/unicode/HTML rejected; first-name-only; PIN format; JPEG/PNG/WebP accepted; PHP-as-JPG, SVG-with-script, garbage GIF, empty, oversize, too-many-pixels, PHP upload error, non-uploaded file all rejected; empty `$_FILES` slots ignored |
| Identification | create, PIN hashed, only token hash stored, return by name+PIN (case-insensitive), return by cookie, cookie for another name rejected, forged cookie ignored, lockout after 5 wrong PINs |
| Storage / queue | random filename, downscale to 1920 px, metadata stripped, returning visitor queues new + earlier photos in the right order, first-time queues only new, claim returns first name only, hidden photos skipped, stale items expire |
| Privacy | delete own photo (row + file), cannot delete others', retention purge, delete-everything cascade |
| Rate limiting | per-IP threshold |
| Concurrency | 8 parallel sign-ups with same name → 1 row; 8 parallel uploads → 8 unique files and 8 queue rows; 5 parallel "displays" → each queue row claimed exactly once |

## Manual / HTTP checks (curl against `php -S`) – all as expected
| # | Step | Expected | Result |
|---|---|---|---|
| M1 | Upload without consent | 422 "tick the consent box" | PASS |
| M2 | First visit, one real JPEG + a PHP file named `.jpg` | Real photo accepted, fake listed under `rejected` | PASS |
| M3 | Upload with wrong CSRF token | 403 session expired | PASS |
| M4 | Second visit using the cookie, no PIN | `returning:true`, `queued:2` (new + earlier) | PASS |
| M5 | Poll `api/next.php` ×4 | new, new, earlier (`previous:true`), then `item:null` | PASS |
| M6 | 6 MB file | Rejected "too large (max 5 MB)" | PASS |
| M7 | `admin.php` without login | Shows only the login form | PASS |
| M8 | `uploads/.htaccess` via `php -S` | Served (htaccess is Apache-only) – known limit, files are safe JPEGs | NOTED |

## Manual browser checklist (do before a demo)
1. Open `display.php` on the TV: idle screen shows the join URL.
2. On a phone: pick 2 photos, tick consent, upload → first photo appears on TV within ~2 s, shown 8 s.
3. Upload again with the same name (page now says "Welcome back") → new photo then earlier photos play, captioned "from an earlier visit".
4. Use a second phone with the same name and a wrong PIN → error; correct PIN → accepted.
5. `my.php` → delete one photo; "Delete everything" → name can be registered again.
6. `admin.php` → Hide a photo while it is queued → it is skipped.
