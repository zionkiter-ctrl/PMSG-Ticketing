-- =====================================================================
-- Migration 011 - Module 10: merge duplicate tickets, canned replies.
--
-- BEFORE RUNNING: back up the database (Backups page > Back up now, or phpMyAdmin > ticketing > Export > Go).
--
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing is deleted; existing tickets keep all their data.
-- Until this has run, merging and canned replies stay hidden.
--
--  1. tickets: three new, empty columns. When a ticket is merged into another (the "main" ticket) it is closed
--     and remembers which ticket it went into, when and by whom. Its replies, files and history stay on it.
--  2. canned_replies: ready-made answers support staff can insert into a reply and then edit before sending.
--     For one support team or for every team. Four general starter answers are added (only if the table is empty).
-- =====================================================================

USE ticketing;

-- 1. tickets
ALTER TABLE tickets
  ADD COLUMN IF NOT EXISTS merged_into_id INT UNSIGNED NULL AFTER status,   -- the main ticket
  ADD COLUMN IF NOT EXISTS merged_at      DATETIME     NULL AFTER merged_into_id,
  ADD COLUMN IF NOT EXISTS merged_by      INT UNSIGNED NULL AFTER merged_at,
  ADD KEY IF NOT EXISTS idx_tickets_merged_into (merged_into_id);

-- Foreign keys, added only if they do not exist yet (so the file is safe to run twice).
SET @fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets' AND CONSTRAINT_NAME = 'fk_tickets_merged_into');
SET @sql := IF(@fk = 0, 'ALTER TABLE tickets ADD CONSTRAINT fk_tickets_merged_into FOREIGN KEY (merged_into_id) REFERENCES tickets (id)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets' AND CONSTRAINT_NAME = 'fk_tickets_merged_by');
SET @sql := IF(@fk = 0, 'ALTER TABLE tickets ADD CONSTRAINT fk_tickets_merged_by FOREIGN KEY (merged_by) REFERENCES users (id)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. canned replies. Placeholders filled in when inserted: {name} = the requester's first name,
--    {ref} = the ticket number, {me} = the support person's name.
CREATE TABLE IF NOT EXISTS canned_replies (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title         VARCHAR(100) NOT NULL,                       -- shown in the list, e.g. "Need more information"
  body          TEXT         NOT NULL,
  support_group ENUM('ITG','CCG','TSG','IMS') NULL,          -- NULL = every team
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,             -- switched off instead of deleted
  use_count     INT UNSIGNED NOT NULL DEFAULT 0,             -- most used first
  created_by    INT UNSIGNED NULL,
  updated_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_canned_group (support_group, is_active),
  CONSTRAINT fk_canned_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_canned_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO canned_replies (title, body)
SELECT * FROM (
  SELECT 'Looking into it' AS title,
         'Hi {name},\n\nThank you for reporting this. I am looking into it now and will update you here as soon as I know more.\n\n{me}' AS body
  UNION ALL SELECT 'Need more information',
         'Hi {name},\n\nTo help you faster, could you tell us:\n- when the problem started\n- the exact error message (a screenshot helps)\n- whether anyone else near you has the same problem\n\nThank you,\n{me}'
  UNION ALL SELECT 'Please restart and try again',
         'Hi {name},\n\nPlease save your work, restart your computer and try again. If the problem is still there, reply here and we will continue.\n\n{me}'
  UNION ALL SELECT 'Fixed - please confirm',
         'Hi {name},\n\nThis should now be fixed. Please check and use "Yes, it''s fixed" on {ref}, or reply here if it still does not work.\n\n{me}'
) AS starter
WHERE NOT EXISTS (SELECT 1 FROM canned_replies);

INSERT IGNORE INTO schema_migrations (version) VALUES ('011_merge_canned');
