<?php
require_once __DIR__ . '/../includes/session.php';
sg_start_session();

if (!isset($_SESSION['admin']) || $_SESSION['admin'] !== true) {
  if (defined('SG_API_AUTH') && SG_API_AUTH === true) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
  }
  header("Location: ../auth/login.php");
  exit;
}
