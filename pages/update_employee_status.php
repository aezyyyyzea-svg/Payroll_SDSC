<?php
require_once '../config/db.php';
header('Content-Type: application/json');

$action = $_POST['action'] ?? '';
$emp_id = intval($_POST['emp_id'] ?? 0);

if (!$emp_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid employee ID']);
    exit;
}

if ($action === 'deactivate') {
    // Deactivate without archiving - just set status to inactive
    $stmt = $conn->prepare("UPDATE employees SET status = 'inactive' WHERE id = ?");
    $stmt->bind_param("i", $emp_id);
    $result = $stmt->execute();
    $stmt->close();
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Employee deactivated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to deactivate employee']);
    }
} elseif ($action === 'archive') {
    // Archive - set deleted_at timestamp
    $stmt = $conn->prepare("UPDATE employees SET deleted_at = NOW() WHERE id = ?");
    $stmt->bind_param("i", $emp_id);
    $result = $stmt->execute();
    $stmt->close();
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Employee archived successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to archive employee']);
    }
} elseif ($action === 'restore') {
    // Restore to active
    $stmt = $conn->prepare("UPDATE employees SET deleted_at = NULL, status = 'active' WHERE id = ?");
    $stmt->bind_param("i", $emp_id);
    $result = $stmt->execute();
    $stmt->close();
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Employee restored successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to restore employee']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
}

$conn->close();
?>
