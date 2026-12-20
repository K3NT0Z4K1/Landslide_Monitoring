<?php
/**
 * SlopeGuard — Lightweight Google OAuth 2.0 / OIDC (PKCE + JWKS RS256)
 * Uses PHP cURL + OpenSSL with zero external Composer/vendor dependencies.
 */

function sg_base64url_encode(string $data): string
{
  return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function sg_base64url_decode(string $data): string
{
  $pad = strlen($data) % 4;
  if ($pad > 0) {
    $data .= str_repeat('=', 4 - $pad);
  }
  $decoded = base64_decode(strtr($data, '-_', '+/'), true);
  if ($decoded === false) {
    throw new RuntimeException('Invalid base64url encoding.');
  }
  return $decoded;
}

function sg_pkce_verifier(): string
{
  return sg_base64url_encode(random_bytes(48));
}

function sg_pkce_challenge(string $verifier): string
{
  return sg_base64url_encode(hash('sha256', $verifier, true));
}

function sg_google_oauth_configured(): bool
{
  return defined('GOOGLE_OAUTH_ENABLED')
    && GOOGLE_OAUTH_ENABLED === true
    && defined('GOOGLE_CLIENT_ID')
    && defined('GOOGLE_CLIENT_SECRET')
    && GOOGLE_CLIENT_ID !== ''
    && GOOGLE_CLIENT_SECRET !== ''
    && !str_starts_with(GOOGLE_CLIENT_ID, 'YOUR_GOOGLE_CLIENT_ID')
    && !str_starts_with(GOOGLE_CLIENT_SECRET, 'YOUR_GOOGLE_CLIENT_SECRET');
}

function sg_google_redirect_uri(): string
{
  if (defined('GOOGLE_REDIRECT_URI') && GOOGLE_REDIRECT_URI !== '') {
    return GOOGLE_REDIRECT_URI;
  }
  $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
  $isLocal = str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1');
  if ($isLocal && defined('GOOGLE_REDIRECT_URI_LOCAL')) {
    return GOOGLE_REDIRECT_URI_LOCAL;
  }
  return defined('GOOGLE_REDIRECT_URI_PROD') ? GOOGLE_REDIRECT_URI_PROD : '';
}

function sg_curl_request(string $url, string $method = 'GET', ?array $postFields = null): array
{
  if (!function_exists('curl_init')) {
    throw new RuntimeException('PHP cURL extension is required for Google Sign-In.');
  }

  $ch = curl_init($url);
  $headers = [];
  $opts = [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_TIMEOUT        => 12,
    CURLOPT_CONNECTTIMEOUT => 6,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_HEADERFUNCTION => function ($curl, $headerLine) use (&$headers) {
      $len = strlen($headerLine);
      $parts = explode(':', $headerLine, 2);
      if (count($parts) === 2) {
        $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
      }
      return $len;
    },
  ];

  if ($method === 'POST') {
    $opts[CURLOPT_POST] = true;
    $opts[CURLOPT_POSTFIELDS] = http_build_query($postFields ?? []);
    $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/x-www-form-urlencoded'];
  }

  curl_setopt_array($ch, $opts);
  $body = curl_exec($ch);
  $err  = curl_error($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  if ($body === false) {
    throw new RuntimeException('OAuth HTTP request failed: ' . $err);
  }

  return ['status' => $code, 'headers' => $headers, 'body' => $body];
}

function sg_fetch_google_jwks(bool $forceRefresh = false): array
{
  $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'slopeguard_google_jwks.json';

  if (!$forceRefresh && is_readable($cacheFile)) {
    $raw = @file_get_contents($cacheFile);
    if ($raw !== false) {
      $cached = json_decode($raw, true);
      if (is_array($cached) && ($cached['expires_at'] ?? 0) > time() && !empty($cached['keys'])) {
        return $cached['keys'];
      }
    }
  }

  $resp = sg_curl_request('https://www.googleapis.com/oauth2/v3/certs', 'GET');
  if ($resp['status'] !== 200) {
    throw new RuntimeException('Failed to fetch Google JWKS (HTTP ' . $resp['status'] . ').');
  }

  $data = json_decode($resp['body'], true);
  if (!is_array($data) || empty($data['keys'])) {
    throw new RuntimeException('Invalid Google JWKS payload.');
  }

  $maxAge = 3600;
  if (!empty($resp['headers']['cache-control']) && preg_match('/max-age=(\d+)/i', $resp['headers']['cache-control'], $m)) {
    $maxAge = max(300, min((int)$m[1], 86400));
  }

  @file_put_contents($cacheFile, json_encode([
    'expires_at' => time() + $maxAge,
    'keys'       => $data['keys'],
  ]));

  return $data['keys'];
}

function sg_der_length(int $len): string
{
  if ($len < 128) {
    return chr($len);
  }
  $bytes = '';
  while ($len > 0) {
    $bytes = chr($len & 0xff) . $bytes;
    $len >>= 8;
  }
  return chr(0x80 | strlen($bytes)) . $bytes;
}

function sg_der_encode(int $tag, string $value): string
{
  return chr($tag) . sg_der_length(strlen($value)) . $value;
}

function sg_der_integer(string $unsignedBytes): string
{
  $unsignedBytes = ltrim($unsignedBytes, "\x00");
  if ($unsignedBytes === '') {
    $unsignedBytes = "\x00";
  }
  if ((ord($unsignedBytes[0]) & 0x80) !== 0) {
    $unsignedBytes = "\x00" . $unsignedBytes;
  }
  return sg_der_encode(0x02, $unsignedBytes);
}

function sg_jwk_to_pem(array $jwk): string
{
  if (($jwk['kty'] ?? '') !== 'RSA' || empty($jwk['n']) || empty($jwk['e'])) {
    throw new RuntimeException('Unsupported JWK key type.');
  }

  $modulus  = sg_base64url_decode($jwk['n']);
  $exponent = sg_base64url_decode($jwk['e']);

  $rsaPublicKey = sg_der_encode(0x30, sg_der_integer($modulus) . sg_der_integer($exponent));
  // OID 1.2.840.113549.1.1.1 (rsaEncryption) + NULL
  $algId = hex2bin('300d06092a864886f70d0101010500');
  $bitString = sg_der_encode(0x03, "\x00" . $rsaPublicKey);
  $spki = sg_der_encode(0x30, $algId . $bitString);

  return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function sg_verify_google_id_token(string $jwt, string $expectedAud, string $expectedNonce): array
{
  if (!function_exists('openssl_verify')) {
    throw new RuntimeException('PHP OpenSSL extension is required for ID token verification.');
  }

  $parts = explode('.', $jwt);
  if (count($parts) !== 3) {
    throw new RuntimeException('Malformed ID token.');
  }

  [$headerB64, $payloadB64, $sigB64] = $parts;
  $header  = json_decode(sg_base64url_decode($headerB64), true);
  $payload = json_decode(sg_base64url_decode($payloadB64), true);
  $sig     = sg_base64url_decode($sigB64);

  if (!is_array($header) || !is_array($payload)) {
    throw new RuntimeException('Invalid ID token JSON.');
  }
  if (($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
    throw new RuntimeException('Unsupported ID token algorithm.');
  }

  $kid = $header['kid'];
  $keys = sg_fetch_google_jwks(false);
  $matched = null;
  foreach ($keys as $k) {
    if (($k['kid'] ?? '') === $kid) {
      $matched = $k;
      break;
    }
  }
  if ($matched === null) {
    $keys = sg_fetch_google_jwks(true);
    foreach ($keys as $k) {
      if (($k['kid'] ?? '') === $kid) {
        $matched = $k;
        break;
      }
    }
  }
  if ($matched === null) {
    throw new RuntimeException('Signing key not found in Google JWKS.');
  }

  $pem = sg_jwk_to_pem($matched);
  $ok  = openssl_verify($headerB64 . '.' . $payloadB64, $sig, $pem, OPENSSL_ALGO_SHA256);
  if ($ok !== 1) {
    throw new RuntimeException('Invalid ID token signature.');
  }

  $iss = $payload['iss'] ?? '';
  if ($iss !== 'https://accounts.google.com' && $iss !== 'accounts.google.com') {
    throw new RuntimeException('Invalid token issuer.');
  }

  $aud = $payload['aud'] ?? '';
  $audOk = is_array($aud) ? in_array($expectedAud, $aud, true) : hash_equals($expectedAud, (string)$aud);
  if (!$audOk) {
    throw new RuntimeException('Token audience mismatch.');
  }

  $now = time();
  if ((int)($payload['exp'] ?? 0) <= ($now - 60)) {
    throw new RuntimeException('ID token expired.');
  }
  if ((int)($payload['iat'] ?? ($now + 999)) > ($now + 60)) {
    throw new RuntimeException('ID token issued in the future.');
  }

  $nonce = (string)($payload['nonce'] ?? '');
  if ($expectedNonce === '' || !hash_equals($expectedNonce, $nonce)) {
    throw new RuntimeException('Token nonce mismatch.');
  }

  if (($payload['email_verified'] ?? false) !== true || empty($payload['email']) || empty($payload['sub'])) {
    throw new RuntimeException('Google account email is not verified.');
  }

  return $payload;
}
