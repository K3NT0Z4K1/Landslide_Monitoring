<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/brand.php';
require_once __DIR__ . '/../includes/oauth_helper.php';

sg_start_session();

if (isset($_SESSION['admin']) && $_SESSION['admin'] === true) {
  header("Location: ../dashboard/index.php");
  exit;
}

$secretsPath = __DIR__ . '/../config/secrets.php';
if (file_exists($secretsPath)) {
  require_once $secretsPath;
}

$oauthPath = __DIR__ . '/../config/oauth.php';
if (file_exists($oauthPath)) {
  require_once $oauthPath;
}

$googleEnabled   = defined('GOOGLE_OAUTH_ENABLED') ? (bool)GOOGLE_OAUTH_ENABLED : false;
$passwordEnabled = defined('PASSWORD_LOGIN_ENABLED') ? (bool)PASSWORD_LOGIN_ENABLED : true;

function sg_verify_password(string $plain, string $storedHash): bool
{
  if (str_starts_with($storedHash, 'pbkdf2:sha256:')) {
    $parts = explode(':', $storedHash, 5);
    if (count($parts) === 5) {
      $iters = (int)$parts[2];
      $salt  = $parts[3];
      $hash  = $parts[4];
      $calc  = hash_pbkdf2('sha256', $plain, $salt, $iters);
      return hash_equals($hash, $calc);
    }
    return false;
  }
  return password_verify($plain, $storedHash);
}

/* Simple file-backed brute-force throttle (5 failed attempts / 5 minutes per IP) */
function sg_throttle_file(): string
{
  $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
  return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'sg_login_' . hash('sha256', $ip) . '.json';
}

function sg_check_throttled(): int
{
  $file = sg_throttle_file();
  if (!is_readable($file)) return 0;
  $data = json_decode((string)@file_get_contents($file), true);
  if (!is_array($data)) return 0;
  $now = time();
  $attempts = array_values(array_filter($data['attempts'] ?? [], fn($ts) => ($now - (int)$ts) < 300));
  if (count($attempts) >= 5) {
    return max(1, 300 - ($now - (int)$attempts[0]));
  }
  return 0;
}

function sg_record_failed_attempt(): void
{
  $file = sg_throttle_file();
  $now = time();
  $data = is_readable($file) ? json_decode((string)@file_get_contents($file), true) : [];
  $attempts = array_values(array_filter($data['attempts'] ?? [], fn($ts) => ($now - (int)$ts) < 300));
  $attempts[] = $now;
  @file_put_contents($file, json_encode(['attempts' => $attempts]));
}

function sg_clear_failed_attempts(): void
{
  $file = sg_throttle_file();
  if (is_file($file)) @unlink($file);
}

$error = "";
$oauthErr = $_GET['oauth_error'] ?? '';
if ($oauthErr === 'not_configured') {
  $error = "Google Sign-In is not configured yet. Add your Client ID and Secret in config/oauth.php.";
} elseif ($oauthErr === 'cancelled') {
  $error = "Google Sign-In was cancelled.";
} elseif ($oauthErr === 'invalid_state') {
  $error = "Your sign-in session expired or state did not match. Please try again.";
} elseif ($oauthErr === 'failed') {
  $error = "Google Sign-In verification failed. Please try again.";
} elseif (isset($_GET['expired'])) {
  $error = "Your session has expired. Please sign in again.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  if (!$passwordEnabled) {
    http_response_code(403);
    $error = "Password sign-in is disabled. Please use Sign in with Google.";
  } elseif (!sg_verify_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    $error = "Invalid security token. Please refresh the page and try again.";
  } else {
    $waitSecs = sg_check_throttled();
    if ($waitSecs > 0) {
      http_response_code(429);
      $error = "Too many failed attempts. Please wait {$waitSecs} seconds before trying again.";
    } else {
      $username = trim($_POST['username'] ?? '');
      $password = $_POST['password'] ?? '';

      $expectedUser = defined('ADMIN_USER') ? ADMIN_USER : '';
      $expectedHash = defined('ADMIN_PASS_HASH') ? ADMIN_PASS_HASH : '';

      if ($expectedUser !== '' && $expectedHash !== '' && hash_equals($expectedUser, $username) && sg_verify_password($password, $expectedHash)) {
        sg_clear_failed_attempts();
        session_regenerate_id(true);
        $_SESSION['admin']        = true;
        $_SESSION['user_id']      = 0;
        $_SESSION['user_email']   = '';
        $_SESSION['user_name']    = 'Administrator';
        $_SESSION['user_picture'] = '';
        $_SESSION['user_role']    = 'admin';
        $_SESSION['auth_method']  = 'password';
        header("Location: ../dashboard/index.php");
        exit;
      } else {
        sg_record_failed_attempt();
        $error = "Invalid username or password.";
      }
    }
  }
}

$csrfToken = sg_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#0d2a2b">
  <title>SlopeGuard — Sign In</title>
  <link rel="icon" href="../favicon.ico" sizes="any">
  <link rel="icon" href="../favicon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="../apple-touch-icon.png">
  <link rel="manifest" href="../site.webmanifest">
  <link rel="preload" href="../assets/css/tokens.css" as="style">
  <link rel="preload" href="../assets/css/login.css" as="style">
  <link rel="stylesheet" href="../assets/css/tokens.css">
  <link rel="stylesheet" href="../assets/css/icons.css">
  <link rel="stylesheet" href="../assets/css/login.css">
  <!-- Kept only for password lock icon (bx-lock-alt), not present in custom icon grid -->
  <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
  <script src="../assets/js/theme.js"></script>
</head>
<body>

<main class="login-page">

  <!-- LEFT: Branding -->
  <section class="login-left" aria-label="System overview">
    <div class="login-left-inner">

      <div class="login-logo-wrap">
        <?= render_brand([
          'variant' => 'horizontal',
          'theme'   => 'light',
          'size'    => 'lg',
          'base'    => '../',
        ]) ?>
      </div>

      <div class="login-divider"></div>

      <p class="login-desc">
        Real-time early warning system for landslide detection across sensor nodes in Manolo Fortich, Bukidnon.
      </p>

      <div class="login-features">
        <div class="login-feature-item">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-node"></use></svg>
          <span>Real-time data from 3 active sensor nodes</span>
        </div>
        <div class="login-feature-item">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-sms"></use></svg>
          <span>Automated risk detection and SMS alerts</span>
        </div>
        <div class="login-feature-item">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-map"></use></svg>
          <span>Live geospatial node monitoring</span>
        </div>
        <div class="login-feature-item">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-summary"></use></svg>
          <span>Historical sensor trend analysis</span>
        </div>
      </div>

      <p class="login-region">Manolo Fortich, Bukidnon &middot; Philippines</p>
    </div>
  </section>

  <!-- RIGHT: Form -->
  <section class="login-right" aria-label="Administrator sign in">
    <button type="button" class="login-theme-btn" data-theme-toggle aria-label="Toggle theme">
      <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#action-theme"></use></svg>
    </button>

    <div class="login-card">
      <div class="login-mobile-brand">
        <div class="sg-brand sg-brand--horizontal">
          <img class="sg-brand__mark"
               src="../assets/img/brand/logo-mark.svg"
               data-logo-light="../assets/img/brand/logo-mark.svg"
               data-logo-dark="../assets/img/brand/logo-mark-white.svg"
               alt="" aria-hidden="true">
          <span class="sg-brand__text">
            <span class="sg-brand__name">SlopeGuard</span>
            <span class="sg-brand__tagline">Advanced Landslide Early Warning System</span>
          </span>
        </div>
      </div>

      <p class="login-card-label">Administrator Access</p>
      <h1>Sign in to your account</h1>
      <p class="login-card-sub">Authorized personnel only</p>

      <?php if ($error): ?>
        <div class="error-msg" role="alert">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-danger"></use></svg>
          <span><?= htmlspecialchars($error) ?></span>
        </div>
      <?php endif; ?>

      <?php if ($googleEnabled): ?>
        <a href="google_login.php" class="btn-google">
          <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"/>
            <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z"/>
            <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z"/>
            <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z"/>
          </svg>
          <span>Sign in with Google</span>
        </a>
      <?php endif; ?>

      <?php if ($googleEnabled && $passwordEnabled): ?>
        <div class="login-or" aria-hidden="true">or</div>
      <?php endif; ?>

      <?php if ($passwordEnabled): ?>
        <form method="POST" autocomplete="off">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
          <div class="input-group">
            <label for="username">Username</label>
            <div class="input-box">
              <svg class="icon icon-md input-icon" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-user"></use></svg>
              <input type="text" id="username" name="username" placeholder="Enter your username" autocomplete="username" required>
            </div>
          </div>
          <div class="input-group">
            <label for="password">Password</label>
            <div class="input-box">
              <i class='bx bx-lock-alt input-icon' aria-hidden="true"></i>
              <input type="password" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
            </div>
          </div>
          <button type="submit" class="btn-login">
            <span>Sign In</span>
          </button>
        </form>
      <?php endif; ?>
    </div>

    <p class="login-footer-note">SlopeGuard &copy; <?= date('Y') ?> &middot; Manolo Fortich, Bukidnon</p>
  </section>

</main>

</body>
</html>
