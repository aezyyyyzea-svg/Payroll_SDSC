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
    $_SESSION['success_msg'] = "✅ Employee added successfully!";
    header("Location: employees.php");
    exit;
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
  
  $emp_name = $first_name;
  if ($middle_initial) $emp_name .= ' ' . $middle_initial . '.';
  if ($surname) $emp_name = $surname . ', ' . $emp_name;
  if ($suffix) $emp_name .= ' ' . $suffix;

  if ($id && $surname && $first_name && $position && $dept) {
    $stmt = $conn->prepare("UPDATE employees SET employee_id=?, emp_name=?, surname=?, first_name=?, middle_initial=?, suffix=?, position=?, department=?, salary=?, date_hired=? WHERE id=?");
    $stmt->bind_param("ssssssssdsi", $employee_code, $emp_name, $surname, $first_name, $middle_initial, $suffix, $position, $dept, $salary, $date_hired, $id);
    $stmt->execute();
    $stmt->close();
    $_SESSION['success_msg'] = "✏️ Employee updated successfully!";
    header("Location: employees.php");
    exit;
  }
}

// Delete employee
if (isset($_GET['delete'])) {
  $id = intval($_GET['delete']);
  if ($id) {
    $conn->query("DELETE FROM employees WHERE id=$id");
    $_SESSION['success_msg'] = "🗑️ Employee deleted successfully!";
    header("Location: employees.php");
    exit;
  }
}

// Get success message from session
if (isset($_SESSION['success_msg'])) {
  $success_msg = $_SESSION['success_msg'];
  unset($_SESSION['success_msg']);
}

// Edit mode
$edit = null;
if (isset($_GET['edit'])) {
  $id = intval($_GET['edit']);
  if ($id) {
    $edit = $conn->query("SELECT * FROM employees WHERE id=$id")->fetch_assoc();
  }
}

// Search: only by code or name
$search = trim($_GET['search'] ?? '');
$where = "WHERE e.deleted_at IS NULL";
if ($search) {
  $s = $conn->real_escape_string($search);
  $where .= " AND (e.employee_id LIKE '%$s%' OR e.surname LIKE '%$s%' OR e.first_name LIKE '%$s%' OR e.emp_name LIKE '%$s%')";
}

$employees = $conn->query("
    SELECT e.* 
    FROM employees e
    $where 
    ORDER BY e.surname ASC, e.first_name ASC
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

.content-card { 
  background: #fff;
  border-radius: 0.5rem;
  padding: 1.5rem;
  box-shadow: var(--card-shadow);
  margin-bottom: 1.5rem;
  transition: box-shadow 0.3s ease;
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

.btn.secondary { 
  background: var(--secondary);
}

.btn.secondary:hover { 
  background: var(--secondary-dark);
}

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
  gap: 0.75rem;
  flex-wrap: nowrap;
  align-items: center;
  flex: 1;
  min-width: 300px;
}

.search-form input {
  padding: 0.5rem 0.75rem;
  border: 1px solid var(--border);
  border-radius: 0.375rem;
  flex: 1;
  font-size: 0.9rem;
}

.search-form input:focus {
  outline: none;
  border-color: var(--primary);
  box-shadow: 0 0 0 0.2rem rgba(30, 143, 74, 0.25);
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
  padding: 1rem;
  font-weight: 600;
  text-transform: uppercase;
  font-size: 0.875rem;
  letter-spacing: 0.5px;
  cursor: pointer;
  transition: all 0.2s ease-in-out;
  user-select: none;
}

.table th:hover {
  background: var(--primary-dark);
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
  font-size: 0.9rem;
}

.table tr:nth-child(even) { 
  background: var(--light);
}

.table tr:hover {
  background-color: rgba(30, 143, 74, 0.05);
}

.empty-state {
  text-align: center;
  padding: 2rem;
  color: var(--secondary);
  background: var(--light);
  border-radius: 0.375rem;
  font-size: 0.875rem;
}

/* Action buttons as text in boxes */
.actions-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 6px 8px;
  row-gap: 6px;
  max-width: 320px;
  align-items: center;
}

.action-text-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 4px 8px;
  border-radius: 4px;
  font-size: 0.85rem;
  font-weight: 600;
  background: #f8f9fa;
  border: 1px solid var(--border);
  text-decoration: none;
  cursor: pointer;
  width: 100%;
  transition: all 0.2s ease;
  color: #333;
}

.action-text-btn:hover {
  background: var(--light);
  border-color: var(--primary);
  transform: translateY(-1px);
}

.action-text-btn.edit { border-color: var(--info); color: var(--info); }
.action-text-btn.archive { border-color: var(--danger); color: var(--danger); }
.action-text-btn.records { border-color: #ffc107; color: #856404; }
.action-text-btn.sss { border-color: #0b6b2a; color: #0b6b2a; }
.action-text-btn.pagibig { border-color: #0b57a4; color: #0b57a4; }
.action-text-btn.philhealth { border-color: #b71c1c; color: #b71c1c; }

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

/* Modal styling for add/edit form */
.modal-overlay {
  display: none;
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  background: rgba(0, 0, 0, 0.5);
  z-index: 1000;
  justify-content: center;
  align-items: center;
}

.modal-overlay.active {
  display: flex;
}

.modal-content {
  background: white;
  border-radius: 0.5rem;
  padding: 2rem;
  max-width: 600px;
  width: 90%;
  max-height: 90vh;
  overflow-y: auto;
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
}

.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1.5rem;
  border-bottom: 2px solid var(--primary);
  padding-bottom: 1rem;
}

.modal-header h2 {
  margin: 0;
  color: var(--primary);
  font-size: 1.5rem;
}

.modal-close-btn {
  background: none;
  border: none;
  font-size: 1.5rem;
  cursor: pointer;
  color: var(--secondary);
  padding: 0;
  width: 32px;
  height: 32px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.form-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 1rem;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.form-group label {
  font-size: 0.9rem;
  font-weight: 600;
  color: var(--primary);
}

.form-group input,
.form-group select {
  padding: 0.5rem 0.75rem;
  border: 1px solid var(--border);
  border-radius: 0.375rem;
  font-size: 0.9rem;
  transition: all 0.2s ease;
}

.form-group input:focus,
.form-group select:focus {
  outline: none;
  border-color: var(--primary);
  box-shadow: 0 0 0 0.2rem rgba(30, 143, 74, 0.25);
}

.form-actions {
  display: flex;
  gap: 0.5rem;
  margin-top: 1.5rem;
  border-top: 1px solid var(--border);
  padding-top: 1rem;
  grid-column: 1 / -1;
}

.btn.ghost {
  background: transparent;
  border: 1px solid var(--primary);
  color: var(--primary);
}

.btn.ghost:hover {
  background: var(--primary);
  color: white;
}

.toolbar-buttons {
  display: flex;
  gap: 0.75rem;
  align-items: center;
}

.table-info {
  font-size: 0.9rem;
  color: var(--secondary);
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

@media (max-width: 768px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
  
  .search-toolbar {
    flex-direction: column;
    align-items: stretch;
  }
  
  .search-form {
    flex-direction: column;
  }
  
  .table th, .table td {
    padding: 0.5rem;
    font-size: 0.8rem;
  }
}
</style>
</head>
<body>
<?php include '../includes/sidebar.php'; ?>
<div class="main-area">
<?php include '../includes/header.php'; ?>

<section class="content">
  <div class="content-card">
    <!-- Search Bar -->
    <div class="search-toolbar">
      <form method="GET" class="search-form" id="searchForm">
        <input type="text" name="search" placeholder="Search by code or name..." value="<?= htmlspecialchars($search) ?>" id="searchInput">
      </form>
      <div class="toolbar-buttons">
        <button class="btn" onclick="openAddModal()">
          <i class="fas fa-plus"></i> Add Student
        </button>
        <a href="get_archived_employees.php" class="btn secondary">
          <i class="fas fa-archive"></i> Archived (<?= $total_employees ?>)
        </a>
      </div>
    </div>

    <!-- Employees Table -->
    <table class="table">
      <thead>
        <tr>
          <th onclick="sortTable(0)"><i class="fas fa-barcode"></i> Code <i class="fas fa-sort"></i></th>
          <th onclick="sortTable(1)"><i class="fas fa-user"></i> Name <i class="fas fa-sort"></i></th>
          <th onclick="sortTable(2)"><i class="fas fa-briefcase"></i> Position <i class="fas fa-sort"></i></th>
          <th onclick="sortTable(3)"><i class="fas fa-building"></i> Department <i class="fas fa-sort"></i></th>
          <th onclick="sortTable(4)" style="text-align: right;"><i class="fas fa-money-bill-wave"></i> Salary <i class="fas fa-sort"></i></th>
          <th onclick="sortTable(5)"><i class="fas fa-calendar-alt"></i> Date Hired <i class="fas fa-sort"></i></th>
          <th style="text-align: center;"><i class="fas fa-toggle-on"></i> Status</th>
          <th style="text-align: center;"><i class="fas fa-cog"></i> Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($employees->num_rows): while ($row = $employees->fetch_assoc()): 
          $is_active = ($row['status'] === 'active');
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
            <td style="text-align: right;">₱<?= number_format($row['salary'], 2) ?></td>
            <td><?= htmlspecialchars($row['date_hired']) ?></td>
            <td style="text-align: center;">
              <label class="status-toggle">
                <input type="checkbox" class="status-checkbox" data-emp-id="<?= $row['id'] ?>" <?= $is_active ? 'checked' : '' ?> onchange="toggleStatus(this, <?= $row['id'] ?>)">
                <span class="slider"></span>
              </label>
            </td>
            <td style="text-align: center;">
              <div class="actions-grid">
                <a class="action-text-btn edit" href="#" onclick="openEditModal(<?= $row['id'] ?>); return false;" title="Edit">Edit</a>
                <button type="button" class="action-text-btn archive" onclick="archiveEmployee(<?= $row['id'] ?>)" title="Archive">Archive</button>
                <button type="button" class="action-text-btn records" onclick="viewRecordsModal(<?= $row['id'] ?>)" title="Records">Records</button>
                <a class="action-text-btn sss" href="#" onclick="viewContribution(<?= $row['id'] ?>, 'sss', <?= (float)$row['salary'] ?>, '<?= addslashes($display_name) ?>'); return false;" title="SSS">SSS</a>
                <a class="action-text-btn pagibig" href="#" onclick="viewContribution(<?= $row['id'] ?>, 'pagibig', <?= (float)$row['salary'] ?>, '<?= addslashes($display_name) ?>'); return false;" title="Pag-IBIG">Pag-IBIG</a>
                <a class="action-text-btn philhealth" href="#" onclick="viewContribution(<?= $row['id'] ?>, 'philhealth', <?= (float)$row['salary'] ?>, '<?= addslashes($display_name) ?>'); return false;" title="PhilHealth">PhilHealth</a>
              </div>
            </td>
          </tr>
        <?php endwhile; else: ?>
          <tr>
            <td colspan="8" class="empty-state">
              <i class="fas fa-folder-open"></i> No employees found
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Add/Edit Employee Modal -->
<div class="modal-overlay" id="employeeModal">
  <div class="modal-content">
    <div class="modal-header">
      <h2 id="modalTitle">Add Student</h2>
      <button class="modal-close-btn" onclick="closeEmployeeModal()">&times;</button>
    </div>
    
    <form method="POST" id="employeeForm" class="form-grid">
      <input type="hidden" name="id" id="form_id" value="">
      
      <div class="form-group">
        <label for="form_employee_code">Employee Code</label>
        <input type="text" id="form_employee_code" name="employee_id" placeholder="Enter Employee Code (optional)">
      </div>
      
      <div class="form-group">
        <label for="form_surname">Surname <span style="color: var(--danger);">*</span></label>
        <input type="text" id="form_surname" name="surname" placeholder="Enter Surname" required onchange="capitalizeWords(this)">
      </div>

      <div class="form-group">
        <label for="form_first_name">First Name <span style="color: var(--danger);">*</span></label>
        <input type="text" id="form_first_name" name="first_name" placeholder="Enter First Name" required onchange="capitalizeWords(this)">
      </div>

      <div class="form-group">
        <label for="form_middle_initial">Middle Name</label>
        <input type="text" id="form_middle_initial" name="middle_initial" placeholder="Enter Middle Name" onchange="capitalizeWords(this)">
      </div>

      <div class="form-group">
        <label for="form_suffix">Suffix</label>
        <select id="form_suffix" name="suffix">
          <option value="">-- No Suffix --</option>
          <option value="Jr.">Jr. (Junior)</option>
          <option value="Sr.">Sr. (Senior)</option>
          <option value="I">I</option>
          <option value="II">II</option>
          <option value="III">III</option>
          <option value="IV">IV</option>
          <option value="V">V</option>
          <option value="VI">VI</option>
          <option value="VII">VII</option>
          <option value="VIII">VIII</option>
          <option value="IX">IX</option>
          <option value="X">X</option>
        </select>
      </div>

      <div class="form-group">
        <label for="form_department">Department <span style="color: var(--danger);">*</span></label>
        <select name="department" id="form_department" required onchange="handleDeptChange()">
          <option value="">Select Department</option>
          <?php
          $departments->data_seek(0);
          while ($d = $departments->fetch_assoc()):
            echo "<option value='".htmlspecialchars($d['name'])."'>".htmlspecialchars($d['name'])."</option>";
          endwhile;
          ?>
        </select>
      </div>

      <div class="form-group">
        <label for="form_position">Position <span style="color: var(--danger);">*</span></label>
        <select name="position" id="form_position" required>
          <option value="">Select Department First</option>
        </select>
      </div>

      <div class="form-group">
        <label for="form_salary">Salary (₱)</label>
        <input type="number" name="salary" id="form_salary" step="0.01" min="0" placeholder="Auto-filled from position" required>
      </div>

      <div class="form-group">
        <label for="form_date_hired">Date Hired</label>
        <input type="date" id="form_date_hired" name="date_hired" value="<?= date('Y-m-d') ?>" required>
      </div>

      <div class="form-actions">
        <button class="btn" type="submit" id="submitBtn" name="add_employee">
          <i class="fas fa-plus"></i> Add Student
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
      Swal.fire({
        icon: 'success',
        title: 'Success',
        text: '<?php echo addslashes($success_msg); ?>',
        timer: 2000
      });
    });
  </script>
<?php endif; ?>

<script>
const deptSelect = document.getElementById("form_department");
const posSelect = document.getElementById("form_position");
const salaryInput = document.getElementById("form_salary");

// Modal functions
function openAddModal() {
  document.getElementById('modalTitle').textContent = 'Add Student';
  document.getElementById('submitBtn').innerHTML = '<i class="fas fa-plus"></i> Add Student';
  document.getElementById('submitBtn').name = 'add_employee';
  document.getElementById('employeeForm').reset();
  document.getElementById('form_id').value = '';
  document.getElementById('form_date_hired').value = new Date().toISOString().split('T')[0];
  document.getElementById('employeeModal').classList.add('active');
}

function openEditModal(empId) {
  fetch(`get_employee_data.php?id=${empId}`)
    .then(res => res.json())
    .then(data => {
      if (data.success) {
        const emp = data.data;
        document.getElementById('modalTitle').textContent = 'Edit Student';
        document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Update Student';
        document.getElementById('submitBtn').name = 'update_employee';
        document.getElementById('form_id').value = emp.id;
        document.getElementById('form_employee_code').value = emp.employee_id || '';
        document.getElementById('form_surname').value = emp.surname || '';
        document.getElementById('form_first_name').value = emp.first_name || '';
        document.getElementById('form_middle_initial').value = emp.middle_initial || '';
        document.getElementById('form_suffix').value = emp.suffix || '';
        document.getElementById('form_department').value = emp.department || '';
        document.getElementById('form_date_hired').value = emp.date_hired || '';
        
        handleDeptChange(emp.position, emp.salary);
        document.getElementById('employeeModal').classList.add('active');
      }
    });
}

function closeEmployeeModal() {
  document.getElementById('employeeModal').classList.remove('active');
}

function capitalizeWords(input) {
  const words = input.value.trim().split(/\s+/);
  const capitalized = words.map(word => {
    if (word.length === 0) return '';
    return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
  }).join(' ');
  input.value = capitalized;
}

function loadPositions(deptName, selectedPos = '', selectedSalary = '') {
  posSelect.disabled = true;
  posSelect.innerHTML = '<option value="">Loading...</option>';

  if (!deptName) {
    posSelect.innerHTML = '<option value="">Select Department First</option>';
    posSelect.disabled = true;
    return;
  }

  fetch(`get_positions_by_dept.php?department=${encodeURIComponent(deptName)}`)
    .then(res => res.json())
    .then(data => {
      posSelect.innerHTML = '<option value="">Select Position</option>';
      if (!data || data.length === 0) {
        posSelect.disabled = true;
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
      
      if (selectedPos && selectedSalary) {
        salaryInput.value = selectedSalary;
      }
      
      posSelect.disabled = false;
    })
    .catch(err => {
      console.error('Error loading positions:', err);
      posSelect.innerHTML = '<option value="">Error loading positions</option>';
      posSelect.disabled = true;
    });
}

function handleDeptChange(selectedPos = '', selectedSalary = '') {
  const dept = document.getElementById('form_department').value;
  if (dept) {
    loadPositions(dept, selectedPos, selectedSalary);
  } else {
    posSelect.innerHTML = '<option value="">Select Department First</option>';
    posSelect.disabled = true;
    salaryInput.value = '';
  }
}

deptSelect.addEventListener("change", () => handleDeptChange());

posSelect.addEventListener("change", e => {
  const sel = posSelect.options[posSelect.selectedIndex];
  salaryInput.value = sel.dataset.salary || '';
});

// Employee form submission
document.getElementById('employeeForm').addEventListener('submit', function(e) {
  const isUpdate = this.submitBtn.name === 'update_employee';
  const name = this.submitBtn.name;
  this.submitBtn = this.querySelector('[type="submit"]');
  this.submitBtn.name = name;
});

// Table sorting
function sortTable(columnIndex) {
  const table = document.querySelector('table tbody');
  const rows = Array.from(table.querySelectorAll('tr'));
  
  const isAscending = !table.dataset.sortAsc;
  table.dataset.sortAsc = isAscending ? 'true' : 'false';
  table.dataset.sortCol = columnIndex;

  rows.sort((a, b) => {
    let aVal = a.cells[columnIndex].textContent.trim();
    let bVal = b.cells[columnIndex].textContent.trim();
    
    // Handle currency
    if (aVal.includes('₱')) {
      aVal = parseFloat(aVal.replace(/[₱,]/g, ''));
      bVal = parseFloat(bVal.replace(/[₱,]/g, ''));
    }
    
    // Handle dates
    if (aVal.match(/\d{4}-\d{2}-\d{2}/)) {
      aVal = new Date(aVal);
      bVal = new Date(bVal);
    }
    
    if (typeof aVal === 'number' && typeof bVal === 'number') {
      return isAscending ? aVal - bVal : bVal - aVal;
    }
    
    return isAscending ? aVal.localeCompare(bVal) : bVal.localeCompare(aVal);
  });

  rows.forEach(row => table.appendChild(row));
}

// Status and Archive
function toggleStatus(checkbox, empId) {
  const isChecked = checkbox.checked;
  Swal.fire({
    title: isChecked ? 'Restore Employee' : 'Deactivate Employee',
    text: isChecked ? 'Restore to active?' : 'Deactivate this employee?',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: isChecked ? '#28a745' : '#6c757d',
    cancelButtonColor: '#6c757d',
    confirmButtonText: isChecked ? 'Yes, Restore' : 'Yes, Deactivate',
  }).then((result) => {
    if (result.isConfirmed) {
      const action = isChecked ? 'restore' : 'deactivate';
      fetch('update_employee_status.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=${action}&emp_id=${empId}`
      })
      .then(res => res.json())
      .then(data => {
        if (data.success) {
          Swal.fire('Success', data.message, 'success').then(() => location.reload());
        } else {
          Swal.fire('Error', data.message, 'error');
          checkbox.checked = !checkbox.checked;
        }
      })
      .catch(err => {
        Swal.fire('Error', err.message, 'error');
        checkbox.checked = !checkbox.checked;
      });
    } else {
      checkbox.checked = !checkbox.checked;
    }
  });
}

function archiveEmployee(empId) {
  Swal.fire({
    title: 'Archive Employee',
    text: 'Are you sure you want to archive this employee?',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#dc3545',
    confirmButtonText: 'Archive',
  }).then((result) => {
    if (result.isConfirmed) {
      window.location.href = `employees.php?delete=${empId}`;
    }
  });
}

function viewRecordsModal(empId) {
  Swal.fire({
    title: 'Payroll Records',
    html: '<div id="payroll-records" style="text-align: left; max-height: 400px; overflow-y: auto;">Loading...</div>',
    width: 800,
    showCloseButton: true,
    confirmButtonText: 'Close',
  });

  fetch(`get_employee_payroll_records.php?emp_id=${empId}`)
    .then(res => res.text())
    .then(html => {
      document.getElementById('payroll-records').innerHTML = html;
    })
    .catch(err => {
      document.getElementById('payroll-records').innerHTML = '<div style="color: red;">Error loading records</div>';
    });
}

function viewContribution(empId, type, salary, displayName) {
  const titleMap = { sss: 'SSS', pagibig: 'Pag-IBIG', philhealth: 'PhilHealth' };
  
  Swal.fire({
    title: `${titleMap[type]} Contribution`,
    html: '<div id="contrib-modal" style="text-align: left; min-height: 120px;">Loading...</div>',
    width: 1100,
    showCloseButton: true,
    confirmButtonText: 'Close',
  });

  fetch(`../get_employee_contributions.php?emp_id=${empId}&type=${type}`)
    .then(res => res.text())
    .then(html => {
      document.getElementById('contrib-modal').innerHTML = html;
    })
    .catch(err => {
      document.getElementById('contrib-modal').innerHTML = '<div style="color: red;">Error loading contributions</div>';
    });
}

// Live search
document.getElementById('searchInput').addEventListener('input', function() {
  const query = this.value;
  const form = document.getElementById('searchForm');
  if (query) {
    form.submit();
  }
});

// Close modal on outside click
document.getElementById('employeeModal').addEventListener('click', function(e) {
  if (e.target === this) {
    closeEmployeeModal();
  }
});

// Close modals on Escape key
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    closeEmployeeModal();
  }
});
</script>

<?php include '../includes/footer.php'; ?>
</body>
</html>
