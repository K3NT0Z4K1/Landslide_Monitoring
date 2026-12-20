<?php
/**
 * SlopeGuard — Google OAuth 2.0 / OpenID Connect Configuration Template
 * Copy this file to config/oauth.php and paste your Google Cloud OAuth values.
 * Never commit config/oauth.php to version control.
 */

define('GOOGLE_OAUTH_ENABLED', true);

// Keep username/password fallback active until you confirm Google Sign-In works
define('PASSWORD_LOGIN_ENABLED', true);

// From Google Cloud Console -> APIs & Services -> Credentials -> OAuth 2.0 Client IDs
define('GOOGLE_CLIENT_ID', 'YOUR_GOOGLE_CLIENT_ID.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', 'YOUR_GOOGLE_CLIENT_SECRET');

// Authorized redirect URIs (add BOTH to Google Cloud Console)
define('GOOGLE_REDIRECT_URI_LOCAL', 'http://localhost/Landslide_Monitoring/auth/google_callback.php');
define('GOOGLE_REDIRECT_URI_PROD', 'https://ics-dev.io/slopeguard/auth/google_callback.php');

// Optional explicit override (leave empty to auto-detect localhost vs production)
define('GOOGLE_REDIRECT_URI', '');

// Initial admin email reminder (also seed this email in db/db_migration_oauth.sql)
define('OAUTH_SEED_ADMIN_EMAIL', 'your-admin@gmail.com');
