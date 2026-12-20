<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/oauth_helper.php';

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

$redirectUri = sg_google_redirect_uri();
if ($redirectUri === '') {
  header('Location: login.php?oauth_error=not_configured');
  exit;
}

$state    = bin2hex(random_bytes(32));
$nonce    = bin2hex(random_bytes(32));
$verifier = sg_pkce_verifier();
$challenge = sg_pkce_challenge($verifier);

$_SESSION['oauth_state']      = $state;
$_SESSION['oauth_nonce']      = $nonce;
$_SESSION['oauth_verifier']   = $verifier;
$_SESSION['oauth_started_at'] = time();

$params = [
  'client_id'             => GOOGLE_CLIENT_ID,
  'redirect_uri'          => $redirectUri,
  'response_type'         => 'code',
  'scope'                 => 'openid email profile',
  'state'                 => $state,
  'nonce'                 => $nonce,
  'code_challenge'        => $challenge,
  'code_challenge_method' => 'S256',
  'prompt'                => 'select_account',
];

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
exit;
