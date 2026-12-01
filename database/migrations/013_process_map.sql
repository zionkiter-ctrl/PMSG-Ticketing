-- =====================================================================
-- Migration 013 - IT Ticketing Process Map (the "IT Ticketing - Process Map.xlsx" workbook, 2026-12-01).
--
-- BEFORE RUNNING: back up the database (Backups page > Back up now, or phpMyAdmin > ticketing > Export > Go).
--
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing is deleted; existing tickets keep all their data.
-- Until this has run, the features below stay hidden and the system works as before.
--
--  1. tickets.status: five more statuses from the workbook's Status Matrix:
--     assigned, investigation, pending_team (another IT team / subject matter expert), pending_vendor
--     (external vendor, the workbook's row "hh"), on_hold.
--  2. tickets: four new, optional fields from "Create ticket": contact number, affected user (if different),
--     affected asset, device name (also kept on saved drafts).
--  3. tickets.escalation_level: Escalation Matrix Tier 2-5 (Tier 1 = FAQ / IT Support, i.e. not escalated).
--     Tickets escalated before keep their level, moved to the matching tier (expert = Tier 2, IT Manager = Tier 3,
--     vendor = Tier 5). The old values stay allowed so this file can run twice.
--  4. ticket_counters: one running number per ticket type and year, for the workbook's ticket numbers
--     INC-2026-0001 (incident), SRE-2026-0001 (service request), ARE-2026-0001 (access request).
--     Tickets raised before keep their PMSG-... number.
-- =====================================================================

USE ticketing;

-- 1. and 2.
ALTER TABLE tickets
  MODIFY status ENUM('pending_approval','new','open','in_progress','waiting','escalated','reopened',
                     'resolved','closed','cancelled','rejected',
                     'assigned','investigation','pending_team','pending_vendor','on_hold') NOT NULL DEFAULT 'new',
  ADD COLUMN IF NOT EXISTS contact_number VARCHAR(30)  NULL AFTER location,
  ADD COLUMN IF NOT EXISTS affected_user  VARCHAR(120) NULL AFTER contact_number,
  ADD COLUMN IF NOT EXISTS affected_asset VARCHAR(120) NULL AFTER affected_user,
  ADD COLUMN IF NOT EXISTS device_name    VARCHAR(120) NULL AFTER affected_asset;

-- Saved drafts keep the same four fields.
ALTER TABLE ticket_drafts
  ADD COLUMN IF NOT EXISTS contact_number VARCHAR(30)  NULL AFTER location,
  ADD COLUMN IF NOT EXISTS affected_user  VARCHAR(120) NULL AFTER contact_number,
  ADD COLUMN IF NOT EXISTS affected_asset VARCHAR(120) NULL AFTER affected_user,
  ADD COLUMN IF NOT EXISTS device_name    VARCHAR(120) NULL AFTER affected_asset;

-- 3.
ALTER TABLE tickets
  MODIFY escalation_level ENUM('sme','manager','vendor','tier2','tier3','tier4','tier5') NULL;
UPDATE tickets SET escalation_level = CASE escalation_level
    WHEN 'sme' THEN 'tier2' WHEN 'manager' THEN 'tier3' WHEN 'vendor' THEN 'tier5' END
  WHERE escalation_level IN ('sme','manager','vendor');

-- 4.
CREATE TABLE IF NOT EXISTS ticket_counters (
  prefix      VARCHAR(10)  NOT NULL,
  year        SMALLINT UNSIGNED NOT NULL,
  last_number INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (prefix, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('013_process_map');
