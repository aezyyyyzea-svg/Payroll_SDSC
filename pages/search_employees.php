<?php
include '../config/db.php';
header('Content-Type: application/json');

$search = trim($_GET['search'] ?? '');
$filter = trim($_GET['filter'] ?? '');
$position_filter = trim($_GET['position_filter'] ?? '');

// Build WHERE clause
$where = "WHERE e.deleted_at IS NULL";
if ($search) {
  $s = $conn->real_escape_string($search);
  $where .= " AND (e.surname LIKE '%$s%' OR e.first_name LIKE '%$s%' OR e.emp_name LIKE '%$s%' OR e.position LIKE '%$s%')";
}
if ($filter) {
  $f = $conn->real_escape_string($filter);
  $where .= " AND e.department = '$f'";
}
if ($position_filter) {
  $pf = $conn->real_escape_string($position_filter);
  $where .= " AND e.position = '$pf'";
}

// Fetch employees
$result = $conn->query("
    SELECT e.* 
    FROM employees e
    $where 
    ORDER BY e.surname ASC, e.first_name ASC
");

// Build HTML table rows
$html = '';
if ($result->num_rows > 0) {
  while ($row = $result->fetch_assoc()) {
    $is_active = ($row['status'] === 'active');
    
    // Build display name: Surname, FirstName M.I.
    $surname = htmlspecialchars($row['surname'] ?? '');
    $first_name = htmlspecialchars($row['first_name'] ?? '');
    $middle_initial = '';
    if (!empty($row['middle_initial'])) {
      $middle_parts = explode(' ', trim($row['middle_initial']));
      $middle_initial = strtoupper(substr($middle_parts[0], 0, 1)) . '.';
    }
    $display_name = $surname . ', ' . $first_name;
    if ($middle_initial) $display_name .= ' ' . $middle_initial;
    
    $html .= '<tr>';
    // Code column
    $html .= '<td><strong>' . htmlspecialchars($row['employee_id'] ?? '-') . '</strong></td>';
    // Name
    $html .= '<td>' . $display_name . '</td>';
    // Position
    $html .= '<td>' . htmlspecialchars($row['position']) . '</td>';
    // Department
    $html .= '<td>' . htmlspecialchars($row['department']) . '</td>';
    // Salary
    $html .= '<td>₱' . number_format($row['salary'], 2) . '</td>';
    // Date Hired
    $html .= '<td>' . htmlspecialchars($row['date_hired']) . '</td>';
    // Status
    $html .= '<td>';
    $html .= '<label class="status-toggle">';
    $html .= '<input type="checkbox" class="status-checkbox" data-emp-id="' . $row['id'] . '" ' . ($is_active ? 'checked' : '') . ' onchange="toggleStatus(this, ' . $row['id'] . ')">';
    $html .= '<span class="slider"></span>';
    $html .= '</label>';
    $html .= '</td>';
    // Actions (Edit, Archive, Records)
    $html .= '<td class="actions-cell">';
    $html .= '<a href="employees.php?edit=' . $row['id'] . '" class="action-link edit" title="Edit">';
    $html .= '<i class="fas fa-edit"></i> Edit';
    $html .= '</a>';
    $html .= '<button class="action-link delete" onclick="archiveEmployee(' . $row['id'] . ')" title="Archive">';
    $html .= '<i class="fas fa-archive"></i> Archive';
    $html .= '</button>';
    $html .= '<button class="action-link" style="background:#ffc107; color:#000; margin-left:6px;" onclick="viewRecordsModal(' . $row['id'] . ')" title="View Records">';
    $html .= '<i class="fas fa-file-alt"></i> Records';
    $html .= '</button>';
    $html .= '</td>';
    $html .= '</tr>';
  }
} else {
  $html = '<tr><td colspan="8" class="empty-state"><i class="fas fa-folder-open"></i> No employees found</td></tr>';
}

echo json_encode([
  'success' => true,
  'html' => $html
]);

$conn->close();
?>
