-- =====================================================================
-- Migration 002 - Authentication hardening
-- Run ONCE on a database created with the Stage 1 schema.sql.
-- (A fresh install does not need this: schema.sql already includes it.)
-- MariaDB 10.4+ (XAMPP). Safe to run twice: every change uses IF NOT EXISTS.
-- =====================================================================

USE ticketing;

-- Bumped whenever a password changes or an admin resets/deactivates an account.
-- Every session stores the value it signed in with; a mismatch signs it out.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS session_version          INT UNSIGNED NOT NULL DEFAULT 1 AFTER must_change_password,
  ADD COLUMN IF NOT EXISTS temp_password_expires_at DATETIME     NULL               AFTER session_version,
  ADD COLUMN IF NOT EXISTS password_changed_at      DATETIME     NULL               AFTER temp_password_expires_at;

-- Lets us limit failed sign-ins per IP address as well as per email.
ALTER TABLE login_attempts
  ADD INDEX IF NOT EXISTS idx_attempts_ip_time (ip_address, attempted_at);

-- Who did what, and when. Never store passwords or tokens here.
CREATE TABLE IF NOT EXISTS audit_log (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_id       INT UNSIGNED    NULL,
  action         VARCHAR(50)     NOT NULL,
  target_user_id INT UNSIGNED    NULL,
  details        VARCHAR(500)    NULL,
  ip_address     VARCHAR(45)     NOT NULL DEFAULT '',
  created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_time (created_at),
  KEY idx_audit_actor (actor_id),
  KEY idx_audit_target (target_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Records which migrations have run.
CREATE TABLE IF NOT EXISTS schema_migrations (
  version    VARCHAR(50) NOT NULL,
  applied_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('001_initial'), ('002_auth_hardening');
