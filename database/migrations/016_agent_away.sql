-- =====================================================================
-- Migration 016 - "Away until" for support agents (2026-12-02).
--
-- BEFORE RUNNING: back up the database (Backups page > Back up now, or phpMyAdmin > ticketing > Export > Go).
-- Run 015 first.
--
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing is deleted.
-- Until this has run, the "Away until" date on User Management stays hidden.
--
--  users.away_until: the last day a support agent is away (leave, training, sick). While it is today or later:
--    - auto-assign by expertise skips them (the ticket goes to another specialist or waits in the team queue);
--    - User Management and the dashboard's Team workload show "Away until <date>".
--  Empty = available. The date passes by itself; nobody has to switch it back.
-- =====================================================================

USE ticketing;

ALTER TABLE users ADD COLUMN IF NOT EXISTS away_until DATE NULL AFTER support_group;

INSERT IGNORE INTO schema_migrations (version) VALUES ('016_agent_away');
