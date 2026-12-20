/* ==============================================================
   SlopeGuard — Access Requests & Admin Audit Log Migration
   Idempotent migration: safe to run multiple times in phpMyAdmin
   or MySQL/MariaDB CLI. Prerequisite: db/db_migration_oauth.sql.

   ROLLBACK NOTES (run in reverse order if reverting):
     DROP TABLE IF EXISTS `admin_audit_log`;
     DROP TABLE IF EXISTS `access_requests`;
     -- Optional cleanup of additive columns on admin_users:
     ALTER TABLE `admin_users`
       DROP COLUMN `approved_at`,
       DROP COLUMN `approved_by`;
   ============================================================== */

/* 1. Access requests table:
   pending_key stores LOWER(email) ONLY while status = 'pending' (NULL otherwise)
   so at most one active pending request per email is enforced at DB level
   across both MySQL and MariaDB versions while keeping full review history. */
CREATE TABLE IF NOT EXISTS `access_requests` (
  `id`           int(11)      NOT NULL AUTO_INCREMENT,
  `email`        varchar(191) NOT NULL,
  `google_sub`   varchar(64)  DEFAULT NULL,
  `name`         varchar(120) NOT NULL DEFAULT '',
  `picture`      varchar(512) NOT NULL DEFAULT '',
  `reason`       varchar(300) NOT NULL DEFAULT '',
  `status`       enum('pending','approved','denied','blocked') NOT NULL DEFAULT 'pending',
  `pending_key`  varchar(191) DEFAULT NULL,
  `requested_at` timestamp    NOT NULL DEFAULT current_timestamp(),
  `reviewed_by`  int(11)      DEFAULT NULL,
  `reviewed_at`  timestamp    NULL DEFAULT NULL,
  `review_note`  varchar(300) DEFAULT NULL,
  `ip`           varchar(45)  NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pending_key` (`pending_key`),
  KEY `idx_req_email_status` (`email`, `status`),
  KEY `idx_req_status_time` (`status`, `requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

/* 2. Read-only admin audit log */
CREATE TABLE IF NOT EXISTS `admin_audit_log` (
  `id`           int(11)      NOT NULL AUTO_INCREMENT,
  `actor_id`     int(11)      DEFAULT NULL,
  `actor_email`  varchar(191) NOT NULL DEFAULT '',
  `action`       varchar(40)  NOT NULL,
  `target_email` varchar(191) NOT NULL,
  `details`      varchar(500) NOT NULL DEFAULT '',
  `created_at`   timestamp    NOT NULL DEFAULT current_timestamp(),
  `ip`           varchar(45)  NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_audit_created` (`created_at`),
  KEY `idx_audit_target` (`target_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

/* 3. Additive approval metadata on admin_users (idempotent via INFORMATION_SCHEMA) */
SET @sg_has_approved_by := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'admin_users'
    AND COLUMN_NAME = 'approved_by'
);
SET @sg_sql_by := IF(
  @sg_has_approved_by = 0,
  'ALTER TABLE `admin_users` ADD COLUMN `approved_by` int(11) DEFAULT NULL AFTER `is_active`',
  'SELECT 1'
);
PREPARE sg_stmt_by FROM @sg_sql_by;
EXECUTE sg_stmt_by;
DEALLOCATE PREPARE sg_stmt_by;

SET @sg_has_approved_at := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'admin_users'
    AND COLUMN_NAME = 'approved_at'
);
SET @sg_sql_at := IF(
  @sg_has_approved_at = 0,
  'ALTER TABLE `admin_users` ADD COLUMN `approved_at` timestamp NULL DEFAULT NULL AFTER `approved_by`',
  'SELECT 1'
);
PREPARE sg_stmt_at FROM @sg_sql_at;
EXECUTE sg_stmt_at;
DEALLOCATE PREPARE sg_stmt_at;
