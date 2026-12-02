# Assumptions

Every gap in the brief and the option chosen (and why).

| # | Gap | Decision | Why |
|---|---|---|---|
| 1 | "Smart TV or computer display" | The display is a web page (`display.php`) opened in the TV/PC browser. | No native app needed; any smart-TV browser or HDMI-connected laptop works. |
| 2 | "Specific duration" | A single global value `DISPLAY_SECONDS` (default 8 s), fixed per deployment. | Simple, predictable; configurable by the venue. |
| 3 | How visitors are identified | **Name + 4-digit PIN**, plus a device cookie that remembers them. Name is unique case-insensitively. | Names alone are not unique/secret, so anyone could replay (or hijack) someone else's identity. A PIN adds a cheap secret without accounts/emails. The cookie removes friction on the same phone. |
| 4 | Two different people with the same name | Second person must pick a different name (e.g. add an initial). | Keeps identity unambiguous; documented in the error message. |
| 5 | Returning visitor on a new phone | Enters same name + PIN. | No email/SMS verification to keep the event frictionless. |
| 6 | PIN guessing | 5 wrong PINs lock that name for 15 minutes. | A 4-digit PIN is weak alone; lockout makes brute force impractical. PIN is stored with `password_hash`. |
| 7 | What "previous photos" means | The most recent `PREVIOUS_PHOTOS_LIMIT` (5) earlier photos, not hidden, played **after** the new ones. | Prevents one frequent visitor monopolising the screen. |
| 8 | Several displays | One display is assumed; if more than one is open, each photo is played on only one of them. | Photos are "claimed" atomically to avoid duplicates. |
| 9 | When nothing is queued | Idle screen with the join link (no looping gallery). | A looping gallery would show people's photos repeatedly without fresh consent context; kept the brief literal. |
| 10 | Queue order and waiting | FIFO. If the display was off, items older than 120 min expire instead of replaying much later. | Fairness; avoids a stale burst when the TV is switched on. |
| 11 | Privacy / consent | Mandatory unticked checkbox stating photos + **first name** are shown publicly, stored 30 days, deletable any time. Consent timestamp + version stored per photo. | Photos of people are shown publicly; consent must be explicit and provable. |
| 12 | What is shown publicly | First name only, never the surname or PIN. | Data minimisation. |
| 13 | Photos of other people / minors | Not technically detectable; the consent text is the visitor's confirmation. Admin can hide/delete any photo. | Out of scope to run face detection; moderation is the practical control. |
| 14 | Moderation | Admin page with one shared password (`ADMIN_PASSWORD`). | A venue staff member needs a quick takedown tool; full user management is out of scope. |
| 15 | Retention | Photos deleted after 30 days by `cleanup.php`; inactive visitor records deleted too. | Storage limitation principle. |
| 16 | Deletion / "right to be forgotten" | Visitors can delete single photos or everything (name, PIN, tokens, photos) from `my.php`. | Self-service erasure. |
| 17 | Allowed files | JPEG, PNG, WebP only, max 5 MB each, max 5 per upload, max 20 megapixels. No GIF/SVG/HEIC. | SVG can carry scripts; GIF/HEIC add decoding risk. Phones can convert HEIC to JPEG on share. |
| 18 | Image processing | Every upload is decoded and re-encoded as a ≤1920 px JPEG with a random filename. | Strips EXIF/GPS (privacy), defeats polyglot/malicious files, standardises display. |
| 19 | Concurrent uploads | Each request is independent; unique random filenames; DB unique key on name; transactional queue insertion; atomic claim with `SELECT … FOR UPDATE`. | Several people uploading at once must not corrupt or duplicate anything. |
| 20 | Abuse / spam | Per-IP limit of 10 upload requests per minute. IP = `REMOTE_ADDR` (proxy headers ignored). | Cheap protection; `X-Forwarded-For` is spoofable. |
| 21 | Network | Event runs on a local network or a single server; HTTPS recommended for production (cookie `Secure` flag turns on automatically). | Keeps setup simple. |
| 22 | Browsers | Current Chrome/Edge/Firefox/Safari (fetch, XHR progress, CSS transitions). | Modern TVs ship such browsers. |
| 23 | Languages / accessibility | English UI; labels, `aria-live` status, keyboard-usable forms. | Time-boxed scope. |
| 24 | Stack | PHP + MySQL + vanilla JS | Matches "HTML, CSS, JS + SQL" and runs on common student/venue hosting (XAMPP). |
