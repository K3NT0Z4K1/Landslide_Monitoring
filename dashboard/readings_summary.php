<?php
require_once "../auth/auth_check.php";
require_once "../config/db.php";
require_once "../includes/helpers.php";

$node = isset($_GET['node']) ? (int)$_GET['node'] : 1;
if ($node < 1 || $node > 3) $node = 1;

$unread_alerts = sg_recent_alert_count($conn);

/* Per-node reading stats */
$statsStmt = $conn->prepare("
  SELECT
    COUNT(*)                         AS total,
    SUM(status = 'SAFE')             AS safe_count,
    SUM(status = 'CAUTION')          AS caution_count,
    SUM(status = 'WARNING')          AS warn_count,
    SUM(status = 'DANGER')           AS danger_count,
    ROUND(AVG(temperature), 2)       AS avg_temp,
    ROUND(AVG(humidity), 2)          AS avg_hum,
    ROUND(AVG(soil_moisture), 2)     AS avg_soil,
    ROUND(AVG(rainfall), 2)          AS avg_rain,
    MIN(created_at)                  AS first_reading,
    MAX(created_at)                  AS last_reading
  FROM sensor_readings
  WHERE node_id = ?
");
$statsStmt->bind_param("i", $node);
$statsStmt->execute();
$stats = $statsStmt->get_result()->fetch_assoc();

/* Last 100 readings for run-length digest */
$runStmt = $conn->prepare("
  SELECT status, created_at
  FROM sensor_readings
  WHERE node_id = ?
  ORDER BY created_at DESC, id DESC
  LIMIT 100
");
$runStmt->bind_param("i", $node);
$runStmt->execute();
$runRows = $runStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$runs = [];
foreach ($runRows as $r) {
  $s = $r['status'];
  $t = $r['created_at'];
  if (empty($runs) || $runs[count($runs) - 1]['status'] !== $s) {
    $runs[] = ['status' => $s, 'count' => 1, 'start' => $t, 'end' => $t];
  } else {
    $runs[count($runs) - 1]['count']++;
    $runs[count($runs) - 1]['end'] = $t;
  }
}

/* Hourly breakdown — last 12 hours */
$hourlyStmt = $conn->prepare("
  SELECT
    DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS hour_slot,
    COUNT(*)                     AS total,
    SUM(status = 'SAFE')         AS safe_c,
    SUM(status = 'CAUTION')      AS caution_c,
    SUM(status = 'WARNING')      AS warn_c,
    SUM(status = 'DANGER')       AS danger_c
  FROM sensor_readings
  WHERE node_id = ?
    AND created_at >= DATE_SUB(NOW(), INTERVAL 12 HOUR)
  GROUP BY hour_slot
  ORDER BY hour_slot DESC
  LIMIT 12
");
$hourlyStmt->bind_param("i", $node);
$hourlyStmt->execute();
$hourly = $hourlyStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$node_labels = [1 => "Node 1 — Lower Slope A", 2 => "Node 2 — Lower Slope B", 3 => "Node 3 — Lower Slope C"];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d2a2b">
  <title>Readings Summary — SlopeGuard</title>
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

  <?php $active_page = 'summary';
  require_once "_sidebar.php"; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="topbar-hamburger" onclick="toggleSidebar()" aria-label="Open navigation menu" aria-expanded="false">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-menu"></use></svg>
        </button>
        <h1>Readings Summary</h1>
        <p><?= $node_labels[$node] ?> &middot; <?= date('l, F j Y') ?></p>
      </div>
      <div class="topbar-right">
        <div class="topbar-time" aria-label="Current local time">
          <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-clock"></use></svg>
          <span id="clock"><?= date('H:i:s') ?></span>
        </div>
        <form method="GET" class="node-select-wrap">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-node"></use></svg>
          <label for="nodeSelect" class="sr-only">Select sensor node</label>
          <select id="nodeSelect" name="node" onchange="this.form.submit()">
            <option value="1" <?= $node == 1 ? 'selected' : '' ?>>Node 1</option>
            <option value="2" <?= $node == 2 ? 'selected' : '' ?>>Node 2</option>
            <option value="3" <?= $node == 3 ? 'selected' : '' ?>>Node 3</option>
          </select>
        </form>
        <button type="button" class="theme-toggle-btn" data-theme-toggle aria-label="Toggle theme">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#action-theme"></use></svg>
        </button>
        <?= sg_render_topbar_user() ?>
      </div>
    </header>

    <main class="page-content">

      <!-- OVERVIEW STAT CARDS -->
      <section class="stat-grid" aria-label="All-time status totals">
        <div class="stat-card">
          <div class="stat-label">
            <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-summary"></use></svg>
            Total Readings
          </div>
          <div class="stat-value"><?= number_format($stats['total'] ?? 0) ?></div>
          <div class="stat-unit">All-time entries</div>
        </div>
        <div class="stat-card ok-card">
          <div class="stat-label">
            <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-safe"></use></svg>
            Level 1 &middot; Low
          </div>
          <div class="stat-value ok"><?= number_format($stats['safe_count'] ?? 0) ?></div>
          <div class="stat-unit">
            <?= ($stats['total'] > 0 ? round(($stats['safe_count'] / $stats['total']) * 100) : 0) ?>% of all readings
          </div>
        </div>
        <div class="stat-card caution-card">
          <div class="stat-label">
            <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-caution"></use></svg>
            Level 2 &middot; Moderate
          </div>
          <div class="stat-value caution"><?= number_format($stats['caution_count'] ?? 0) ?></div>
          <div class="stat-unit">
            <?= ($stats['total'] > 0 ? round(($stats['caution_count'] / $stats['total']) * 100) : 0) ?>% of all readings
          </div>
        </div>
        <div class="stat-card warn-card">
          <div class="stat-label">
            <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-warning"></use></svg>
            Level 3 &middot; High
          </div>
          <div class="stat-value warn"><?= number_format($stats['warn_count'] ?? 0) ?></div>
          <div class="stat-unit">
            <?= ($stats['total'] > 0 ? round(($stats['warn_count'] / $stats['total']) * 100) : 0) ?>% of all readings
          </div>
        </div>
        <div class="stat-card danger-card">
          <div class="stat-label">
            <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-danger"></use></svg>
            Level 4 &middot; Severe
          </div>
          <div class="stat-value danger"><?= number_format($stats['danger_count'] ?? 0) ?></div>
          <div class="stat-unit">
            <?= ($stats['total'] > 0 ? round(($stats['danger_count'] / $stats['total']) * 100) : 0) ?>% of all readings
          </div>
        </div>
      </section>

      <!-- AVERAGES ROW -->
      <section class="panel" aria-label="Sensor averages">
        <div class="panel-header">
          <div class="panel-title">
            <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-summary"></use></svg>
            Sensor Averages — All Time
          </div>
          <span class="panel-badge teal"><?= $node_labels[$node] ?></span>
        </div>
        <div class="summary-averages-grid">
          <div class="avg-item">
            <svg class="icon icon-lg" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-temperature"></use></svg>
            <div class="avg-val"><?= $stats['avg_temp'] ?? '--' ?>°C</div>
            <div class="avg-lbl">Avg Temperature</div>
          </div>
          <div class="avg-item">
            <svg class="icon icon-lg" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-humidity"></use></svg>
            <div class="avg-val"><?= $stats['avg_hum'] ?? '--' ?>%</div>
            <div class="avg-lbl">Avg Humidity</div>
          </div>
          <div class="avg-item">
            <svg class="icon icon-lg" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-soil"></use></svg>
            <div class="avg-val"><?= $stats['avg_soil'] ?? '--' ?>%</div>
            <div class="avg-lbl">Avg Soil Moisture</div>
          </div>
          <div class="avg-item">
            <svg class="icon icon-lg" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-rain"></use></svg>
            <div class="avg-val"><?= $stats['avg_rain'] ?? '--' ?> mm</div>
            <div class="avg-lbl">Avg Rainfall</div>
          </div>
          <div class="avg-item">
            <svg class="icon icon-lg" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-clock"></use></svg>
            <div class="avg-val avg-val--date mono"><?= $stats['first_reading'] ? date('M d, H:i', strtotime($stats['first_reading'])) : '--' ?></div>
            <div class="avg-lbl">First Reading</div>
          </div>
          <div class="avg-item">
            <svg class="icon icon-lg" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-clock"></use></svg>
            <div class="avg-val avg-val--date mono"><?= $stats['last_reading'] ? date('M d, H:i', strtotime($stats['last_reading'])) : '--' ?></div>
            <div class="avg-lbl">Last Reading</div>
          </div>
        </div>
      </section>

      <!-- STATUS RUN DIGEST -->
      <section class="panel" aria-label="Status run digest">
        <div class="panel-header">
          <div class="panel-title">
            <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-summary"></use></svg>
            Status Run Digest
          </div>
          <span class="panel-badge teal">Last 100 readings</span>
        </div>
        <div class="table-scroll">
          <?php if (empty($runs)): ?>
            <div class="empty-state">
              <svg class="icon icon-xl" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-summary"></use></svg>
              <p>No readings recorded yet.</p>
            </div>
          <?php else: ?>
            <table class="data-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Status</th>
                  <th>Readings</th>
                  <th>From</th>
                  <th>To</th>
                  <th>Duration</th>
                  <th>Description</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($runs as $i => $run):
                  $st    = $run['status'];
                  $sm    = sg_status_meta($st);
                  $tFrom = date('H:i:s', strtotime($run['end']));
                  $tTo   = date('H:i:s', strtotime($run['start']));
                  $diffSec = abs(strtotime($run['end']) - strtotime($run['start']));
                  $durStr  = $diffSec < 60 ? $diffSec . 's' : floor($diffSec / 60) . 'm ' . ($diffSec % 60) . 's';
                ?>
                  <tr>
                    <td class="mono"><?= $i + 1 ?></td>
                    <td>
                      <span class="badge <?= $sm['badge'] ?>" title="Internal code: <?= htmlspecialchars($st) ?>">
                        <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#<?= $sm['icon'] ?>"></use></svg>
                        <?= htmlspecialchars($sm['badge_label']) ?>
                      </span>
                    </td>
                    <td class="mono"><?= $run['count'] ?></td>
                    <td class="mono"><?= $tFrom ?></td>
                    <td class="mono"><?= $tTo ?></td>
                    <td class="mono"><?= $run['count'] > 1 ? $durStr : '—' ?></td>
                    <td><?= htmlspecialchars($sm['msg']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </section>

      <!-- HOURLY BREAKDOWN -->
      <section class="panel" aria-label="Hourly breakdown">
        <div class="panel-header">
          <div class="panel-title">
            <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-clock"></use></svg>
            Hourly Breakdown
          </div>
          <span class="panel-badge teal">Last 12 hours</span>
        </div>
        <?php if (empty($hourly)): ?>
          <div class="empty-state">
            <svg class="icon icon-xl" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-clock"></use></svg>
            <p>No data in the last 12 hours.</p>
          </div>
        <?php else: ?>
          <div class="table-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th>Hour</th>
                <th>Total</th>
                <th><span class="badge normal">L1 Low</span></th>
                <th><span class="badge caution">L2 Mod</span></th>
                <th><span class="badge warning">L3 High</span></th>
                <th><span class="badge danger">L4 Sev</span></th>
                <th>Breakdown</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($hourly as $h):
                $total   = max($h['total'], 1);
                $safePct = round(($h['safe_c'] / $total) * 100);
                $cautPct = round((($h['caution_c'] ?? 0) / $total) * 100);
                $warnPct = round(($h['warn_c'] / $total) * 100);
                $dangPct = round(($h['danger_c'] / $total) * 100);
              ?>
                <tr>
                  <td class="mono"><?= date('H:00', strtotime($h['hour_slot'])) ?></td>
                  <td class="mono"><?= $h['total'] ?></td>
                  <td class="mono" style="color:var(--ok)"><?= $h['safe_c'] ?></td>
                  <td class="mono" style="color:var(--caution)"><?= $h['caution_c'] ?? 0 ?></td>
                  <td class="mono" style="color:var(--warn)"><?= $h['warn_c'] ?></td>
                  <td class="mono" style="color:var(--danger)"><?= $h['danger_c'] ?></td>
                  <td>
                    <div class="hour-bar">
                      <?php if ($safePct > 0): ?>
                        <div class="hour-bar-seg safe" style="width:<?= $safePct ?>%" title="Safe: <?= $safePct ?>%"></div>
                      <?php endif; ?>
                      <?php if ($cautPct > 0): ?>
                        <div class="hour-bar-seg caut" style="width:<?= $cautPct ?>%" title="Caution: <?= $cautPct ?>%"></div>
                      <?php endif; ?>
                      <?php if ($warnPct > 0): ?>
                        <div class="hour-bar-seg warn" style="width:<?= $warnPct ?>%" title="Warning: <?= $warnPct ?>%"></div>
                      <?php endif; ?>
                      <?php if ($dangPct > 0): ?>
                        <div class="hour-bar-seg dang" style="width:<?= $dangPct ?>%" title="Danger: <?= $dangPct ?>%"></div>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>
        <?php endif; ?>
      </section>

    </main>
  </div>

</body>

</html>
