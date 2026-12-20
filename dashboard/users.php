<?php
require_once "../auth/auth_check.php";
sg_require_admin();

require_once "../config/db.php";
require_once "../includes/helpers.php";
require_once "../includes/access_helper.php";

$currentUid   = (int)($_SESSION['user_id'] ?? 0);
$currentEmail = (string)($_SESSION['user_email'] ?? '');

$unread_alerts = sg_recent_alert_count($conn);
$active_page   = 'users';
$csrfToken     = sg_csrf_token();
$notice        = '';
$errorMsg      = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!sg_verify_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    $errorMsg = 'Invalid security token. Please refresh and try again.';
  } else {
    $action   = $_POST['action'] ?? '';
    $targetId = (int)($_POST['user_id'] ?? 0);

    if ($action === 'add') {
      $email = strtolower(trim((string)($_POST['email'] ?? '')));
      $name  = sg_sanitize_plain_text((string)($_POST['name'] ?? ''), 120);
      $role  = ($_POST['role'] ?? 'viewer') === 'admin' ? 'admin' : 'viewer';

      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = 'Please enter a valid email address.';
      } else {
        $approvedBy = $currentUid > 0 ? $currentUid : null;
        $ins = $conn->prepare("INSERT INTO admin_users (email, name, role, is_active, approved_by, approved_at) VALUES (?, ?, ?, 1, ?, NOW())");
        if ($ins) {
          $ins->bind_param('sssi', $email, $name, $role, $approvedBy);
          try {
            if ($ins->execute()) {
              $notice = "Added {$email} as {$role}.";
              if (sg_access_tables_ready($conn)) {
                sg_log_admin_audit($conn, $currentUid, $currentEmail, 'add_user', $email, "Added directly with role={$role}");
              }
            } else {
              $errorMsg = 'Could not add user (email may already exist).';
            }
          } catch (Throwable $e) {
            $errorMsg = 'Could not add user (email may already exist).';
          }
        }
      }
    } elseif ($action === 'promote') {
      $res = sg_admin_change_user_role($conn, $targetId, 'admin', $currentUid, $currentEmail);
      if ($res['ok']) $notice = $res['message']; else $errorMsg = $res['message'];
    } elseif ($action === 'demote') {
      $res = sg_admin_change_user_role($conn, $targetId, 'viewer', $currentUid, $currentEmail);
      if ($res['ok']) $notice = $res['message']; else $errorMsg = $res['message'];
    } elseif ($action === 'toggle') {
      $res = sg_admin_toggle_user_active($conn, $targetId, $currentUid, $currentEmail);
      if ($res['ok']) $notice = $res['message']; else $errorMsg = $res['message'];
    } elseif ($action === 'delete') {
      $res = sg_admin_delete_user($conn, $targetId, $currentUid, $currentEmail);
      if ($res['ok']) $notice = $res['message']; else $errorMsg = $res['message'];
    }
  }
}

$tableExists = $conn->query("SHOW TABLES LIKE 'admin_users'");
$hasApprovalCols = false;
if ($tableExists && $tableExists->num_rows > 0) {
  $colChk = $conn->query("SHOW COLUMNS FROM admin_users LIKE 'approved_by'");
  $hasApprovalCols = ($colChk && $colChk->num_rows > 0);
}

$users = null;
if ($tableExists && $tableExists->num_rows > 0) {
  if ($hasApprovalCols) {
    $users = $conn->query("
      SELECT u.id, u.email, u.name, u.picture, u.role, u.is_active, u.created_at, u.last_login,
             u.approved_at, approver.email AS approved_by_email
      FROM admin_users u
      LEFT JOIN admin_users approver ON approver.id = u.approved_by
      ORDER BY u.id ASC
    ");
  } else {
    $users = $conn->query("
      SELECT id, email, name, picture, role, is_active, created_at, last_login,
             NULL AS approved_at, NULL AS approved_by_email
      FROM admin_users
      ORDER BY id ASC
    ");
  }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="light">
  <meta name="theme-color" content="#0e6b6c">
  <title>Authorized Users &middot; SlopeGuard</title>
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
        <h1>Authorized Users</h1>
        <p>Google Sign-In Allowlist &amp; Role Management &middot; <?= date('l, F j Y') ?></p>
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

      <?php if (!$users): ?>
        <section class="panel">
          <div class="empty-state">
            <?= icon('status-warning', 72, ['lazy' => true]) ?>
            <p>The <code>admin_users</code> table does not exist yet. Run <code>db/db_migration_oauth.sql</code> in phpMyAdmin first.</p>
          </div>
        </section>
      <?php else: ?>
        <section class="panel" aria-label="Add authorized user">
          <div class="panel-header">
            <div class="panel-title">
              <?= icon('ui-user', 18) ?>
              Add Authorized Google Account
            </div>
            <span class="panel-badge teal">Allowlist only</span>
          </div>
          <div class="panel-body">
            <form method="POST" class="user-form-grid">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="action" value="add">
              <div class="user-field">
                <label for="addEmail">Google Email</label>
                <input type="email" id="addEmail" name="email" placeholder="responder@gmail.com" required>
              </div>
              <div class="user-field">
                <label for="addName">Display Name</label>
                <input type="text" id="addName" name="name" maxlength="120" placeholder="Full Name">
              </div>
              <div class="user-field">
                <label for="addRole">Role</label>
                <select id="addRole" name="role">
                  <option value="viewer" selected>Viewer</option>
                  <option value="admin">Admin</option>
                </select>
              </div>
              <button type="submit" class="btn-primary-sm">Add User</button>
            </form>
          </div>
        </section>

        <section class="panel" aria-label="Allowlist table">
          <div class="panel-header">
            <div class="panel-title">
              <?= icon('ui-user', 18) ?>
              Pre-Registered Accounts
            </div>
            <span class="panel-badge teal"><?= (int)$users->num_rows ?> accounts</span>
          </div>
          <div class="table-scroll">
            <table class="data-table data-table--cards">
              <thead>
                <tr>
                  <th>Email</th>
                  <th>Name</th>
                  <th>Role</th>
                  <th>Status</th>
                  <th>Last Login</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php while ($u = $users->fetch_assoc()):
                  $uid      = (int)$u['id'];
                  $uEmail   = (string)$u['email'];
                  $isSelf   = ($uid === $currentUid && $currentUid > 0) || ($currentEmail !== '' && strtolower($uEmail) === strtolower($currentEmail));
                  $isAdmin  = $u['role'] === 'admin';
                  $isActive = (int)$u['is_active'] === 1;
                ?>
                  <tr>
                    <td class="mono" data-label="Email"><?= htmlspecialchars($uEmail, ENT_QUOTES, 'UTF-8') ?></td>
                    <td data-label="Name"><?= htmlspecialchars($u['name'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                    <td data-label="Role">
                      <?php if ($isAdmin): ?>
                        <span class="badge brand-role"><?= icon('status-safe', 14) ?> Admin</span>
                      <?php else: ?>
                        <span class="badge neutral"><?= icon('ui-user', 14) ?> Viewer</span>
                      <?php endif; ?>
                    </td>
                    <td data-label="Status">
                      <?php if ($isActive): ?>
                        <span class="badge normal"><?= icon('status-safe', 14) ?> Active</span>
                      <?php else: ?>
                        <span class="badge offline"><?= icon('status-offline', 14) ?> Disabled</span>
                      <?php endif; ?>
                    </td>
                    <td class="mono" data-label="Last Login"><?= htmlspecialchars($u['last_login'] ?: 'Never', ENT_QUOTES, 'UTF-8') ?></td>
                    <td data-label="Actions">
                      <div class="req-action-group">
                        <form method="POST" style="display:inline;" data-confirm="<?= htmlspecialchars(($isAdmin ? 'Demote ' : 'Promote ') . $uEmail . ($isAdmin ? ' to Viewer?' : ' to Admin?'), ENT_QUOTES, 'UTF-8') ?>">
                          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                          <input type="hidden" name="action" value="<?= $isAdmin ? 'demote' : 'promote' ?>">
                          <input type="hidden" name="user_id" value="<?= $uid ?>">
                          <button type="submit" class="export-btn" <?= $isSelf ? 'disabled title="You cannot change your own role"' : '' ?>>
                            <?= $isAdmin ? 'Demote' : 'Promote' ?>
                          </button>
                        </form>
                        <form method="POST" style="display:inline;" data-confirm="<?= htmlspecialchars(($isActive ? 'Disable ' : 'Enable ') . $uEmail . '?', ENT_QUOTES, 'UTF-8') ?>">
                          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                          <input type="hidden" name="action" value="toggle">
                          <input type="hidden" name="user_id" value="<?= $uid ?>">
                          <button type="submit" class="export-btn" <?= $isSelf ? 'disabled title="You cannot disable yourself"' : '' ?>>
                            <?= $isActive ? 'Disable' : 'Enable' ?>
                          </button>
                        </form>
                        <form method="POST" style="display:inline;" data-confirm="<?= htmlspecialchars('Remove ' . $uEmail . ' from the allowlist?', ENT_QUOTES, 'UTF-8') ?>">
                          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                          <input type="hidden" name="action" value="delete">
                          <input type="hidden" name="user_id" value="<?= $uid ?>">
                          <button type="submit" class="export-btn export-btn--danger" <?= $isSelf ? 'disabled title="You cannot remove yourself"' : '' ?>>
                            Remove
                          </button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endwhile; ?>
              </tbody>
            </table>
          </div>
        </section>
      <?php endif; ?>

    </main>
  </div>

  <script>
    document.addEventListener('submit', function (e) {
      var f = e.target;
      if (!f || !f.matches('form')) return;
      var msg = f.getAttribute('data-confirm');
      if (msg && !confirm(msg)) {
        e.preventDefault();
      }
    });
  </script>

</body>

</html>
