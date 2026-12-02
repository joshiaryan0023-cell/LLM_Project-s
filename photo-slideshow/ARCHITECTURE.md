# Architecture

## Stack and reasons
| Layer | Choice | Reason |
|---|---|---|
| Front end | HTML + CSS + vanilla JS | No build step; works on any smart-TV browser; small, explainable code. |
| Back end | PHP 8 (PDO, GD, fileinfo) | Available on XAMPP/shared hosting; GD can re-encode images (security + EXIF stripping). |
| Database | MySQL / MariaDB (InnoDB) | Needed for transactions, unique keys and row locking, which solve the concurrency requirement. |
| Realtime | Short polling (`api/next.php` every ~2 s when idle) | Simpler and more robust than WebSockets on shared hosting; latency ≤ 2 s. |

## Components
```mermaid
flowchart LR
  P[Visitor phone<br/>index.php + upload.js] -- POST multipart --> U[api/upload.php]
  U --> V[Validator<br/>size, MIME sniff, pixels]
  U --> I[Visitors<br/>identify name+PIN / cookie]
  U --> S[Photos::store<br/>re-encode JPEG, random name]
  S --> D[(MySQL)]
  S --> F[/uploads/*.jpg/]
  U --> Q[Photos::enqueueForUpload]
  Q --> D
  T[TV / PC<br/>display.php + display.js] -- poll --> N[api/next.php]
  N --> C[Photos::claimNext<br/>SELECT FOR UPDATE]
  C --> D
  T -- load image --> F
  M[my.php] --> D
  A[admin.php] --> D
  X[cleanup.php cron] --> D
```

## Data model
```mermaid
erDiagram
  visitors ||--o{ visitor_tokens : "remembered devices"
  visitors ||--o{ photos : uploads
  photos   ||--o{ play_queue : "queued for display"
  visitors {
    int id PK
    varchar name
    varchar name_key UK "lower-case name"
    varchar pin_hash "password_hash"
    tinyint failed_pins
    datetime locked_until
    datetime last_visit_at
  }
  visitor_tokens {
    char64 token_hash PK "SHA-256 of cookie"
    int visitor_id FK
  }
  photos {
    int id PK
    int visitor_id FK
    char36 filename "random hex .jpg"
    tinyint hidden "moderation"
    datetime consent_at
    varchar consent_version
    datetime created_at
  }
  play_queue {
    int id PK "FIFO order"
    int photo_id FK
    tinyint is_previous
    datetime played_at "NULL = waiting"
  }
  upload_attempts {
    bigint id PK
    varchar ip
    datetime created_at
  }
```
Deleting a visitor cascades to tokens, photos and queue rows (privacy erasure in one statement).

## Upload sequence
```mermaid
sequenceDiagram
  participant B as Browser
  participant U as upload.php
  participant DB as MySQL
  participant TV as display.js
  B->>U: name, PIN?, consent, photos[] (+CSRF)
  U->>DB: rate-limit check
  U->>U: consent? count? validate each file (size, finfo MIME, pixels)
  U->>DB: identify (cookie token or name+PIN) / create visitor
  loop each valid file
    U->>U: decode, resize, strip metadata, save as random.jpg
    U->>DB: INSERT photos
  end
  U->>DB: BEGIN; queue new photos, then earlier photos if returning; COMMIT
  U-->>B: JSON {uploaded, rejected[], returning}
  TV->>DB: claimNext() (atomic)
  DB-->>TV: next photo
  TV->>TV: show for DISPLAY_SECONDS, then ask for the next
```

## Key design answers
* **Returning visitor:** device cookie (random 256-bit token, only its SHA-256 stored) *and* name + PIN (bcrypt-hashed, lockout after 5 failures). Cookie is accepted only if the typed name matches its owner.
* **Privacy & consent:** explicit checkbox, consent time/version stored, first name only on screen, EXIF/GPS stripped, user self-deletion, admin takedown, 30-day retention job, no photo URLs listed publicly (random names, directory listing off).
* **Validation:** size, count, content-sniffed MIME allow-list, pixel cap, full decode + re-encode; client checks are convenience only.
* **Concurrency:** parallel requests don't share state; unique DB key + duplicate-key handling for same-name races; queue insert in a transaction; display claims rows atomically so nothing plays twice or is lost; per-IP rate limit.
* **Known limits:** short polling (≤2 s delay); one display assumed; 4-digit PIN is convenience-level security; `.htaccess` hardening of `uploads/` needs Apache (files are safe JPEGs anyway).
