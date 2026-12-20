<?php
/**
 * SlopeGuard — Optional Email Notification Helper (Phase 4)
 *
 * - Controlled by config/mail.php (MAIL_NOTIFY_ENABLED = false by default).
 * - Uses native PHP stream_socket_client SMTP (SSL/TLS) or PHP mail() fallback
 *   with zero external Composer/vendor dependencies.
 * - Never throws or blocks access requests / admin decisions if delivery fails.
 */

$sgMailCfg = __DIR__ . '/../config/mail.php';
if (file_exists($sgMailCfg)) {
  require_once $sgMailCfg;
}

if (!function_exists('sg_mail_header_clean')) {
  function sg_mail_header_clean(string $val, int $maxLen = 180): string
  {
    $clean = preg_replace('/[\r\n\x00-\x1F\x7F]+/', ' ', $val) ?? '';
    return substr(trim($clean), 0, $maxLen);
  }
}

if (!function_exists('sg_mail_is_enabled')) {
  function sg_mail_is_enabled(): bool
  {
    if (!defined('MAIL_NOTIFY_ENABLED') || MAIL_NOTIFY_ENABLED !== true) {
      return false;
    }
    $from = defined('MAIL_FROM_EMAIL') ? trim((string)MAIL_FROM_EMAIL) : '';
    return $from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL) !== false;
  }
}

if (!function_exists('sg_smtp_read_response')) {
  function sg_smtp_read_response($fp): array
  {
    $lines = '';
    $code  = 0;
    while (!feof($fp)) {
      $line = fgets($fp, 512);
      if ($line === false) break;
      $lines .= $line;
      if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
        $code = (int)$m[1];
        if ($m[2] === ' ') break;
      } else {
        break;
      }
    }
    return [$code, $lines];
  }
}

if (!function_exists('sg_smtp_cmd')) {
  function sg_smtp_cmd($fp, string $cmd, array $expectCodes): void
  {
    fwrite($fp, $cmd . "\r\n");
    [$code] = sg_smtp_read_response($fp);
    if (!in_array($code, $expectCodes, true)) {
      throw new RuntimeException('SMTP unexpected status: ' . $code);
    }
  }
}

if (!function_exists('sg_send_email')) {
  function sg_send_email(string $toEmail, string $subject, string $bodyText): bool
  {
    if (!sg_mail_is_enabled()) {
      return false;
    }
    $toEmail = sg_mail_header_clean(strtolower($toEmail), 191);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
      return false;
    }

    $fromEmail = sg_mail_header_clean((string)MAIL_FROM_EMAIL, 191);
    $fromName  = sg_mail_header_clean(defined('MAIL_FROM_NAME') ? (string)MAIL_FROM_NAME : 'SlopeGuard', 120);
    $subject   = sg_mail_header_clean($subject, 180);
    $transport = defined('MAIL_TRANSPORT') ? strtolower((string)MAIL_TRANSPORT) : 'smtp';

    $encodedSubj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $encodedFrom = '=?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromEmail . '>';
    $bodyNorm    = str_replace(["\r\n", "\r"], "\n", trim($bodyText)) . "\n";

    if ($transport === 'mail') {
      $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'From: ' . $encodedFrom,
      ];
      return @mail($toEmail, $encodedSubj, $bodyNorm, implode("\r\n", $headers));
    }

    $host    = defined('SMTP_HOST') ? trim((string)SMTP_HOST) : '';
    $port    = defined('SMTP_PORT') ? (int)SMTP_PORT : 465;
    $enc     = defined('SMTP_ENCRYPTION') ? strtolower((string)SMTP_ENCRYPTION) : 'ssl';
    $user    = defined('SMTP_USER') ? (string)SMTP_USER : '';
    $pass    = defined('SMTP_PASS') ? (string)SMTP_PASS : '';
    $timeout = defined('SMTP_TIMEOUT') ? max(3, (int)SMTP_TIMEOUT) : 8;

    if ($host === '' || $port <= 0) {
      return false;
    }

    $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
    $ctx    = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $fp     = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
      return false;
    }
    stream_set_timeout($fp, $timeout);

    try {
      [$greetCode] = sg_smtp_read_response($fp);
      if ($greetCode !== 220) {
        throw new RuntimeException('SMTP greeting failed.');
      }
      $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
      sg_smtp_cmd($fp, 'EHLO ' . $ehloHost, [250]);

      if ($enc === 'tls') {
        sg_smtp_cmd($fp, 'STARTTLS', [220]);
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
          throw new RuntimeException('STARTTLS negotiation failed.');
        }
        sg_smtp_cmd($fp, 'EHLO ' . $ehloHost, [250]);
      }

      if ($user !== '' && $pass !== '') {
        sg_smtp_cmd($fp, 'AUTH LOGIN', [334]);
        sg_smtp_cmd($fp, base64_encode($user), [334]);
        sg_smtp_cmd($fp, base64_encode($pass), [235]);
      }

      sg_smtp_cmd($fp, 'MAIL FROM:<' . $fromEmail . '>', [250]);
      sg_smtp_cmd($fp, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
      sg_smtp_cmd($fp, 'DATA', [354]);

      $msgHeaders = implode("\r\n", [
        'Date: ' . date('r'),
        'From: ' . $encodedFrom,
        'To: <' . $toEmail . '>',
        'Subject: ' . $encodedSubj,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
      ]);

      // Dot-stuff lines beginning with '.' per RFC 5321
      $crlfBody = str_replace("\n", "\r\n", $bodyNorm);
      $crlfBody = preg_replace('/^\./m', '..', $crlfBody) ?? $crlfBody;

      fwrite($fp, $msgHeaders . "\r\n\r\n" . $crlfBody . "\r\n.\r\n");
      [$dataCode] = sg_smtp_read_response($fp);
      if ($dataCode !== 250) {
        throw new RuntimeException('SMTP DATA rejected.');
      }

      @fwrite($fp, "QUIT\r\n");
      fclose($fp);
      return true;
    } catch (Throwable $e) {
      @fclose($fp);
      return false;
    }
  }
}

if (!function_exists('sg_notify_admins_new_request')) {
  function sg_notify_admins_new_request(mysqli $conn, array $request): bool
  {
    if (!sg_mail_is_enabled()) return false;
    if (defined('MAIL_NOTIFY_ADMINS_ON_REQUEST') && MAIL_NOTIFY_ADMINS_ON_REQUEST !== true) {
      return false;
    }

    try {
      $res = $conn->query("SELECT email FROM admin_users WHERE role = 'admin' AND is_active = 1");
      if (!$res || $res->num_rows === 0) return false;

      $reqEmail = sg_mail_header_clean((string)($request['email'] ?? ''), 191);
      $reqName  = sg_mail_header_clean((string)($request['name'] ?? ''), 120);
      $baseUrl  = rtrim(defined('MAIL_APP_BASE_URL') ? (string)MAIL_APP_BASE_URL : '', '/');
      $reviewUrl = $baseUrl !== '' ? ($baseUrl . '/dashboard/access_requests.php') : '';

      $body = "Hello SlopeGuard Administrator,\n\n"
        . "A new Google Sign-In access request is waiting for review.\n\n"
        . "Name: " . ($reqName !== '' ? $reqName : 'N/A') . "\n"
        . "Email: " . $reqEmail . "\n"
        . ($reviewUrl !== '' ? "\nReview requests: " . $reviewUrl . "\n" : '')
        . "\n— SlopeGuard Monitoring System";

      $sentAny = false;
      while ($row = $res->fetch_assoc()) {
        $adminEmail = trim((string)($row['email'] ?? ''));
        if ($adminEmail !== '' && sg_send_email($adminEmail, 'SlopeGuard: New Access Request Pending Review', $body)) {
          $sentAny = true;
        }
      }
      return $sentAny;
    } catch (Throwable $e) {
      return false;
    }
  }
}

if (!function_exists('sg_notify_requester_decision')) {
  function sg_notify_requester_decision(string $toEmail, string $toName, string $decision, string $role = 'viewer'): bool
  {
    if (!sg_mail_is_enabled()) return false;
    if (defined('MAIL_NOTIFY_REQUESTER_ON_DECISION') && MAIL_NOTIFY_REQUESTER_ON_DECISION !== true) {
      return false;
    }

    try {
      $safeName = sg_mail_header_clean($toName !== '' ? $toName : 'User', 120);
      $baseUrl  = rtrim(defined('MAIL_APP_BASE_URL') ? (string)MAIL_APP_BASE_URL : '', '/');
      $loginUrl = $baseUrl !== '' ? ($baseUrl . '/auth/login.php') : '';

      if ($decision === 'approved') {
        $roleLabel = ($role === 'admin') ? 'Administrator' : 'Viewer';
        $subject   = 'SlopeGuard: Your access request was approved';
        $body = "Hello {$safeName},\n\n"
          . "Your access request to SlopeGuard has been approved ({$roleLabel} role).\n"
          . ($loginUrl !== '' ? "Sign in with Google here: {$loginUrl}\n" : "You can now sign in with Google.\n")
          . "\n— SlopeGuard Monitoring System";
        return sg_send_email($toEmail, $subject, $body);
      }

      if ($decision === 'denied') {
        $subject = 'SlopeGuard: Access request update';
        $body = "Hello {$safeName},\n\n"
          . "Your access request to SlopeGuard was not approved.\n"
          . "If you need access, please contact your local SlopeGuard administrator.\n"
          . "\n— SlopeGuard Monitoring System";
        return sg_send_email($toEmail, $subject, $body);
      }

      return false;
    } catch (Throwable $e) {
      return false;
    }
  }
}
