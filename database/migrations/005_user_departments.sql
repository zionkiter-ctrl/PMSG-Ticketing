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
