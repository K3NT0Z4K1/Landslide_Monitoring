<?php
require_once "../auth/auth_check.php";
sg_require_admin();

require_once "../config/db.php";
require_once "../includes/helpers.php";
require_once "../includes/access_helper.php";

$currentUid   = (int)($_SESSION['user_id'] ?? 0);
$currentEmail = (string)($_SESSION['user_email'] ?? '');
$unread_alerts = sg_recent_alert_count($conn);
$active_page   = 'access_requests';
$csrfToken     = sg_csrf_token();
$notice        = '';
$errorMsg      = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!sg_verify_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    $errorMsg = 'Invalid security token. Please refresh and try again.';
  } else {
    $action    = $_POST['action'] ?? '';
    $requestId = (int)($_POST['request_id'] ?? 0);
    $note      = (string)($_POST['review_note'] ?? '');

    if ($action === 'approve') {
      $role = ($_POST['role'] ?? 'viewer') === 'admin' ? 'admin' : 'viewer';
      $res  = sg_approve_access_request($conn, $requestId, $role, $currentUid, $currentEmail, $note);
      if ($res['ok']) {
        $notice = $res['message'];
        $mailHelper = __DIR__ . '/../includes/mail_helper.php';
        if (file_exists($mailHelper)) {
          require_once $mailHelper;
          if (function_exists('sg_notify_requester_decision')) {
            sg_notify_requester_decision($res['email'] ?? '', $res['name'] ?? '', 'approved', $res['role'] ?? 'viewer');
          }
        }
      } else {
        $errorMsg = $res['message'];
      }
    } elseif ($action === 'deny') {
      $res = sg_deny_access_request($conn, $requestId, $currentUid, $currentEmail, $note);
      if ($res['ok']) {
        $notice = $res['message'];
        $mailHelper = __DIR__ . '/../includes/mail_helper.php';
        if (file_exists($mailHelper)) {
          require_once $mailHelper;
          if (function_exists('sg_notify_requester_decision')) {
            sg_notify_requester_decision($res['email'] ?? '', $res['name'] ?? '', 'denied');
          }
        }
      } else {
        $errorMsg = $res['message'];
      }
    } elseif ($action === 'block') {
      $res = sg_block_access_request($conn, $requestId, $currentUid, $currentEmail, $note);
      if ($res['ok']) {
        $notice = $res['message'];
      } else {
        $errorMsg = $res['message'];
      }
    }
  }
}

$tablesReady = sg_access_tables_ready($conn);
$counts = ['pending' => 0, 'approved' => 0, 'denied' => 0, 'blocked' => 0];
$pendingRows  = null;
$historyRows  = null;
$auditRows    = null;

if ($tablesReady) {
  $cRes = $conn->query("SELECT status, COUNT(*) AS cnt FROM access_requests GROUP BY status");
  if ($cRes) {
    while ($c = $cRes->fetch_assoc()) {
      $st = $c['status'];
      if (isset($counts[$st])) {
        $counts[$st] = (int)$c['cnt'];
      }
    }
  }

  $pendingRows = $conn->query("
    SELECT id, email, name, picture, reason, requested_at, ip
    FROM access_requests
    WHERE status = 'pending'
    ORDER BY requested_at ASC
  ");

  $historyRows = $conn->query("
    SELECT ar.id, ar.email, ar.name, ar.picture, ar.reason, ar.status, ar.requested_at, ar.reviewed_at, ar.review_note,
           au.email AS reviewer_email, au.name AS reviewer_name
    FROM access_requests ar
    LEFT JOIN admin_users au ON au.id = ar.reviewed_by
    WHERE ar.status IN ('approved', 'denied', 'blocked')
    ORDER BY COALESCE(ar.reviewed_at, ar.requested_at) DESC
    LIMIT 100
  ");

  $auditRows = $conn->query("
    SELECT id, actor_id, actor_email, action, target_email, details, created_at, ip
    FROM admin_audit_log
    ORDER BY id DESC
    LIMIT 100
  ");
}

function sg_req_status_badge(string $status): array
{
  return match ($status) {
    'approved' => ['cls' => 'normal',  'icon' => 'status-safe',    'label' => 'Approved'],
    'denied'   => ['cls' => 'offline', 'icon' => 'status-offline', 'label' => 'Denied'],
    'blocked'  => ['cls' => 'danger',  'icon' => 'status-danger',  'label' => 'Blocked'],
    default    => ['cls' => 'caution', 'icon' => 'ui-clock',       'label' => 'Pending'],
  };
}

function sg_audit_action_badge(string $action): array
{
  return match ($action) {
    'approve_request', 'add_user', 'enable_user', 'promote_user' => ['cls' => 'normal',  'icon' => 'status-safe'],
    'deny_request', 'demote_user', 'disable_user'                => ['cls' => 'caution', 'icon' => 'status-caution'],
    'block_request', 'remove_user'                               => ['cls' => 'danger',  'icon' => 'status-danger'],
    default                                                      => ['cls' => 'neutral', 'icon' => 'ui-user'],
  };
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="light">
  <meta name="theme-color" content="#0e6b6c">
  <title>Access Requests &middot; SlopeGuard</title>
  <link rel="icon" href="../favicon.ico" sizes="any">
  <link rel="icon" href="../favicon.png" type="image/png" sizes="48x48">
  <link rel="apple-touch-icon" href="../apple-touch-icon.png">
  <link rel="manifest" href="../site.webmanifest">
  <link rel="preload" href="../assets/css/tokens.css" as="style">
  <link rel="preload" href="../assets/css/style.css" as="style">
  <link rel="preload" as="image" type="image/webp"
        imagesrcset="../assets/img/3d/brand/logo-mark-128.webp?v=<?= urlencode(SG_ICON_VERSION) ?> 1x, ../assets/img/3d/brand/logo-mark-256.webp?v=<?= urlencode(SG_ICON_VERSION) ?> 2x">
  <link rel="stylesheet" href="../assets/css/tokens.css">
  <link rel="stylesheet" href="../assets/css/icons.css">
  <link rel="stylesheet" href="../assets/css/style.css">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
  <script src="../assets/js/shell.js" defer></script>
</head>

<body>

  <?php require_once "_sidebar.php"; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="topbar-hamburger" onclick="toggleSidebar()" aria-label="Open navigation menu" aria-expanded="false">
          <?= icon('ui-menu', 20) ?>
        </button>
        <h1>Access Requests</h1>
        <p>Approve, deny, or block Google Sign-In requests &amp; review admin audit history &middot; <?= date('l, F j Y') ?></p>
      </div>
      <div class="topbar-right">
        <div class="topbar-time" aria-label="Current local time">
          <?= icon('ui-clock', 16) ?>
          <span id="clock"><?= date('H:i:s') ?></span>
        </div>
        <?= sg_render_topbar_user() ?>
      </div>
    </header>

    <main class="page-content">

      <?php if ($notice !== ''): ?>
        <div class="alert-banner normal fade-in" role="status">
          <?= icon('status-safe', 18) ?>
          <span><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endif; ?>

      <?php if ($errorMsg !== ''): ?>
        <div class="alert-banner danger fade-in" role="alert">
          <?= icon('status-danger', 18) ?>
          <span><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endif; ?>

      <?php if (!$tablesReady): ?>
        <section class="panel">
          <div class="empty-state">
            <?= icon('status-warning', 72, ['lazy' => true]) ?>
            <p>Access request tables do not exist yet. Run <code>db/db_migration_access_requests.sql</code> in phpMyAdmin first.</p>
          </div>
        </section>
      <?php else: ?>

        <!-- KPI SUMMARY STRIP -->
        <section class="alert-summary-strip" aria-label="Access request counts">
          <div class="alert-sum-item">
            <div class="alert-sum-num" style="color:var(--brand);">
              <?= icon('ui-clock', 20) ?>
              <?= number_format($counts['pending']) ?>
            </div>
            <div class="alert-sum-lbl">Pending</div>
          </div>
          <div class="alert-sum-divider" aria-hidden="true"></div>
          <div class="alert-sum-item">
            <div class="alert-sum-num" style="color:var(--ok);">
              <?= icon('status-safe', 20) ?>
              <?= number_format($counts['approved']) ?>
            </div>
            <div class="alert-sum-lbl">Approved</div>
          </div>
          <div class="alert-sum-divider" aria-hidden="true"></div>
          <div class="alert-sum-item">
            <div class="alert-sum-num caution">
              <?= icon('status-offline', 20) ?>
              <?= number_format($counts['denied']) ?>
            </div>
            <div class="alert-sum-lbl">Denied</div>
          </div>
          <div class="alert-sum-divider" aria-hidden="true"></div>
          <div class="alert-sum-item">
            <div class="alert-sum-num danger">
              <?= icon('status-danger', 20) ?>
              <?= number_format($counts['blocked']) ?>
            </div>
            <div class="alert-sum-lbl">Blocked</div>
          </div>
        </section>

        <!-- PENDING REQUESTS -->
        <section class="panel" aria-label="Pending access requests">
          <div class="panel-header">
            <div class="panel-title">
              <?= icon('ui-clock', 18) ?>
              Pending Requests
            </div>
            <span class="panel-badge teal"><?= (int)$counts['pending'] ?> waiting</span>
          </div>
          <?php if (!$pendingRows || $pendingRows->num_rows === 0): ?>
            <div class="empty-state">
              <?= icon('status-safe', 72, ['lazy' => true]) ?>
              <p>No pending access requests right now.</p>
            </div>
          <?php else: ?>
            <div class="table-scroll">
              <table class="data-table data-table--cards">
                <thead>
                  <tr>
                    <th>Requester</th>
                    <th>Email</th>
                    <th>Reason</th>
                    <th>Requested</th>
                    <th>Review Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php while ($r = $pendingRows->fetch_assoc()):
                    $rName   = trim((string)$r['name']) !== '' ? (string)$r['name'] : 'Google User';
                    $rEmail  = (string)$r['email'];
                    $rPic    = (string)($r['picture'] ?? '');
                    $hasPic  = $rPic !== '' && filter_var($rPic, FILTER_VALIDATE_URL) && str_starts_with($rPic, 'https://');
                    $rReason = trim((string)$r['reason']) !== '' ? (string)$r['reason'] : '—';
                  ?>
                    <tr>
                      <td data-label="Requester">
                        <div class="req-user-cell">
                          <?php if ($hasPic): ?>
                            <img class="req-user-avatar" src="<?= htmlspecialchars($rPic, ENT_QUOTES, 'UTF-8') ?>" width="28" height="28" alt="" referrerpolicy="no-referrer">
                          <?php else: ?>
                            <?= icon('ui-user', 20) ?>
                          <?php endif; ?>
                          <span><?= htmlspecialchars($rName, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                      </td>
                      <td class="mono" data-label="Email"><?= htmlspecialchars($rEmail, ENT_QUOTES, 'UTF-8') ?></td>
                      <td data-label="Reason"><?= htmlspecialchars($rReason, ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="mono" data-label="Requested"><?= htmlspecialchars((string)$r['requested_at'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td data-label="Review Actions">
                        <div class="req-action-group">
                          <form method="POST" class="req-action-group" data-confirm-approve="<?= htmlspecialchars($rEmail, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="approve">
                            <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                            <label for="role-<?= (int)$r['id'] ?>" class="sr-only">Assigned role for <?= htmlspecialchars($rEmail, ENT_QUOTES, 'UTF-8') ?></label>
                            <select id="role-<?= (int)$r['id'] ?>" name="role" class="req-role-select" aria-label="Role for <?= htmlspecialchars($rEmail, ENT_QUOTES, 'UTF-8') ?>">
                              <option value="viewer" selected>Viewer</option>
                              <option value="admin">Admin</option>
                            </select>
                            <button type="submit" class="btn-primary-sm">Approve</button>
                          </form>
                          <form method="POST" style="display:inline;" data-confirm="Deny access request for <?= htmlspecialchars($rEmail, ENT_QUOTES, 'UTF-8') ?>?">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="deny">
                            <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                            <button type="submit" class="export-btn">Deny</button>
                          </form>
                          <form method="POST" style="display:inline;" data-confirm="Block <?= htmlspecialchars($rEmail, ENT_QUOTES, 'UTF-8') ?> from submitting future access requests?">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="block">
                            <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                            <button type="submit" class="export-btn export-btn--danger">Block</button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endwhile; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

        <!-- REVIEWED HISTORY -->
        <section class="panel" aria-label="Reviewed request history">
          <div class="panel-header">
            <div class="panel-title">
              <?= icon('nav-alerts', 18) ?>
              Reviewed Requests History
            </div>
            <span class="panel-badge teal">Last 100</span>
          </div>
          <?php if (!$historyRows || $historyRows->num_rows === 0): ?>
            <div class="empty-state">
              <?= icon('ui-clock', 64, ['lazy' => true]) ?>
              <p>No reviewed requests yet.</p>
            </div>
          <?php else: ?>
            <div class="table-scroll">
              <table class="data-table data-table--cards">
                <thead>
                  <tr>
                    <th>Requester</th>
                    <th>Email</th>
                    <th>Status</th>
                    <th>Reason</th>
                    <th>Reviewed By</th>
                    <th>Reviewed At</th>
                  </tr>
                </thead>
                <tbody>
                  <?php while ($h = $historyRows->fetch_assoc()):
                    $sb = sg_req_status_badge((string)$h['status']);
                    $revLabel = $h['reviewer_email'] ?: ($h['reviewer_name'] ?: 'Admin');
                  ?>
                    <tr>
                      <td data-label="Requester"><?= htmlspecialchars($h['name'] ?: 'Google User', ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="mono" data-label="Email"><?= htmlspecialchars($h['email'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td data-label="Status">
                        <span class="badge <?= htmlspecialchars($sb['cls'], ENT_QUOTES, 'UTF-8') ?>">
                          <?= icon($sb['icon'], 16) ?>
                          <?= htmlspecialchars($sb['label'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                      </td>
                      <td data-label="Reason"><?= htmlspecialchars(trim((string)$h['reason']) !== '' ? (string)$h['reason'] : '—', ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="mono" data-label="Reviewed By"><?= htmlspecialchars((string)$revLabel, ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="mono" data-label="Reviewed At"><?= htmlspecialchars((string)($h['reviewed_at'] ?: $h['requested_at']), ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                  <?php endwhile; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

        <!-- READ-ONLY ADMIN AUDIT LOG -->
        <section class="panel" aria-label="Administrator audit log">
          <div class="panel-header">
            <div class="panel-title">
              <?= icon('nav-summary', 18) ?>
              Administrator Audit Log
            </div>
            <span class="panel-badge teal">Read-only &middot; Last 100</span>
          </div>
          <?php if (!$auditRows || $auditRows->num_rows === 0): ?>
            <div class="empty-state">
              <?= icon('nav-summary', 64, ['lazy' => true]) ?>
              <p>No administrator actions logged yet.</p>
            </div>
          <?php else: ?>
            <div class="table-scroll">
              <table class="data-table data-table--cards">
                <thead>
                  <tr>
                    <th>Timestamp</th>
                    <th>Actor</th>
                    <th>Action</th>
                    <th>Target Email</th>
                    <th>Details</th>
                    <th>IP</th>
                  </tr>
                </thead>
                <tbody>
                  <?php while ($a = $auditRows->fetch_assoc()):
                    $ab = sg_audit_action_badge((string)$a['action']);
                    $actorDisp = trim((string)$a['actor_email']) !== '' ? (string)$a['actor_email'] : 'Fallback Admin';
                  ?>
                    <tr>
                      <td class="mono" data-label="Timestamp"><?= htmlspecialchars((string)$a['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="mono" data-label="Actor"><?= htmlspecialchars($actorDisp, ENT_QUOTES, 'UTF-8') ?></td>
                      <td data-label="Action">
                        <span class="badge <?= htmlspecialchars($ab['cls'], ENT_QUOTES, 'UTF-8') ?>">
                          <?= icon($ab['icon'], 14) ?>
                          <?= htmlspecialchars(ucwords(str_replace('_', ' ', (string)$a['action'])), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                      </td>
                      <td class="mono" data-label="Target Email"><?= htmlspecialchars((string)$a['target_email'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td data-label="Details"><?= htmlspecialchars($a['details'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="mono" data-label="IP"><?= htmlspecialchars($a['ip'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                  <?php endwhile; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

      <?php endif; ?>

    </main>
  </div>

  <script>
    document.addEventListener('submit', function (e) {
      var f = e.target;
      if (!f || !f.matches('form')) return;
      var approveEmail = f.getAttribute('data-confirm-approve');
      if (approveEmail !== null) {
        var roleVal = (f.role && f.role.value) ? f.role.value : 'viewer';
        if (!confirm('Approve access for ' + approveEmail + ' as ' + roleVal + '?')) {
          e.preventDefault();
        }
        return;
      }
      var msg = f.getAttribute('data-confirm');
      if (msg && !confirm(msg)) {
        e.preventDefault();
      }
    });
  </script>

</body>

</html>
