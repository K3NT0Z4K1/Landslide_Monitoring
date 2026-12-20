/* ==============================================================
   SlopeGuard — Google OAuth Admin Allowlist Migration
   Idempotent migration: safe to run multiple times.

   Before running, replace 'your-admin@gmail.com' below with the
   Google account email you want as your initial admin.

   Rollback (only if you want to remove Google OAuth users table):
     DROP TABLE IF EXISTS `admin_users`;
   ============================================================== */

CREATE TABLE IF NOT EXISTS `admin_users` (
  `id`         int(11)      NOT NULL AUTO_INCREMENT,
  `email`      varchar(191) NOT NULL,
  `google_sub` varchar(64)  DEFAULT NULL,
  `name`       varchar(120) DEFAULT NULL,
  `picture`    varchar(512) DEFAULT NULL,
  `role`       enum('admin','viewer') NOT NULL DEFAULT 'admin',
  `is_active`  tinyint(1)   NOT NULL DEFAULT 1,
  `created_at` timestamp    NOT NULL DEFAULT current_timestamp(),
  `last_login` timestamp    NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_admin_email` (`email`),
  UNIQUE KEY `uniq_admin_google_sub` (`google_sub`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

/* Seed initial admin (replace with your Google email) */
INSERT IGNORE INTO `admin_users` (`email`, `name`, `role`, `is_active`)
VALUES ('your-admin@gmail.com', 'Primary Admin', 'admin', 1);
