<?php
/**
 * Shared dashboard helpers: risk-level lookup/enrichment + icon helpers + lightweight queries.
 */
require_once __DIR__ . '/icons.php';

if (!function_exists('sg_risk_config')) {
  function sg_risk_config(): array
  {
    static $cfg = null;
    if ($cfg === null) {
      $cfg = require __DIR__ . '/../config/risk_levels.php';
    }
    return $cfg;
  }
}

if (!function_exists('sg_risk_levels')) {
  function sg_risk_levels(): array
  {
    $cfg = sg_risk_config();
    return $cfg['levels'];
  }
}

if (!function_exists('sg_level_for_status')) {
  /**
   * Map any internal or firmware status string to its canonical Level 1–4 definition.
   */
  function sg_level_for_status(?string $status): array
  {
    $levels = sg_risk_levels();
    $norm = strtoupper(trim((string)$status));

    foreach ($levels as $lvl) {
      if ($lvl['code'] === $norm || in_array($norm, $lvl['firmware_codes'], true)) {
        return $lvl;
      }
    }
    return $levels[1];
  }
}

if (!function_exists('sg_risk_payload_for_js')) {
  /**
   * Payload injected once into pages as window.SLOPEGUARD_RISK_META so JS
   * reads levels, labels, icons, tokens, and thresholds from the single source of truth.
   */
  function sg_risk_payload_for_js(): array
  {
    $cfg = sg_risk_config();
    $byCode = [];
    foreach ($cfg['levels'] as $lvl) {
      $byCode[$lvl['code']] = $lvl;
      foreach ($lvl['firmware_codes'] as $fc) {
        $byCode[$fc] = $lvl;
      }
    }
    return [
      'levels'     => $cfg['levels'],
      'by_code'    => $byCode,
      'offline'    => $cfg['offline'],
      'thresholds' => $cfg['thresholds'],
      'disclaimer' => $cfg['disclaimer_draft'],
    ];
  }
}

if (!function_exists('sg_enrich_risk_row')) {
  /**
   * Additively append risk-level fields to an API row without modifying or removing existing keys.
   */
  function sg_enrich_risk_row(array $row, string $statusField = 'status'): array
  {
    $status = $row[$statusField] ?? 'SAFE';
    $lvl    = sg_level_for_status($status);
    $isOffline = isset($row['status']) && $statusField === 'alert' && strtoupper((string)$row['status']) === 'OFFLINE';

    $row['risk_level']       = $lvl['level'];
    $row['risk_label']       = $lvl['label'];
    $row['risk_short_label'] = $lvl['short_label'];
    $row['risk_badge']       = $lvl['badge_label'];
    $row['risk_icon']        = $isOffline ? sg_risk_config()['offline']['icon'] : $lvl['icon'];
    $row['risk_pin']         = $isOffline ? sg_risk_config()['offline']['pin']  : $lvl['pin'];

    return $row;
  }
}

if (!function_exists('sg_recent_alert_count')) {
  /**
   * Count alert_history events from the last 24 hours using the created_at index
   * instead of scanning the entire table on every page load.
   */
  function sg_recent_alert_count(mysqli $conn): int
  {
    $res = $conn->query("
      SELECT COUNT(*) AS recent_total
      FROM alert_history
      WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
    ");
    if (!$res) return 0;
    $row = $res->fetch_assoc();
    return (int)($row['recent_total'] ?? 0);
  }
}

if (!function_exists('sg_render_risk_meta_script')) {
  /**
   * Output window.SLOPEGUARD_RISK_META and window.SG_ICON_CFG once per page
   * so JS shares both config/risk_levels.php and config/icon_map.php.
   */
  function sg_render_risk_meta_script(string $base = '../'): string
  {
    $json = json_encode(sg_risk_payload_for_js(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return '<script>window.SLOPEGUARD_RISK_META = ' . $json . ';</script>' . "\n  "
      . sg_render_icon_cfg_script($base);
  }
}

if (!function_exists('sg_render_topbar_user')) {
  /**
   * Render admin pending-requests badge (when > 0) + signed-in user's name and avatar chip.
   */
  function sg_render_topbar_user(): string
  {
    $name    = $_SESSION['user_name']    ?? 'Admin';
    $picture = $_SESSION['user_picture'] ?? '';
    $role    = $_SESSION['user_role']    ?? 'admin';

    $reqBadge = '';
    if ($role === 'admin') {
      global $conn;
      if (isset($conn) && $conn instanceof mysqli) {
        require_once __DIR__ . '/access_helper.php';
        $pendingCnt = sg_pending_request_count($conn);
        if ($pendingCnt > 0) {
          $reqBadge = '<a href="access_requests.php" class="topbar-req-badge" aria-label="' . (int)$pendingCnt . ' pending access requests" title="Review pending access requests">'
            . icon('ui-clock', 16)
            . '<span>Requests</span>'
            . '<span class="topbar-req-badge__num">' . (int)$pendingCnt . '</span>'
            . '</a>';
        }
      }
    }

    $safeName = htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8');
    $safeRole = htmlspecialchars(ucfirst((string)$role), ENT_QUOTES, 'UTF-8');

    if ($picture !== '' && filter_var($picture, FILTER_VALIDATE_URL)) {
      $safePic = htmlspecialchars($picture, ENT_QUOTES, 'UTF-8');
      $avatar = '<img class="topbar-user__avatar" src="' . $safePic . '" alt="" referrerpolicy="no-referrer">';
    } else {
      $avatar = '<span class="topbar-user__icon" aria-hidden="true">'
        . icon('ui-user', 18)
        . '</span>';
    }

    return $reqBadge
      . '<div class="topbar-user" title="' . $safeName . ' (' . $safeRole . ')">'
      . $avatar
      . '<span class="topbar-user__name">' . $safeName . '</span>'
      . '</div>';
  }
}

if (!function_exists('sg_status_meta')) {
  /**
   * Backward-compatible UI metadata wrapper sourced directly from config/risk_levels.php.
   */
  function sg_status_meta(?string $status): array
  {
    $lvl = sg_level_for_status($status);
    return [
      'level'       => $lvl['level'],
      'code'        => $lvl['code'],
      'label'       => $lvl['label'],
      'short_label' => $lvl['short_label'],
      'badge_label' => $lvl['badge_label'],
      'cls'         => $lvl['css_class'],
      'card'        => $lvl['card_class'],
      'val'         => $lvl['val_class'],
      'badge'       => $lvl['badge_class'],
      'icon'        => $lvl['icon'],
      'pin'         => $lvl['pin'],
      'msg'         => $lvl['description'],
      'action'      => $lvl['action_draft'],
    ];
  }
}
