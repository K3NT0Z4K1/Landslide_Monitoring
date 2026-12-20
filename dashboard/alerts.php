<?php
require_once "../auth/auth_check.php";
require_once "../config/db.php";
require_once "../includes/helpers.php";

$node = isset($_GET['node']) ? (int)$_GET['node'] : 1;
if ($node < 1 || $node > 3) $node = 1;

/* Alert counts for KPI strip */
$counts = $conn->query("
  SELECT
    COUNT(*) AS total,
    SUM(status = 'DANGER')  AS danger_count,
    SUM(status = 'WARNING') AS warning_count,
    SUM(status = 'CAUTION') AS caution_count
  FROM alert_history
")->fetch_assoc();

/* Full alert history */
$alertHistory = $conn->query("
  SELECT ah.*, n.node_name
  FROM alert_history ah
  LEFT JOIN sensor_nodes n ON n.id = ah.node_id
  ORDER BY ah.created_at DESC
  LIMIT 200
");

$unread_alerts = sg_recent_alert_count($conn);
$active_page   = 'alerts';
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d2a2b">
  <title>Alert History — SlopeGuard</title>
  <link rel="icon" href="../favicon.ico" sizes="any">
  <link rel="icon" href="../favicon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="../apple-touch-icon.png">
  <link rel="manifest" href="../site.webmanifest">
  <link rel="preload" href="../assets/css/tokens.css" as="style">
  <link rel="preload" href="../assets/css/style.css" as="style">
  <link rel="preload" href="../assets/img/icons/sprite.svg" as="image" type="image/svg+xml">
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
        <h1>Alert History</h1>
        <p>All recorded caution, warning, and danger events &middot; <?= date('l, F j Y') ?></p>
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

      <!-- SUMMARY STRIP -->
      <section class="alert-summary-strip" aria-label="Alert totals summary">
        <div class="alert-sum-item">
          <div class="alert-sum-num"><?= number_format($counts['total'] ?? 0) ?></div>
          <div class="alert-sum-lbl">Total Alerts</div>
        </div>
        <div class="alert-sum-divider" aria-hidden="true"></div>
        <div class="alert-sum-item">
          <div class="alert-sum-num caution">
            <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-caution"></use></svg>
            <?= number_format($counts['caution_count'] ?? 0) ?>
          </div>
          <div class="alert-sum-lbl">Level 2 &middot; Moderate</div>
        </div>
        <div class="alert-sum-divider" aria-hidden="true"></div>
        <div class="alert-sum-item">
          <div class="alert-sum-num warn">
            <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-warning"></use></svg>
            <?= number_format($counts['warning_count'] ?? 0) ?>
          </div>
          <div class="alert-sum-lbl">Level 3 &middot; High</div>
        </div>
        <div class="alert-sum-divider" aria-hidden="true"></div>
        <div class="alert-sum-item">
          <div class="alert-sum-num danger">
            <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-danger"></use></svg>
            <?= number_format($counts['danger_count'] ?? 0) ?>
          </div>
          <div class="alert-sum-lbl">Level 4 &middot; Severe</div>
        </div>
      </section>

      <!-- ALERT TABLE -->
      <section class="panel" aria-label="Alert events table">
        <div class="panel-header">
          <div class="panel-title">
            <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-alerts"></use></svg>
            All Alert Events
          </div>
          <span class="panel-badge teal">Last 200 entries</span>
        </div>
        <?php if ($alertHistory->num_rows === 0): ?>
          <div class="empty-state">
            <svg class="icon icon-xl" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-safe"></use></svg>
            <p>No alerts recorded yet &mdash; all readings have been safe.</p>
          </div>
        <?php else: ?>
          <div class="table-scroll">
          <table class="data-table data-table--cards">
            <thead>
              <tr>
                <th>Date &amp; Time</th>
                <th>Node</th>
                <th>Soil (%)</th>
                <th>Rainfall (mm)</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php while ($row = $alertHistory->fetch_assoc()):
                $s  = $row['status'];
                $sm = sg_status_meta($s);
              ?>
                <tr>
                  <td class="mono" data-label="Date &amp; Time"><?= htmlspecialchars($row['created_at']) ?></td>
                  <td data-label="Node"><?= htmlspecialchars($row['node_name'] ?? 'Node ' . $row['node_id']) ?></td>
                  <td data-label="Soil (%)"><?= htmlspecialchars($row['soil_moisture']) ?></td>
                  <td data-label="Rainfall (mm)"><?= htmlspecialchars($row['rainfall']) ?></td>
                  <td data-label="Status">
                    <span class="badge <?= $sm['badge'] ?>" title="Internal code: <?= htmlspecialchars($s) ?>">
                      <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#<?= $sm['icon'] ?>"></use></svg>
                      <?= htmlspecialchars($sm['badge_label']) ?>
                    </span>
                  </td>
                </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
          </div>
        <?php endif; ?>
      </section>

    </main>
  </div>

</body>

</html>
