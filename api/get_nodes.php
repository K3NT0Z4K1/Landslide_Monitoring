<?php
/* ============================================================
   SlopeGuard — Get All Sensor Nodes
   Used by: map.js
============================================================ */

define('SG_API_AUTH', true);
require_once "../auth/auth_check.php";
include "../config/db.php";
require_once "../includes/helpers.php";
header("Content-Type: application/json");

$result = $conn->query("
  SELECT
    id, node_name, latitude, longitude, location, alert,
    last_seen,
    CASE
      WHEN last_seen IS NULL THEN 'OFFLINE'
      WHEN last_seen < NOW() - INTERVAL 2 MINUTE THEN 'OFFLINE'
      ELSE 'ACTIVE'
    END AS status
  FROM sensor_nodes
  ORDER BY id ASC
");

$nodes = [];
while ($row = $result->fetch_assoc()) {
  $nodes[] = sg_enrich_risk_row($row, 'alert');
}

echo json_encode($nodes);
?>
