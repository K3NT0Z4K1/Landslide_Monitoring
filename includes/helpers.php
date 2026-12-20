<?php
/**
 * Shared dashboard helpers (lightweight queries, status metadata, thresholds).
 */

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

if (!function_exists('sg_status_meta')) {
  function sg_status_meta(string $status): array
  {
    static $map = [
      'DANGER'  => ['cls' => 'danger',  'card' => 'danger-card',  'val' => 'danger',  'badge' => 'danger',  'icon' => 'status-danger',  'msg' => 'Imminent landslide conditions detected. Evacuate at-risk zones immediately.'],
      'WARNING' => ['cls' => 'warning', 'card' => 'warn-card',    'val' => 'warn',    'badge' => 'warning', 'icon' => 'status-warning', 'msg' => 'Elevated soil moisture and rainfall detected. Monitor closely.'],
      'CAUTION' => ['cls' => 'caution', 'card' => 'caution-card', 'val' => 'caution', 'badge' => 'caution', 'icon' => 'status-caution', 'msg' => 'Moderate moisture or rainfall uptick detected. Stay alert.'],
      'SAFE'    => ['cls' => 'normal',  'card' => 'ok-card',      'val' => 'ok',      'badge' => 'normal',  'icon' => 'status-safe',    'msg' => 'All sensor readings are within safe thresholds.'],
    ];
    return $map[$status] ?? $map['SAFE'];
  }
}
