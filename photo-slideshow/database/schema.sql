-- Visitor Photo Slideshow schema (MySQL 5.7+ / MariaDB 10.3+)
CREATE DATABASE IF NOT EXISTS photo_slideshow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE photo_slideshow;

CREATE TABLE IF NOT EXISTS visitors (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name            VARCHAR(50)  NOT NULL,
  name_key        VARCHAR(50)  NOT NULL,          -- lower-cased name, unique identity key
  pin_hash        VARCHAR(255) NOT NULL,          -- password_hash() of the 4-digit PIN
  failed_pins     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until    DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_visit_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_visitors_name_key (name_key)
) ENGINE=InnoDB;

-- One row per remembered device (cookie). Only the SHA-256 of the token is stored.
CREATE TABLE IF NOT EXISTS visitor_tokens (
  token_hash CHAR(64) PRIMARY KEY,
  visitor_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tokens_visitor FOREIGN KEY (visitor_id) REFERENCES visitors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS photos (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_id      INT UNSIGNED NOT NULL,
  filename        CHAR(36) NOT NULL,              -- random hex + .jpg, never the user's filename
  width           SMALLINT UNSIGNED NOT NULL,
  height          SMALLINT UNSIGNED NOT NULL,
  hidden          TINYINT(1) NOT NULL DEFAULT 0,  -- admin moderation
  consent_at      DATETIME NOT NULL,
  consent_version VARCHAR(10) NOT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_photos_visitor (visitor_id, id),
  KEY idx_photos_created (created_at),
  CONSTRAINT fk_photos_visitor FOREIGN KEY (visitor_id) REFERENCES visitors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- FIFO playback queue. A row is "claimed" by the display by setting played_at.
CREATE TABLE IF NOT EXISTS play_queue (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  photo_id    INT UNSIGNED NOT NULL,
  is_previous TINYINT(1) NOT NULL DEFAULT 0,      -- 1 = replay of an earlier-visit photo
  enqueued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  played_at   DATETIME NULL,
  KEY idx_queue_pending (played_at, id),
  CONSTRAINT fk_queue_photo FOREIGN KEY (photo_id) REFERENCES photos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Per-IP upload attempts for rate limiting
CREATE TABLE IF NOT EXISTS upload_attempts (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip         VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attempts_ip (ip, created_at)
) ENGINE=InnoDB;
