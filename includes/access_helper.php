<?php
/**
 * SlopeGuard — Access Request Model, Approval Workflow, Guards & Audit Log (Phase 1)
 *
 * Security model:
 * - Public password signup is disallowed; only Google OIDC-verified emails can request.
 * - Pending/denied/blocked requesters NEVER receive $_SESSION['admin'] = true.
 *   They only hold a short-lived $_SESSION['sg_pending_oauth'] identity to view status.
 * - All state mutations use prepared statements + transactions + CSRF (checked by callers).
 * - Self-approval/promotion/role-change and removing/demoting the last active admin are blocked.
 */

if (!defined('SG_MAX_REASON_LEN'))          define('SG_MAX_REASON_LEN', 300);
if (!defined('SG_MAX_NOTE_LEN'))            define('SG_MAX_NOTE_LEN', 300);
if (!defined('SG_MAX_PENDING_REQUESTS'))    define('SG_MAX_PENDING_REQUESTS', 100);
if (!defined('SG_REQ_IP_WINDOW_SECONDS'))   define('SG_REQ_IP_WINDOW_SECONDS', 900);   // 15 minutes
if (!defined('SG_REQ_IP_MAX_ATTEMPTS'))     define('SG_REQ_IP_MAX_ATTEMPTS', 5);
if (!defined('SG_REQ_DENIED_COOLDOWN_SEC')) define('SG_REQ_DENIED_COOLDOWN_SEC', 86400); // 24 hours
if (!defined('SG_PENDING_OAUTH_TTL'))       define('SG_PENDING_OAUTH_TTL', 900);      // 15 minutes

if (!function_exists('sg_client_ip')) {
  function sg_client_ip(): string
  {
    $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    return substr($ip, 0, 45);
  }
}

if (!function_exists('sg_sanitize_plain_text')) {
  function sg_sanitize_plain_text(string $val, int $maxLen = SG_MAX_REASON_LEN): string
  {
    $clean = strip_tags($val);
    $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $clean) ?? '';
    $clean = trim(preg_replace('/\s{2,}/', ' ', $clean) ?? '');
    if (function_exists('mb_substr')) {
      return mb_substr($clean, 0, $maxLen, 'UTF-8');
    }
    return substr($clean, 0, $maxLen);
  }
}

if (!function_exists('sg_access_tables_ready')) {
  function sg_access_tables_ready(mysqli $conn): bool
  {
    static $ready = null;
    if ($ready !== null) {
      return $ready;
    }
    $r1 = $conn->query("SHOW TABLES LIKE 'access_requests'");
    $r2 = $conn->query("SHOW TABLES LIKE 'admin_audit_log'");
    $r3 = $conn->query("SHOW TABLES LIKE 'admin_users'");
    $ready = ($r1 && $r1->num_rows > 0) && ($r2 && $r2->num_rows > 0) && ($r3 && $r3->num_rows > 0);
    return $ready;
  }
}

/* ── Scoped Requester Session Helpers (NEVER grants dashboard access) ── */
if (!function_exists('sg_set_pending_oauth')) {
  function sg_set_pending_oauth(array $identity): void
  {
    sg_start_session();
    unset($_SESSION['admin'], $_SESSION['user_id'], $_SESSION['user_role'], $_SESSION['auth_method']);
    $_SESSION['sg_pending_oauth'] = [
      'email'       => strtolower(trim((string)($identity['email'] ?? ''))),
      'sub'         => trim((string)($identity['sub'] ?? '')),
      'name'        => sg_sanitize_plain_text((string)($identity['name'] ?? ''), 120),
      'picture'     => substr(trim((string)($identity['picture'] ?? '')), 0, 512),
      'verified_at' => time(),
    ];
  }
}

if (!function_exists('sg_get_pending_oauth')) {
  function sg_get_pending_oauth(): ?array
  {
    sg_start_session();
    $p = $_SESSION['sg_pending_oauth'] ?? null;
    if (!is_array($p) || empty($p['email']) || empty($p['sub'])) {
      return null;
    }
    if ((time() - (int)($p['verified_at'] ?? 0)) > SG_PENDING_OAUTH_TTL) {
      unset($_SESSION['sg_pending_oauth']);
      return null;
    }
    return $p;
  }
}

if (!function_exists('sg_clear_pending_oauth')) {
  function sg_clear_pending_oauth(): void
  {
    sg_start_session();
    unset($_SESSION['sg_pending_oauth']);
  }
}

/* ── Query Helpers ── */
if (!function_exists('sg_find_admin_user_by_email')) {
  function sg_find_admin_user_by_email(mysqli $conn, string $email): ?array
  {
    $stmt = $conn->prepare("
      SELECT id, email, google_sub, name, picture, role, is_active
      FROM admin_users
      WHERE LOWER(email) = LOWER(?)
      LIMIT 1
    ");
    if (!$stmt) return null;
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
  }
}

if (!function_exists('sg_get_latest_request_for_email')) {
  function sg_get_latest_request_for_email(mysqli $conn, string $email): ?array
  {
    if (!sg_access_tables_ready($conn)) return null;
    $stmt = $conn->prepare("
      SELECT id, email, google_sub, name, picture, reason, status, requested_at, reviewed_at,
             TIMESTAMPDIFF(SECOND, COALESCE(reviewed_at, requested_at), NOW()) AS elapsed_seconds
      FROM access_requests
      WHERE LOWER(email) = LOWER(?)
      ORDER BY (status = 'pending') DESC, id DESC
      LIMIT 1
    ");
    if (!$stmt) return null;
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
  }
}

if (!function_exists('sg_is_email_blocked')) {
  function sg_is_email_blocked(mysqli $conn, string $email): bool
  {
    if (!sg_access_tables_ready($conn)) return false;
    $stmt = $conn->prepare("
      SELECT 1 FROM access_requests
      WHERE LOWER(email) = LOWER(?) AND status = 'blocked'
      LIMIT 1
    ");
    if (!$stmt) return false;
    $stmt->bind_param('s', $email);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
  }
}

if (!function_exists('sg_pending_request_count')) {
  function sg_pending_request_count(mysqli $conn): int
  {
    if (!sg_access_tables_ready($conn)) return 0;
    $res = $conn->query("SELECT COUNT(*) AS cnt FROM access_requests WHERE status = 'pending'");
    if (!$res) return 0;
    $row = $res->fetch_assoc();
    return (int)($row['cnt'] ?? 0);
  }
}

if (!function_exists('sg_active_admin_count')) {
  function sg_active_admin_count(mysqli $conn): int
  {
    $res = $conn->query("SELECT COUNT(*) AS cnt FROM admin_users WHERE role = 'admin' AND is_active = 1");
    if (!$res) return 0;
    $row = $res->fetch_assoc();
    return (int)($row['cnt'] ?? 0);
  }
}

/* ── Rate Limiting & Anti-Flood ── */
if (!function_exists('sg_req_ip_throttle_check')) {
  function sg_req_ip_throttle_check(string $ip): bool
  {
    if ($ip === '') return true;
    $file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'sg_acc_req_' . hash('sha256', $ip) . '.json';
    if (!is_readable($file)) return true;
    $data = json_decode((string)@file_get_contents($file), true);
    if (!is_array($data)) return true;
    $now = time();
    $hits = array_values(array_filter($data, static fn($ts) => is_int($ts) && ($now - $ts) < SG_REQ_IP_WINDOW_SECONDS));
    return count($hits) < SG_REQ_IP_MAX_ATTEMPTS;
  }
}

if (!function_exists('sg_req_ip_throttle_record')) {
  function sg_req_ip_throttle_record(string $ip): void
  {
    if ($ip === '') return;
    $file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'sg_acc_req_' . hash('sha256', $ip) . '.json';
    $now = time();
    $hits = [];
    if (is_readable($file)) {
      $prev = json_decode((string)@file_get_contents($file), true);
      if (is_array($prev)) {
        $hits = array_values(array_filter($prev, static fn($ts) => is_int($ts) && ($now - $ts) < SG_REQ_IP_WINDOW_SECONDS));
      }
    }
    $hits[] = $now;
    @file_put_contents($file, json_encode($hits), LOCK_EX);
  }
}

if (!function_exists('sg_check_request_eligibility')) {
  /**
   * Check whether a verified Google identity can submit a new access request.
   * Returns ['allowed' => bool, 'state' => 'new'|'pending'|'denied_cooldown'|'denied_retry'|'blocked'|'active'|'disabled'|'capped'|'rate_limited', 'message' => string, 'request' => ?array]
   */
  function sg_check_request_eligibility(mysqli $conn, string $email, string $ip): array
  {
    $email = strtolower(trim($email));
    $existingUser = sg_find_admin_user_by_email($conn, $email);
    if ($existingUser) {
      if ((int)$existingUser['is_active'] === 1) {
        return ['allowed' => false, 'state' => 'active', 'message' => 'Your account is already active.', 'request' => null];
      }
      return ['allowed' => false, 'state' => 'disabled', 'message' => 'This account is not authorized.', 'request' => null];
    }

    if (!sg_access_tables_ready($conn)) {
      return ['allowed' => false, 'state' => 'not_ready', 'message' => 'Access requests are temporarily unavailable.', 'request' => null];
    }

    if (sg_is_email_blocked($conn, $email)) {
      return ['allowed' => false, 'state' => 'blocked', 'message' => 'This account is not authorized.', 'request' => null];
    }

    $latest = sg_get_latest_request_for_email($conn, $email);
    if ($latest) {
      if ($latest['status'] === 'pending') {
        return ['allowed' => false, 'state' => 'pending', 'message' => 'Your access request is already pending administrator review.', 'request' => $latest];
      }
      if ($latest['status'] === 'denied') {
        $elapsed = (int)($latest['elapsed_seconds'] ?? 0);
        if ($elapsed < SG_REQ_DENIED_COOLDOWN_SEC) {
          return ['allowed' => false, 'state' => 'denied_cooldown', 'message' => 'Your previous request was not approved.', 'request' => $latest];
        }
      }
    }

    // DB + file IP rate limit
    if (!sg_req_ip_throttle_check($ip)) {
      return ['allowed' => false, 'state' => 'rate_limited', 'message' => 'Too many requests from this network. Please try again later.', 'request' => $latest];
    }
    $ipStmt = $conn->prepare("
      SELECT COUNT(*) AS cnt FROM access_requests
      WHERE ip = ? AND requested_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)
    ");
    if ($ipStmt) {
      $win = SG_REQ_IP_WINDOW_SECONDS;
      $ipStmt->bind_param('si', $ip, $win);
      $ipStmt->execute();
      $ipCnt = (int)($ipStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
      if ($ipCnt >= SG_REQ_IP_MAX_ATTEMPTS) {
        return ['allowed' => false, 'state' => 'rate_limited', 'message' => 'Too many requests from this network. Please try again later.', 'request' => $latest];
      }
    }

    if (sg_pending_request_count($conn) >= SG_MAX_PENDING_REQUESTS) {
      return ['allowed' => false, 'state' => 'capped', 'message' => 'The access request queue is currently full. Please contact an administrator directly.', 'request' => $latest];
    }

    return ['allowed' => true, 'state' => ($latest && $latest['status'] === 'denied') ? 'denied_retry' : 'new', 'message' => '', 'request' => $latest];
  }
}

/* ── Submit Request (Requester-facing) ── */
if (!function_exists('sg_submit_access_request')) {
  function sg_submit_access_request(mysqli $conn, array $identity, string $rawReason): array
  {
    $email   = strtolower(trim((string)($identity['email'] ?? '')));
    $sub     = trim((string)($identity['sub'] ?? ''));
    $name    = sg_sanitize_plain_text((string)($identity['name'] ?? ''), 120);
    $picture = substr(trim((string)($identity['picture'] ?? '')), 0, 512);
    $reason  = sg_sanitize_plain_text($rawReason, SG_MAX_REASON_LEN);
    $ip      = sg_client_ip();

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $sub === '') {
      return ['ok' => false, 'status' => 'error', 'message' => 'Invalid Google identity.', 'request' => null];
    }

    $elig = sg_check_request_eligibility($conn, $email, $ip);
    if (!$elig['allowed']) {
      return ['ok' => false, 'status' => $elig['state'], 'message' => $elig['message'], 'request' => $elig['request']];
    }

    sg_req_ip_throttle_record($ip);

    $stmt = $conn->prepare("
      INSERT INTO access_requests (email, google_sub, name, picture, reason, status, pending_key, ip)
      VALUES (?, ?, ?, ?, ?, 'pending', ?, ?)
    ");
    if (!$stmt) {
      return ['ok' => false, 'status' => 'error', 'message' => 'Could not record access request.', 'request' => null];
    }

    $stmt->bind_param('sssssss', $email, $sub, $name, $picture, $reason, $email, $ip);
    try {
      $stmt->execute();
    } catch (Throwable $e) {
      $latest = sg_get_latest_request_for_email($conn, $email);
      if ($latest && $latest['status'] === 'pending') {
        return ['ok' => false, 'status' => 'pending', 'message' => 'Your access request is already pending administrator review.', 'request' => $latest];
      }
      return ['ok' => false, 'status' => 'error', 'message' => 'Could not submit access request. Please try again later.', 'request' => null];
    }

    $latest = sg_get_latest_request_for_email($conn, $email);
    return ['ok' => true, 'status' => 'pending', 'message' => 'Access request submitted.', 'request' => $latest];
  }
}

/* ── Audit Logger ── */
if (!function_exists('sg_log_admin_audit')) {
  function sg_log_admin_audit(mysqli $conn, int $actorId, string $actorEmail, string $action, string $targetEmail, string $details = ''): void
  {
    $ip          = sg_client_ip();
    $actorEmail  = substr(strtolower(trim($actorEmail)), 0, 191);
    $action      = substr(trim($action), 0, 40);
    $targetEmail = substr(strtolower(trim($targetEmail)), 0, 191);
    $details     = sg_sanitize_plain_text($details, 500);
    $aid         = $actorId > 0 ? $actorId : null;

    $stmt = $conn->prepare("
      INSERT INTO admin_audit_log (actor_id, actor_email, action, target_email, details, ip)
      VALUES (?, ?, ?, ?, ?, ?)
    ");
    if ($stmt) {
      $stmt->bind_param('isssss', $aid, $actorEmail, $action, $targetEmail, $details, $ip);
      $stmt->execute();
    }
  }
}

/* ── Admin Actions on Access Requests ── */
if (!function_exists('sg_approve_access_request')) {
  function sg_approve_access_request(mysqli $conn, int $requestId, string $role, int $actorUid, string $actorEmail, string $rawNote = ''): array
  {
    $role = ($role === 'admin') ? 'admin' : 'viewer';
    $note = sg_sanitize_plain_text($rawNote, SG_MAX_NOTE_LEN);

    if ($requestId <= 0) {
      return ['ok' => false, 'message' => 'Invalid request ID.'];
    }

    $conn->begin_transaction();
    try {
      $sel = $conn->prepare("SELECT * FROM access_requests WHERE id = ? FOR UPDATE");
      $sel->bind_param('i', $requestId);
      $sel->execute();
      $req = $sel->get_result()->fetch_assoc();

      if (!$req || $req['status'] !== 'pending') {
        $conn->rollback();
        return ['ok' => false, 'message' => 'Only pending requests can be approved.'];
      }

      $reqEmail = strtolower(trim((string)$req['email']));
      if ($actorEmail !== '' && $reqEmail === strtolower(trim($actorEmail))) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'Administrators cannot approve their own request.'];
      }

      $existing = sg_find_admin_user_by_email($conn, $reqEmail);
      if ($existing) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'This email already exists in Authorized Users.'];
      }

      $approvedBy = $actorUid > 0 ? $actorUid : null;
      $sub        = !empty($req['google_sub']) ? (string)$req['google_sub'] : null;
      $name       = (string)$req['name'];
      $picture    = (string)$req['picture'];

      $ins = $conn->prepare("
        INSERT INTO admin_users (email, google_sub, name, picture, role, is_active, approved_by, approved_at)
        VALUES (?, ?, ?, ?, ?, 1, ?, NOW())
      ");
      $ins->bind_param('sssssi', $reqEmail, $sub, $name, $picture, $role, $approvedBy);
      if (!$ins->execute()) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'Could not add approved user to allowlist.'];
      }

      $upd = $conn->prepare("
        UPDATE access_requests
        SET status = 'approved', pending_key = NULL, reviewed_by = ?, reviewed_at = NOW(), review_note = ?
        WHERE id = ?
      ");
      $upd->bind_param('isi', $approvedBy, $note, $requestId);
      $upd->execute();

      $details = "Approved with role={$role}" . ($note !== '' ? " ({$note})" : '');
      sg_log_admin_audit($conn, $actorUid, $actorEmail, 'approve_request', $reqEmail, $details);

      $conn->commit();
      return ['ok' => true, 'message' => "Approved {$reqEmail} as {$role}.", 'email' => $reqEmail, 'name' => $name, 'role' => $role];
    } catch (Throwable $e) {
      $conn->rollback();
      return ['ok' => false, 'message' => 'Database error while approving request.'];
    }
  }
}

if (!function_exists('sg_deny_access_request')) {
  function sg_deny_access_request(mysqli $conn, int $requestId, int $actorUid, string $actorEmail, string $rawNote = ''): array
  {
    $note = sg_sanitize_plain_text($rawNote, SG_MAX_NOTE_LEN);
    if ($requestId <= 0) {
      return ['ok' => false, 'message' => 'Invalid request ID.'];
    }

    $conn->begin_transaction();
    try {
      $sel = $conn->prepare("SELECT * FROM access_requests WHERE id = ? FOR UPDATE");
      $sel->bind_param('i', $requestId);
      $sel->execute();
      $req = $sel->get_result()->fetch_assoc();

      if (!$req || $req['status'] !== 'pending') {
        $conn->rollback();
        return ['ok' => false, 'message' => 'Only pending requests can be denied.'];
      }

      $reqEmail = strtolower(trim((string)$req['email']));
      if ($actorEmail !== '' && $reqEmail === strtolower(trim($actorEmail))) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'Administrators cannot review their own request.'];
      }

      $revBy = $actorUid > 0 ? $actorUid : null;
      $upd = $conn->prepare("
        UPDATE access_requests
        SET status = 'denied', pending_key = NULL, reviewed_by = ?, reviewed_at = NOW(), review_note = ?
        WHERE id = ?
      ");
      $upd->bind_param('isi', $revBy, $note, $requestId);
      $upd->execute();

      sg_log_admin_audit($conn, $actorUid, $actorEmail, 'deny_request', $reqEmail, $note !== '' ? "Denied ({$note})" : 'Denied');
      $conn->commit();
      return ['ok' => true, 'message' => "Denied access request from {$reqEmail}.", 'email' => $reqEmail, 'name' => (string)$req['name']];
    } catch (Throwable $e) {
      $conn->rollback();
      return ['ok' => false, 'message' => 'Database error while denying request.'];
    }
  }
}

if (!function_exists('sg_block_access_request')) {
  function sg_block_access_request(mysqli $conn, int $requestId, int $actorUid, string $actorEmail, string $rawNote = ''): array
  {
    $note = sg_sanitize_plain_text($rawNote, SG_MAX_NOTE_LEN);
    if ($requestId <= 0) {
      return ['ok' => false, 'message' => 'Invalid request ID.'];
    }

    $conn->begin_transaction();
    try {
      $sel = $conn->prepare("SELECT * FROM access_requests WHERE id = ? FOR UPDATE");
      $sel->bind_param('i', $requestId);
      $sel->execute();
      $req = $sel->get_result()->fetch_assoc();

      if (!$req || !in_array($req['status'], ['pending', 'denied'], true)) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'Only pending or denied requests can be blocked.'];
      }

      $reqEmail = strtolower(trim((string)$req['email']));
      if ($actorEmail !== '' && $reqEmail === strtolower(trim($actorEmail))) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'Administrators cannot block themselves.'];
      }

      $revBy = $actorUid > 0 ? $actorUid : null;
      $upd = $conn->prepare("
        UPDATE access_requests
        SET status = 'blocked', pending_key = NULL, reviewed_by = ?, reviewed_at = NOW(), review_note = ?
        WHERE id = ?
      ");
      $upd->bind_param('isi', $revBy, $note, $requestId);
      $upd->execute();

      sg_log_admin_audit($conn, $actorUid, $actorEmail, 'block_request', $reqEmail, $note !== '' ? "Blocked ({$note})" : 'Blocked future requests');
      $conn->commit();
      return ['ok' => true, 'message' => "Blocked {$reqEmail} from future access requests."];
    } catch (Throwable $e) {
      $conn->rollback();
      return ['ok' => false, 'message' => 'Database error while blocking request.'];
    }
  }
}

/* ── Admin Actions on Authorized Users (with Self & Last-Admin Guards) ── */
if (!function_exists('sg_admin_change_user_role')) {
  function sg_admin_change_user_role(mysqli $conn, int $targetId, string $newRole, int $actorUid, string $actorEmail): array
  {
    $newRole = ($newRole === 'admin') ? 'admin' : 'viewer';
    if ($targetId <= 0) {
      return ['ok' => false, 'message' => 'Invalid user ID.'];
    }
    if ($actorUid > 0 && $targetId === $actorUid) {
      return ['ok' => false, 'message' => 'Administrators cannot change their own role.'];
    }

    $conn->begin_transaction();
    try {
      $sel = $conn->prepare("SELECT id, email, role, is_active FROM admin_users WHERE id = ? FOR UPDATE");
      $sel->bind_param('i', $targetId);
      $sel->execute();
      $target = $sel->get_result()->fetch_assoc();
      if (!$target) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'User not found.'];
      }
      if ($actorEmail !== '' && strtolower($target['email']) === strtolower(trim($actorEmail))) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'Administrators cannot change their own role.'];
      }
      if ($target['role'] === $newRole) {
        $conn->rollback();
        return ['ok' => true, 'message' => 'User already has role ' . $newRole . '.'];
      }

      if ($target['role'] === 'admin' && (int)$target['is_active'] === 1 && $newRole !== 'admin') {
        if (sg_active_admin_count($conn) <= 1) {
          $conn->rollback();
          return ['ok' => false, 'message' => 'Cannot demote the last remaining active administrator.'];
        }
      }

      $upd = $conn->prepare("UPDATE admin_users SET role = ? WHERE id = ?");
      $upd->bind_param('si', $newRole, $targetId);
      $upd->execute();

      $action = ($newRole === 'admin') ? 'promote_user' : 'demote_user';
      if (sg_access_tables_ready($conn)) {
        sg_log_admin_audit($conn, $actorUid, $actorEmail, $action, $target['email'], "Role changed {$target['role']} -> {$newRole}");
      }
      $conn->commit();
      return ['ok' => true, 'message' => "Updated {$target['email']} role to {$newRole}."];
    } catch (Throwable $e) {
      $conn->rollback();
      return ['ok' => false, 'message' => 'Database error while updating user role.'];
    }
  }
}

if (!function_exists('sg_admin_toggle_user_active')) {
  function sg_admin_toggle_user_active(mysqli $conn, int $targetId, int $actorUid, string $actorEmail): array
  {
    if ($targetId <= 0) {
      return ['ok' => false, 'message' => 'Invalid user ID.'];
    }
    if ($actorUid > 0 && $targetId === $actorUid) {
      return ['ok' => false, 'message' => 'You cannot disable your own active account.'];
    }

    $conn->begin_transaction();
    try {
      $sel = $conn->prepare("SELECT id, email, role, is_active FROM admin_users WHERE id = ? FOR UPDATE");
      $sel->bind_param('i', $targetId);
      $sel->execute();
      $target = $sel->get_result()->fetch_assoc();
      if (!$target) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'User not found.'];
      }
      if ($actorEmail !== '' && strtolower($target['email']) === strtolower(trim($actorEmail))) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'You cannot disable your own active account.'];
      }

      $nextActive = ((int)$target['is_active'] === 1) ? 0 : 1;
      if ($nextActive === 0 && $target['role'] === 'admin' && sg_active_admin_count($conn) <= 1) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'Cannot disable the last remaining active administrator.'];
      }

      $upd = $conn->prepare("UPDATE admin_users SET is_active = ? WHERE id = ?");
      $upd->bind_param('ii', $nextActive, $targetId);
      $upd->execute();

      $action = $nextActive === 1 ? 'enable_user' : 'disable_user';
      if (sg_access_tables_ready($conn)) {
        sg_log_admin_audit($conn, $actorUid, $actorEmail, $action, $target['email'], $nextActive === 1 ? 'Re-enabled account' : 'Disabled account');
      }
      $conn->commit();
      return ['ok' => true, 'message' => ($nextActive === 1 ? 'Enabled ' : 'Disabled ') . $target['email'] . '.'];
    } catch (Throwable $e) {
      $conn->rollback();
      return ['ok' => false, 'message' => 'Database error while updating user status.'];
    }
  }
}

if (!function_exists('sg_admin_delete_user')) {
  function sg_admin_delete_user(mysqli $conn, int $targetId, int $actorUid, string $actorEmail): array
  {
    if ($targetId <= 0) {
      return ['ok' => false, 'message' => 'Invalid user ID.'];
    }
    if ($actorUid > 0 && $targetId === $actorUid) {
      return ['ok' => false, 'message' => 'You cannot remove your own active account.'];
    }

    $conn->begin_transaction();
    try {
      $sel = $conn->prepare("SELECT id, email, role, is_active FROM admin_users WHERE id = ? FOR UPDATE");
      $sel->bind_param('i', $targetId);
      $sel->execute();
      $target = $sel->get_result()->fetch_assoc();
      if (!$target) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'User not found.'];
      }
      if ($actorEmail !== '' && strtolower($target['email']) === strtolower(trim($actorEmail))) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'You cannot remove your own active account.'];
      }
      if ($target['role'] === 'admin' && (int)$target['is_active'] === 1 && sg_active_admin_count($conn) <= 1) {
        $conn->rollback();
        return ['ok' => false, 'message' => 'Cannot remove the last remaining active administrator.'];
      }

      $del = $conn->prepare("DELETE FROM admin_users WHERE id = ?");
      $del->bind_param('i', $targetId);
      $del->execute();

      if (sg_access_tables_ready($conn)) {
        sg_log_admin_audit($conn, $actorUid, $actorEmail, 'remove_user', $target['email'], "Removed account (previous role={$target['role']})");
      }
      $conn->commit();
      return ['ok' => true, 'message' => "Removed {$target['email']} from the allowlist."];
    } catch (Throwable $e) {
      $conn->rollback();
      return ['ok' => false, 'message' => 'Database error while removing user.'];
    }
  }
}

if (!function_exists('sg_render_not_authorized_response')) {
  /**
   * Render generic 403 Not Authorized page without revealing block/allowlist state.
   */
  function sg_render_not_authorized_response(string $email = '', string $reason = ''): void
  {
    require_once __DIR__ . '/brand.php';
    http_response_code(403);
    header('Content-Type: text/html; charset=UTF-8');
    $safeEmail  = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
    $safeReason = htmlspecialchars(
      $reason !== '' ? $reason : 'This Google account is not authorized to access SlopeGuard.',
      ENT_QUOTES,
      'UTF-8'
    );
    $ver = rawurlencode(defined('SG_ICON_VERSION') ? SG_ICON_VERSION : '20261220a');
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
            imagesrcset="../assets/img/3d/brand/logo-mark-128.webp?v=<?= $ver ?> 1x, ../assets/img/3d/brand/logo-mark-256.webp?v=<?= $ver ?> 2x">
      <link rel="stylesheet" href="../assets/css/tokens.css">
      <link rel="stylesheet" href="../assets/css/icons.css">
      <link rel="stylesheet" href="../assets/css/login.css">
      <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
    </head>
    <body>
      <main class="auth-flow-shell">
        <div class="auth-flow-card">
          <div class="auth-flow-brand">
            <?= render_brand(['variant' => 'horizontal', 'theme' => 'light', 'base' => '../']) ?>
          </div>
          <div class="auth-flow-hero">
            <?= icon('status-danger', 56, ['base' => '../']) ?>
            <div>
              <h1>Access Not Authorized</h1>
            </div>
          </div>
          <?php if ($safeEmail !== ''): ?>
            <p style="font-size:13px;color:var(--text2);margin-bottom:10px;">
              Signed-in email: <strong style="font-family:var(--font-mono);"><?= $safeEmail ?></strong>
            </p>
          <?php endif; ?>
          <p class="auth-flow-lead"><?= $safeReason ?> Contact your SlopeGuard administrator if you believe this is an error.</p>
          <div class="auth-flow-actions">
            <a href="logout.php" class="btn-login" style="text-decoration:none;">Back to Sign In</a>
          </div>
        </div>
      </main>
    </body>
    </html>
    <?php
    exit;
  }
}
