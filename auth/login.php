<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/helpers.php';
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
} elseif ($oauthErr === 'expired') {
  $error = "Your verification session expired. Please sign in with Google again.";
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

      if ($username === '' || $password === '') {
        $error = "Please enter both your username and password.";
      } elseif ($expectedUser !== '' && $expectedHash !== '' && hash_equals($expectedUser, $username) && sg_verify_password($password, $expectedHash)) {
        sg_clear_failed_attempts();
        unset($_SESSION['sg_pending_oauth']);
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

$csrfToken  = sg_csrf_token();
$riskLevels = sg_risk_levels();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="color-scheme" content="light">
  <meta name="theme-color" content="#0e6b6c">
  <title>Sign in &middot; SlopeGuard</title>
  <link rel="icon" href="../favicon.ico" sizes="any">
  <link rel="icon" href="../favicon.png" type="image/png" sizes="48x48">
  <link rel="apple-touch-icon" href="../apple-touch-icon.png">
  <link rel="manifest" href="../site.webmanifest">
  <link rel="preload" href="../assets/css/tokens.css" as="style">
  <link rel="preload" href="../assets/css/login.css" as="style">
  <link rel="preload" as="image" type="image/webp"
        imagesrcset="../assets/img/3d/brand/logo-mark-128.webp?v=<?= urlencode(SG_ICON_VERSION) ?> 1x, ../assets/img/3d/brand/logo-mark-256.webp?v=<?= urlencode(SG_ICON_VERSION) ?> 2x">
  <link rel="preload" as="image" media="(min-width: 901px)"
        imagesrcset="../assets/img/login/hero-640.avif 640w, ../assets/img/login/hero-960.avif 960w, ../assets/img/login/hero-1280.avif 1280w, ../assets/img/login/hero-1600.avif 1600w"
        imagesizes="54vw" type="image/avif">
  <link rel="stylesheet" href="../assets/css/tokens.css">
  <link rel="stylesheet" href="../assets/css/icons.css">
  <link rel="stylesheet" href="../assets/css/login.css">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
</head>
<body>

<main class="login-page">

  <!-- LEFT: Solid Deep-Teal Showcase Panel (~54%) -->
  <section class="login-left" aria-label="System overview">

    <!-- Pure-CSS Rain Streaks in empty upper-right sky zone (never crosses text) -->
    <div class="login-rain" aria-hidden="true">
      <span class="login-rain-drop login-rain-drop--1"></span>
      <span class="login-rain-drop login-rain-drop--2"></span>
      <span class="login-rain-drop login-rain-drop--3"></span>
      <span class="login-rain-drop login-rain-drop--4"></span>
      <span class="login-rain-drop login-rain-drop--5"></span>
      <span class="login-rain-drop login-rain-drop--6"></span>
      <span class="login-rain-drop login-rain-drop--7"></span>
      <span class="login-rain-drop login-rain-drop--8"></span>
      <span class="login-rain-drop login-rain-drop--9"></span>
      <span class="login-rain-drop login-rain-drop--10"></span>
    </div>

    <!-- Bottom-anchored Isometric Hillside Diorama (desktop only via media query) -->
    <div class="login-hero-frame" aria-hidden="true">
      <div class="login-hero-float">
        <picture>
          <!-- Prevent download below 901px desktop breakpoint -->
          <source media="(max-width: 900px)"
                  srcset="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==">
          <source media="(min-width: 901px)"
                  type="image/avif"
                  srcset="../assets/img/login/hero-640.avif 640w, ../assets/img/login/hero-960.avif 960w, ../assets/img/login/hero-1280.avif 1280w, ../assets/img/login/hero-1600.avif 1600w"
                  sizes="54vw">
          <source media="(min-width: 901px)"
                  type="image/webp"
                  srcset="../assets/img/login/hero-640.webp 640w, ../assets/img/login/hero-960.webp 960w, ../assets/img/login/hero-1280.webp 1280w, ../assets/img/login/hero-1600.webp 1600w"
                  sizes="54vw">
          <source media="(min-width: 901px)"
                  type="image/jpeg"
                  srcset="../assets/img/login/hero-640.jpg 640w, ../assets/img/login/hero-960.jpg 960w, ../assets/img/login/hero-1280.jpg 1280w, ../assets/img/login/hero-1600.jpg 1600w"
                  sizes="54vw">
          <img src="../assets/img/login/hero-1280.jpg"
               width="1280"
               height="1599"
               alt=""
               aria-hidden="true"
               fetchpriority="high"
               decoding="async"
               class="login-hero-img">
        </picture>
      </div>
    </div>

    <!-- Live Top Brand & Foreground Overlay Dock Over Solid #087275 / Scene -->
    <div class="login-left-content">
      <header class="login-hero-head">
        <div class="login-hero-brand">
          <?= icon('logo-mark', 44, ['class' => 'login-hero-mark', 'fetchpriority' => 'high']) ?>
          <div>
            <h2 class="login-hero-title">SlopeGuard</h2>
            <p class="login-hero-tagline">Advanced Landslide Early Warning System</p>
          </div>
        </div>
      </header>

      <div class="login-overlay-dock">
        <ul class="login-features" aria-label="Key capabilities">
          <li class="login-feature-item">
            <?= icon('sensor-node', 40) ?>
            <span>Real-time monitoring</span>
          </li>
          <li class="login-feature-item">
            <?= icon('ui-sms', 40) ?>
            <span>SMS &amp; buzzer alerts</span>
          </li>
          <li class="login-feature-item">
            <?= icon('nav-map', 40) ?>
            <span>Sensor map</span>
          </li>
          <li class="login-feature-item">
            <?= icon('nav-alerts', 40) ?>
            <span>Alert history</span>
          </li>
        </ul>

        <div class="login-levels-strip" aria-label="Four landslide risk levels">
          <?php foreach ($riskLevels as $idx => $lvl): ?>
            <div class="login-level-pill">
              <span class="login-level-dot login-level-dot--<?= htmlspecialchars($lvl['css_class']) ?> login-level-dot--step-<?= (int)$idx + 1 ?>" aria-hidden="true"></span>
              <span>L<?= (int)$lvl['level'] ?> <?= htmlspecialchars($lvl['short_label']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </section>

  <!-- RIGHT: Flat Light Form Panel (~46%, centered) -->
  <section class="login-right" aria-label="Administrator sign in">
    <div class="login-card">

      <div class="login-mobile-brand" aria-hidden="true">
        <?= icon('logo-mark-navy', 40) ?>
        <div>
          <span class="login-mobile-brand-name">SlopeGuard</span>
          <span class="login-mobile-brand-tag">Landslide Early Warning System</span>
        </div>
      </div>

      <h1>Sign in</h1>
      <p class="login-card-sub">Access live slope telemetry and responder alerts.</p>

      <?php if ($error): ?>
        <div class="error-msg" role="alert">
          <?= icon('status-danger', 20) ?>
          <span><?= htmlspecialchars($error) ?></span>
        </div>
      <?php endif; ?>

      <?php if ($passwordEnabled): ?>
        <form method="POST" autocomplete="off" novalidate>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
          <div class="input-group">
            <label for="username">Username</label>
            <div class="input-box">
              <?= icon('ui-user', 18, ['class' => 'input-icon']) ?>
              <input type="text" id="username" name="username" placeholder="Enter your username" autocomplete="username" required>
            </div>
          </div>
          <div class="input-group">
            <label for="password">Password</label>
            <div class="input-box input-box--password">
              <?= icon('ui-lock', 18, ['class' => 'input-icon']) ?>
              <input type="password" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
              <button type="button" class="pw-toggle-btn" id="togglePasswordBtn" aria-label="Show password" aria-pressed="false" aria-controls="password">
                <svg class="pw-eye-icon" id="pwEyeIcon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                  <circle cx="12" cy="12" r="3"/>
                </svg>
              </button>
            </div>
          </div>
          <button type="submit" class="btn-login">
            <span>Sign in</span>
          </button>
        </form>
      <?php endif; ?>

      <?php if ($googleEnabled && $passwordEnabled): ?>
        <div class="login-or" aria-hidden="true">or</div>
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

      <footer class="login-footer-note">
        SlopeGuard &copy; <?= date('Y') ?> &middot; Manolo Fortich, Bukidnon
      </footer>
    </div>
  </section>

</main>

<script>
  (function () {
    const btn = document.getElementById('togglePasswordBtn');
    const input = document.getElementById('password');
    const icon = document.getElementById('pwEyeIcon');

    document.addEventListener('visibilitychange', function () {
      document.body.classList.toggle('is-tab-hidden', document.hidden);
    });

    if (!btn || !input || !icon) return;

    const eyeOpen = '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
    const eyeOff  = '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/>';

    btn.addEventListener('click', function () {
      const showing = input.type === 'text';
      input.type = showing ? 'password' : 'text';
      btn.setAttribute('aria-pressed', showing ? 'false' : 'true');
      btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
      icon.innerHTML = showing ? eyeOpen : eyeOff;
    });
  })();
</script>

</body>
</html>
