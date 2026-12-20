<?php
require_once "../auth/auth_check.php";
require_once "../config/db.php";
require_once "../includes/helpers.php";

$currentRole = $_SESSION['user_role'] ?? 'admin';
$currentUid  = (int)($_SESSION['user_id'] ?? 0);

if ($currentRole !== 'admin') {
  http_response_code(403);
  die('Forbidden: Administrator role required.');
}

$unread_alerts = sg_recent_alert_count($conn);
$active_page   = 'users';
$csrfToken     = sg_csrf_token();
$notice        = '';
$errorMsg      = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!sg_verify_csrf($_POST['csrf_token'] ?? null)) {
    $errorMsg = 'Invalid security token. Please refresh and try again.';
  } else {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
      $email = strtolower(trim((string)($_POST['email'] ?? '')));
      $name  = trim((string)($_POST['name'] ?? ''));
      $role  = ($_POST['role'] ?? 'viewer') === 'admin' ? 'admin' : 'viewer';

      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = 'Please enter a valid email address.';
      } else {
        $ins = $conn->prepare("INSERT INTO admin_users (email, name, role, is_active) VALUES (?, ?, ?, 1)");
        if ($ins) {
          $ins->bind_param('sss', $email, $name, $role);
          if ($ins->execute()) {
            $notice = "Added {$email} to the allowlist.";
          } else {
            $errorMsg = 'Could not add user (email may already exist).';
          }
        }
      }
    } elseif ($action === 'toggle') {
      $targetId = (int)($_POST['user_id'] ?? 0);
      if ($targetId === $currentUid && $currentUid > 0) {
        $errorMsg = 'You cannot disable your own active account.';
      } elseif ($targetId > 0) {
        $tog = $conn->prepare("UPDATE admin_users SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?");
        $tog->bind_param('i', $targetId);
        $tog->execute();
        $notice = 'Updated user active status.';
      }
    } elseif ($action === 'delete') {
      $targetId = (int)($_POST['user_id'] ?? 0);
      if ($targetId === $currentUid && $currentUid > 0) {
        $errorMsg = 'You cannot delete your own active account.';
      } elseif ($targetId > 0) {
        $del = $conn->prepare("DELETE FROM admin_users WHERE id = ?");
        $del->bind_param('i', $targetId);
        $del->execute();
        $notice = 'Removed user from the allowlist.';
      }
    }
  }
}

$tableExists = $conn->query("SHOW TABLES LIKE 'admin_users'");
$users = ($tableExists && $tableExists->num_rows > 0)
  ? $conn->query("SELECT id, email, name, picture, role, is_active, created_at, last_login FROM admin_users ORDER BY id ASC")
  : null;
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d2a2b">
  <title>Authorized Users — SlopeGuard</title>
  <link rel="icon" href="../favicon.ico" sizes="any">
  <link rel="icon" href="../favicon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="../apple-touch-icon.png">
  <link rel="manifest" href="../site.webmanifest">
  <link rel="preload" href="../assets/css/tokens.css" as="style">
  <link rel="preload" href="../assets/css/style.css" as="style">
  <link rel="stylesheet" href="../assets/css/tokens.css">
  <link rel="stylesheet" href="../assets/css/icons.css">
  <link rel="stylesheet" href="../assets/css/style.css">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
  <script src="../assets/js/theme.js"></script>
  <script src="../assets/js/shell.js" defer></script>
</head>

<body>

  <?php require_once "_sidebar.php"; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="topbar-hamburger" onclick="toggleSidebar()" aria-label="Open navigation menu" aria-expanded="false">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-menu"></use></svg>
        </button>
        <h1>Authorized Users</h1>
        <p>Google Sign-In Allowlist &middot; <?= date('l, F j Y') ?></p>
      </div>
      <div class="topbar-right">
        <div class="topbar-time" aria-label="Current local time">
          <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-clock"></use></svg>
          <span id="clock"><?= date('H:i:s') ?></span>
        </div>
        <button type="button" class="theme-toggle-btn" data-theme-toggle aria-label="Toggle theme">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#action-theme"></use></svg>
        </button>
        <?= sg_render_topbar_user() ?>
      </div>
    </header>

    <main class="page-content">

      <?php if ($notice): ?>
        <div class="alert-banner normal fade-in" role="status">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-safe"></use></svg>
          <span><?= htmlspecialchars($notice) ?></span>
        </div>
      <?php endif; ?>

      <?php if ($errorMsg): ?>
        <div class="alert-banner danger fade-in" role="alert">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-danger"></use></svg>
          <span><?= htmlspecialchars($errorMsg) ?></span>
        </div>
      <?php endif; ?>

      <?php if (!$users): ?>
        <section class="panel">
          <div class="empty-state">
            <svg class="icon icon-xl" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-warning"></use></svg>
            <p>The <code>admin_users</code> table does not exist yet. Run <code>db/db_migration_oauth.sql</code> in phpMyAdmin first.</p>
          </div>
        </section>
      <?php else: ?>
        <section class="panel" aria-label="Add authorized user">
          <div class="panel-header">
            <div class="panel-title">
              <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-user"></use></svg>
              Add Authorized Google Account
            </div>
            <span class="panel-badge teal">Allowlist only</span>
          </div>
          <div class="panel-body">
            <form method="POST" class="user-form-grid">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
              <input type="hidden" name="action" value="add">
              <div class="user-field">
                <label for="addEmail">Google Email</label>
                <input type="email" id="addEmail" name="email" placeholder="responder@gmail.com" required>
              </div>
              <div class="user-field">
                <label for="addName">Display Name</label>
                <input type="text" id="addName" name="name" placeholder="Full Name">
              </div>
              <div class="user-field">
                <label for="addRole">Role</label>
                <select id="addRole" name="role">
                  <option value="admin">Admin</option>
                  <option value="viewer">Viewer</option>
                </select>
              </div>
              <button type="submit" class="btn-primary-sm">Add User</button>
            </form>
          </div>
        </section>

        <section class="panel" aria-label="Allowlist table">
          <div class="panel-header">
            <div class="panel-title">
              <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-user"></use></svg>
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
                <?php while ($u = $users->fetch_assoc()): ?>
                  <tr>
                    <td class="mono" data-label="Email"><?= htmlspecialchars($u['email']) ?></td>
                    <td data-label="Name"><?= htmlspecialchars($u['name'] ?: '—') ?></td>
                    <td data-label="Role"><span class="badge normal"><?= htmlspecialchars(ucfirst($u['role'])) ?></span></td>
                    <td data-label="Status">
                      <?php if ((int)$u['is_active'] === 1): ?>
                        <span class="badge normal">Active</span>
                      <?php else: ?>
                        <span class="badge offline">Disabled</span>
                      <?php endif; ?>
                    </td>
                    <td class="mono" data-label="Last Login"><?= htmlspecialchars($u['last_login'] ?: 'Never') ?></td>
                    <td data-label="Actions">
                      <div style="display:inline-flex;gap:6px;flex-wrap:wrap;">
                        <form method="POST" style="display:inline;">
                          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                          <input type="hidden" name="action" value="toggle">
                          <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                          <button type="submit" class="export-btn" <?= ((int)$u['id'] === $currentUid && $currentUid > 0) ? 'disabled' : '' ?>>
                            <?= (int)$u['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                          </button>
                        </form>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Remove this user from the allowlist?');">
                          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                          <input type="hidden" name="action" value="delete">
                          <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                          <button type="submit" class="export-btn" style="color:var(--danger);" <?= ((int)$u['id'] === $currentUid && $currentUid > 0) ? 'disabled' : '' ?>>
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

</body>

</html>
