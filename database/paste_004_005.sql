-- =====================================================================
-- READY TO PASTE: phpMyAdmin > ticketing > SQL tab > paste all > Go
-- Applies migration 004 (request types / IT Manager) and 005 (employee departments).
-- Safe to run more than once: every step checks first (IF NOT EXISTS / INSERT IGNORE).
-- Back up first: phpMyAdmin > ticketing > Export > Go.
-- =====================================================================

-- =====================================================================
-- Migration 004 - Request types, support groups (ITG / CCG) and IT Manager approval
-- Adds Access / Incident / Service requests, routes each ticket to ITG or CCG support,
-- and holds tickets that need approval until an IT Manager approves them.
-- MariaDB 10.4+ (XAMPP). Safe to run twice (IF NOT EXISTS / INSERT IGNORE).
-- Nothing is deleted: the original 17 categories and every existing ticket stay as they are.
-- =====================================================================

USE ticketing;

-- New role: IT Manager approves requests before they reach the support teams.
ALTER TABLE users
  MODIFY role ENUM('employee','agent','it_manager','admin') NOT NULL DEFAULT 'employee';

-- Which support team an agent works in. NULL = sees both teams (how agents worked before this change).
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS support_group ENUM('ITG','CCG') NULL AFTER role;

-- Catalog columns. request_type NULL = one of the original categories (kept for existing tickets).
ALTER TABLE categories
  ADD COLUMN IF NOT EXISTS request_type      ENUM('access','incident','service') NULL AFTER parent_id,
  ADD COLUMN IF NOT EXISTS support_group     ENUM('ITG','CCG') NULL AFTER request_type,
  ADD COLUMN IF NOT EXISTS requires_approval TINYINT(1)   NOT NULL DEFAULT 0 AFTER support_group,
  ADD COLUMN IF NOT EXISTS description       VARCHAR(255) NULL AFTER requires_approval,
  ADD INDEX IF NOT EXISTS idx_categories_type (support_group, request_type, parent_id);

-- Two new statuses: waiting for IT Manager approval, and not approved (final).
ALTER TABLE tickets
  MODIFY status ENUM('pending_approval','new','open','in_progress','waiting','resolved','closed','cancelled','rejected')
         NOT NULL DEFAULT 'new';

-- Routing and approval are copied from the chosen sub-category when the ticket is raised,
-- so later catalog edits never change how an existing ticket was handled.
ALTER TABLE tickets
  ADD COLUMN IF NOT EXISTS request_type        ENUM('access','incident','service') NULL AFTER category_id,
  ADD COLUMN IF NOT EXISTS support_group       ENUM('ITG','CCG') NULL AFTER request_type,
  ADD COLUMN IF NOT EXISTS requires_approval   TINYINT(1)    NOT NULL DEFAULT 0 AFTER support_group,
  ADD COLUMN IF NOT EXISTS approval_status     ENUM('not_required','pending','approved','rejected') NOT NULL DEFAULT 'not_required' AFTER requires_approval,
  ADD COLUMN IF NOT EXISTS approver_id         INT UNSIGNED  NULL AFTER approval_status,
  ADD COLUMN IF NOT EXISTS approval_decided_at DATETIME      NULL AFTER approver_id,
  ADD COLUMN IF NOT EXISTS approval_comment    VARCHAR(1000) NULL AFTER approval_decided_at,
  ADD INDEX IF NOT EXISTS idx_tickets_approval (approval_status, created_at),
  ADD INDEX IF NOT EXISTS idx_tickets_group_status (support_group, status),
  ADD INDEX IF NOT EXISTS idx_tickets_approver (approver_id);

ALTER TABLE tickets
  ADD CONSTRAINT fk_tickets_approver FOREIGN KEY IF NOT EXISTS (approver_id) REFERENCES users (id);

-- Tickets raised before this change all went to IT support, which is now ITG.
UPDATE tickets SET support_group = 'ITG' WHERE support_group IS NULL;

-- ---------------------------------------------------------------------
-- The request catalog. Parents come before their sub-categories (foreign key).
-- Approval is read from the sub-category the employee picks.
--   100-159 ITG Access Requests      (all need IT Manager approval)
--   200-214 ITG Incident Requests    (no sub-categories, no approval)
--   300-344 ITG Service Requests     (approval per sub-category)
--   400-431 CCG Service Requests     (no approval)
-- ---------------------------------------------------------------------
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

INSERT IGNORE INTO schema_migrations (version) VALUES ('004_request_types_approval');


-- =====================================================================
-- Migration 005 - Employee departments (ITG, CCG, TSG, IMS)
-- Every employee belongs to one department, set by an admin on the account.
-- The department decides the colour theme the employee sees after signing in.
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Run AFTER migration 004.
-- Nothing is deleted: the 6 starter departments are only marked inactive,
-- so existing tickets keep the department they were raised with.
-- =====================================================================

USE ticketing;

-- Short code for each department. The colour theme is chosen in assets/style.css by this code.
ALTER TABLE departments
  ADD COLUMN IF NOT EXISTS code VARCHAR(10) NULL AFTER id,
  ADD UNIQUE INDEX IF NOT EXISTS uq_departments_code (code);

-- The 4 departments. Full names for CCG, TSG and IMS can be filled in later
-- (UPDATE departments SET name = '...' WHERE code = 'CCG').
INSERT INTO departments (code, name, is_active) VALUES
  ('ITG', 'Information Technology Group', 1),
  ('CCG', 'CCG', 1),
  ('TSG', 'TSG', 1),
  ('IMS', 'IMS', 1)
ON DUPLICATE KEY UPDATE is_active = 1;

-- Retire the starter departments (Administration, Finance, HR, Operations, Sales and Marketing, IT).
UPDATE departments SET is_active = 0 WHERE code IS NULL;

-- The employee's department. NULL for staff, or for employees an admin has not placed yet.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS department_id INT UNSIGNED NULL AFTER support_group,
  ADD INDEX IF NOT EXISTS idx_users_department (department_id);

ALTER TABLE users
  ADD CONSTRAINT fk_users_department FOREIGN KEY IF NOT EXISTS (department_id) REFERENCES departments (id);

INSERT IGNORE INTO schema_migrations (version) VALUES ('005_user_departments');
