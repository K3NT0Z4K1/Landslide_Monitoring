<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/brand.php';
require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../includes/access_helper.php';
require_once __DIR__ . '/../config/db.php';

sg_start_session();

if (isset($_SESSION['admin']) && $_SESSION['admin'] === true) {
  header('Location: ../dashboard/index.php');
  exit;
}

$identity = sg_get_pending_oauth();
if (!$identity) {
  header('Location: login.php?oauth_error=expired');
  exit;
}

$email = $identity['email'];

/* Re-check active allowlist or block status */
$existingUser = sg_find_admin_user_by_email($conn, $email);
if ($existingUser !== null) {
  if ((int)$existingUser['is_active'] !== 1) {
    sg_clear_pending_oauth();
    sg_render_not_authorized_response($email);
  }
  $stateMode = 'approved';
} elseif (sg_is_email_blocked($conn, $email)) {
  sg_clear_pending_oauth();
  sg_render_not_authorized_response($email);
} else {
  $latest = sg_get_latest_request_for_email($conn, $email);
  if (!$latest) {
    header('Location: request_access.php');
    exit;
  }
  $stateMode = $latest['status']; // 'pending' or 'denied'
}

$justSubmitted = isset($_GET['submitted']) && $_GET['submitted'] === '1';
$canRetryAfterDenial = false;
if ($stateMode === 'denied') {
  $elig = sg_check_request_eligibility($conn, $email, sg_client_ip());
  $canRetryAfterDenial = $elig['allowed'];
}

$safeName  = htmlspecialchars($identity['name'] !== '' ? $identity['name'] : $email, ENT_QUOTES, 'UTF-8');
$safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
$picUrl    = $identity['picture'];
$hasPic    = $picUrl !== '' && filter_var($picUrl, FILTER_VALIDATE_URL) && str_starts_with($picUrl, 'https://');
$ver       = rawurlencode(SG_ICON_VERSION);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="color-scheme" content="light">
  <meta name="theme-color" content="#0e6b6c">
  <title>Request Status &middot; SlopeGuard</title>
  <link rel="icon" href="../favicon.ico" sizes="any">
  <link rel="icon" href="../favicon.png" type="image/png" sizes="48x48">
  <link rel="apple-touch-icon" href="../apple-touch-icon.png">
  <link rel="manifest" href="../site.webmanifest">
  <link rel="preload" as="image" type="image/webp"
        imagesrcset="../assets/img/3d/brand/logo-mark-128.webp?v=<?= $ver ?> 1x, ../assets/img/3d/brand/logo-mark-256.webp?v=<?= $ver ?> 2x">
  <link rel="stylesheet" href="../assets/css/tokens.css">
  <link rel="stylesheet" href="../assets/css/icons.css">
  <link rel="stylesheet" href="../assets/css/login.css">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
</head>
<body>
  <main class="auth-flow-shell">
    <section class="auth-flow-card" aria-label="Access request status">
      <div class="auth-flow-brand">
        <?= render_brand(['variant' => 'horizontal', 'theme' => 'light', 'base' => '../']) ?>
      </div>

      <?php if ($stateMode === 'approved'): ?>
        <div class="req-status-pill req-status-pill--approved">
          <?= icon('status-safe', 16, ['base' => '../']) ?>
          <span>Approved</span>
        </div>
        <div class="auth-flow-hero">
          <?= icon('status-safe', 56, ['base' => '../']) ?>
          <div>
            <h1>Access Approved</h1>
          </div>
        </div>
        <p class="auth-flow-lead">
          Your SlopeGuard account has been approved by an administrator. Continue with Google to open the dashboard.
        </p>

      <?php elseif ($stateMode === 'pending'): ?>
        <div class="req-status-pill req-status-pill--pending">
          <?= icon('ui-clock', 16, ['base' => '../']) ?>
          <span>Pending Review</span>
        </div>
        <div class="auth-flow-hero">
          <?= icon('ui-clock', 56, ['base' => '../']) ?>
          <div>
            <h1><?= $justSubmitted ? 'Request received' : 'Request pending review' ?></h1>
          </div>
        </div>
        <p class="auth-flow-lead">
          Request received, an administrator will review it. You will not be able to open telemetry pages until your account is approved.
        </p>

      <?php else: ?>
        <div class="req-status-pill req-status-pill--denied">
          <?= icon('status-offline', 16, ['base' => '../']) ?>
          <span>Not Approved</span>
        </div>
        <div class="auth-flow-hero">
          <?= icon('status-offline', 56, ['base' => '../']) ?>
          <div>
            <h1>Request not approved</h1>
          </div>
        </div>
        <p class="auth-flow-lead">
          Your access request was not approved. Please contact your SlopeGuard administrator if you still require access.
        </p>
      <?php endif; ?>

      <div class="requester-chip">
        <?php if ($hasPic): ?>
          <img class="requester-chip__avatar" src="<?= htmlspecialchars($picUrl, ENT_QUOTES, 'UTF-8') ?>" width="40" height="40" alt="" referrerpolicy="no-referrer">
        <?php else: ?>
          <span class="requester-chip__avatar-fallback" aria-hidden="true">
            <?= icon('ui-user', 20, ['base' => '../']) ?>
          </span>
        <?php endif; ?>
        <div class="requester-chip__meta">
          <div class="requester-chip__name"><?= $safeName ?></div>
          <div class="requester-chip__email"><?= $safeEmail ?></div>
        </div>
      </div>

      <?php if ($stateMode === 'pending' && !empty($latest)): ?>
        <div class="req-detail-box">
          <div class="req-detail-row">
            <span style="color:var(--muted);">Submitted</span>
            <span class="mono"><?= htmlspecialchars((string)$latest['requested_at'], ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <?php if (trim((string)$latest['reason']) !== ''): ?>
            <div class="req-detail-row" style="flex-direction:column;gap:4px;">
              <span style="color:var(--muted);">Your note</span>
              <span><?= htmlspecialchars((string)$latest['reason'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="auth-flow-actions">
        <?php if ($stateMode === 'approved'): ?>
          <a href="google_login.php" class="btn-login" style="text-decoration:none;">Continue to Dashboard</a>
        <?php elseif ($stateMode === 'pending'): ?>
          <a href="request_status.php" class="btn-login" style="text-decoration:none;">Refresh Status</a>
        <?php elseif ($canRetryAfterDenial): ?>
          <a href="request_access.php" class="btn-login" style="text-decoration:none;">Submit a new request</a>
        <?php endif; ?>
        <a href="logout.php" class="btn-secondary-link">Back to Sign In</a>
      </div>

      <footer class="login-footer-note">
        SlopeGuard &copy; <?= date('Y') ?> &middot; Manolo Fortich, Bukidnon
      </footer>
    </section>
  </main>
</body>
</html>
