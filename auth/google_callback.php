<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/oauth_helper.php';
require_once __DIR__ . '/../includes/brand.php';

sg_start_session();

$oauthCfg = __DIR__ . '/../config/oauth.php';
if (!file_exists($oauthCfg)) {
  header('Location: login.php?oauth_error=not_configured');
  exit;
}
require_once $oauthCfg;

if (!sg_google_oauth_configured()) {
  header('Location: login.php?oauth_error=not_configured');
  exit;
}

if (isset($_GET['error'])) {
  header('Location: login.php?oauth_error=cancelled');
  exit;
}

$expectedState    = (string)($_SESSION['oauth_state']      ?? '');
$expectedNonce    = (string)($_SESSION['oauth_nonce']      ?? '');
$codeVerifier     = (string)($_SESSION['oauth_verifier']   ?? '');
$oauthStartedAt   = (int)($_SESSION['oauth_started_at']    ?? 0);

/* Consume OAuth state immediately to prevent replay */
unset(
  $_SESSION['oauth_state'],
  $_SESSION['oauth_nonce'],
  $_SESSION['oauth_verifier'],
  $_SESSION['oauth_started_at']
);

$state = (string)($_GET['state'] ?? '');
$code  = (string)($_GET['code']  ?? '');

if ($expectedState === '' || $state === '' || !hash_equals($expectedState, $state) || $code === '' || $codeVerifier === '' || (time() - $oauthStartedAt) > 600) {
  header('Location: login.php?oauth_error=invalid_state');
  exit;
}

function sg_render_unauthorized_page(string $email = '', string $reason = ''): void
{
  http_response_code(403);
  $safeEmail  = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
  $safeReason = htmlspecialchars($reason !== '' ? $reason : 'This Google account is not pre-registered or active in SlopeGuard.', ENT_QUOTES, 'UTF-8');
  ?>
  <!DOCTYPE html>
  <html lang="en">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="#0e6b6c">
    <title>Not Authorized &middot; SlopeGuard</title>
    <link rel="icon" href="../favicon.ico" sizes="any">
    <link rel="icon" href="../favicon.png" type="image/png" sizes="48x48">
    <link rel="apple-touch-icon" href="../apple-touch-icon.png">
    <link rel="manifest" href="../site.webmanifest">
    <link rel="preload" as="image" type="image/webp"
          imagesrcset="../assets/img/3d/brand/logo-mark-128.webp?v=<?= urlencode(SG_ICON_VERSION) ?> 1x, ../assets/img/3d/brand/logo-mark-256.webp?v=<?= urlencode(SG_ICON_VERSION) ?> 2x">
    <link rel="stylesheet" href="../assets/css/tokens.css">
    <link rel="stylesheet" href="../assets/css/icons.css">
    <link rel="stylesheet" href="../assets/css/login.css">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
  </head>
  <body>
    <main class="login-page" style="grid-template-columns:1fr;">
      <section class="login-right" style="width:100%;min-height:100dvh;background:var(--bg);">
        <div class="login-card" style="max-width:420px;background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:32px;box-shadow:var(--shadow-sm);">
          <div style="margin-bottom:18px;">
            <?= render_brand(['variant' => 'horizontal', 'theme' => 'light', 'base' => '../']) ?>
          </div>
          <div style="display:flex;justify-content:center;margin:8px 0 14px;">
            <?= icon('status-danger', 64, ['base' => '../']) ?>
          </div>
          <div class="error-msg" role="alert">
            <?= icon('status-danger', 18, ['base' => '../']) ?>
            <span>Access Not Authorized</span>
          </div>
          <?php if ($safeEmail !== ''): ?>
            <p style="font-size:13px;color:var(--text2);margin-bottom:10px;">
              Signed-in email: <strong style="font-family:var(--font-mono);"><?= $safeEmail ?></strong>
            </p>
          <?php endif; ?>
          <p style="font-size:13.5px;color:var(--muted);line-height:1.6;margin-bottom:24px;">
            <?= $safeReason ?> Contact your SlopeGuard administrator to have your account added to the allowlist.
          </p>
          <a href="login.php" class="btn-login" style="text-decoration:none;">Back to Sign In</a>
        </div>
      </section>
    </main>
  </body>
  </html>
  <?php
  exit;
}

try {
  $tokenResp = sg_curl_request('https://oauth2.googleapis.com/token', 'POST', [
    'code'          => $code,
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => sg_google_redirect_uri(),
    'grant_type'    => 'authorization_code',
    'code_verifier' => $codeVerifier,
  ]);

  $tokenData = json_decode($tokenResp['body'], true);
  if ($tokenResp['status'] !== 200 || !is_array($tokenData) || empty($tokenData['id_token'])) {
    throw new RuntimeException('Token exchange failed.');
  }

  $claims = sg_verify_google_id_token((string)$tokenData['id_token'], GOOGLE_CLIENT_ID, $expectedNonce);
} catch (Throwable $e) {
  header('Location: login.php?oauth_error=failed');
  exit;
}

require_once __DIR__ . '/../config/db.php';

$email   = strtolower(trim((string)$claims['email']));
$sub     = (string)$claims['sub'];
$name    = trim((string)($claims['name'] ?? ''));
$picture = trim((string)($claims['picture'] ?? ''));

$stmt = $conn->prepare("
  SELECT id, email, google_sub, name, picture, role, is_active
  FROM admin_users
  WHERE LOWER(email) = LOWER(?)
  LIMIT 1
");
if (!$stmt) {
  sg_render_unauthorized_page($email, 'Authorization table is not initialized yet. Run db/db_migration_oauth.sql first.');
}

$stmt->bind_param('s', $email);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user || (int)$user['is_active'] !== 1) {
  sg_render_unauthorized_page($email);
}

if (!empty($user['google_sub']) && !hash_equals((string)$user['google_sub'], $sub)) {
  sg_render_unauthorized_page($email, 'Google account subject mismatch.');
}

$displayName = $name !== '' ? $name : ($user['name'] ?: $user['email']);
$picUrl      = $picture !== '' ? $picture : ($user['picture'] ?? '');

$upd = $conn->prepare("
  UPDATE admin_users
  SET google_sub = ?, name = ?, picture = ?, last_login = NOW()
  WHERE id = ?
");
$uid = (int)$user['id'];
$upd->bind_param('sssi', $sub, $displayName, $picUrl, $uid);
$upd->execute();

session_regenerate_id(true);
$_SESSION['admin']        = true;
$_SESSION['user_id']      = $uid;
$_SESSION['user_email']   = $user['email'];
$_SESSION['user_name']    = $displayName;
$_SESSION['user_picture'] = $picUrl;
$_SESSION['user_role']    = $user['role'];
$_SESSION['auth_method']  = 'google';

header('Location: ../dashboard/index.php');
exit;
