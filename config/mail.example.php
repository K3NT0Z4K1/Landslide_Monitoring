<?php
/**
 * SlopeGuard — Optional Email Notification Settings (Hostinger / SMTP)
 * Copy to config/mail.php and set MAIL_NOTIFY_ENABLED = true when ready.
 * Never commit config/mail.php to version control.
 */

// Master switch: OFF by default so requests/approvals work cleanly without SMTP setup
define('MAIL_NOTIFY_ENABLED', false);

// Granular toggles (effective only when MAIL_NOTIFY_ENABLED === true)
define('MAIL_NOTIFY_ADMINS_ON_REQUEST', true);
define('MAIL_NOTIFY_REQUESTER_ON_DECISION', true);

// Public login/dashboard URL used in email links (no trailing slash)
define('MAIL_APP_BASE_URL', 'https://ics-dev.io/slopeguard');

// Sender identity (must belong to your Hostinger domain for best deliverability)
define('MAIL_FROM_EMAIL', 'noreply@ics-dev.io');
define('MAIL_FROM_NAME', 'SlopeGuard Early Warning');

// Transport: 'smtp' (recommended on Hostinger) or 'mail' (PHP mail())
define('MAIL_TRANSPORT', 'smtp');

// Hostinger SMTP settings (hPanel -> Emails -> Connect Apps & Devices)
define('SMTP_HOST', 'smtp.hostinger.com');
define('SMTP_PORT', 465);            // 465 for 'ssl', 587 for 'tls'
define('SMTP_ENCRYPTION', 'ssl');    // 'ssl' | 'tls' | 'none'
define('SMTP_USER', 'noreply@ics-dev.io');
define('SMTP_PASS', 'YOUR_MAILBOX_PASSWORD');
define('SMTP_TIMEOUT', 8);
