<?php
require_once "../auth/auth_check.php";
require_once "../config/db.php";
require_once "../includes/helpers.php";

$node = isset($_GET['node']) ? (int)$_GET['node'] : 1;
if ($node < 1 || $node > 3) $node = 1;

$unread_alerts = sg_recent_alert_count($conn);
$active_page   = 'map';
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d2a2b">
  <title>Sensor Map — SlopeGuard</title>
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
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
  <script src="../assets/js/theme.js"></script>
  <?= sg_render_risk_meta_script() ?>
  <script src="../assets/js/shell.js" defer></script>
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" defer></script>
  <script src="../assets/js/map.js" defer></script>
</head>

<body>

  <?php require_once "_sidebar.php"; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="topbar-hamburger" onclick="toggleSidebar()" aria-label="Open navigation menu" aria-expanded="false">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-menu"></use></svg>
        </button>
        <h1>Sensor Map</h1>
        <p>Real-time node locations &middot; <?= date('l, F j Y') ?></p>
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

    <main id="map" aria-label="Interactive geospatial sensor map"></main>
  </div>

</body>

</html>
