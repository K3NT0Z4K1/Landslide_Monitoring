<?php
/**
 * SlopeGuard — Hardened Session & CSRF Helpers
 */

if (!function_exists('sg_is_https')) {
  function sg_is_https(): bool
  {
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
      return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
      return true;
    }
    return ((int)($_SERVER['SERVER_PORT'] ?? 80)) === 443;
  }
}

if (!function_exists('sg_start_session')) {
  function sg_start_session(): void
  {
    if (session_status() === PHP_SESSION_ACTIVE) {
      return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $cookieParams = [
      'lifetime' => 0,
      'path'     => '/',
      'secure'   => sg_is_https(),
      'httponly' => true,
      'samesite' => 'Lax',
    ];
    session_set_cookie_params($cookieParams);
    session_start();
  }
}

if (!function_exists('sg_csrf_token')) {
  function sg_csrf_token(): string
  {
    sg_start_session();
    if (empty($_SESSION['csrf_token'])) {
      $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
  }
}

if (!function_exists('sg_verify_csrf')) {
  function sg_verify_csrf(?string $token): bool
  {
    sg_start_session();
    $expected = $_SESSION['csrf_token'] ?? '';
    return $expected !== '' && is_string($token) && hash_equals($expected, $token);
  }
}
