-- =====================================================================
-- Migration 006 - Self-service password reset by emailed 6-digit code,
-- and the email queue (Phase 3 notifications will use the same queue).
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing existing is changed.
-- =====================================================================

USE ticketing;

-- One row per "send me a code" request. Rows are also written for emails that have no
-- account (user_id NULL, no code), so the per-email limit behaves the same for everyone
-- and does not reveal who has an account. Only a hash of the code is stored.
CREATE TABLE IF NOT EXISTS password_resets (
  id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED     NULL,
  email       VARCHAR(255)     NOT NULL,
  code_hash   VARCHAR(255)     NULL,
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,   -- wrong codes typed for this request
  ip_address  VARCHAR(45)      NOT NULL DEFAULT '',
  created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at  DATETIME         NULL,
  used_at     DATETIME         NULL,                 -- set when used, or when a newer code replaces it
  PRIMARY KEY (id),
  KEY idx_resets_email_time (email, created_at),
  KEY idx_resets_ip_time (ip_address, created_at),
  KEY idx_resets_user (user_id),
  CONSTRAINT fk_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Outgoing email. Pages only add rows here; sending happens after the page has been delivered
-- (and by cron/send_email.php), so a slow or broken mail server never slows a page down.
-- The message text is wiped once sent or expired, so reset codes do not stay in the database.
CREATE TABLE IF NOT EXISTS email_queue (
  id          BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  to_email    VARCHAR(255)     NOT NULL,
  to_name     VARCHAR(120)     NULL,
  subject     VARCHAR(255)     NOT NULL,
  body_text   MEDIUMTEXT       NULL,
  body_html   MEDIUMTEXT       NULL,
  status      ENUM('pending','sending','sent','failed') NOT NULL DEFAULT 'pending',
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error  VARCHAR(500)     NULL,
  send_after  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at  DATETIME         NULL,                 -- not sent after this (e.g. a reset code that has run out)
  created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at     DATETIME         NULL,
  PRIMARY KEY (id),
  KEY idx_queue_status (status, send_after)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('006_password_reset');
