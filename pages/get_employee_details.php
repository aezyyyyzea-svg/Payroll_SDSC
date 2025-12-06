<?php
include '../config/db.php';
session_start();

if (!isset($_SESSION['user_id'])) {
  echo json_encode(['success' => false, 'message' => 'Unauthorized']);
  exit;
}

if (!isset($_GET['id'])) {
  echo json_encode(['success' => false, 'message' => 'Employee ID required']);
  exit;
}

$id = intval($_GET['id']);
$result = $conn->query("SELECT * FROM employees WHERE id = $id LIMIT 1");

if (!$result || $result->num_rows === 0) {
  echo json_encode(['success' => false, 'message' => 'Employee not found']);
  exit;
}

$employee = $result->fetch_assoc();
echo json_encode([
  'success' => true,
  'employee' => $employee
]);
?>
