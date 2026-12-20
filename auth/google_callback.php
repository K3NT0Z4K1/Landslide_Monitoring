<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/oauth_helper.php';
require_once __DIR__ . '/../includes/brand.php';
require_once __DIR__ . '/../includes/access_helper.php';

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

$expectedState  = (string)($_SESSION['oauth_state']    ?? '');
$expectedNonce  = (string)($_SESSION['oauth_nonce']    ?? '');
$codeVerifier   = (string)($_SESSION['oauth_verifier'] ?? '');
$oauthStartedAt = (int)($_SESSION['oauth_started_at']  ?? 0);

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
$name    = sg_sanitize_plain_text((string)($claims['name'] ?? ''), 120);
$picture = substr(trim((string)($claims['picture'] ?? '')), 0, 512);

$user = sg_find_admin_user_by_email($conn, $email);

if ($user !== null) {
  if ((int)$user['is_active'] !== 1) {
    sg_clear_pending_oauth();
    sg_render_not_authorized_response($email);
  }

  if (!empty($user['google_sub']) && !hash_equals((string)$user['google_sub'], $sub)) {
    sg_clear_pending_oauth();
    sg_render_not_authorized_response($email, 'Google account subject mismatch.');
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

  sg_clear_pending_oauth();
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
}

/* Unknown email: route cleanly through approval-based Request Access workflow */
if (!sg_access_tables_ready($conn)) {
  sg_clear_pending_oauth();
  sg_render_not_authorized_response($email, 'This Google account is not pre-registered or active in SlopeGuard.');
}

if (sg_is_email_blocked($conn, $email)) {
  sg_clear_pending_oauth();
  sg_render_not_authorized_response($email);
}

session_regenerate_id(true);
sg_set_pending_oauth([
  'email'   => $email,
  'sub'     => $sub,
  'name'    => $name,
  'picture' => $picture,
]);

$elig = sg_check_request_eligibility($conn, $email, sg_client_ip());
if ($elig['state'] === 'pending' || $elig['state'] === 'denied_cooldown') {
  header('Location: request_status.php');
  exit;
}

header('Location: request_access.php');
exit;
