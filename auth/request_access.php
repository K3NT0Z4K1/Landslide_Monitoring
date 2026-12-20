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
$ip    = sg_client_ip();
$elig  = sg_check_request_eligibility($conn, $email, $ip);

if ($elig['state'] === 'active') {
  sg_clear_pending_oauth();
  header('Location: google_login.php');
  exit;
}

if (in_array($elig['state'], ['disabled', 'blocked', 'not_ready'], true)) {
  sg_clear_pending_oauth();
  sg_render_not_authorized_response($email);
}

if (in_array($elig['state'], ['pending', 'denied_cooldown'], true)) {
  header('Location: request_status.php');
  exit;
}

$error     = '';
$reasonVal = '';
$canSubmit = $elig['allowed'];
if (!$canSubmit && $elig['message'] !== '') {
  $error = $elig['message'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $reasonVal = sg_sanitize_plain_text((string)($_POST['reason'] ?? ''), SG_MAX_REASON_LEN);

  if (!sg_verify_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    $error = 'Invalid security token. Please refresh the page and try again.';
  } else {
    $res = sg_submit_access_request($conn, $identity, $reasonVal);
    if ($res['ok']) {
      $mailHelper = __DIR__ . '/../includes/mail_helper.php';
      if (file_exists($mailHelper)) {
        require_once $mailHelper;
        if (function_exists('sg_notify_admins_new_request')) {
          sg_notify_admins_new_request($conn, $res['request'] ?? []);
        }
      }
      header('Location: request_status.php?submitted=1');
      exit;
    }

    if (in_array($res['status'], ['blocked', 'disabled'], true)) {
      sg_clear_pending_oauth();
      sg_render_not_authorized_response($email);
    }
    if ($res['status'] === 'pending' || $res['status'] === 'denied_cooldown') {
      header('Location: request_status.php');
      exit;
    }

    $error = $res['message'] ?: 'Could not submit access request.';
  }
}

$csrfToken = sg_csrf_token();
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
  <title>Request Access &middot; SlopeGuard</title>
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
    <section class="auth-flow-card" aria-label="Request dashboard access">
      <div class="auth-flow-brand">
        <?= render_brand(['variant' => 'horizontal', 'theme' => 'light', 'base' => '../']) ?>
      </div>

      <div class="auth-flow-hero">
        <?= icon('status-caution', 48, ['base' => '../']) ?>
        <div>
          <h1>This account isn&rsquo;t authorized yet</h1>
        </div>
      </div>

      <p class="auth-flow-lead">
        SlopeGuard restricts monitoring access to approved personnel. You can submit an access request for administrator review below.
      </p>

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

      <?php if ($error !== ''): ?>
        <div class="error-msg" role="alert">
          <?= icon('status-danger', 18, ['base' => '../']) ?>
          <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

        <div class="input-group">
          <label for="reason">Reason for access <span style="font-weight:400;color:var(--muted);">(optional)</span></label>
          <textarea
            id="reason"
            name="reason"
            class="requester-textarea"
            maxlength="<?= (int)SG_MAX_REASON_LEN ?>"
            placeholder="e.g., Barangay DRRM responder or monitoring staff in Manolo Fortich"
            <?= $canSubmit ? '' : 'disabled' ?>
          ><?= htmlspecialchars($reasonVal, ENT_QUOTES, 'UTF-8') ?></textarea>
          <div class="requester-hint-row">
            <span>Plain text only &mdash; reviewed by administrators.</span>
            <span id="reasonCount" class="mono">0 / <?= (int)SG_MAX_REASON_LEN ?></span>
          </div>
        </div>

        <div class="auth-flow-actions">
          <button type="submit" class="btn-login" <?= $canSubmit ? '' : 'disabled' ?>>
            <span>Request access</span>
          </button>
          <a href="logout.php" class="btn-secondary-link">Use another account</a>
        </div>
      </form>

      <footer class="login-footer-note">
        SlopeGuard &copy; <?= date('Y') ?> &middot; Manolo Fortich, Bukidnon
      </footer>
    </section>
  </main>

  <script>
    (function () {
      var ta = document.getElementById('reason');
      var cnt = document.getElementById('reasonCount');
      if (!ta || !cnt) return;
      var max = Number(ta.getAttribute('maxlength')) || 300;
      function updateCount() {
        cnt.textContent = ta.value.length + ' / ' + max;
      }
      ta.addEventListener('input', updateCount);
      updateCount();
    })();
  </script>
</body>
</html>
