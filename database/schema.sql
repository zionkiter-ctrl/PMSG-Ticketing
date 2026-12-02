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
  role                     ENUM('employee','agent','it_manager','admin') NOT NULL DEFAULT 'employee',
  support_group            ENUM('ITG','CCG','TSG','IMS') NULL,   -- agents: their support team; NULL = every team
  away_until               DATE          NULL,           -- agents: last day away (migration 016); auto-assign skips them
  department_id            INT UNSIGNED  NULL,           -- employees: ITG / CCG / TSG / IMS (sets their colours)
  is_active               TINYINT(1)    NOT NULL DEFAULT 1,
  must_change_password     TINYINT(1)    NOT NULL DEFAULT 0,
  session_version          INT UNSIGNED  NOT NULL DEFAULT 1,
  temp_password_expires_at DATETIME      NULL,
  password_changed_at      DATETIME      NULL,
  created_at               DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at            DATETIME      NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_department (department_id)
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

-- code (ITG / CCG / TSG / IMS) picks the colour theme in assets/style.css (migration 005).
CREATE TABLE IF NOT EXISTS departments (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code      VARCHAR(10)  NULL,
  name      VARCHAR(80)  NOT NULL,
  is_active TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_departments_name (name),
  UNIQUE KEY uq_departments_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
  ADD CONSTRAINT fk_users_department FOREIGN KEY IF NOT EXISTS (department_id) REFERENCES departments (id);

-- A category with parent_id set is a sub-category of that parent.
CREATE TABLE IF NOT EXISTS categories (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name             VARCHAR(80)  NOT NULL,
  parent_id        INT UNSIGNED NULL,
  request_type      ENUM('access','incident','service') NULL,   -- NULL = original categories (before migration 004)
  support_group     ENUM('ITG','CCG','TSG','IMS') NULL,
  requires_approval TINYINT(1)   NOT NULL DEFAULT 0,
  description       VARCHAR(255) NULL,
  default_priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  is_active        TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order       SMALLINT     NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_categories_parent (parent_id),
  KEY idx_categories_type (support_group, request_type, parent_id),
  CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tickets (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference          VARCHAR(30)  NULL,          -- PMSG-2026-000123, set right after insert
  requester_id       INT UNSIGNED NOT NULL,
  assignee_id        INT UNSIGNED NULL,
  category_id        INT UNSIGNED NOT NULL,
  asset_id           INT UNSIGNED NULL,        -- the device the ticket is about (migration 014)
  request_type        ENUM('access','incident','service') NULL,
  support_group       ENUM('ITG','CCG','TSG','IMS') NULL,
  requires_approval   TINYINT(1)    NOT NULL DEFAULT 0,
  approval_status     ENUM('not_required','pending','approved','rejected') NOT NULL DEFAULT 'not_required',
  approver_id         INT UNSIGNED  NULL,
  approval_decided_at DATETIME      NULL,
  approval_comment    VARCHAR(1000) NULL,
  department_id      INT UNSIGNED NULL,
  location           VARCHAR(120) NULL,
  contact_number     VARCHAR(30)  NULL,        -- create-ticket fields from the process map (migration 013)
  affected_user      VARCHAR(120) NULL,
  affected_asset     VARCHAR(120) NULL,
  device_name        VARCHAR(120) NULL,
  subject            VARCHAR(150) NOT NULL,
  description        TEXT         NOT NULL,
  justification      VARCHAR(2000) NULL,       -- requests that need approval
  priority           ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  impact             ENUM('low','medium','high') NULL,          -- Impact x Urgency -> priority (migration 009)
  urgency            ENUM('low','medium','high') NULL,
  status             ENUM('pending_approval','new','open','in_progress','waiting','escalated','reopened',
                          'resolved','closed','cancelled','rejected',
                          'assigned','investigation','pending_team','pending_vendor','on_hold') NOT NULL DEFAULT 'new',   -- last 5: migration 013
  merged_into_id     INT UNSIGNED NULL,          -- closed as a duplicate of this ticket (migration 011)
  merged_at          DATETIME     NULL,
  merged_by          INT UNSIGNED NULL,
  due_response_at    DATETIME     NULL,
  due_resolution_at  DATETIME     NULL,
  first_response_at  DATETIME     NULL,
  resolved_at        DATETIME     NULL,
  closed_at          DATETIME     NULL,
  escalation_level   ENUM('sme','manager','vendor','tier2','tier3','tier4','tier5') NULL,   -- tiers: migration 013
  escalation_reason  VARCHAR(1000) NULL,
  escalated_to       INT UNSIGNED NULL,
  escalated_at       DATETIME     NULL,
  escalation_target  DATE         NULL,
  sla_paused_at      DATETIME     NULL,
  sla_paused_minutes INT UNSIGNED NOT NULL DEFAULT 0,
  sla_warned_at      DATETIME     NULL,
  sla_breached_at    DATETIME     NULL,
  csat_rating        TINYINT UNSIGNED NULL,
  csat_comment       VARCHAR(1000) NULL,
  csat_at            DATETIME     NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tickets_reference (reference),
  KEY idx_tickets_escalated_to (escalated_to),
  KEY idx_tickets_resolved (status, resolved_at),
  KEY idx_tickets_status_priority (status, priority),
  KEY idx_tickets_requester (requester_id, status),
  KEY idx_tickets_assignee_status (assignee_id, status),
  KEY idx_tickets_status_due (status, due_resolution_at),
  KEY idx_tickets_category (category_id),
  KEY idx_tickets_department (department_id),
  KEY idx_tickets_approval (approval_status, created_at),
  KEY idx_tickets_group_status (support_group, status),
  KEY idx_tickets_approver (approver_id),
  KEY idx_tickets_merged_into (merged_into_id),
  CONSTRAINT fk_tickets_requester  FOREIGN KEY (requester_id)  REFERENCES users (id),
  CONSTRAINT fk_tickets_assignee   FOREIGN KEY (assignee_id)   REFERENCES users (id),
  CONSTRAINT fk_tickets_category   FOREIGN KEY (category_id)   REFERENCES categories (id),
  CONSTRAINT fk_tickets_department FOREIGN KEY (department_id) REFERENCES departments (id),
  CONSTRAINT fk_tickets_approver   FOREIGN KEY (approver_id)   REFERENCES users (id),
  CONSTRAINT fk_tickets_escalated_to FOREIGN KEY (escalated_to) REFERENCES users (id),
  CONSTRAINT fk_tickets_merged_into FOREIGN KEY (merged_into_id) REFERENCES tickets (id),
  CONSTRAINT fk_tickets_merged_by   FOREIGN KEY (merged_by)      REFERENCES users (id)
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

-- Self-service password reset (migration 006). Only a hash of each 6-digit code is stored.
-- Rows are also written for emails without an account, so limits do not reveal who has one.
CREATE TABLE IF NOT EXISTS password_resets (
  id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED     NULL,
  email       VARCHAR(255)     NOT NULL,
  code_hash   VARCHAR(255)     NULL,
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ip_address  VARCHAR(45)      NOT NULL DEFAULT '',
  created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at  DATETIME         NULL,
  used_at     DATETIME         NULL,
  PRIMARY KEY (id),
  KEY idx_resets_email_time (email, created_at),
  KEY idx_resets_ip_time (ip_address, created_at),
  KEY idx_resets_user (user_id),
  CONSTRAINT fk_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Outgoing email (migration 006). Sent after the page is delivered and by cron/send_email.php.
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
  expires_at  DATETIME         NULL,
  created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at     DATETIME         NULL,
  PRIMARY KEY (id),
  KEY idx_queue_status (status, send_after)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- In-app notifications, the bell (migration 007). One row per person per event.
CREATE TABLE IF NOT EXISTS notifications (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED    NOT NULL,
  ticket_id   INT UNSIGNED    NULL,
  type        VARCHAR(40)     NOT NULL,
  message     VARCHAR(255)    NOT NULL,
  is_read     TINYINT(1)      NOT NULL DEFAULT 0,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notifications_user (user_id, is_read, created_at),
  KEY idx_notifications_ticket (ticket_id),
  CONSTRAINT fk_notifications_user   FOREIGN KEY (user_id)   REFERENCES users (id)   ON DELETE CASCADE,
  CONSTRAINT fk_notifications_ticket FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Starter lists. Admin screens to edit them arrive in Phase 5; until then edit in phpMyAdmin.
INSERT IGNORE INTO departments (code, name) VALUES
  ('ITG', 'Information Technology Group'), ('CCG', 'Cost Control Group'),
  ('TSG', 'Technical Services Group'), ('IMS', 'Integrated Management System');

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

-- Request catalog (migration 004): ITG Access / Incident / Service and CCG Service requests.
-- Parents come before their sub-categories. Approval is read from the chosen sub-category.
INSERT IGNORE INTO categories
  (id, name, parent_id, request_type, support_group, requires_approval, sort_order, description)
VALUES
  (100, 'Hardware', NULL, 'access', 'ITG', 1, 100, NULL),
  (101, 'Shared printers', 100, 'access', 'ITG', 1, 101, NULL),
  (102, 'Scanners', 100, 'access', 'ITG', 1, 102, NULL),
  (103, 'Biometric devices', 100, 'access', 'ITG', 1, 103, NULL),
  (104, 'Conference room equipment', 100, 'access', 'ITG', 1, 104, NULL),
  (110, 'Software', NULL, 'access', 'ITG', 1, 110, NULL),
  (111, 'Licensed software access (Adobe, AutoCAD, MATLAB, SAP GUI, etc.)', 110, 'access', 'ITG', 1, 111, NULL),
  (112, 'Application permissions', 110, 'access', 'ITG', 1, 112, NULL),
  (120, 'Network', NULL, 'access', 'ITG', 1, 120, NULL),
  (121, 'HR system access', 120, 'access', 'ITG', 1, 121, NULL),
  (122, 'ERP system access', 120, 'access', 'ITG', 1, 122, NULL),
  (123, 'Finance system access', 120, 'access', 'ITG', 1, 123, NULL),
  (124, 'CRM system access', 120, 'access', 'ITG', 1, 124, NULL),
  (125, 'Attendance system access', 120, 'access', 'ITG', 1, 125, NULL),
  (126, 'LMS system access', 120, 'access', 'ITG', 1, 126, NULL),
  (130, 'Microsoft Services', NULL, 'access', 'ITG', 1, 130, NULL),
  (131, 'HR system access', 130, 'access', 'ITG', 1, 131, NULL),
  (132, 'ERP system access', 130, 'access', 'ITG', 1, 132, NULL),
  (133, 'Finance system access', 130, 'access', 'ITG', 1, 133, NULL),
  (134, 'CRM system access', 130, 'access', 'ITG', 1, 134, NULL),
  (135, 'Attendance system access', 130, 'access', 'ITG', 1, 135, NULL),
  (136, 'LMS system access', 130, 'access', 'ITG', 1, 136, NULL),
  (140, 'Security', NULL, 'access', 'ITG', 1, 140, NULL),
  (141, 'User account creation', 140, 'access', 'ITG', 1, 141, NULL),
  (142, 'Password reset', 140, 'access', 'ITG', 1, 142, NULL),
  (143, 'Active Directory permissions', 140, 'access', 'ITG', 1, 143, NULL),
  (144, 'MFA enrollment', 140, 'access', 'ITG', 1, 144, NULL),
  (145, 'Security group membership', 140, 'access', 'ITG', 1, 145, NULL),
  (146, 'Privileged access', 140, 'access', 'ITG', 1, 146, NULL),
  (150, 'Other Services', NULL, 'access', 'ITG', 1, 150, NULL),
  (151, 'HR system access', 150, 'access', 'ITG', 1, 151, NULL),
  (152, 'ERP system access', 150, 'access', 'ITG', 1, 152, NULL),
  (153, 'Finance system access', 150, 'access', 'ITG', 1, 153, NULL),
  (154, 'CRM system access', 150, 'access', 'ITG', 1, 154, NULL),
  (155, 'Attendance system access', 150, 'access', 'ITG', 1, 155, NULL),
  (156, 'LMS system access', 150, 'access', 'ITG', 1, 156, NULL),
  (200, 'Hardware Incident', NULL, 'incident', 'ITG', 0, 200, 'Physical device failures or malfunctions.'),
  (201, 'Software Incident', NULL, 'incident', 'ITG', 0, 201, 'Issues with applications or operating systems.'),
  (202, 'Network Incident', NULL, 'incident', 'ITG', 0, 202, 'Connectivity or network infrastructure problems.'),
  (203, 'Security Incident', NULL, 'incident', 'ITG', 0, 203, 'Events that threaten confidentiality, integrity, or availability of data.'),
  (204, 'Account & Access Incident', NULL, 'incident', 'ITG', 0, 204, 'User authentication and permission issues.'),
  (205, 'Email & Collaboration Incident', NULL, 'incident', 'ITG', 0, 205, 'Problems with communication platforms.'),
  (206, 'Cloud Service Incident', NULL, 'incident', 'ITG', 0, 206, 'Issues involving cloud services.'),
  (207, 'Server Incident', NULL, 'incident', 'ITG', 0, 207, 'Problems affecting servers or server applications.'),
  (208, 'Database Incident', NULL, 'incident', 'ITG', 0, 208, 'Database availability or performance issues.'),
  (209, 'Storage Incident', NULL, 'incident', 'ITG', 0, 209, 'Storage capacity or accessibility issues.'),
  (210, 'Backup & Recovery Incident', NULL, 'incident', 'ITG', 0, 210, 'Failures related to backup jobs or data restoration.'),
  (211, 'Performance Incident', NULL, 'incident', 'ITG', 0, 211, 'Systems operating slower than expected.'),
  (212, 'Telephony/VoIP Incident', NULL, 'incident', 'ITG', 0, 212, 'Phone system or conferencing issues.'),
  (213, 'Mobile Device Incident', NULL, 'incident', 'ITG', 0, 213, 'Issues affecting smartphones or tablets.'),
  (214, 'Peripheral Incident', NULL, 'incident', 'ITG', 0, 214, 'Problems with accessories.'),
  (300, 'Hardware', NULL, 'service', 'ITG', 1, 300, NULL),
  (301, 'Laptop Assessment', 300, 'service', 'ITG', 0, 301, NULL),
  (302, 'Desktop Assessment', 300, 'service', 'ITG', 0, 302, NULL),
  (303, 'Printer Connection', 300, 'service', 'ITG', 0, 303, NULL),
  (304, 'Other Equipment Inspection', 300, 'service', 'ITG', 0, 304, NULL),
  (305, 'Monitor / Mouse / Keyboard / Headset', 300, 'service', 'ITG', 0, 305, NULL),
  (306, 'Request of New Asset/Equipment', 300, 'service', 'ITG', 1, 306, NULL),
  (307, 'DMS Registration', 300, 'service', 'ITG', 1, 307, NULL),
  (310, 'Software', NULL, 'service', 'ITG', 1, 310, NULL),
  (311, 'DCI Standard Software Installation', 310, 'service', 'ITG', 0, 311, NULL),
  (312, 'DCI Account Update', 310, 'service', 'ITG', 0, 312, NULL),
  (313, 'Oscar Password Reset', 310, 'service', 'ITG', 0, 313, NULL),
  (314, 'Additional Business App Installation', 310, 'service', 'ITG', 1, 314, NULL),
  (315, 'Other Software Installation', 310, 'service', 'ITG', 1, 315, NULL),
  (320, 'Network', NULL, 'service', 'ITG', 1, 320, NULL),
  (321, 'BYOD WiFi Access', 320, 'service', 'ITG', 0, 321, NULL),
  (322, 'WiFi Access', 320, 'service', 'ITG', 0, 322, NULL),
  (323, 'LAN Connection', 320, 'service', 'ITG', 1, 323, NULL),
  (324, 'Network Sharing Access', 320, 'service', 'ITG', 1, 324, NULL),
  (325, 'VPN Access', 320, 'service', 'ITG', 1, 325, NULL),
  (330, 'Microsoft', NULL, 'service', 'ITG', 1, 330, NULL),
  (331, 'Password Reset', 330, 'service', 'ITG', 0, 331, NULL),
  (332, 'M365 Account Update', 330, 'service', 'ITG', 0, 332, NULL),
  (333, 'OneDrive', 330, 'service', 'ITG', 0, 333, NULL),
  (334, 'Teams', 330, 'service', 'ITG', 0, 334, NULL),
  (335, 'Distribution List', 330, 'service', 'ITG', 1, 335, NULL),
  (340, 'Other Service Request', NULL, 'service', 'ITG', 1, 340, NULL),
  (341, 'Asset Transfer', 340, 'service', 'ITG', 0, 341, NULL),
  (342, 'USB Access', 340, 'service', 'ITG', 1, 342, NULL),
  (343, 'Biometric Access', 340, 'service', 'ITG', 1, 343, NULL),
  (344, 'New Employee Setup', 340, 'service', 'ITG', 1, 344, NULL),
  (400, 'Unit Rates', NULL, 'service', 'CCG', 0, 400, NULL),
  (401, 'Unit Rate Request', 400, 'service', 'CCG', 0, 401, NULL),
  (410, 'Vendor Lists', NULL, 'service', 'CCG', 0, 410, NULL),
  (411, 'Vendor List Request', 410, 'service', 'CCG', 0, 411, NULL),
  (420, 'Terms of Reference', NULL, 'service', 'CCG', 0, 420, NULL),
  (421, 'Terms of Reference Support', 420, 'service', 'CCG', 0, 421, NULL),
  (430, 'Contract Support', NULL, 'service', 'CCG', 0, 430, NULL),
  (431, 'Contract Support Request', 430, 'service', 'CCG', 0, 431, NULL);

-- TSG and IMS request catalog (migration 007).
INSERT IGNORE INTO categories
  (id, name, parent_id, request_type, support_group, requires_approval, sort_order, description)
VALUES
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
  (650, 'Non-conformance Report', NULL, 'incident', 'IMS', 0, 650, 'Work, a product or a process that does not meet requirements.'),
  (651, 'Incident or Near-miss Report', NULL, 'incident', 'IMS', 0, 651, 'An accident, injury or a near miss on site or in the office.'),
  (652, 'Safety Concern', NULL, 'incident', 'IMS', 0, 652, 'An unsafe condition or practice.'),
  (653, 'Environmental Concern', NULL, 'incident', 'IMS', 0, 653, 'A spill, waste, noise or other environmental issue.');

-- Saved drafts of new tickets (migration 008). Not tickets: no reference, never seen by staff.
CREATE TABLE IF NOT EXISTS ticket_drafts (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  support_group  ENUM('ITG','CCG','TSG','IMS') NULL,
  request_type   ENUM('access','incident','service') NULL,
  category_id    INT UNSIGNED NULL,
  subcategory_id INT UNSIGNED NULL,
  department_id  INT UNSIGNED NULL,
  subject        VARCHAR(150) NOT NULL DEFAULT '',
  description    TEXT         NOT NULL,
  priority       ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  impact         ENUM('low','medium','high') NULL,
  urgency        ENUM('low','medium','high') NULL,
  location       VARCHAR(120)  NULL,
  contact_number VARCHAR(30)   NULL,   -- migration 013
  affected_user  VARCHAR(120)  NULL,
  affected_asset VARCHAR(120)  NULL,
  device_name    VARCHAR(120)  NULL,
  justification  VARCHAR(2000) NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_drafts_user (user_id, updated_at),
  CONSTRAINT fk_drafts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Phase 4 (migration 009)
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

-- Settings changed on admin/settings.php (migration 010). A key with no row uses the value in config.php.
CREATE TABLE IF NOT EXISTS settings (
  setting_key   VARCHAR(64)  NOT NULL,
  setting_value VARCHAR(500) NOT NULL,
  updated_by    INT UNSIGNED NULL,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key),
  CONSTRAINT fk_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Canned replies (migration 011). Placeholders filled in when inserted: {name} = the requester's first name,
--    {ref} = the ticket number, {me} = the support person's name.
-- Knowledge base and asset inventory (migration 014). The built-in FAQ articles are added by the migration file.
CREATE TABLE IF NOT EXISTS kb_articles (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  topic        VARCHAR(40)  NOT NULL DEFAULT 'howto',     -- KB_TOPICS in lib/knowledge.php
  title        VARCHAR(150) NOT NULL,
  body         TEXT         NOT NULL,
  keywords     VARCHAR(255) NULL,                         -- extra search words, e.g. "wifi wireless internet"
  is_published TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order   INT          NOT NULL DEFAULT 0,
  created_by   INT UNSIGNED NULL,
  updated_by   INT UNSIGNED NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_kb_topic (is_published, topic, sort_order),
  FULLTEXT KEY ft_kb (title, keywords, body),
  CONSTRAINT fk_kb_created_by FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_kb_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assets (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  asset_tag      VARCHAR(40)  NOT NULL,                   -- the sticker on the device, e.g. DCI-LAP-0457
  asset_type     ENUM('laptop','desktop','monitor','printer','phone','tablet','network','peripheral','other') NOT NULL DEFAULT 'laptop',
  name           VARCHAR(120) NOT NULL,                   -- brand and model, e.g. Dell Latitude 5440
  serial_number  VARCHAR(80)  NULL,
  status         ENUM('in_use','in_stock','in_repair','retired') NOT NULL DEFAULT 'in_stock',
  assigned_to    INT UNSIGNED NULL,                       -- who uses it
  department_id  INT UNSIGNED NULL,
  location       VARCHAR(120) NULL,
  purchase_date  DATE         NULL,
  warranty_until DATE         NULL,
  notes          VARCHAR(1000) NULL,
  created_by     INT UNSIGNED NULL,
  updated_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_assets_tag (asset_tag),
  KEY idx_assets_assigned (assigned_to, status),
  KEY idx_assets_status (status, asset_type),
  CONSTRAINT fk_assets_assigned FOREIGN KEY (assigned_to) REFERENCES users (id),
  CONSTRAINT fk_assets_department FOREIGN KEY (department_id) REFERENCES departments (id),
  CONSTRAINT fk_assets_created_by FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_assets_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Running ticket numbers per type and year: INC-2026-0001, SRE-..., ARE-... (migration 013)
CREATE TABLE IF NOT EXISTS ticket_counters (
  prefix      VARCHAR(10)  NOT NULL,
  year        SMALLINT UNSIGNED NOT NULL,
  last_number INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (prefix, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- Roles & permissions (migration 012): what Employees and each support team may do; admins have everything.
CREATE TABLE IF NOT EXISTS role_permissions (
  role        VARCHAR(16)  NOT NULL,   -- 'employee' or a support team code
  permission  VARCHAR(48)  NOT NULL,
  allowed     TINYINT(1)   NOT NULL DEFAULT 0,
  updated_by  INT UNSIGNED NULL,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (role, permission),
  CONSTRAINT fk_role_permissions_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Today's access. INSERT IGNORE: running this again never overwrites boxes changed on the page.
INSERT IGNORE INTO role_permissions (role, permission, allowed) VALUES
  -- Employee: their own tickets and the FAQs
  ('employee', 'tickets.view', 1), ('employee', 'tickets.create', 1), ('employee', 'tickets.edit', 1),
  ('employee', 'approvals.view', 0), ('employee', 'approvals.approve', 0),
  ('employee', 'faq.view', 1),
  ('employee', 'users.view', 0), ('employee', 'users.create', 0), ('employee', 'users.edit', 0),
  ('employee', 'departments.view', 0), ('employee', 'departments.create', 0), ('employee', 'departments.edit', 0),
  ('employee', 'categories.view', 0), ('employee', 'categories.create', 0), ('employee', 'categories.edit', 0),
  ('employee', 'sla.view', 0), ('employee', 'sla.edit', 0),
  ('employee', 'reports.view', 0), ('employee', 'reports.export', 0),
  ('employee', 'audit.view', 0), ('employee', 'audit.export', 0),
  ('employee', 'settings.view', 0), ('employee', 'settings.edit', 0),
  ('employee', 'backups.view', 0), ('employee', 'backups.create', 0);

-- Each support team (its agents): their team's tickets and the tools to work them.
INSERT IGNORE INTO role_permissions (role, permission, allowed)
SELECT t.code, p.permission, p.allowed
FROM (SELECT 'ITG' AS code UNION ALL SELECT 'CCG' UNION ALL SELECT 'TSG' UNION ALL SELECT 'IMS') t
JOIN (
  SELECT 'tickets.view' AS permission, 1 AS allowed UNION ALL SELECT 'tickets.create', 1 UNION ALL SELECT 'tickets.edit', 1
  UNION ALL SELECT 'tickets.resolve', 1 UNION ALL SELECT 'approvals.view', 0 UNION ALL SELECT 'approvals.approve', 0
  UNION ALL SELECT 'assign.assign', 1 UNION ALL SELECT 'transfer.edit', 1 UNION ALL SELECT 'merge.manage', 1
  UNION ALL SELECT 'escalate.create', 1 UNION ALL SELECT 'faq.view', 1 UNION ALL SELECT 'canned.view', 1
  UNION ALL SELECT 'canned.manage', 1
  UNION ALL SELECT 'users.view', 0 UNION ALL SELECT 'users.create', 0 UNION ALL SELECT 'users.edit', 0
  UNION ALL SELECT 'departments.view', 0 UNION ALL SELECT 'departments.create', 0 UNION ALL SELECT 'departments.edit', 0
  UNION ALL SELECT 'categories.view', 0 UNION ALL SELECT 'categories.create', 0 UNION ALL SELECT 'categories.edit', 0
  UNION ALL SELECT 'sla.view', 0 UNION ALL SELECT 'sla.edit', 0
  UNION ALL SELECT 'reports.view', 0 UNION ALL SELECT 'reports.export', 0
  UNION ALL SELECT 'audit.view', 0 UNION ALL SELECT 'audit.export', 0
  UNION ALL SELECT 'settings.view', 0 UNION ALL SELECT 'settings.edit', 0
  UNION ALL SELECT 'backups.view', 0 UNION ALL SELECT 'backups.create', 0
) p;

INSERT IGNORE INTO schema_migrations (version) VALUES
  ('001_initial'), ('002_auth_hardening'), ('003_core_ticketing'), ('004_request_types_approval'), ('005_user_departments'),
  ('006_password_reset'), ('007_four_teams'), ('008_ticket_drafts'), ('009_phase4'), ('010_settings'), ('011_merge_canned'),
  ('012_role_permissions'),
  ('013_process_map'), ('014_knowledge_assets'), ('015_agent_expertise'), ('016_agent_away');

ALTER TABLE tickets ADD KEY IF NOT EXISTS idx_tickets_asset (asset_id);
-- (fk_tickets_asset to assets(id) is added by migration 014)

-- The built-in FAQ answers as the first knowledge base articles (same as migration 014).
INSERT INTO kb_articles (topic, title, body, keywords, sort_order)
SELECT * FROM (
  SELECT 'raising' AS topic, 'Which team should I choose?' AS title,
         'Pick the team that does the work: ITG for computers, systems and access; CCG for unit rates, vendors and contract documents; TSG for drawings, technical reviews and site support; IMS for document control, audits, safety and environment. If you are not sure, choose the closest one and explain in the description.' AS body,
         'team itg ccg tsg ims which department' AS keywords, 10 AS sort_order
  UNION ALL SELECT 'raising', 'How is the priority decided?',
         'You answer two questions: how many people are affected, and how much it stops your work. The priority (P1 to P4) follows from those answers; you see it on the form before you send. The team can change it if needed.',
         'priority p1 p2 p3 p4 urgent impact urgency', 20
  UNION ALL SELECT 'raising', 'How do I add a screenshot or a file?',
         'Take a screenshot (Windows + Shift + S), click in the form and press Ctrl + V. You can also drag files onto the attachment box or use "Choose Files". Up to 5 files, 10 MB each.',
         'screenshot attachment file upload picture image', 30
  UNION ALL SELECT 'raising', 'Can I save a ticket and finish it later?',
         'Yes. On the new ticket form, choose "Save as draft". Your drafts are under My Tickets > Drafts. Attachments are added when you send the ticket.',
         'draft save later unfinished', 40
  UNION ALL SELECT 'following', 'Why is my request waiting for approval?',
         'Some requests (for example new access or equipment) need the IT Manager/Admin to approve them first. Once approved, the request goes to the support team. If it is not approved, you see the reason on the ticket.',
         'approval approve waiting pending manager', 10
  UNION ALL SELECT 'following', 'What do the steps at the top of a ticket mean?',
         'Submitted > Approval (only when needed) > Assigned > In progress > Fixed. The step you are on is highlighted; amber means the team is waiting for you.',
         'steps progress tracker status', 20
  UNION ALL SELECT 'following', 'The team asked me a question. What do I do?',
         'Open the ticket from "Needs your attention" on your dashboard and write your answer in the reply box. The team carries on as soon as you reply.',
         'question reply answer waiting on you', 30
  UNION ALL SELECT 'following', 'My ticket is "Resolved" but the problem is still there.',
         'Open the ticket and choose "Still a problem?", then write a short note about what is still wrong. It goes back to the team. If it is fixed, choose "Yes, it''s fixed" to close the ticket.',
         'resolved reopen still not fixed problem again', 40
  UNION ALL SELECT 'following', 'How do I know when something changes on my ticket?',
         'The bell at the top shows a red number for new notifications, and you also get an email. Tickets with news are bold in My Tickets. Opening a ticket marks its notifications as read.',
         'notification bell email update news', 50
  UNION ALL SELECT 'account', 'Who can see my tickets?',
         'You, the support team the ticket is for, and the IT Manager/Admin. Notes that the team marks as internal are only visible to support staff.',
         'privacy who can see private internal', 10
  UNION ALL SELECT 'account', 'How do I change my password?',
         'Open My Profile (or the menu under your name) and choose "Change password". Other devices are signed out.',
         'password change reset sign in login', 20
  UNION ALL SELECT 'account', 'My name or department is wrong.',
         'Your account is managed by the IT Manager/Admin. Ask them to correct it; you can see your details on My Profile.',
         'name department wrong profile account', 30
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM kb_articles);

-- Agent expertise (migration 015): the main categories a support agent is the specialist for. New tickets in those
-- categories are assigned to them automatically (lib/expertise.php); several specialists: the least busy one.
CREATE TABLE IF NOT EXISTS agent_expertise (
  user_id     INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, category_id),
  KEY idx_expertise_category (category_id),
  CONSTRAINT fk_expertise_user     FOREIGN KEY (user_id)     REFERENCES users (id)      ON DELETE CASCADE,
  CONSTRAINT fk_expertise_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The first admin account is created by opening setup.php in the browser
-- (it hashes the password properly). No passwords are stored in this file.
