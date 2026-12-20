<?php
/* ============================================================
   SlopeGuard — Get Latest Sensor Reading
   Used by: dashboard live cards (app.js)
============================================================ */

define('SG_API_AUTH', true);
require_once "../auth/auth_check.php";
include "../config/db.php";
require_once "../includes/helpers.php";
header("Content-Type: application/json");

$node = isset($_GET['node']) ? (int)$_GET['node'] : 1;

$stmt = $conn->prepare("
  SELECT * FROM sensor_readings
  WHERE node_id = ?
  ORDER BY created_at DESC
  LIMIT 1
");
$stmt->bind_param("i", $node);
$stmt->execute();

$row = $stmt->get_result()->fetch_assoc();
echo json_encode($row ? sg_enrich_risk_row($row, 'status') : null);
?>
