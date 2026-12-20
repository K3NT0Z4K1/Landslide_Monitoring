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
$sb_user_role_raw = (string)($_SESSION['user_role'] ?? 'admin');
if ($sb_user_role_raw === 'admin' && isset($conn) && $conn instanceof mysqli) {
  $pending_requests = sg_pending_request_count($conn);
}
$sb_user_name = trim((string)($_SESSION['user_name'] ?? ($_SESSION['user_email'] ?? 'Administrator')));
if ($sb_user_name === '') {
  $sb_user_name = 'Administrator';
}
$sb_user_role = $sb_user_role_raw === 'admin' ? 'Administrator' : 'Viewer';
$sb_user_pic  = (string)($_SESSION['user_picture'] ?? '');
$sb_has_pic   = ($sb_user_pic !== '' && strpos($sb_user_pic, 'https://') === 0);
?>
<script>try{if(localStorage.getItem('sg-sidebar-pinned')==='1')document.documentElement.classList.add('sg-sidebar-pinned');}catch(_){}</script>
<div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>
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
    <button type="button" class="sidebar-pin-btn" id="sidebarPinBtn" aria-label="Pin sidebar open" aria-pressed="false" title="Pin sidebar open">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M12 17v5"/>
        <path d="M9 10.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24V16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V7a1 1 0 0 1 1-1 2 2 0 0 0 0-4H8a2 2 0 0 0 0 4 1 1 0 0 1 1 1z"/>
      </svg>
    </button>
  </div>

  <nav class="sidebar-nav" aria-label="Primary navigation">
    <span class="nav-section-label"><span class="nav-section-text">Main</span></span>

    <a href="index.php?node=<?= (int)$node ?>" class="nav-item <?= $active_page === 'dashboard' ? 'active' : '' ?>" title="Dashboard" aria-label="Dashboard" <?= $active_page === 'dashboard' ? 'aria-current="page"' : '' ?>>
      <?= icon('nav-dashboard', 20) ?>
      <span class="nav-label">Dashboard</span>
    </a>
    <a href="map.php" class="nav-item <?= $active_page === 'map' ? 'active' : '' ?>" title="Sensor Map" aria-label="Sensor Map" <?= $active_page === 'map' ? 'aria-current="page"' : '' ?>>
      <?= icon('nav-map', 20) ?>
      <span class="nav-label">Sensor Map</span>
    </a>
    <a href="alerts.php" class="nav-item <?= $active_page === 'alerts' ? 'active' : '' ?>" title="Alert History" aria-label="Alert History<?= $unread_alerts > 0 ? ' (' . (int)$unread_alerts . ' unread alerts)' : '' ?>" <?= $active_page === 'alerts' ? 'aria-current="page"' : '' ?>>
      <?= icon('nav-alerts', 20) ?>
      <span class="nav-label">Alert History</span>
      <?php if ($unread_alerts > 0): ?>
        <span class="nav-alert-count" title="Alerts in last 24 hours"><?= (int)$unread_alerts ?></span>
      <?php endif; ?>
    </a>

    <span class="nav-section-label"><span class="nav-section-text">Tools</span></span>

    <a href="readings_summary.php?node=<?= (int)$node ?>" class="nav-item <?= $active_page === 'summary' ? 'active' : '' ?>" title="Readings Summary" aria-label="Readings Summary" <?= $active_page === 'summary' ? 'aria-current="page"' : '' ?>>
      <?= icon('nav-summary', 20) ?>
      <span class="nav-label">Readings Summary</span>
    </a>
    <a href="risk_levels.php?node=<?= (int)$node ?>" class="nav-item <?= $active_page === 'risk_levels' ? 'active' : '' ?>" title="Risk Levels" aria-label="Risk Levels" <?= $active_page === 'risk_levels' ? 'aria-current="page"' : '' ?>>
      <?= icon('status-safe', 20) ?>
      <span class="nav-label">Risk Levels</span>
    </a>
    <?php if ($sb_user_role_raw === 'admin'): ?>
      <a href="access_requests.php" class="nav-item <?= $active_page === 'access_requests' ? 'active' : '' ?>" title="Access Requests" aria-label="Access Requests<?= $pending_requests > 0 ? ' (' . (int)$pending_requests . ' pending requests)' : '' ?>" <?= $active_page === 'access_requests' ? 'aria-current="page"' : '' ?>>
        <?= icon('ui-clock', 20) ?>
        <span class="nav-label">Access Requests</span>
        <?php if ($pending_requests > 0): ?>
          <span class="nav-alert-count nav-alert-count--brand" title="Pending access requests"><?= (int)$pending_requests ?></span>
        <?php endif; ?>
      </a>
      <a href="users.php" class="nav-item <?= $active_page === 'users' ? 'active' : '' ?>" title="Authorized Users" aria-label="Authorized Users" <?= $active_page === 'users' ? 'aria-current="page"' : '' ?>>
        <?= icon('ui-user', 20) ?>
        <span class="nav-label">Authorized Users</span>
      </a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-user" title="<?= htmlspecialchars($sb_user_name . ' (' . $sb_user_role . ')', ENT_QUOTES, 'UTF-8') ?>">
      <?php if ($sb_has_pic): ?>
        <img class="sidebar-user__avatar" src="<?= htmlspecialchars($sb_user_pic, ENT_QUOTES, 'UTF-8') ?>" alt="" width="28" height="28" referrerpolicy="no-referrer">
      <?php else: ?>
        <span class="sidebar-user__avatar sidebar-user__avatar--fallback" aria-hidden="true">
          <?= icon('ui-user', 16) ?>
        </span>
      <?php endif; ?>
      <div class="sidebar-user__meta">
        <span class="sidebar-user__name"><?= htmlspecialchars($sb_user_name, ENT_QUOTES, 'UTF-8') ?></span>
        <span class="sidebar-user__role"><?= htmlspecialchars($sb_user_role, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </div>
    <a href="../auth/logout.php" class="logout-btn" title="Sign Out" aria-label="Sign Out">
      <?= icon('nav-logout', 20) ?>
      <span class="nav-label">Sign Out</span>
    </a>
  </div>
</aside>
