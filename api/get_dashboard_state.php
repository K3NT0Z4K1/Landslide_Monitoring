<?php
/**
 * get_dashboard_state.php
 * -----------------------
 * Unified lightweight polling endpoint for dashboard/index.php.
 * Replaces 3 separate polling requests (get_latest, get_history, get_serial_log)
 * while keeping those individual endpoints intact.
 *
 * Query params:
 *   node          (int) 1..3 (default 1)
 *   after_id      (int) return serial_rows with id > after_id (0 = initial 20 rows)
 *   history_limit (int) number of history rows for charts/table (default 20, max 50)
 */

define('SG_API_AUTH', true);
require_once "../auth/auth_check.php";
require_once "../config/db.php";
require_once "../includes/helpers.php";
header("Content-Type: application/json");
header("Cache-Control: no-store");

$node         = isset($_GET['node'])          ? (int)$_GET['node']          : 1;
$afterId      = isset($_GET['after_id'])      ? (int)$_GET['after_id']      : 0;
$historyLimit = isset($_GET['history_limit']) ? min(max((int)$_GET['history_limit'], 1), 50) : 20;

if ($node < 1 || $node > 3) {
  http_response_code(400);
  echo json_encode(["error" => "Invalid node"]);
  exit;
}

/* 1. Latest reading */
$stmtLatest = $conn->prepare("
  SELECT id, node_id, temperature, humidity, soil_moisture, rainfall, status, created_at
  FROM sensor_readings
  WHERE node_id = ?
  ORDER BY created_at DESC, id DESC
  LIMIT 1
");
$stmtLatest->bind_param("i", $node);
$stmtLatest->execute();
$latest = $stmtLatest->get_result()->fetch_assoc();
if ($latest) {
  $latest = sg_enrich_risk_row($latest, 'status');
}

/* 2. History (oldest -> newest) */
$stmtHist = $conn->prepare("
  SELECT
    id,
    temperature,
    humidity,
    soil_moisture,
    rainfall,
    status,
    DATE_FORMAT(created_at, '%H:%i:%s') AS time,
    created_at AS datetime
  FROM sensor_readings
  WHERE node_id = ?
  ORDER BY created_at DESC, id DESC
  LIMIT ?
");
$stmtHist->bind_param("ii", $node, $historyLimit);
$stmtHist->execute();
$histRows = $stmtHist->get_result()->fetch_all(MYSQLI_ASSOC);
$history = array_map(fn($r) => sg_enrich_risk_row($r, 'status'), array_reverse($histRows));

/* 3. Serial rows (oldest -> newest, incremental when after_id > 0) */
if ($afterId > 0) {
  $stmtSer = $conn->prepare("
    SELECT
      id, node_id, temperature, humidity, soil_moisture, rainfall,
      status, rssi, raw_packet, DATE_FORMAT(created_at, '%H:%i:%s') AS time
    FROM sensor_readings
    WHERE node_id = ? AND id > ?
    ORDER BY id ASC
    LIMIT 20
  ");
  $stmtSer->bind_param("ii", $node, $afterId);
  $stmtSer->execute();
  $serialRows = $stmtSer->get_result()->fetch_all(MYSQLI_ASSOC);
} else {
  $stmtSer = $conn->prepare("
    SELECT
      id, node_id, temperature, humidity, soil_moisture, rainfall,
      status, rssi, raw_packet, DATE_FORMAT(created_at, '%H:%i:%s') AS time
    FROM sensor_readings
    WHERE node_id = ?
    ORDER BY id DESC
    LIMIT 20
  ");
  $stmtSer->bind_param("i", $node);
  $stmtSer->execute();
  $serialRows = array_reverse($stmtSer->get_result()->fetch_all(MYSQLI_ASSOC));
}

foreach ($serialRows as &$row) {
  if (empty($row['raw_packet'])) {
    $row['raw_packet'] = implode(',', [
      $row['node_id'],
      number_format((float)$row['temperature'], 2),
      number_format((float)$row['humidity'], 2),
      $row['soil_moisture'],
      number_format((float)$row['rainfall'], 2),
      $row['status']
    ]);
  }
  $row = sg_enrich_risk_row($row, 'status');
}
unset($row);

echo json_encode([
  "latest"      => $latest,
  "history"     => $history,
  "serial_rows" => $serialRows,
  "risk_meta"   => sg_risk_payload_for_js(),
]);
