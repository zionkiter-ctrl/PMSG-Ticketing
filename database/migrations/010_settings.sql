-- =====================================================================
-- Migration 010 - Settings page (module 7): SLA targets, office hours, auto-close, drafts.
--
-- BEFORE RUNNING: back up the database (phpMyAdmin > ticketing > Export > Quick > SQL > Go).
--
-- MariaDB 10.4+ (XAMPP). Safe to run twice. Nothing is changed or deleted: one NEW, EMPTY table only.
--
-- How it works: the IT Manager/Admin changes a setting on admin/settings.php and it is saved here.
-- A setting that has no row here keeps using the value in config.php, so right after this migration
-- the system behaves exactly as it does today. Every change is also written to the audit log.
-- Until this has run, the Settings page stays hidden and config.php is used as now.
--
-- Keys used (values are checked by the page before saving):
--   sla.<priority>.response / sla.<priority>.resolution  30m / 4h / 1d   (d = office days; priority: critical, high, medium, low)
--   office_days                                          e.g. 1,2,3,4,5   (1 = Monday ... 7 = Sunday)
--   office_start / office_end                            HH:MM            (Asia/Manila)
--   auto_close_days                                      1-60
--   drafts_keep_days                                     7-365
-- =====================================================================

USE ticketing;

CREATE TABLE IF NOT EXISTS settings (
  setting_key   VARCHAR(64)  NOT NULL,
  setting_value VARCHAR(500) NOT NULL,
  updated_by    INT UNSIGNED NULL,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key),
  CONSTRAINT fk_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('010_settings');
