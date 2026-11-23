-- Migration 009 - Phase 4: satisfaction rating, office-hours SLA, workflow items (PLAN.md §6 Phase 4).
--
-- BEFORE RUNNING: back up the database (phpMyAdmin > ticketing > Export > Quick > SQL > Go).
--
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing is deleted; existing tickets keep their data.
-- Until this has run, every Phase 4 feature stays hidden (phase4_ready() in lib/tickets.php).
--
--  1. tickets: two new statuses (Escalated, Reopened); impact, urgency, location, justification;
--     escalation details; SLA pause and warning stamps; satisfaction rating (1-5) and comment.
--  2. ticket_drafts: impact, urgency, location, justification.
--  3. priority_matrix: Impact x Urgency -> priority (the IT Manager/Admin can change it).
--  4. holidays: office-closed days for due times (Philippine holidays 2026-2027 to start with).
-- =====================================================================

USE ticketing;

-- 1. tickets
ALTER TABLE tickets
  MODIFY status ENUM('pending_approval','new','open','in_progress','waiting','escalated','reopened',
                     'resolved','closed','cancelled','rejected') NOT NULL DEFAULT 'new',
  ADD COLUMN IF NOT EXISTS impact            ENUM('low','medium','high') NULL AFTER priority,
  ADD COLUMN IF NOT EXISTS urgency           ENUM('low','medium','high') NULL AFTER impact,
  ADD COLUMN IF NOT EXISTS location          VARCHAR(120)  NULL AFTER department_id,
  ADD COLUMN IF NOT EXISTS justification     VARCHAR(2000) NULL AFTER description,
  ADD COLUMN IF NOT EXISTS escalation_level  ENUM('sme','manager','vendor') NULL,
  ADD COLUMN IF NOT EXISTS escalation_reason VARCHAR(1000) NULL,
  ADD COLUMN IF NOT EXISTS escalated_to      INT UNSIGNED  NULL,
  ADD COLUMN IF NOT EXISTS escalated_at      DATETIME      NULL,
  ADD COLUMN IF NOT EXISTS escalation_target DATE          NULL,
  ADD COLUMN IF NOT EXISTS sla_paused_at      DATETIME     NULL,              -- set while "Waiting on requester"
  ADD COLUMN IF NOT EXISTS sla_paused_minutes INT UNSIGNED NOT NULL DEFAULT 0, -- office minutes paused so far
  ADD COLUMN IF NOT EXISTS sla_warned_at      DATETIME     NULL,              -- "at risk" notice sent
  ADD COLUMN IF NOT EXISTS sla_breached_at    DATETIME     NULL,              -- "overdue" notice sent to admins
  ADD COLUMN IF NOT EXISTS csat_rating       TINYINT UNSIGNED NULL,           -- 1-5, when the requester confirms
  ADD COLUMN IF NOT EXISTS csat_comment      VARCHAR(1000) NULL,
  ADD COLUMN IF NOT EXISTS csat_at           DATETIME      NULL,
  ADD KEY IF NOT EXISTS idx_tickets_escalated_to (escalated_to),
  ADD KEY IF NOT EXISTS idx_tickets_resolved (status, resolved_at);

-- The foreign key for escalated_to (added only if it does not exist yet, so the file is safe to run twice).
SET @fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets' AND CONSTRAINT_NAME = 'fk_tickets_escalated_to');
SET @sql := IF(@fk = 0, 'ALTER TABLE tickets ADD CONSTRAINT fk_tickets_escalated_to FOREIGN KEY (escalated_to) REFERENCES users (id)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. ticket_drafts
ALTER TABLE ticket_drafts
  ADD COLUMN IF NOT EXISTS impact        ENUM('low','medium','high') NULL AFTER priority,
  ADD COLUMN IF NOT EXISTS urgency       ENUM('low','medium','high') NULL AFTER impact,
  ADD COLUMN IF NOT EXISTS location      VARCHAR(120)  NULL AFTER department_id,
  ADD COLUMN IF NOT EXISTS justification VARCHAR(2000) NULL AFTER description;

-- 3. Impact x Urgency -> priority (as in the Figma design)
CREATE TABLE IF NOT EXISTS priority_matrix (
  impact     ENUM('low','medium','high') NOT NULL,
  urgency    ENUM('low','medium','high') NOT NULL,
  priority   ENUM('low','medium','high','critical') NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (impact, urgency)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO priority_matrix (impact, urgency, priority) VALUES
  ('high','high','critical'),  ('high','medium','high'),    ('high','low','medium'),
  ('medium','high','high'),    ('medium','medium','medium'),('medium','low','low'),
  ('low','high','medium'),     ('low','medium','low'),      ('low','low','low');

-- 4. Days the office is closed (due times skip them). Check each year against the official proclamation;
--    the IT Manager/Admin can add or remove days under Service levels.
CREATE TABLE IF NOT EXISTS holidays (
  holiday_date DATE         NOT NULL,
  name         VARCHAR(100) NOT NULL,
  PRIMARY KEY (holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO holidays (holiday_date, name) VALUES
  ('2026-01-01','New Year''s Day'), ('2026-04-02','Maundy Thursday'), ('2026-04-03','Good Friday'),
  ('2026-04-04','Black Saturday'), ('2026-04-09','Araw ng Kagitingan'), ('2026-05-01','Labor Day'),
  ('2026-06-12','Independence Day'), ('2026-08-21','Ninoy Aquino Day'), ('2026-08-31','National Heroes Day'),
  ('2026-11-01','All Saints'' Day'), ('2026-11-30','Bonifacio Day'), ('2026-12-08','Immaculate Conception'),
  ('2026-12-24','Christmas Eve'), ('2026-12-25','Christmas Day'), ('2026-12-30','Rizal Day'),
  ('2026-12-31','Last Day of the Year'),
  ('2027-01-01','New Year''s Day'), ('2027-03-25','Maundy Thursday'), ('2027-03-26','Good Friday'),
  ('2027-03-27','Black Saturday'), ('2027-04-09','Araw ng Kagitingan'), ('2027-05-01','Labor Day'),
  ('2027-06-12','Independence Day'), ('2027-08-21','Ninoy Aquino Day'), ('2027-08-30','National Heroes Day'),
  ('2027-11-01','All Saints'' Day'), ('2027-11-30','Bonifacio Day'), ('2027-12-08','Immaculate Conception'),
  ('2027-12-24','Christmas Eve'), ('2027-12-25','Christmas Day'), ('2027-12-30','Rizal Day'),
  ('2027-12-31','Last Day of the Year');

INSERT IGNORE INTO schema_migrations (version) VALUES ('009_phase4');
