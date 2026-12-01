-- =====================================================================
-- Migration 014 - Knowledge base and asset inventory (2026-12-01).
--
-- BEFORE RUNNING: back up the database (Backups page > Back up now, or phpMyAdmin > ticketing > Export > Go).
-- Run 013_process_map.sql first.
--
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing is deleted.
-- Until this has run, the knowledge base and the assets stay hidden and Help shows the built-in answers.
--
--  1. kb_articles: knowledge base articles that the IT Manager/Admin (and support staff given "Knowledge base:
--     Manage" on Roles & permissions) write and change. Searched by the Help page and suggested on Create New Ticket
--     while the subject is typed. The twelve built-in FAQ answers are copied in as the first articles (only when
--     the table is empty), so nothing on Help is lost.
--  2. assets: laptops, desktops, printers, monitors, phones ... with an asset tag, who has it, where it is and its
--     state. Nothing is deleted: an asset that is gone is set to Retired.
--  3. tickets.asset_id: the asset a ticket is about (chosen on Create New Ticket or linked by support staff).
-- =====================================================================

USE ticketing;

-- 1. Knowledge base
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

-- 2. Assets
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

-- 3. tickets.asset_id
ALTER TABLE tickets
  ADD COLUMN IF NOT EXISTS asset_id INT UNSIGNED NULL AFTER category_id,
  ADD KEY IF NOT EXISTS idx_tickets_asset (asset_id);

SET @fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets' AND CONSTRAINT_NAME = 'fk_tickets_asset');
SET @sql := IF(@fk = 0, 'ALTER TABLE tickets ADD CONSTRAINT fk_tickets_asset FOREIGN KEY (asset_id) REFERENCES assets (id)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO schema_migrations (version) VALUES ('014_knowledge_assets');
