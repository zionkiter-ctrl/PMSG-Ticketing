-- =====================================================================
-- PMSG Ticketing - full schema for a FRESH install.
-- MariaDB 10.4+ / MySQL 8. Run once in phpMyAdmin: open the "SQL" tab, paste, Go.
-- Safe to run again: it will not delete existing data.
-- Existing installs: run the files in database/migrations/ instead, in order.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS ticketing
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE ticketing;

-- Users: one row per person. Accounts are created by an admin only.
CREATE TABLE IF NOT EXISTS users (
  id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name                VARCHAR(120)  NOT NULL,
  email                    VARCHAR(255)  NOT NULL,
  password_hash            VARCHAR(255)  NOT NULL,
  role                     ENUM('employee','agent','admin') NOT NULL DEFAULT 'employee',
  is_active                TINYINT(1)    NOT NULL DEFAULT 1,
  must_change_password     TINYINT(1)    NOT NULL DEFAULT 0,
  session_version          INT UNSIGNED  NOT NULL DEFAULT 1,
  temp_password_expires_at DATETIME      NULL,
  password_changed_at      DATETIME      NULL,
  created_at               DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at            DATETIME      NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Failed sign-in attempts, used to slow down password guessing (per email and per IP).
CREATE TABLE IF NOT EXISTS login_attempts (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email        VARCHAR(255) NOT NULL,
  ip_address   VARCHAR(45)  NOT NULL,
  attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_attempts_email_time (email, attempted_at),
  KEY idx_attempts_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- ---------------------------------------------------------------------
-- Tickets (Phase 2, migration 003)
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS departments (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name      VARCHAR(80)  NOT NULL,
  is_active TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_departments_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A category with parent_id set is a sub-category of that parent.
CREATE TABLE IF NOT EXISTS categories (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name             VARCHAR(80)  NOT NULL,
  parent_id        INT UNSIGNED NULL,
  default_priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  is_active        TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order       SMALLINT     NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_categories_parent (parent_id),
  CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tickets (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference          VARCHAR(30)  NULL,          -- PMSG-2026-000123, set right after insert
  requester_id       INT UNSIGNED NOT NULL,
  assignee_id        INT UNSIGNED NULL,
  category_id        INT UNSIGNED NOT NULL,
  department_id      INT UNSIGNED NULL,
  subject            VARCHAR(150) NOT NULL,
  description        TEXT         NOT NULL,
  priority           ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  status             ENUM('new','open','in_progress','waiting','resolved','closed','cancelled') NOT NULL DEFAULT 'new',
  due_response_at    DATETIME     NULL,
  due_resolution_at  DATETIME     NULL,
  first_response_at  DATETIME     NULL,
  resolved_at        DATETIME     NULL,
  closed_at          DATETIME     NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tickets_reference (reference),
  KEY idx_tickets_status_priority (status, priority),
  KEY idx_tickets_requester (requester_id, status),
  KEY idx_tickets_assignee_status (assignee_id, status),
  KEY idx_tickets_status_due (status, due_resolution_at),
  KEY idx_tickets_category (category_id),
  KEY idx_tickets_department (department_id),
  CONSTRAINT fk_tickets_requester  FOREIGN KEY (requester_id)  REFERENCES users (id),
  CONSTRAINT fk_tickets_assignee   FOREIGN KEY (assignee_id)   REFERENCES users (id),
  CONSTRAINT fk_tickets_category   FOREIGN KEY (category_id)   REFERENCES categories (id),
  CONSTRAINT fk_tickets_department FOREIGN KEY (department_id) REFERENCES departments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Replies. is_internal = 1 is an IT-staff-only note: never shown to employees (filtered in SQL).
CREATE TABLE IF NOT EXISTS ticket_comments (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id   INT UNSIGNED NOT NULL,
  author_id   INT UNSIGNED NOT NULL,
  body        TEXT         NOT NULL,
  is_internal TINYINT(1)   NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_comments_ticket_time (ticket_id, created_at),
  KEY idx_comments_author (author_id),
  CONSTRAINT fk_comments_ticket FOREIGN KEY (ticket_id) REFERENCES tickets (id),
  CONSTRAINT fk_comments_author FOREIGN KEY (author_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Files live outside the web root under stored_name (random); original_name is display only.
-- comment_id NULL = attached to the ticket itself when it was raised.
CREATE TABLE IF NOT EXISTS ticket_attachments (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id     INT UNSIGNED NOT NULL,
  comment_id    INT UNSIGNED NULL,
  uploader_id   INT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name   CHAR(32)     NOT NULL,
  mime          VARCHAR(100) NOT NULL,
  size_bytes    INT UNSIGNED NOT NULL,
  sha256        CHAR(64)     NOT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attachments_stored (stored_name),
  KEY idx_attachments_ticket (ticket_id),
  KEY idx_attachments_comment (comment_id),
  CONSTRAINT fk_attachments_ticket   FOREIGN KEY (ticket_id)   REFERENCES tickets (id),
  CONSTRAINT fk_attachments_comment  FOREIGN KEY (comment_id)  REFERENCES ticket_comments (id),
  CONSTRAINT fk_attachments_uploader FOREIGN KEY (uploader_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The ticket timeline: one row per change (created, status_changed, assigned, ...).
CREATE TABLE IF NOT EXISTS ticket_events (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id  INT UNSIGNED    NOT NULL,
  actor_id   INT UNSIGNED    NULL,
  event      VARCHAR(40)     NOT NULL,
  old_value  VARCHAR(150)    NULL,
  new_value  VARCHAR(150)    NULL,
  created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_events_ticket_time (ticket_id, created_at),
  CONSTRAINT fk_events_ticket FOREIGN KEY (ticket_id) REFERENCES tickets (id),
  CONSTRAINT fk_events_actor  FOREIGN KEY (actor_id)  REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Starter lists. Admin screens to edit them arrive in Phase 5; until then edit in phpMyAdmin.
INSERT IGNORE INTO departments (id, name) VALUES
  (1, 'Administration'), (2, 'Finance'), (3, 'Human Resources'), (4, 'Operations'),
  (5, 'Sales and Marketing'), (6, 'IT');

INSERT IGNORE INTO categories (id, name, parent_id, default_priority, sort_order) VALUES
  (1,  'Hardware',             NULL, 'medium', 10),
  (2,  'Software',             NULL, 'medium', 20),
  (3,  'Network and internet', NULL, 'high',   30),
  (4,  'Email and accounts',   NULL, 'medium', 40),
  (5,  'Requests',             NULL, 'low',    50),
  (6,  'Laptop or desktop',    1,    'medium', 11),
  (7,  'Printer or scanner',   1,    'medium', 12),
  (8,  'Phone or accessories', 1,    'low',    13),
  (9,  'Error or crash',       2,    'medium', 21),
  (10, 'Install or update',    2,    'low',    22),
  (11, 'Wi-Fi or office network', 3, 'high',   31),
  (12, 'VPN or remote access', 3,    'high',   32),
  (13, 'Password or sign-in',  4,    'high',   41),
  (14, 'Email problem',        4,    'medium', 42),
  (15, 'New equipment',        5,    'low',    51),
  (16, 'New software or access', 5,  'low',    52),
  (17, 'Something else',       5,    'low',    59);

INSERT IGNORE INTO schema_migrations (version) VALUES ('001_initial'), ('002_auth_hardening'), ('003_core_ticketing');

-- The first admin account is created by opening setup.php in the browser
-- (it hashes the password properly). No passwords are stored in this file.
