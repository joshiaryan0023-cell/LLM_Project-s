# AI Log

> This log records the real prompts and corrections from building this project with Claude.
> **Before you submit, add your own prompts and mistakes in your own words** – you must be able to explain every entry at a live demo.

## 1. Planning the requirements
**Prompt:** "Here is the assignment brief. Design a photo slideshow app in HTML/CSS/JS/PHP/MySQL. List the decisions I must make and what each requirement implies."
**Result:** Turned the three "must address" bullets into concrete decisions (identity, consent, validation/concurrency) and a list of gaps that became `ASSUMPTIONS.md`.
**My decision:** Chose PHP + MySQL (runs on XAMPP) and polling instead of WebSockets.

## 2. Returning-visitor design
**Prompt:** "How can a returning visitor be recognised without accounts or emails? Compare options."
**Result:** Options: name only, cookie only, name + PIN, email magic link. Name-only is spoofable; cookie-only loses the visitor on a new phone.
**Decision:** Cookie token + name/PIN fallback, PIN hashed, 5-try lockout (assumptions #3-#6).

## 3. Upload validation and image safety
**Prompt:** "Write server-side validation for uploads: size limit, type check that cannot be fooled by renaming, pixel limit, and strip location data."
**Result:** `finfo` content sniffing, `getimagesize`, GD decode and re-encode to JPEG with a random filename.
**Verification:** tests upload a PHP file renamed `.jpg`, an SVG with a script, a garbage GIF, an oversize file, and a JPEG with an injected metadata marker.

## 4. ❌ AI mistake #1 – lock check used PHP time against MySQL time
**What the AI wrote:** the PIN lock check compared `strtotime($row['locked_until']) > time()`, while `locked_until` was written with MySQL's `NOW()`.
**How I noticed:** while reviewing `Visitors.php` I asked "which clock produced each side?". If PHP and MySQL run in different time zones (common on shared hosts) a lock could expire instantly or last for hours.
**Fix:** the comparison now happens inside SQL (`locked_until > NOW()` returned as `is_locked`), so both sides use one clock. The test "account locks after repeated wrong PINs" covers it.

## 5. Concurrency design and tests
**Prompt:** "Several people upload at once. What can go wrong and how do I prove it is handled?"
**Result:** Races identified: two people registering the same name; two displays claiming the same queue row; interleaved queue inserts. Solutions: UNIQUE key + duplicate-key handling, transaction around queue insert, `SELECT … FOR UPDATE` claim. Tests spawn real parallel PHP processes (`tests/worker.php`).

## 6. ❌ AI mistake #2 – the test used names the app rejects
**What happened:** the first run of `tests/run.php` gave 44 passed / 2 failed. The concurrency tests used visitor names `Uploader0 … Uploader7`.
**How I noticed:** the worker's raw error output showed `ValidationException: Names may only contain letters…`. The *app* was right (names can't contain digits); the AI-written *test* was wrong.
**Fix:** changed the generated names to letters (`UploaderA`…). I deliberately did not loosen the validator to make the test pass. Result: 46/46.

## 7. End-to-end check (manual, with curl)
**Prompt:** "Run the app on the PHP built-in server and exercise it like a browser."
**Finding:** `uploads/.htaccess` is not enforced by `php -S` (it is Apache-only). I kept the file for Apache and documented it as a known limit, because uploads are always re-encoded JPEGs anyway.

## 8. ❌ AI mistake #3 – `.env` overrode the test database (found while building the sibling project)
**What the AI wrote:** `env()` read the `.env` file *before* real environment variables, so the test bootstrap's `putenv('DB_NAME=photo_slideshow_test')` was ignored on any machine that had a `.env`. My first test run passed only because no `.env` existed in the sandbox.
**How I noticed:** while writing tests for the second project I asked what would happen on a student's machine that already has a `.env` – the destructive tests would have emptied the real queue and visitors.
**Fix:** real environment variables now win; `tests/run.php` also refuses to run unless `DB_NAME` ends in `_test`; the SQL splitter strips `--` comments. I re-ran the suite with a `.env` that names the real database and confirmed the real data was untouched (46/46 pass).
