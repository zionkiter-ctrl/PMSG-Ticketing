-- =====================================================================
-- Migration 008 - Saved drafts of new tickets.
--
-- BEFORE RUNNING: back up the database (phpMyAdmin > ticketing > Export > Quick > SQL > Go).
--
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing is changed or deleted: one NEW table only.
-- Drafts are kept apart from real tickets: no PMSG number, never seen by support staff, never counted.
-- Attachments are not saved with a draft (they are added when the ticket is sent).
-- =====================================================================

USE ticketing;

CREATE TABLE IF NOT EXISTS ticket_drafts (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  support_group  ENUM('ITG','CCG','TSG','IMS') NULL,
  request_type   ENUM('access','incident','service') NULL,
  category_id    INT UNSIGNED NULL,          -- checked against the catalog again when the draft is opened
  subcategory_id INT UNSIGNED NULL,
  department_id  INT UNSIGNED NULL,
  subject        VARCHAR(150) NOT NULL DEFAULT '',
  description    TEXT         NOT NULL,
  priority       ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_drafts_user (user_id, updated_at),
  CONSTRAINT fk_drafts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('008_ticket_drafts');
