<?php
include '../config/db.php';
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

$success_msg = "";

// Fetch all departments
$departments = $conn->query("SELECT * FROM departments ORDER BY name ASC");

// Add employee
  if (isset($_POST['add_employee'])) {
  $employee_code = strtoupper(trim($_POST['employee_id'] ?? ''));
  $surname = trim($_POST['surname'] ?? '');
  $first_name = trim($_POST['first_name'] ?? '');
  $middle_initial = trim($_POST['middle_initial'] ?? '');
  $suffix = trim($_POST['suffix'] ?? '');
  $position = trim($_POST['position']);
  $dept = trim($_POST['department']);
  $salary = floatval($_POST['salary']);
  $date_hired = $_POST['date_hired'] ?? date('Y-m-d');
  
  // Build full name for emp_name column
  $emp_name = $first_name;
  if ($middle_initial) $emp_name .= ' ' . $middle_initial . '.';
  if ($surname) $emp_name = $surname . ', ' . $emp_name;
  if ($suffix) $emp_name .= ' ' . $suffix;

  if ($surname && $first_name && $position && $dept) {
    $stmt = $conn->prepare("INSERT INTO employees (employee_id, emp_name, surname, first_name, middle_initial, suffix, position, department, salary, date_hired) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssssssds", $employee_code, $emp_name, $surname, $first_name, $middle_initial, $suffix, $position, $dept, $salary, $date_hired);
    $stmt->execute();
    $stmt->close();
    $success_msg = "✅ Employee added successfully!";
  }
}

// Update employee
  if (isset($_POST['update_employee'])) {
  $id = intval($_POST['id']);
  $employee_code = strtoupper(trim($_POST['employee_id'] ?? ''));
  $surname = trim($_POST['surname'] ?? '');
  $first_name = trim($_POST['first_name'] ?? '');
  $middle_initial = trim($_POST['middle_initial'] ?? '');
  $suffix = trim($_POST['suffix'] ?? '');
  $position = trim($_POST['position']);
  $dept = trim($_POST['department']);
  $salary = floatval(str_replace([',','₱',' '], '', $_POST['salary']));
  $date_hired = $_POST['date_hired'];
  
  // Build full name for emp_name column
  $emp_name = $first_name;
  if ($middle_initial) $emp_name .= ' ' . $middle_initial . '.';
  if ($surname) $emp_name = $surname . ', ' . $emp_name;
  if ($suffix) $emp_name .= ' ' . $suffix;

  if ($id && $surname && $first_name && $position && $dept) {
    $stmt = $conn->prepare("UPDATE employees SET employee_id=?, emp_name=?, surname=?, first_name=?, middle_initial=?, suffix=?, position=?, department=?, salary=?, date_hired=? WHERE id=?");
    $stmt->bind_param("ssssssssdsi", $employee_code, $emp_name, $surname, $first_name, $middle_initial, $suffix, $position, $dept, $salary, $date_hired, $id);
    $stmt->execute();
    $stmt->close();
    $success_msg = "✏️ Employee updated successfully!";
  }
}

// Delete employee
if (isset($_GET['delete'])) {
  $id = intval($_GET['delete']);
  if ($id) {
    $conn->query("DELETE FROM employees WHERE id=$id");
    $success_msg = "🗑️ Employee deleted successfully!";
  }
}

// Edit mode - no longer needed since we use modal
$edit = null;

// Search/filter - simplified to code/name only (no department/position filters)
$search = trim($_GET['search'] ?? '');
$sort = trim($_GET['sort'] ?? 'name');
$order = (trim($_GET['order'] ?? 'asc') === 'desc') ? 'DESC' : 'ASC';

// Show all non-archived employees (both active and inactive)
$where = "WHERE e.deleted_at IS NULL";
if ($search) {
  $s = $conn->real_escape_string($search);
  $where .= " AND (e.employee_id LIKE '%$s%' OR e.surname LIKE '%$s%' OR e.first_name LIKE '%$s%' OR e.emp_name LIKE '%$s%')";
}

// Determine sort column and order
$orderClause = 'e.surname ASC, e.first_name ASC';
if ($sort === 'code') {
  $orderClause = "e.employee_id $order";
} elseif ($sort === 'position') {
  $orderClause = "e.position $order, e.surname ASC";
} elseif ($sort === 'department') {
  $orderClause = "e.department $order, e.surname ASC";
} elseif ($sort === 'salary') {
  $orderClause = "e.salary $order";
} elseif ($sort === 'date_hired') {
  $orderClause = "e.date_hired $order";
}

$employees = $conn->query("
    SELECT e.* 
    FROM employees e
    $where 
    ORDER BY $orderClause
");
$total_employees = $conn->query("SELECT COUNT(*) AS total FROM employees")->fetch_assoc()['total'];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Employees - SDSC Payroll</title>
<link rel="stylesheet" href="../style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="../pages/js/notifications.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="../pages/js/notifications.js"></script>
<style>
:root {
  --primary: #1e8f4a;
  --primary-dark: #166c36;
  --secondary: #6c757d;
  --secondary-dark: #545b62;
  --light: #f8f9fa;
  --border: #dee2e6;
  --danger: #dc3545;
  --danger-dark: #c82333;
  --info: #17a2b8;
  --info-dark: #138496;
  --warning: #ffc107;
  --warning-dark: #e0a800;
  --success: #28a745;
  --success-dark: #218838;
  --card-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
}

body { 
  font-family: "Poppins", sans-serif; 
  background: var(--light); 
  margin: 0; 
  min-height: 100vh;
}

.alert { 
  background: #fff; 
  color: var(--success);
  padding: 1rem 1.5rem;
  border-left: 4px solid var(--success);
  border-radius: 0.375rem;
  margin-bottom: 1rem;
  box-shadow: var(--card-shadow);
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.content-card { 
  background: #fff;
  border-radius: 0.5rem;
  padding: 1.5rem;
  box-shadow: var(--card-shadow);
  margin-bottom: 1.5rem;
  transition: box-shadow 0.3s ease;
}

.content-card:hover {
  box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
}

.form-grid { 
  display: grid; 
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
  gap: 1rem; 
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.form-grid input, 
.form-grid select { 
  padding: 0.5rem 1rem;
  border-radius: 0.375rem;
  border: 1px solid var(--border);
  transition: all 0.2s ease-in-out;
  font-size: 0.875rem;
}

.form-grid input:focus,
.form-grid select:focus {
  outline: none;
  border-color: var(--primary);
  box-shadow: 0 0 0 0.2rem rgba(30, 143, 74, 0.25);
}

.form-grid input:disabled,
.form-grid select:disabled {
  background-color: var(--light);
  cursor: not-allowed;
}

.btn { 
  background: var(--primary);
  color: #fff;
  border: none;
  padding: 0.5rem 1rem;
  border-radius: 0.375rem;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  transition: all 0.2s ease-in-out;
  font-size: 0.875rem;
  font-weight: 500;
  text-decoration: none;
  box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.btn:hover { 
  background: var(--primary-dark);
  transform: translateY(-1px);
  box-shadow: 0 4px 6px rgba(0,0,0,0.12);
}

.btn:active {
  transform: translateY(0);
  box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.btn.secondary { 
  background: var(--secondary);
}

.btn.secondary:hover { 
  background: var(--secondary-dark);
}

.btn.ghost { 
  background: transparent; 
  border: 1px solid var(--primary); 
  color: var(--primary);
  box-shadow: none;
}

.btn.ghost:hover { 
  background: var(--primary); 
  color: white;
  box-shadow: 0 4px 6px rgba(0,0,0,0.12);
}

.btn.small {
  padding: 0.375rem 0.75rem;
  font-size: 0.813rem;
}

.table { 
  width: 100%; 
  border-collapse: separate;
  border-spacing: 0;
  margin-top: 1rem;
}

.table th { 
  background: var(--primary);
  color: white;
  padding: 0.75rem 1rem;
  font-weight: 600;
  text-transform: uppercase;
  font-size: 0.875rem;
  letter-spacing: 0.5px;
  transition: all 0.2s ease-in-out;
}

.table th:first-child {
  border-top-left-radius: 0.375rem;
}

.table th:last-child {
  border-top-right-radius: 0.375rem;
}

.table td { 
  border: 1px solid var(--border);
  padding: 0.75rem 1rem;
  transition: all 0.2s ease;
  font-size: 0.875rem;
}

.table tr:nth-child(even) { 
  background: var(--light);
}

.table tr:hover {
  background-color: rgba(30, 143, 74, 0.05);
}

.table-info { 
  font-size: 0.875rem;
  color: var(--secondary);
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.5rem;
  background: var(--light);
  border-radius: 0.375rem;
}

/* Button guide removed per UI update */

.search-toolbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 1rem;
  background: var(--light);
  padding: 1rem;
  border-radius: 0.375rem;
  margin-bottom: 1rem;
}

.search-form {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
  align-items: center;
}

.action-link {
  padding: 0.375rem 0.75rem;
  border-radius: 0.375rem;
  color: white;
  text-decoration: none;
  transition: all 0.2s ease-in-out;
  font-size: 0.875rem;
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
}

.action-link.edit {
  background: var(--info);
}

.action-link.edit:hover {
  background: var(--info-dark);
}

.action-link.delete {
  background: var(--danger);
}

.action-link.delete:hover {
  background: var(--danger-dark);
}

.action-link.records {
  background: #ffc107;
  color: #000;
}

.action-link.records:hover {
  background: #e0a800;
}

.actions-cell {
  display: flex;
  gap: 0.5rem;
}

/* Contribution action buttons (compact) */
.contrib-btn {
  padding: 0.35rem 0.6rem;
  font-size: 0.78rem;
  border-radius: 0.35rem;
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  color: #fff;
  border: none;
  cursor: pointer;
}

.contrib-btn.sss { background: #0b6b2a; }
.contrib-btn.pagibig { background: #0b57a4; }
.contrib-btn.philhealth { background: #b71c1c; }
.contrib-btn:hover { transform: translateY(-1px); }

.empty-state {
  text-align: center;
  padding: 2rem;
  color: var(--secondary);
  background: var(--light);
  border-radius: 0.375rem;
  font-size: 0.875rem;
}

/* Modal and notification styles removed - using SweetAlert2 instead */
  border-radius: 0.5rem;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
  z-index: 10000;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  animation: slideIn 0.3s ease;
  max-width: 400px;
  font-size: 0.95rem;
  font-weight: 500;
}

.notification.success {
  background: #d4edda;
  color: #155724;
  border: 1px solid #c3e6cb;
}

.notification.error {
  background: #f8d7da;
  color: #721c24;
  border: 1px solid #f5c6cb;
}

.notification.info {
  background: #d1ecf1;
  color: #0c5460;
  border: 1px solid #bee5eb;
}

.notification i {
  font-size: 1.1rem;
}

@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}

@keyframes slideUp {
  from { transform: translateY(30px); opacity: 0; }
  to { transform: translateY(0); opacity: 1; }
}

/* Toggle Switch Styles */
.status-toggle {
  position: relative;
  display: inline-block;
  width: 50px;
  height: 24px;
}

.status-toggle input {
  opacity: 0;
  width: 0;
  height: 0;
}

.slider {
  position: absolute;
  cursor: pointer;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background-color: #ccc;
  transition: 0.3s;
  border-radius: 24px;
}

.slider:before {
  position: absolute;
  content: "";
  height: 18px;
  width: 18px;
  left: 3px;
  bottom: 3px;
  background-color: white;
  transition: 0.3s;
  border-radius: 50%;
}

input:checked + .slider {
  background-color: var(--primary);
}

input:checked + .slider:before {
  transform: translateX(26px);
}

input:disabled + .slider {
  background-color: #ddd;
  cursor: not-allowed;
}
</style>
</head>
<body>
<?php include '../includes/sidebar.php'; ?>
<div class="main-area">
<?php include '../includes/header.php'; ?>

<section class="content">
  <!-- Modal Overlay for Add/Edit Employee -->
  <div id="employeeModal" class="modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div class="modal-content" style="background:white; border-radius:8px; padding:0; width:90%; max-width:600px; max-height:90vh; overflow-y:auto; box-shadow:0 4px 16px rgba(0,0,0,0.2);">
      <div style="display:flex; justify-content:space-between; align-items:center; padding:1.5rem 1.5rem 0 1.5rem; border-bottom:1px solid #e6e6e6;">
        <h2 id="modalTitle" style="margin:0;">Add New Employee</h2>
        <button type="button" class="modal-close" onclick="closeEmployeeModal()" style="background:none; border:none; font-size:1.5rem; cursor:pointer; color:#666;">&times;</button>
      </div>
      <form method="POST" class="form-grid" style="margin:0; padding:1.5rem;" id="employeeForm">
        <input type="hidden" name="id" value="">
      
      <div class="form-group">
        <label for="employee_code">Employee Code</label>
        <input type="text" id="employee_code" name="employee_id" placeholder="Enter Employee Code (optional)" 
               value="<?= htmlspecialchars($edit['employee_id'] ?? '') ?>">
      
      </div>
      
      <div class="form-group">
        <label for="surname">Surname <span style="color: var(--danger);">*</span></label>
        <input type="text" id="surname" name="surname" placeholder="Enter Surname" 
               value="<?= htmlspecialchars($edit['surname'] ?? '') ?>" required onchange="capitalizeWords(this)">
      </div>

      <div class="form-group">
        <label for="first_name">First Name <span style="color: var(--danger);">*</span></label>
        <input type="text" id="first_name" name="first_name" placeholder="Enter First Name" 
               value="<?= htmlspecialchars($edit['first_name'] ?? '') ?>" required onchange="capitalizeWords(this)">
      </div>

      <div class="form-group">
        <label for="middle_initial">Middle Name</label>
        <input type="text" id="middle_initial" name="middle_initial" placeholder="Enter Middle Name" 
               value="<?= htmlspecialchars($edit['middle_initial'] ?? '') ?>" onchange="capitalizeWords(this)">
      </div>

      <div class="form-group">
        <label for="suffix">Suffix</label>
        <select id="suffix" name="suffix">
          <option value="">-- No Suffix --</option>
          <option value="Jr." <?= ($edit['suffix'] ?? '') === 'Jr.' ? 'selected' : '' ?>>Jr. (Junior)</option>
          <option value="Sr." <?= ($edit['suffix'] ?? '') === 'Sr.' ? 'selected' : '' ?>>Sr. (Senior)</option>
          <option value="I" <?= ($edit['suffix'] ?? '') === 'I' ? 'selected' : '' ?>>I</option>
          <option value="II" <?= ($edit['suffix'] ?? '') === 'II' ? 'selected' : '' ?>>II</option>
          <option value="III" <?= ($edit['suffix'] ?? '') === 'III' ? 'selected' : '' ?>>III</option>
          <option value="IV" <?= ($edit['suffix'] ?? '') === 'IV' ? 'selected' : '' ?>>IV</option>
          <option value="V" <?= ($edit['suffix'] ?? '') === 'V' ? 'selected' : '' ?>>V</option>
          <option value="VI" <?= ($edit['suffix'] ?? '') === 'VI' ? 'selected' : '' ?>>VI</option>
          <option value="VII" <?= ($edit['suffix'] ?? '') === 'VII' ? 'selected' : '' ?>>VII</option>
          <option value="VIII" <?= ($edit['suffix'] ?? '') === 'VIII' ? 'selected' : '' ?>>VIII</option>
          <option value="IX" <?= ($edit['suffix'] ?? '') === 'IX' ? 'selected' : '' ?>>IX</option>
          <option value="X" <?= ($edit['suffix'] ?? '') === 'X' ? 'selected' : '' ?>>X</option>
        </select>
      </div>

      <div class="form-group">
        <label for="department">Department <span style="color: var(--danger);">*</span></label>
        <select name="department" id="department" required onchange="handleDeptChange()">
          <option value="">Select Department</option>
          <?php
          mysqli_data_seek($departments, 0);
          while ($d = $departments->fetch_assoc()):
            $sel = (isset($edit['department']) && $edit['department'] == $d['name']) ? 'selected' : '';
            echo "<option value='".htmlspecialchars($d['name'])."' $sel>".htmlspecialchars($d['name'])."</option>";
          endwhile;
          ?>
        </select>
      </div>

      <div class="form-group">
        <label for="position">Position <span style="color: var(--danger);">*</span></label>
        <select name="position" id="position" required <?= $edit ? '' : 'disabled' ?>>
          <option value="">Select Department First</option>
        </select>
        <small style="color: var(--secondary); display: block; margin-top: 0.25rem;" id="positionHint">Select a department to see available positions</small>
      </div>

      <div class="form-group">
        <label for="salary">Salary (₱)</label>
        <input type="number" name="salary" id="salary" step="0.01" min="0" placeholder="Auto-filled from position" 
               value="<?= htmlspecialchars($edit['salary'] ?? '') ?>" required>
      </div>

      <div class="form-group">
        <label for="date_hired">Date Hired</label>
        <input type="date" id="date_hired" name="date_hired" 
               value="<?= htmlspecialchars($edit['date_hired'] ?? date('Y-m-d')) ?>" required>
      </div>

      <div style="grid-column:1 / -1; display:flex; gap:0.5rem; margin-top:1rem; padding-top:1rem; border-top:1px solid #e6e6e6;">
        <button class="btn" type="submit" id="submitBtn" name="add_employee">
          <i class="fas fa-plus"></i> Add Employee
        </button>
        <button type="button" class="btn ghost" onclick="closeEmployeeModal()">
          <i class="fas fa-times"></i> Cancel
        </button>
      </div>
      </form>
    </div>
  </div>

<?php if ($success_msg): ?>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      showNotification('<?php echo addslashes($success_msg); ?>', 'success');
      setTimeout(() => {
        window.location.href = 'employees.php';
      }, 1500);
    });
  </script>
<?php endif; ?>

  <div class="content-card">

  <div class="content-card">
    <!-- Search + Add/Edit buttons section -->
    <div style="margin-bottom:1.5rem;">
      <div style="display:flex; justify-content:space-between; align-items:center; gap:1rem; margin-bottom:1rem; flex-wrap:wrap;">
        <input type="text" id="searchInputTop" placeholder="Search by code or name..." class="form-control" style="flex:1; min-width:200px;" />
        <?php if ($search): ?>
          <a href="employees.php" class="btn small secondary" title="Clear search">
            <i class="fas fa-times"></i> Clear
          </a>
        <?php endif; ?>
      </div>
      <div style="display:flex; gap:0.5rem;">
        <button class="btn" onclick="openEmployeeModal(false)" title="Add a new employee">
          <i class="fas fa-plus"></i> Add Student
        </button>
        <button class="btn" onclick="editSelectedEmployee()" title="Edit selected employee" style="display:none;" id="editBtn">
          <i class="fas fa-edit"></i> Edit Student
        </button>
      </div>
    </div>

    <!-- Info and Archived link -->
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
      <div class="table-info" style="margin:0;">
        <i class="fas fa-users"></i>
        Total Employees: <strong><?= $total_employees ?></strong>
      </div>
      <a href="get_archived_employees.php" class="btn small" style="background: var(--secondary);">
        <i class="fas fa-archive"></i> Archived
      </a>
    </div>

    <table class="table" style="width:100%; margin-top:0;">
      <thead>
        <tr>
          <th style="min-width:100px;"><a href="?sort=code&order=<?= ($sort === 'code' && $order === 'ASC') ? 'desc' : 'asc' ?><?= $search ? '&search=' . urlencode($search) : '' ?>" style="color:inherit; text-decoration:none; cursor:pointer;">Code <?= $sort === 'code' ? ($order === 'ASC' ? '↑' : '↓') : '' ?></a></th>
          <th style="min-width:150px;"><a href="?sort=name&order=<?= ($sort === 'name' && $order === 'ASC') ? 'desc' : 'asc' ?><?= $search ? '&search=' . urlencode($search) : '' ?>" style="color:inherit; text-decoration:none; cursor:pointer;">Name <?= ($sort === 'name' || $sort === '') && $order === 'ASC' ? '↑' : '' ?></a></th>
          <th style="min-width:120px;"><a href="?sort=position&order=<?= ($sort === 'position' && $order === 'ASC') ? 'desc' : 'asc' ?><?= $search ? '&search=' . urlencode($search) : '' ?>" style="color:inherit; text-decoration:none; cursor:pointer;">Position <?= $sort === 'position' ? ($order === 'ASC' ? '↑' : '↓') : '' ?></a></th>
          <th style="min-width:120px;"><a href="?sort=department&order=<?= ($sort === 'department' && $order === 'ASC') ? 'desc' : 'asc' ?><?= $search ? '&search=' . urlencode($search) : '' ?>" style="color:inherit; text-decoration:none; cursor:pointer;">Department <?= $sort === 'department' ? ($order === 'ASC' ? '↑' : '↓') : '' ?></a></th>
          <th style="min-width:100px;"><a href="?sort=salary&order=<?= ($sort === 'salary' && $order === 'ASC') ? 'desc' : 'asc' ?><?= $search ? '&search=' . urlencode($search) : '' ?>" style="color:inherit; text-decoration:none; cursor:pointer;">Salary <?= $sort === 'salary' ? ($order === 'ASC' ? '↑' : '↓') : '' ?></a></th>
          <th style="min-width:110px;"><a href="?sort=date_hired&order=<?= ($sort === 'date_hired' && $order === 'ASC') ? 'desc' : 'asc' ?><?= $search ? '&search=' . urlencode($search) : '' ?>" style="color:inherit; text-decoration:none; cursor:pointer;">Date Hired <?= $sort === 'date_hired' ? ($order === 'ASC' ? '↑' : '↓') : '' ?></a></th>
          <th style="min-width:80px;">Status</th>
          <th style="min-width:240px;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($employees->num_rows): while ($row = $employees->fetch_assoc()): 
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
        ?>
          <tr>
            <td><strong><?= htmlspecialchars($row['employee_id'] ?? '-') ?></strong></td>
            <td><?= $display_name ?></td>
            <td><?= htmlspecialchars($row['position']) ?></td>
            <td><?= htmlspecialchars($row['department']) ?></td>
            <td>₱<?= number_format($row['salary'], 2) ?></td>
            <td><?= htmlspecialchars($row['date_hired']) ?></td>
            <td>
              <label class="status-toggle">
                <input type="checkbox" class="status-checkbox" data-emp-id="<?= $row['id'] ?>" <?= $is_active ? 'checked' : '' ?> onchange="toggleStatus(this, <?= $row['id'] ?>)">
                <span class="slider"></span>
              </label>
            </td>
            <td class="actions-cell">
              <div class="action-buttons-grid" style="display:grid; grid-template-columns:repeat(3,1fr); gap:0.4rem;">
                <a href="#" onclick="editEmployee(<?= $row['id'] ?>); return false;" class="action-btn-text" style="padding:0.35rem 0.4rem; border:1px solid #0066cc; color:#0066cc; text-decoration:none; text-align:center; border-radius:3px; font-size:0.8rem; cursor:pointer; font-weight:600;" title="Edit">Edit</a>
                <button onclick="archiveEmployee(<?= $row['id'] ?>)" class="action-btn-text" style="padding:0.35rem 0.4rem; border:1px solid #dc3545; color:#dc3545; background:none; text-decoration:none; text-align:center; border-radius:3px; font-size:0.8rem; cursor:pointer; font-weight:600;" title="Archive">Archive</button>
                <button onclick="viewRecordsModal(<?= $row['id'] ?>)" class="action-btn-text" style="padding:0.35rem 0.4rem; border:1px solid #28a745; color:#28a745; background:none; text-decoration:none; text-align:center; border-radius:3px; font-size:0.8rem; cursor:pointer; font-weight:600;" title="Records">Records</button>
                <a href="#" onclick="viewContribution(<?= $row['id'] ?>, 'sss', <?= (float)$row['salary'] ?>, '<?= addslashes($display_name) ?>'); return false;" class="action-btn-text" style="padding:0.35rem 0.4rem; border:1px solid #0b6b2a; color:#0b6b2a; text-decoration:none; text-align:center; border-radius:3px; font-size:0.8rem; cursor:pointer; font-weight:600;" title="SSS">SSS</a>
                <a href="#" onclick="viewContribution(<?= $row['id'] ?>, 'pagibig', <?= (float)$row['salary'] ?>, '<?= addslashes($display_name) ?>'); return false;" class="action-btn-text" style="padding:0.35rem 0.4rem; border:1px solid #0b57a4; color:#0b57a4; text-decoration:none; text-align:center; border-radius:3px; font-size:0.8rem; cursor:pointer; font-weight:600;" title="Pag-IBIG">Pag-IBIG</a>
                <a href="#" onclick="viewContribution(<?= $row['id'] ?>, 'philhealth', <?= (float)$row['salary'] ?>, '<?= addslashes($display_name) ?>'); return false;" class="action-btn-text" style="padding:0.35rem 0.4rem; border:1px solid #b71c1c; color:#b71c1c; text-decoration:none; text-align:center; border-radius:3px; font-size:0.8rem; cursor:pointer; font-weight:600;" title="PhilHealth">PhilHealth</a>
              </div>
            </td>
          </tr>
        <?php endwhile; else: ?>
          <tr>
            <td colspan="8" class="empty-state">
              <i class="fas fa-folder-open"></i>
              No employees found
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
</div>

<script>
// Modal Management for Add/Edit Employee
function openEmployeeModal(isEdit, empId = null) {
  const modal = document.getElementById('employeeModal');
  const form = document.getElementById('employeeForm');
  const submitBtn = document.getElementById('submitBtn');
  const modalTitle = document.getElementById('modalTitle');
  
  if (isEdit && empId) {
    // Fetch employee data and populate form
    fetch(`get_employee_details.php?id=${empId}`)
      .then(res => res.json())
      .then(data => {
        if (data.success) {
          const emp = data.employee;
          form.id.value = emp.id;
          document.getElementById('employee_code').value = emp.employee_id || '';
          document.getElementById('surname').value = emp.surname || '';
          document.getElementById('first_name').value = emp.first_name || '';
          document.getElementById('middle_initial').value = emp.middle_initial || '';
          document.getElementById('suffix').value = emp.suffix || '';
          document.getElementById('department').value = emp.department || '';
          document.getElementById('date_hired').value = emp.date_hired || '';
          document.getElementById('salary').value = emp.salary || '';
          
          // Load positions for department
          if (emp.department) {
            loadPositions(emp.department, emp.position);
          }
          
          modalTitle.textContent = 'Edit Employee';
          submitBtn.name = 'update_employee';
          submitBtn.innerHTML = '<i class="fas fa-save"></i> Update Employee';
          modal.style.display = 'flex';
        }
      })
      .catch(err => showNotification('Error loading employee data: ' + err.message, 'error'));
  } else {
    // Clear form for new employee
    form.reset();
    form.id.value = '';
    modalTitle.textContent = 'Add New Employee';
    submitBtn.name = 'add_employee';
    submitBtn.innerHTML = '<i class="fas fa-plus"></i> Add Employee';
    document.getElementById('department').value = '';
    document.getElementById('position').innerHTML = '<option value="">Select Department First</option>';
    document.getElementById('position').disabled = true;
    modal.style.display = 'flex';
  }
}

function closeEmployeeModal() {
  document.getElementById('employeeModal').style.display = 'none';
}

function editEmployee(empId) {
  openEmployeeModal(true, empId);
}

function editSelectedEmployee() {
  // This would be used if we implement row selection
  showNotification('Please click [Edit] on the employee row to edit', 'info');
}

// Close modal when clicking outside of it
document.addEventListener('DOMContentLoaded', function() {
  const modal = document.getElementById('employeeModal');
  if (modal) {
    modal.addEventListener('click', function(event) {
      if (event.target === modal) {
        closeEmployeeModal();
      }
    });
  }
});

// Search functionality - simplified to code/name only
document.addEventListener('DOMContentLoaded', function() {
  const searchInput = document.getElementById('searchInputTop');
  if (searchInput) {
    searchInput.addEventListener('input', function() {
      performSearch();
    });
  }
});

function performSearch() {
  const query = document.getElementById('searchInputTop').value;
  
  // Redirect with search parameter
  if (query.trim()) {
    window.location.href = `employees.php?search=${encodeURIComponent(query)}`;
  }
}

const deptSelect = document.getElementById("department");
const posSelect = document.getElementById("position");
const salaryInput = document.getElementById("salary");

// Modal Management
function showModal(title, message, confirmText = 'Confirm', onConfirm = null) {
  let modal = document.getElementById('confirmModal');
  if (!modal) {
    modal = document.createElement('div');
    modal.id = 'confirmModal';
    modal.className = 'notification-modal';
    modal.innerHTML = `
      <div class="modal-content">
        <div class="modal-header">
          <h3 id="modalTitle"><i class="fas fa-exclamation-circle"></i> <span id="modalTitleText">Confirm</span></h3>
          <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <div class="modal-body" id="modalBody"></div>
        <div class="modal-actions">
          <button class="btn-cancel" onclick="closeModal()">Cancel</button>
          <button class="btn-confirm" id="confirmBtn" onclick="handleModalConfirm()">Confirm</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);
  }
  
  document.getElementById('modalTitleText').textContent = title;
  document.getElementById('modalBody').textContent = message;
  document.getElementById('confirmBtn').textContent = confirmText;
  modal.classList.add('show');
  
  window.modalConfirmCallback = onConfirm;
}

function closeModal() {
  const modal = document.getElementById('confirmModal');
  if (modal) {
    modal.classList.remove('show');
  }
}

function handleModalConfirm() {
  if (window.modalConfirmCallback && typeof window.modalConfirmCallback === 'function') {
    window.modalConfirmCallback();
  }
  closeModal();
}

// Close modal when clicking outside
document.addEventListener('click', (e) => {
  const modal = document.getElementById('confirmModal');
  if (modal && e.target === modal) {
    closeModal();
  }
});

// Auto-capitalize surname and first name to formal case (e.g., "dela cruz" -> "Dela Cruz")
function capitalizeWords(input) {
  const words = input.value.trim().split(/\s+/);
  const capitalized = words.map(word => {
    if (word.length === 0) return '';
    return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
  }).join(' ');
  input.value = capitalized;
}

// Auto-capitalize middle initial to uppercase (e.g., "a" -> "A")
function capitalizeMiddleInitial(input) {
  input.value = input.value.toUpperCase();
}

// Auto-uppercase employee code input while typing and on blur
document.addEventListener('DOMContentLoaded', function() {
  const empCodeInput = document.getElementById('employee_code');
  if (empCodeInput) {
    empCodeInput.addEventListener('input', function(e) {
      const start = this.selectionStart;
      const end = this.selectionEnd;
      this.value = this.value.toUpperCase();
      // restore cursor position
      this.setSelectionRange(start, end);
    });
    empCodeInput.addEventListener('blur', function() {
      this.value = this.value.toUpperCase();
    });
  }
});

function loadPositions(deptName, selectedPos = '') {
  posSelect.disabled = true;
  posSelect.innerHTML = '<option value="">Loading positions...</option>';
  if (document.getElementById('positionHint')) {
    document.getElementById('positionHint').textContent = 'Loading available positions...';
  }

  if (!deptName) {
    posSelect.innerHTML = '<option value="">Select Department First</option>';
    posSelect.disabled = true;
    if (document.getElementById('positionHint')) {
      document.getElementById('positionHint').textContent = 'Select a department to see available positions';
    }
    return;
  }

  fetch(`get_positions_by_dept.php?department=${encodeURIComponent(deptName)}`)
    .then(res => res.json())
    .then(data => {
      posSelect.innerHTML = '<option value="">Select Position</option>';
      
      if (!data || data.length === 0) {
        posSelect.innerHTML = '<option value="">No positions available for this department</option>';
        posSelect.disabled = true;
        if (document.getElementById('positionHint')) {
          document.getElementById('positionHint').textContent = 'No positions available for the selected department';
        }
        return;
      }

      data.forEach(pos => {
        const opt = document.createElement("option");
        opt.value = pos.name;
        opt.textContent = pos.name;
        opt.dataset.salary = pos.salary;
        if (pos.name === selectedPos) {
          opt.selected = true;
          salaryInput.value = pos.salary;
        }
        posSelect.appendChild(opt);
      });
      posSelect.disabled = false;
      if (document.getElementById('positionHint')) {
        document.getElementById('positionHint').textContent = `${data.length} position(s) available`;
      }
    })
    .catch(error => {
      console.error('Error loading positions:', error);
      posSelect.innerHTML = '<option value="">Error loading positions</option>';
      posSelect.disabled = true;
      if (document.getElementById('positionHint')) {
        document.getElementById('positionHint').textContent = 'Error loading positions. Please try again.';
      }
    });
}

function handleDeptChange() {
  const dept = deptSelect.value;
  if (dept) {
    loadPositions(dept);
  } else {
    posSelect.innerHTML = '<option value="">Select Department First</option>';
    posSelect.disabled = true;
    if (document.getElementById('positionHint')) {
      document.getElementById('positionHint').textContent = 'Select a department to see available positions';
    }
  }
}

deptSelect.addEventListener("change", e => {
  const deptName = e.target.value;
  if (deptName) {
    loadPositions(deptName);
    salaryInput.value = '';
  } else {
    posSelect.innerHTML = '<option value="">Select Department First</option>';
    posSelect.disabled = true;
    salaryInput.value = '';
    if (document.getElementById('positionHint')) {
      document.getElementById('positionHint').textContent = 'Select a department to see available positions';
    }
  }
});

posSelect.addEventListener("change", e => {
  const sel = posSelect.options[posSelect.selectedIndex];
  salaryInput.value = sel.dataset.salary || '';
});

<?php if ($edit): ?>
document.addEventListener('DOMContentLoaded', () => {
    // Set department
    const deptName = '<?= $edit['department'] ?>';
    if (deptName) {
        deptSelect.value = deptName;
        // Load positions and select the current one
        loadPositions(deptName, '<?= $edit['position'] ?>');
    }
});
<?php endif; ?>

// Status Toggle and Archive Functions
function toggleStatus(checkbox, empId) {
  const isChecked = checkbox.checked;
  
  if (isChecked) {
    // Restoring to active
    Swal.fire({
      title: 'Restore Employee',
      text: 'Are you sure you want to restore this employee to active status?',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#28a745',
      cancelButtonColor: '#6c757d',
      confirmButtonText: 'Yes, Restore',
      cancelButtonText: 'Cancel',
      reverseButtons: true
    }).then((result) => {
      if (result.isConfirmed) {
        fetch('update_employee_status.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'action=restore&emp_id=' + empId
        })
        .then(res => res.json())
        .then(data => {
          if (data.success) {
            showNotification(data.message, 'success');
            setTimeout(() => location.reload(), 1200);
          } else {
            showNotification(data.message, 'error');
            checkbox.checked = !checkbox.checked;
          }
        })
        .catch(err => {
          showNotification('Error: ' + err.message, 'error');
          checkbox.checked = !checkbox.checked;
        });
      } else {
        checkbox.checked = !checkbox.checked;
      }
    });
  } else {
    // Deactivating - show two options: Keep Inactive or Archive
    Swal.fire({
      title: 'Deactivate Employee',
      text: 'What would you like to do with this employee?',
      icon: 'question',
      showDenyButton: true,
      showCancelButton: true,
      confirmButtonColor: '#6c757d',
      denyButtonColor: '#dc3545',
      cancelButtonColor: '#999',
      confirmButtonText: 'Keep Inactive',
      denyButtonText: 'Archive',
      cancelButtonText: 'Cancel'
    }).then((result) => {
      if (result.isConfirmed) {
        // Keep Inactive - just deactivate without archiving
        fetch('update_employee_status.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'action=deactivate&emp_id=' + empId
        })
        .then(res => res.json())
        .then(data => {
          if (data.success) {
            showNotification(data.message, 'success');
            // Don't reload - just keep employee in list with toggle off
            checkbox.checked = false;
          } else {
            showNotification(data.message, 'error');
            checkbox.checked = true;
          }
        })
        .catch(err => {
          showNotification('Error: ' + err.message, 'error');
          checkbox.checked = true;
        });
      } else if (result.isDenied) {
        // Archive - deactivate and archive (reload page to hide from list)
        fetch('update_employee_status.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'action=archive&emp_id=' + empId
        })
        .then(res => res.json())
        .then(data => {
          if (data.success) {
            showNotification(data.message, 'success');
            setTimeout(() => location.reload(), 1200);
          } else {
            showNotification(data.message, 'error');
            checkbox.checked = true;
          }
        })
        .catch(err => {
          showNotification('Error: ' + err.message, 'error');
          checkbox.checked = true;
        });
      } else {
        // Cancel - revert checkbox
        checkbox.checked = true;
      }
    });
  }
}

function archiveEmployee(empId) {
  Swal.fire({
    title: 'Archive Employee',
    text: 'Are you sure you want to archive this employee? This action can be undone by restoring them later.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#dc3545',
    cancelButtonColor: '#6c757d',
    confirmButtonText: 'Archive',
    cancelButtonText: 'Cancel',
    reverseButtons: true
  }).then((result) => {
    if (result.isConfirmed) {
      fetch('update_employee_status.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=archive&emp_id=' + empId
      })
      .then(res => res.json())
      .then(data => {
        if (data.success) {
          showNotification(data.message, 'success');
          setTimeout(() => location.reload(), 1200);
        } else {
          showNotification(data.message, 'error');
        }
      })
      .catch(err => showNotification('Error: ' + err.message, 'error'));
    }
  });
}

function showNotification(message, type = 'info') {
  const icons = {
    success: 'success',
    error: 'error',
    info: 'info',
    warning: 'warning'
  };
  
  const Toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3500,
    timerProgressBar: true,
    didOpen: (toast) => {
      toast.addEventListener('mouseenter', Swal.stopTimer);
      toast.addEventListener('mouseleave', Swal.resumeTimer);
    }
  });

  return Toast.fire({
    icon: icons[type] || 'info',
    title: message
  });
}

// Add animation styles
const style = document.createElement('style');
style.textContent = `
  @keyframes slideIn {
    from { transform: translateX(400px); opacity: 0; }
    to { transform: translateX(0); opacity: 1; }
  }
  @keyframes slideOut {
    from { transform: translateX(0); opacity: 1; }
    to { transform: translateX(400px); opacity: 0; }
  }
`;
document.head.appendChild(style);

// Status Toggle and Archive Functions
function viewRecordsModal(empId) {
  Swal.fire({
    title: 'Payroll Record',
    html: '<div id="payroll-records-modal" style="min-height:140px; text-align: left;">Loading records...</div>',
    showCloseButton: true,
    showCancelButton: false,
    focusConfirm: false,
    confirmButtonText: 'Close',
    width: 800,
    didOpen: () => {
      fetch('get_employee_payroll_records.php?emp_id=' + empId)
        .then(res => res.text())
        .then(html => {
          const container = document.getElementById('payroll-records-modal');
          if (container) container.innerHTML = html;
        })
        .catch(() => {
          const container = document.getElementById('payroll-records-modal');
          if (container) container.innerHTML = '<div style="color:red;">Error loading records.</div>';
        });
    }
  });
}

// Contribution Modal (SSS / Pag-IBIG / PhilHealth)
function formatCurrency(v) {
  return '₱' + Number(v).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
}
function viewContribution(empId, type, salary, displayName) {
  const titleMap = { sss: 'SSS Contribution', pagibig: 'Pag-IBIG Contribution', philhealth: 'PhilHealth Contribution' };
  const url = `../get_employee_contributions.php?emp_id=${encodeURIComponent(empId)}&type=${encodeURIComponent(type)}`;

  Swal.fire({
    title: titleMap[type] || 'Contribution',
    html: '<div id="contrib-modal" style="min-height:120px; text-align:left;">Loading...</div>',
    width: 1100, // Enlarged modal width for better viewing
    showCloseButton: true,
    showCancelButton: false,
    focusConfirm: false,
    confirmButtonText: 'Close',
    didOpen: () => {
      fetch(url)
        .then(res => res.text())
        .then(html => {
          const c = document.getElementById('contrib-modal');
          if (c) c.innerHTML = html;
        })
        .catch(err => {
          console.error('Contribution fetch error', err);
          // Fallback to client-side estimate if endpoint fails
          const rates = { sss: { emp: 0.045, er: 0.095 }, pagibig: { emp: 0.01, er: 0.02 }, philhealth: { emp: 0.02, er: 0.02 } };
          const cfg = rates[type];
          const basis = Number(salary) || 0;
          const empShare = +(basis * (cfg ? cfg.emp : 0));
          const erShare = +(basis * (cfg ? cfg.er : 0));
          const total = +(empShare + erShare);
          const note = '<div style="font-size:0.85rem;color:#666;margin-top:8px;">Note: These are estimates based on configurable rates. Verify with official agency schedules and BIR guidance.</div>';
          const fallbackHtml = `
            <div style="text-align:left;">
              <div style="margin-bottom:8px;font-weight:600;">${titleMap[type]} — ${displayName}</div>
              <table style="width:100%;border-collapse:collapse;font-size:0.95rem;">
                <tr style="background:#f6f6f6;"><td style="padding:8px;border:1px solid #e6e6e6;">Monthly Salary Basis</td><td style="padding:8px;border:1px solid #e6e6e6; text-align:right;">${formatCurrency(basis)}</td></tr>
                <tr><td style="padding:8px;border:1px solid #e6e6e6;">Employee Share</td><td style="padding:8px;border:1px solid #e6e6e6; text-align:right;">${formatCurrency(empShare)}</td></tr>
                <tr><td style="padding:8px;border:1px solid #e6e6e6;">Employer Share</td><td style="padding:8px;border:1px solid #e6e6e6; text-align:right;">${formatCurrency(erShare)}</td></tr>
                <tr style="font-weight:700;background:#eef7ef;"><td style="padding:8px;border:1px solid #e6e6e6;">Total Contribution</td><td style="padding:8px;border:1px solid #e6e6e6; text-align:right;">${formatCurrency(total)}</td></tr>
              </table>
              ${note}
            </div>
          `;
          const c = document.getElementById('contrib-modal');
          if (c) c.innerHTML = fallbackHtml;
        });
    }
  });
}

// Export contribution to PDF (opens print window where user can save as PDF)
// exportContributionPdf removed; use modal Export PDF link instead
</script>

<?php include '../includes/footer.php'; ?>
</body>
</html>
