<?php
session_start();

if (isset($_SESSION['admin'])) {
  header("Location: ../dashboard/index.php");
  exit;
}

require_once __DIR__ . '/../includes/brand.php';

$secretsPath = __DIR__ . '/../config/secrets.php';
if (file_exists($secretsPath)) {
  require_once $secretsPath;
}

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

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $username = trim($_POST['username'] ?? '');
  $password = $_POST['password'] ?? '';

  $expectedUser = defined('ADMIN_USER') ? ADMIN_USER : '';
  $expectedHash = defined('ADMIN_PASS_HASH') ? ADMIN_PASS_HASH : '';

  if ($expectedUser !== '' && $expectedHash !== '' && hash_equals($expectedUser, $username) && sg_verify_password($password, $expectedHash)) {
    session_regenerate_id(true);
    $_SESSION['admin'] = true;
    header("Location: ../dashboard/index.php");
    exit;
  } else {
    $error = "Invalid username or password.";
  }
}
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
      <p class="login-card-sub">Enter your credentials to access the dashboard</p>

      <?php if ($error): ?>
        <div class="error-msg" role="alert">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-danger"></use></svg>
          <span><?= htmlspecialchars($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" autocomplete="off">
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
    </div>

    <p class="login-footer-note">SlopeGuard &copy; <?= date('Y') ?> &middot; Manolo Fortich, Bukidnon</p>
  </section>

</main>

</body>
</html>
