-- =====================================================================
-- Migration 012 - Roles & permissions page: what Employees and the IT Support Team may do.
--
-- BEFORE RUNNING: back up the database (phpMyAdmin > ticketing > Export > Go).
--
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing is changed or deleted: one NEW table, filled with
-- the permissions each role has TODAY, so right after this migration nobody gains or loses anything.
--
-- How it works: the IT Group Manager (admin) ticks boxes on admin/roles.php and they are saved here,
-- one row per role and permission (allowed 1 = yes, 0 = no). Every change is written to the audit log.
-- The IT Group Manager (admin) always has every permission and is not stored here.
-- Until this has run, the page stays hidden and everyone keeps today's access.
--
-- Permission keys: <module>.<action>, e.g. tickets.resolve, reports.export, users.edit.
-- =====================================================================

USE ticketing;

CREATE TABLE IF NOT EXISTS role_permissions (
  role        ENUM('employee','agent') NOT NULL,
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
  ('employee', 'backups.view', 0), ('employee', 'backups.create', 0),
  -- IT Support Team (agents): their team's tickets and the tools to work them
  ('agent', 'tickets.view', 1), ('agent', 'tickets.create', 1), ('agent', 'tickets.edit', 1), ('agent', 'tickets.resolve', 1),
  ('agent', 'approvals.view', 0), ('agent', 'approvals.approve', 0),
  ('agent', 'assign.assign', 1), ('agent', 'transfer.edit', 1), ('agent', 'merge.manage', 1), ('agent', 'escalate.create', 1),
  ('agent', 'faq.view', 1),
  ('agent', 'canned.view', 1), ('agent', 'canned.manage', 1),
  ('agent', 'users.view', 0), ('agent', 'users.create', 0), ('agent', 'users.edit', 0),
  ('agent', 'departments.view', 0), ('agent', 'departments.create', 0), ('agent', 'departments.edit', 0),
  ('agent', 'categories.view', 0), ('agent', 'categories.create', 0), ('agent', 'categories.edit', 0),
  ('agent', 'sla.view', 0), ('agent', 'sla.edit', 0),
  ('agent', 'reports.view', 0), ('agent', 'reports.export', 0),
  ('agent', 'audit.view', 0), ('agent', 'audit.export', 0),
  ('agent', 'settings.view', 0), ('agent', 'settings.edit', 0),
  ('agent', 'backups.view', 0), ('agent', 'backups.create', 0);

INSERT IGNORE INTO schema_migrations (version) VALUES ('012_role_permissions');
