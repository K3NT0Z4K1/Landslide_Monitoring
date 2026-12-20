<?php
require_once "../auth/auth_check.php";
require_once "../config/db.php";
require_once "../includes/helpers.php";

$node = isset($_GET['node']) ? (int)$_GET['node'] : 1;
if ($node < 1 || $node > 3) $node = 1;

$unread_alerts = sg_recent_alert_count($conn);
$riskCfg       = sg_risk_config();
$levels        = $riskCfg['levels'];
$thresholds    = $riskCfg['thresholds'];
$disclaimer    = $riskCfg['disclaimer_draft'];
$active_page   = 'risk_levels';
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d2a2b">
  <title>Risk Levels — SlopeGuard</title>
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
        <h1>Risk-Based Classification</h1>
        <p>4-Level Landslide Risk Reference &amp; Sensor Thresholds &middot; <?= date('l, F j Y') ?></p>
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

      <!-- 4-CARD CLASSIFICATION SLIDE GRID -->
      <section aria-label="Four-level risk classification cards">
        <div class="risk-levels-grid">
          <?php foreach ($levels as $lvl): ?>
            <article class="risk-level-card <?= htmlspecialchars($lvl['card_class']) ?>">
              <div class="risk-level-head">
                <div class="risk-level-num" aria-hidden="true"><?= (int)$lvl['level'] ?></div>
                <div class="risk-level-titles">
                  <div class="risk-level-kicker">Level <?= (int)$lvl['level'] ?> &middot; <?= htmlspecialchars($lvl['code']) ?></div>
                  <h2 class="risk-level-name"><?= htmlspecialchars($lvl['label']) ?></h2>
                </div>
                <svg class="icon icon-lg" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#<?= htmlspecialchars($lvl['icon']) ?>"></use></svg>
              </div>

              <p class="risk-level-desc"><?= htmlspecialchars($lvl['description']) ?></p>

              <div class="risk-level-box">
                <strong>Sensor &amp; Landslide Example (Draft)</strong>
                <?= htmlspecialchars($lvl['example_draft']) ?>
              </div>

              <div class="risk-level-box">
                <strong>Recommended Action (Draft)</strong>
                <?= htmlspecialchars($lvl['action_draft']) ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </section>

      <!-- EXACT FIRMWARE THRESHOLD MATRIX -->
      <section class="panel" aria-label="Sensor threshold matrix">
        <div class="panel-header">
          <div class="panel-title">
            <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-signal"></use></svg>
            Firmware Trigger Rules (Sensor_Nodes_1–3.ino)
          </div>
          <span class="panel-badge teal">Derived directly from node logic</span>
        </div>
        <div class="table-scroll">
          <table class="data-table data-table--cards">
            <thead>
              <tr>
                <th>Risk Level</th>
                <th>Dashboard Code</th>
                <th>Firmware Code</th>
                <th>Soil Moisture (%)</th>
                <th>Rainfall (mm/hr)</th>
                <th>Trigger Condition</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($levels as $num => $lvl):
                $soilCell = match ($num) {
                  1 => '&lt; ' . $thresholds['soil']['caution'] . '%',
                  2 => '&ge; ' . $thresholds['soil']['caution'] . '%',
                  3 => '&ge; ' . $thresholds['soil']['warning'] . '% (or &ge; ' . $thresholds['soil']['danger'] . '% alone)',
                  4 => '&ge; ' . $thresholds['soil']['danger'] . '%',
                };
                $rainCell = match ($num) {
                  1 => '&lt; ' . $thresholds['rain']['caution'] . ' mm/hr',
                  2 => '&ge; ' . $thresholds['rain']['caution'] . ' mm/hr',
                  3 => '&ge; ' . $thresholds['rain']['warning'] . ' mm/hr (or &ge; ' . $thresholds['rain']['danger'] . ' mm/hr alone)',
                  4 => '&ge; ' . $thresholds['rain']['warning'] . ' mm/hr',
                };
              ?>
                <tr>
                  <td data-label="Risk Level">
                    <span class="badge <?= htmlspecialchars($lvl['badge_class']) ?>">
                      <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#<?= htmlspecialchars($lvl['icon']) ?>"></use></svg>
                      <?= htmlspecialchars($lvl['badge_label']) ?>
                    </span>
                  </td>
                  <td class="mono" data-label="Dashboard Code"><?= htmlspecialchars($lvl['code']) ?></td>
                  <td class="mono" data-label="Firmware Code"><?= htmlspecialchars($lvl['firmware_codes'][0]) ?></td>
                  <td class="mono" data-label="Soil Moisture"><?= $soilCell ?></td>
                  <td class="mono" data-label="Rainfall"><?= $rainCell ?></td>
                  <td data-label="Trigger Condition"><?= htmlspecialchars($thresholds['rules_summary'][$num]) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- FOOTER DISCLAIMER -->
      <aside class="disclaimer-banner" aria-label="Official assessment disclaimer">
        <span><?= htmlspecialchars($disclaimer) ?></span>
        <span class="draft-tag">Draft &mdash; Verify Wording</span>
      </aside>

    </main>
  </div>

</body>

</html>
