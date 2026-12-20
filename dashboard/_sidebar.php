<?php
/**
 * _sidebar.php — shared sidebar include
 * Expects: $node (int), $unread_alerts (int), $active_page (string)
 */
require_once __DIR__ . '/../includes/brand.php';

$active_page   = $active_page   ?? 'dashboard';
$node          = $node          ?? 1;
$unread_alerts = $unread_alerts ?? 0;
?>
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="closeSidebar()" aria-hidden="true"></div>
<aside class="sidebar" id="sidebar" aria-label="Sidebar">
  <div class="sidebar-logo">
    <?= render_brand([
      'variant'      => 'horizontal',
      'theme'        => 'light',
      'base'         => '../',
      'tag'          => 'a',
      'href'         => 'index.php?node=' . (int)$node,
      'show_tagline' => true,
      'class'        => 'sidebar-brand-link',
    ]) ?>
    <button type="button" class="sidebar-collapse-btn" id="sidebarCollapseBtn" aria-label="Collapse sidebar" aria-expanded="true" title="Toggle compact sidebar">
      <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-menu"></use></svg>
    </button>
  </div>

  <nav class="sidebar-nav" aria-label="Primary navigation">
    <span class="nav-section-label">Main</span>

    <a href="index.php?node=<?= (int)$node ?>" class="nav-item <?= $active_page === 'dashboard' ? 'active' : '' ?>" title="Dashboard">
      <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-dashboard"></use></svg>
      <span class="nav-label">Dashboard</span>
    </a>
    <a href="map.php" class="nav-item <?= $active_page === 'map' ? 'active' : '' ?>" title="Sensor Map">
      <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-map"></use></svg>
      <span class="nav-label">Sensor Map</span>
    </a>
    <a href="alerts.php" class="nav-item <?= $active_page === 'alerts' ? 'active' : '' ?>" title="Alert History">
      <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-alerts"></use></svg>
      <span class="nav-label">Alert History</span>
      <?php if ($unread_alerts > 0): ?>
        <span class="nav-alert-count" title="Alerts in last 24 hours"><?= (int)$unread_alerts ?></span>
      <?php endif; ?>
    </a>

    <span class="nav-section-label">Tools</span>

    <a href="readings_summary.php?node=<?= (int)$node ?>" class="nav-item <?= $active_page === 'summary' ? 'active' : '' ?>" title="Readings Summary">
      <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-summary"></use></svg>
      <span class="nav-label">Readings Summary</span>
    </a>
    <a href="risk_levels.php?node=<?= (int)$node ?>" class="nav-item <?= $active_page === 'risk_levels' ? 'active' : '' ?>" title="Risk Levels">
      <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-safe"></use></svg>
      <span class="nav-label">Risk Levels</span>
    </a>
    <?php if (($_SESSION['user_role'] ?? 'admin') === 'admin'): ?>
      <a href="users.php" class="nav-item <?= $active_page === 'users' ? 'active' : '' ?>" title="Authorized Users">
        <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-user"></use></svg>
        <span class="nav-label">Authorized Users</span>
      </a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <a href="../auth/logout.php" class="logout-btn" title="Sign Out">
      <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-logout"></use></svg>
      <span class="nav-label">Sign Out</span>
    </a>
  </div>
</aside>
