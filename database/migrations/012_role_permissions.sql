-- =====================================================================
-- Migration 012 - Roles & permissions page: what Employees and each support team (ITG, CCG, TSG, IMS) may do.
--
-- BEFORE RUNNING: back up the database (phpMyAdmin > ticketing > Export > Go).
--
-- MariaDB 10.4+ (XAMPP). Safe to run more than once, and safe if an earlier version of this file (with one
-- "agent" row set for every support team) was already run: those boxes are copied to each team, then removed.
-- Nothing else is changed or deleted: one NEW table, filled with the permissions each role has TODAY, so right
-- after this migration nobody gains or loses anything.
--
-- How it works: the IT Group Manager (admin) ticks boxes on admin/roles.php and they are saved here, one row per
-- group and permission (allowed 1 = yes, 0 = no). Groups: 'employee', 'ITG', 'CCG', 'TSG', 'IMS' (shown as
-- "IMG Support"). Every change is written to the audit log. The IT Group Manager always has every permission and
-- is not stored here. Until this has run, the page stays hidden and everyone keeps today's access.
--
-- Permission keys: <module>.<action>, e.g. tickets.resolve, reports.export, users.edit.
-- =====================================================================

USE ticketing;

CREATE TABLE IF NOT EXISTS role_permissions (
  role        VARCHAR(16)  NOT NULL,   -- 'employee' or a support team code
  permission  VARCHAR(48)  NOT NULL,
  allowed     TINYINT(1)   NOT NULL DEFAULT 0,
  updated_by  INT UNSIGNED NULL,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (role, permission),
  CONSTRAINT fk_role_permissions_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- An earlier version of this file stored the role as ENUM('employee','agent'): allow the team codes.
ALTER TABLE role_permissions MODIFY role VARCHAR(16) NOT NULL;

-- An earlier version stored one 'agent' set for every team: give each team those same boxes, then remove it.
INSERT IGNORE INTO role_permissions (role, permission, allowed, updated_by)
SELECT t.code, p.permission, p.allowed, p.updated_by
FROM role_permissions p
JOIN (SELECT 'ITG' AS code UNION ALL SELECT 'CCG' UNION ALL SELECT 'TSG' UNION ALL SELECT 'IMS') t
WHERE p.role = 'agent';
DELETE FROM role_permissions WHERE role = 'agent';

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

INSERT IGNORE INTO schema_migrations (version) VALUES ('012_role_permissions');
