-- =====================================================================
-- Migration 015 - Agent expertise and auto-assign (2026-12-02).
--
-- BEFORE RUNNING: back up the database (Backups page > Back up now, or phpMyAdmin > ticketing > Export > Go).
-- Run 013 and 014 first.
--
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing is deleted.
-- Until this has run, the Expertise list on User Management stays hidden and tickets wait in the team queue
-- as before.
--
--  1. agent_expertise: which ticket categories each support agent is the specialist for (User Management >
--     Edit details > Expertise). A new ticket in one of those categories goes straight to that agent; when several
--     agents share a category, the one with the fewest open tickets gets it. Tickets that need approval are
--     assigned when they are approved. No active specialist: the ticket waits in the team queue as before.
--  2. Starting expertise for the four ITG specialist accounts (only if those accounts exist):
--       ITG Hardware Support              Hardware; Hardware, Peripheral, Mobile Device incidents
--       ITG Software Support              Software; Other Services / Other Service Request;
--                                         Software, Performance, Database incidents
--       ITG Network Support               Network; Network, Server, Storage, Backup & Recovery, Cloud Service,
--                                         Telephony/VoIP incidents
--       ITG Microsoft & Security Support  Microsoft Services / Microsoft; Security; Security, Account & Access,
--                                         Email & Collaboration incidents
--     Matched by the main ITG category names (Access, Incident and Service requests), so a category added on the
--     Categories page with one of these names is included too. Change it any time on User Management.
-- =====================================================================

USE ticketing;

-- 1. Expertise
CREATE TABLE IF NOT EXISTS agent_expertise (
  user_id     INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,   -- a main category (no parent); its sub-categories are included
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, category_id),
  KEY idx_expertise_category (category_id),
  CONSTRAINT fk_expertise_user     FOREIGN KEY (user_id)     REFERENCES users (id)      ON DELETE CASCADE,
  CONSTRAINT fk_expertise_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Starting expertise for the ITG specialists
INSERT IGNORE INTO agent_expertise (user_id, category_id)
SELECT u.id, c.id
FROM users u
JOIN categories c ON c.support_group = 'ITG' AND c.parent_id IS NULL
WHERE u.role = 'agent' AND (
     (u.email = 'itghardware@dcicompany.com'
      AND c.name IN ('Hardware', 'Hardware Incident', 'Peripheral Incident', 'Mobile Device Incident'))
  OR (u.email = 'itgsoftware@dcicompany.com'
      AND c.name IN ('Software', 'Other Services', 'Other Service Request',
                     'Software Incident', 'Performance Incident', 'Database Incident'))
  OR (u.email = 'itgnetwork@dcicompany.com'
      AND c.name IN ('Network', 'Network Incident', 'Server Incident', 'Storage Incident', 'Backup & Recovery Incident',
                     'Cloud Service Incident', 'Telephony/VoIP Incident'))
  OR (u.email = 'itgmicrosoft@dcicompany.com'
      AND c.name IN ('Microsoft Services', 'Microsoft', 'Security',
                     'Security Incident', 'Account & Access Incident', 'Email & Collaboration Incident'))
);

INSERT IGNORE INTO schema_migrations (version) VALUES ('015_agent_expertise');
