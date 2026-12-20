<?php
/**
 * Single Source of Truth for SlopeGuard Icon Assets (Phase 2).
 *
 * Rule:
 *   - $size >= min3d (32px): renders 3D matte icon via <picture> (WebP + PNG fallback)
 *   - $size <  min3d (<32px): renders crisp single-color currentColor SVG from assets/img/icons-flat/
 */
if (!defined('SG_ICON_VERSION')) {
  define('SG_ICON_VERSION', '20261220a');
}

return [
  'version' => SG_ICON_VERSION,
  'min3d'   => 32,
  'icons'   => [
    // Brand marks (3D assets; use logo-mark / logo-mark-light / logo-mark-navy / logo-mark-teal / app-icon / favicon-mark)
    'logo-mark'       => ['3d' => 'brand/logo-mark',       'flat' => null, 'min3d' => 32],
    'logo-mark-light' => ['3d' => 'brand/logo-mark-light', 'flat' => null, 'min3d' => 32],
    'logo-mark-navy'  => ['3d' => 'brand/logo-mark-navy',  'flat' => null, 'min3d' => 32],
    'logo-mark-teal'  => ['3d' => 'brand/logo-mark-teal',  'flat' => null, 'min3d' => 32],
    'app-icon'        => ['3d' => 'brand/app-icon',        'flat' => null, 'min3d' => 32],
    'favicon-mark'    => ['3d' => 'brand/favicon-mark',    'flat' => null, 'min3d' => 32],

    // Navigation (small in sidebar -> flat SVG; >=32 -> 3D)
    'nav-dashboard' => ['3d' => 'icons/nav-dashboard', 'flat' => 'nav-dashboard.svg', 'min3d' => 32],
    'nav-map'       => ['3d' => 'icons/nav-map',       'flat' => 'nav-map.svg',       'min3d' => 32],
    'nav-alerts'    => ['3d' => 'icons/nav-alerts',    'flat' => 'nav-alerts.svg',    'min3d' => 32],
    'nav-summary'   => ['3d' => 'icons/nav-summary',   'flat' => 'nav-summary.svg',   'min3d' => 32],
    'nav-serial'    => ['3d' => 'icons/nav-serial',    'flat' => 'nav-serial.svg',    'min3d' => 32],
    'nav-logout'    => ['3d' => 'icons/nav-logout',    'flat' => 'nav-logout.svg',    'min3d' => 32],

    // Sensors (3D >=32px on stat cards/features; flat <32px on compact headers/tables)
    'sensor-temperature' => ['3d' => 'icons/sensor-temperature', 'flat' => 'sensor-temperature.svg', 'min3d' => 32],
    'sensor-humidity'    => ['3d' => 'icons/sensor-humidity',    'flat' => 'sensor-humidity.svg',    'min3d' => 32],
    'sensor-soil'        => ['3d' => 'icons/sensor-soil',        'flat' => 'sensor-soil.svg',        'min3d' => 32],
    'sensor-rain'        => ['3d' => 'icons/sensor-rain',        'flat' => 'sensor-rain.svg',        'min3d' => 32],
    'sensor-signal'      => ['3d' => 'icons/sensor-signal',      'flat' => 'sensor-signal.svg',      'min3d' => 32],
    'sensor-node'        => ['3d' => 'icons/sensor-node',        'flat' => 'sensor-node.svg',        'min3d' => 32],

    // Status (3D >=32px on banners/risk cards/popups/empty states; flat <32px in badges & table rows)
    'status-safe'    => ['3d' => 'icons/status-safe',    'flat' => 'status-safe.svg',    'min3d' => 32],
    'status-caution' => ['3d' => 'icons/status-caution', 'flat' => 'status-caution.svg', 'min3d' => 32],
    'status-warning' => ['3d' => 'icons/status-warning', 'flat' => 'status-warning.svg', 'min3d' => 32],
    'status-danger'  => ['3d' => 'icons/status-danger',  'flat' => 'status-danger.svg',  'min3d' => 32],
    'status-offline' => ['3d' => 'icons/status-offline', 'flat' => 'status-offline.svg', 'min3d' => 32],
    'status-gateway' => ['3d' => 'icons/status-gateway', 'flat' => 'status-gateway.svg', 'min3d' => 32],

    // Map pins (3D >=32px; flat fallback if ever requested <32)
    'pin-safe'    => ['3d' => 'pins/pin-safe',    'flat' => 'nav-map.svg', 'min3d' => 32],
    'pin-caution' => ['3d' => 'pins/pin-caution', 'flat' => 'nav-map.svg', 'min3d' => 32],
    'pin-warning' => ['3d' => 'pins/pin-warning', 'flat' => 'nav-map.svg', 'min3d' => 32],
    'pin-danger'  => ['3d' => 'pins/pin-danger',  'flat' => 'nav-map.svg', 'min3d' => 32],
    'pin-offline' => ['3d' => 'pins/pin-offline', 'flat' => 'nav-map.svg', 'min3d' => 32],
    'pin-neutral' => ['3d' => 'pins/pin-neutral', 'flat' => 'nav-map.svg', 'min3d' => 32],

    // Actions (small buttons -> flat SVG; >=32 -> 3D)
    'action-pause'    => ['3d' => 'icons/action-pause',    'flat' => 'action-pause.svg',    'min3d' => 32],
    'action-play'     => ['3d' => 'icons/action-play',     'flat' => 'action-play.svg',     'min3d' => 32],
    'action-clear'    => ['3d' => 'icons/action-clear',    'flat' => 'action-clear.svg',    'min3d' => 32],
    'action-download' => ['3d' => 'icons/action-download', 'flat' => 'action-download.svg', 'min3d' => 32],
    'action-export'   => ['3d' => 'icons/action-export',   'flat' => 'action-export.svg',   'min3d' => 32],

    // Utility & Form fields
    'ui-menu'    => ['3d' => 'icons/ui-menu',    'flat' => 'ui-menu.svg',    'min3d' => 32],
    'ui-clock'   => ['3d' => 'icons/ui-clock',   'flat' => 'ui-clock.svg',   'min3d' => 32],
    'ui-refresh' => ['3d' => 'icons/ui-refresh', 'flat' => 'ui-refresh.svg', 'min3d' => 32],
    'ui-sms'     => ['3d' => 'icons/ui-sms',     'flat' => 'ui-sms.svg',     'min3d' => 32],
    'ui-buzzer'  => ['3d' => 'icons/ui-buzzer',  'flat' => 'ui-buzzer.svg',  'min3d' => 32],
    'ui-user'    => ['3d' => 'icons/ui-user',    'flat' => 'ui-user.svg',    'min3d' => 32],
    'ui-lock'    => ['3d' => null,               'flat' => 'ui-lock.svg',    'min3d' => 999],
  ],
];
