<?php
// =====================================================================
// All settings live here. Change them in this one file only.
// TEMPLATE: copy this file to config.php and fill in real values.
// config.php is never committed (it holds the DB password); this example is.
// =====================================================================
return [
    'app_name'       => 'PMSG Ticketing',
    'company_domain' => 'dcicompany.com',   // only emails ending in @this-domain can sign in

    // Folder the app is served from. If you copy it to C:\xampp\htdocs\ticketing
    // the address is http://localhost/ticketing and this stays '/ticketing'.
    // Use '' if the app sits at the very top of the website.
    'base_url'       => '/ticketing',

    // Full web address of the app, for the "Open the ticket" link in notification emails.
    // Leave '' to send emails without a link. Never taken from the browser's request (it can be faked).
    'app_url'        => 'http://localhost/ticketing',

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'ticketing',
        'user'    => 'root',     // XAMPP default. On a shared server use a dedicated user.
        'pass'    => '',         // XAMPP default is empty. Set a real password on any shared server.
        'charset' => 'utf8mb4',
    ],

    // ---- Sessions ----
    'session_name'          => 'pmsg_session',
    'session_idle_minutes'  => 30,   // signed out after this long with no activity
    'session_max_hours'     => 10,   // signed out this long after sign-in, whatever happens

    // ---- Sign-in throttling ----
    'max_failed_logins'     => 5,    // failed attempts allowed per email...
    'max_failed_per_ip'     => 20,   // ...and per IP address...
    'lockout_minutes'       => 15,   // ...within this many minutes

    // ---- Passwords ----
    'min_password_len'      => 10,
    'temp_password_hours'   => 72,   // a temporary password stops working after this long

    // ---- "Forgot password?" (6-digit code by email) ----
    'reset_code_minutes'    => 15,   // a code stops working after this long
    'reset_code_attempts'   => 5,    // wrong tries before a code is cancelled
    'reset_max_per_email'   => 3,    // codes per email address per hour...
    'reset_max_per_ip'      => 10,   // ...and per IP address per hour

    // ---- Outgoing email ----
    // 'file' = test mode: nothing is sent, each email is saved as an .eml file in <storage_path>\mail
    //          (double-click it to open in Outlook). Switch to 'smtp' once the details below are filled in.
    // Microsoft 365: host smtp.office365.com, port 587, encryption tls.
    // Google Workspace: host smtp.gmail.com, port 587, encryption tls (with an app password).
    'mail' => [
        'transport'  => 'file',
        'host'       => '',
        'port'       => 587,
        'encryption' => 'tls',       // 'tls' (port 587), 'ssl' (port 465) or '' (none)
        'username'   => '',          // usually the sender mailbox, e.g. it-helpdesk@dcicompany.com
        'password'   => '',          // never commit this file with a real password in it
        'from_email' => 'it-helpdesk@dcicompany.com',
        'from_name'  => 'PMSG Ticketing',
    ],

    // ---- Time ----
    // PHP and MySQL both use this zone, so stored times and "2 hours ago" agree.
    'timezone'              => 'Asia/Manila',     // Philippines

    // ---- Tickets ----
    'ticket_prefix'         => 'PMSG',   // PMSG-2026-000123 until migration 013; then INC- / SRE- / ARE-2026-0001
    'tickets_per_page'      => 25,
    // Default targets in minutes (Phase 4 moves these to an admin screen and adds business hours).
    'sla_targets' => [
        'critical' => ['response' => 30,   'resolution' => 240],    // 30 min / 4 h
        'high'     => ['response' => 120,  'resolution' => 1440],   // 2 h / 1 day
        'medium'   => ['response' => 240,  'resolution' => 4320],   // 4 h / 3 days
        'low'      => ['response' => 1440, 'resolution' => 7200],   // 1 day / 5 days
    ],

    // ---- File uploads ----
    // MUST be outside the web root. Default: C:\xampp\ticketing-storage (next to htdocs, not in it).
    'storage_path'          => dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'ticketing-storage',
    'upload_max_mb'         => 10,   // per file
    'upload_max_files'      => 5,    // per ticket or reply

    // ---- Office hours (used for due times from Phase 4; Philippines, Asia/Manila) ----
    'office_days'           => [1, 2, 3, 4, 5],   // 1 = Monday ... 7 = Sunday
    'office_start'          => '08:00',
    'office_end'            => '17:00',
    // Holidays are kept in the database (IT Manager/Admin: Settings > Holidays). Due times count office hours only
    // and stop while a ticket waits on the requester (after migration 009).

    // ---- Phase 4 ----
    // Due-time targets in OFFICE minutes once migration 009 has run (one office day = 540 minutes, 08:00-17:00).
    // Leave out to use these defaults; 'sla_targets' above is then only used before the migration.
    'sla_office_targets' => [
        'critical' => ['response' => 30,  'resolution' => 240],    // 30 min / 4 office hours
        'high'     => ['response' => 120, 'resolution' => 540],    // 2 h / 1 office day
        'medium'   => ['response' => 240, 'resolution' => 1620],   // 4 h / 3 office days
        'low'      => ['response' => 540, 'resolution' => 2700],   // 1 office day / 5 office days
    ],
    'auto_close_days'       => 7,    // Resolved tickets with no answer close by themselves after this many days
    'drafts_keep_days'      => 30,   // saved drafts are deleted after this many days without a change
    // Suggestions for the "Location" box on new tickets (people can still type their own).
    // DEMO list - replace with the company's real offices and sites.
    'locations' => [
        'Makati Head Office',
        'Ortigas Corporate Center Office',
        'BGC Project Site',
        'Cavite Construction Site',
        'Cebu Regional Office',
        'Davao Field Office',
        'Warehouse / Equipment Yard',
        'Remote / Work from home',
    ],

    // ---- Backups (module 9; IT Manager/Admin: Backups page) ----
    // One restore-tested backup a day (database + uploaded files), made by the scheduled task (cron/run.php).
    // Keep them OUTSIDE the web folder. Best: a folder another drive or OneDrive copies (e.g. D:\pmsg-backups),
    // so a broken disk does not take the backups with it. Empty = C:\xampp\ticketing-backups.
    'backup_path'           => '',
    'backup_keep'           => 30,   // how many backups to keep (3 to 365)
    // 'mysql_bin'          => 'C:\xampp\mysql\bin',   // where mysqldump.exe / mysql.exe are (found automatically)

    // ---- How long data is kept (Philippine Data Privacy Act: no longer than needed) ----
    // Change the numbers here only. The clean-up job that applies them arrives with the Phase 4 scheduled tasks.
    'retention' => [
        'tickets_years'      => 3,    // tickets, replies and timeline: years after closing
        'attachments_years'  => 1,    // uploaded files: years after the ticket closes
        'audit_years'        => 2,    // audit log
        'technical_days'     => 30,   // sent emails, reset codes, failed sign-ins, read notifications
    ],
];
