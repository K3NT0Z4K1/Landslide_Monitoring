<?php
require_once __DIR__ . '/../includes/session.php';
sg_start_session();

if (!function_exists('sg_reject_unauthenticated')) {
  function sg_reject_unauthenticated(): void
  {
    if (defined('SG_API_AUTH') && SG_API_AUTH === true) {
      http_response_code(401);
      header('Content-Type: application/json');
      echo json_encode(['error' => 'Unauthorized']);
      exit;
    }
    header('Location: ../auth/login.php');
    exit;
  }
}

if (!isset($_SESSION['admin']) || $_SESSION['admin'] !== true) {
  sg_reject_unauthenticated();
}

/* Refresh live role & active state for DB-backed Google users so demotions/disables take immediate effect */
$sgUid = (int)($_SESSION['user_id'] ?? 0);
if ($sgUid > 0) {
  require_once __DIR__ . '/../config/db.php';
  if (isset($conn) && $conn instanceof mysqli) {
    $chk = $conn->prepare('SELECT role, is_active FROM admin_users WHERE id = ? LIMIT 1');
    if ($chk) {
      $chk->bind_param('i', $sgUid);
      $chk->execute();
      $uRow = $chk->get_result()->fetch_assoc();
      if (!$uRow || (int)$uRow['is_active'] !== 1) {
        $_SESSION = [];
        session_destroy();
        sg_reject_unauthenticated();
      }
      $_SESSION['user_role'] = $uRow['role'];
    }
  }
}

if (!function_exists('sg_require_admin')) {
  /**
   * Enforce administrator role on sensitive management pages (viewers get 403).
   */
  function sg_require_admin(): void
  {
    if (($_SESSION['user_role'] ?? 'admin') !== 'admin') {
      http_response_code(403);
      header('Content-Type: text/html; charset=UTF-8');
      echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>403 Forbidden &middot; SlopeGuard</title>'
        . '<link rel="stylesheet" href="../assets/css/tokens.css">'
        . '<link rel="stylesheet" href="../assets/css/style.css"></head>'
        . '<body style="display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;">'
        . '<div class="panel" style="max-width:440px;padding:28px;text-align:center;">'
        . '<h1 style="font-size:18px;margin-bottom:8px;color:var(--danger);">403 &mdash; Administrator Access Required</h1>'
        . '<p style="font-size:13.5px;color:var(--muted);margin-bottom:18px;">Your current role (viewer) does not have permission to access this page.</p>'
        . '<a href="index.php" class="btn-primary-sm" style="display:inline-flex;align-items:center;text-decoration:none;">Return to Dashboard</a>'
        . '</div></body></html>';
      exit;
    }
  }
}
