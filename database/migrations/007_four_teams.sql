-- =====================================================================
-- Migration 007 - Four support teams, full department names, one IT Manager/Admin role,
-- TSG and IMS request catalogs, notifications table (for the Phase 3 bell).
--
-- BEFORE RUNNING: back up the database (phpMyAdmin > ticketing > Export > Quick > SQL > Go).
--
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing is deleted:
--  - the support_group lists only GAIN two values (TSG, IMS);
--  - IT Manager accounts become Admin accounts (the 'it_manager' value stays allowed, just unused).
-- =====================================================================

USE ticketing;

-- 1. All four groups are support teams (agents, tickets and catalog entries can belong to any of them).
ALTER TABLE users      MODIFY support_group ENUM('ITG','CCG','TSG','IMS') NULL;
ALTER TABLE tickets    MODIFY support_group ENUM('ITG','CCG','TSG','IMS') NULL;
ALTER TABLE categories MODIFY support_group ENUM('ITG','CCG','TSG','IMS') NULL;

-- 2. Full department names.
UPDATE departments SET name = 'Information Technology Group' WHERE code = 'ITG';
UPDATE departments SET name = 'Cost Control Group'           WHERE code = 'CCG';
UPDATE departments SET name = 'Technical Services Group'     WHERE code = 'TSG';
UPDATE departments SET name = 'Integrated Management System' WHERE code = 'IMS';

-- 3. IT Manager and Admin are one role ("IT Manager/Admin"): admins approve requests.
UPDATE users SET role = 'admin', support_group = NULL WHERE role = 'it_manager';

-- 4. Request catalog for TSG and IMS (draft agreed 2026-11-20; edit names here or in phpMyAdmin).
--    Columns: id, name, parent_id, request_type, support_group, requires_approval, sort_order, description.
--    Like ITG, incident categories have no sub-categories: the category itself is what people pick.
INSERT IGNORE INTO categories
  (id, name, parent_id, request_type, support_group, requires_approval, sort_order, description)
VALUES
  -- TSG - Technical Services Group (service requests)
  (500, 'Drawings and Plans', NULL, 'service', 'TSG', 0, 500, 'Review, revise or provide project drawings.'),
  (501, 'Drawing Review', 500, 'service', 'TSG', 0, 501, NULL),
  (502, 'Drawing Revision Request', 500, 'service', 'TSG', 0, 502, NULL),
  (503, 'As-built Drawings', 500, 'service', 'TSG', 0, 503, NULL),
  (510, 'Technical Review', NULL, 'service', 'TSG', 0, 510, 'Design, specification and shop drawing reviews.'),
  (511, 'Design Review', 510, 'service', 'TSG', 0, 511, NULL),
  (512, 'Specification Review', 510, 'service', 'TSG', 0, 512, NULL),
  (513, 'Shop Drawing Review', 510, 'service', 'TSG', 0, 513, NULL),
  (520, 'Site Technical Support', NULL, 'service', 'TSG', 0, 520, 'Technical help for a project site.'),
  (521, 'Site Inspection Request', 520, 'service', 'TSG', 0, 521, NULL),
  (522, 'Technical Query from Site', 520, 'service', 'TSG', 0, 522, NULL),
  (530, 'Materials and Testing', NULL, 'service', 'TSG', 0, 530, 'Material submittals and test results.'),
  (531, 'Material Approval Request', 530, 'service', 'TSG', 0, 531, NULL),
  (532, 'Test Result Review', 530, 'service', 'TSG', 0, 532, NULL),
  (540, 'Technical Documents', NULL, 'service', 'TSG', 0, 540, 'Method statements and technical reports.'),
  (541, 'Method Statement Review', 540, 'service', 'TSG', 0, 541, NULL),
  (542, 'Technical Report Request', 540, 'service', 'TSG', 0, 542, NULL),

  -- IMS - Integrated Management System (service requests)
  (600, 'Document Control', NULL, 'service', 'IMS', 0, 600, 'Procedures, forms and controlled documents.'),
  (601, 'New or Revised Procedure or Form', 600, 'service', 'IMS', 1, 601, NULL),
  (602, 'Controlled Document Request', 600, 'service', 'IMS', 0, 602, NULL),
  (603, 'Obsolete Document Removal', 600, 'service', 'IMS', 0, 603, NULL),
  (610, 'Audits', NULL, 'service', 'IMS', 0, 610, 'Internal audits and audit findings.'),
  (611, 'Internal Audit Request', 610, 'service', 'IMS', 0, 611, NULL),
  (612, 'Audit Finding Follow-up', 610, 'service', 'IMS', 0, 612, NULL),
  (620, 'Corrective Action', NULL, 'service', 'IMS', 0, 620, 'Actions to fix the cause of a problem.'),
  (621, 'Corrective Action Request', 620, 'service', 'IMS', 0, 621, NULL),
  (630, 'Training and Records', NULL, 'service', 'IMS', 0, 630, 'Training, certification and competency records.'),
  (631, 'Training Record Update', 630, 'service', 'IMS', 0, 631, NULL),
  (632, 'Certification or Competency Record', 630, 'service', 'IMS', 0, 632, NULL),

  -- IMS - Integrated Management System (incident reports)
  (650, 'Non-conformance Report', NULL, 'incident', 'IMS', 0, 650, 'Work, a product or a process that does not meet requirements.'),
  (651, 'Incident or Near-miss Report', NULL, 'incident', 'IMS', 0, 651, 'An accident, injury or a near miss on site or in the office.'),
  (652, 'Safety Concern', NULL, 'incident', 'IMS', 0, 652, 'An unsafe condition or practice.'),
  (653, 'Environmental Concern', NULL, 'incident', 'IMS', 0, 653, 'A spill, waste, noise or other environmental issue.');

-- 5. In-app notifications (the bell, Phase 3). One row per person per event.
CREATE TABLE IF NOT EXISTS notifications (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED    NOT NULL,             -- who sees it
  ticket_id   INT UNSIGNED    NULL,                 -- the ticket it is about (link target)
  type        VARCHAR(40)     NOT NULL,             -- e.g. ticket_created, assigned, replied, approved
  message     VARCHAR(255)    NOT NULL,
  is_read     TINYINT(1)      NOT NULL DEFAULT 0,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notifications_user (user_id, is_read, created_at),
  KEY idx_notifications_ticket (ticket_id),
  CONSTRAINT fk_notifications_user   FOREIGN KEY (user_id)   REFERENCES users (id)   ON DELETE CASCADE,
  CONSTRAINT fk_notifications_ticket FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('007_four_teams');
