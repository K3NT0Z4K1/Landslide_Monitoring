<?php
/**
 * _sidebar.php — shared sidebar include
 * Expects: $node (int), $unread_alerts (int), $active_page (string)
 */
require_once __DIR__ . '/../includes/brand.php';
require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../includes/access_helper.php';

$active_page      = $active_page   ?? 'dashboard';
$node             = $node          ?? 1;
$unread_alerts    = $unread_alerts ?? 0;
$pending_requests = 0;
if (($_SESSION['user_role'] ?? 'admin') === 'admin' && isset($conn) && $conn instanceof mysqli) {
  $pending_requests = sg_pending_request_count($conn);
}
?>
<script>try{if(localStorage.getItem('sg-sidebar-pinned')==='1')document.documentElement.classList.add('sg-sidebar-pinned');}catch(_){}</script>
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="closeSidebar()" aria-hidden="true"></div>
<aside class="sidebar" id="sidebar" aria-label="Sidebar">
  <div class="sidebar-logo">
    <?= render_brand([
      'variant'      => 'horizontal',
      'theme'        => 'dark',
      'base'         => '../',
      'tag'          => 'a',
      'href'         => 'index.php?node=' . (int)$node,
      'show_tagline' => true,
      'class'        => 'sidebar-brand-link',
    ]) ?>
    <button type="button" class="sidebar-collapse-btn" id="sidebarPinBtn" aria-label="Pin sidebar open" aria-pressed="false" title="Pin sidebar open">
      <?= icon('ui-menu', 18) ?>
    </button>
  </div>

  <nav class="sidebar-nav" aria-label="Primary navigation">
    <span class="nav-section-label">Main</span>

    <a href="index.php?node=<?= (int)$node ?>" class="nav-item <?= $active_page === 'dashboard' ? 'active' : '' ?>" title="Dashboard">
      <?= icon('nav-dashboard', 20) ?>
      <span class="nav-label">Dashboard</span>
    </a>
    <a href="map.php" class="nav-item <?= $active_page === 'map' ? 'active' : '' ?>" title="Sensor Map">
      <?= icon('nav-map', 20) ?>
      <span class="nav-label">Sensor Map</span>
    </a>
    <a href="alerts.php" class="nav-item <?= $active_page === 'alerts' ? 'active' : '' ?>" title="Alert History">
      <?= icon('nav-alerts', 20) ?>
      <span class="nav-label">Alert History</span>
      <?php if ($unread_alerts > 0): ?>
        <span class="nav-alert-count" title="Alerts in last 24 hours"><?= (int)$unread_alerts ?></span>
      <?php endif; ?>
    </a>

    <span class="nav-section-label">Tools</span>

    <a href="readings_summary.php?node=<?= (int)$node ?>" class="nav-item <?= $active_page === 'summary' ? 'active' : '' ?>" title="Readings Summary">
      <?= icon('nav-summary', 20) ?>
      <span class="nav-label">Readings Summary</span>
    </a>
    <a href="risk_levels.php?node=<?= (int)$node ?>" class="nav-item <?= $active_page === 'risk_levels' ? 'active' : '' ?>" title="Risk Levels">
      <?= icon('status-safe', 20) ?>
      <span class="nav-label">Risk Levels</span>
    </a>
    <?php if (($_SESSION['user_role'] ?? 'admin') === 'admin'): ?>
      <a href="access_requests.php" class="nav-item <?= $active_page === 'access_requests' ? 'active' : '' ?>" title="Access Requests">
        <?= icon('ui-clock', 20) ?>
        <span class="nav-label">Access Requests</span>
        <?php if ($pending_requests > 0): ?>
          <span class="nav-alert-count nav-alert-count--brand" title="Pending access requests"><?= (int)$pending_requests ?></span>
        <?php endif; ?>
      </a>
      <a href="users.php" class="nav-item <?= $active_page === 'users' ? 'active' : '' ?>" title="Authorized Users">
        <?= icon('ui-user', 20) ?>
        <span class="nav-label">Authorized Users</span>
      </a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <a href="../auth/logout.php" class="logout-btn" title="Sign Out">
      <?= icon('nav-logout', 20) ?>
      <span class="nav-label">Sign Out</span>
    </a>
  </div>
</aside>
