<?php
include '../config/db.php';
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

$archived_employees = $conn->query("
    SELECT * FROM employees 
    WHERE deleted_at IS NOT NULL 
    ORDER BY deleted_at DESC
");
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Archived Employees - SDSC Payroll</title>
<link rel="stylesheet" href="../style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<style>
:root {
  --primary: #1e8f4a;
  --primary-dark: #166c36;
  --secondary: #6c757d;
  --danger: #dc3545;
  --warning: #ffc107;
  --card-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
}

body { 
  font-family: "Poppins", sans-serif; 
  background: #f8f9fa; 
  margin: 0;
}

.content-card { 
  background: #fff;
  border-radius: 0.5rem;
  padding: 1.5rem;
  box-shadow: var(--card-shadow);
  margin-bottom: 1.5rem;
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
}

.btn:hover { 
  background: var(--primary-dark);
  transform: translateY(-1px);
}

.btn.secondary { 
  background: var(--secondary);
}

.btn.secondary:hover { 
  background: #555;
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
}

.table td { 
  border: 1px solid #dee2e6;
  padding: 0.75rem 1rem;
  font-size: 0.875rem;
}

.table tr:nth-child(even) { 
  background: #f8f9fa;
}

.table tr:hover {
  background-color: rgba(30, 143, 74, 0.05);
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
  cursor: pointer;
  border: none;
}

.action-link.restore {
  background: var(--warning);
}

.action-link.restore:hover {
  background: #e0a800;
}

.empty-state {
  text-align: center;
  padding: 2rem;
  color: var(--secondary);
  background: #f8f9fa;
  border-radius: 0.375rem;
}
</style>
</head>
<body>
<?php include '../includes/sidebar.php'; ?>
<div class="main-area">
<?php include '../includes/header.php'; ?>

<section class="content">
  <div class="content-card">
    <h2><i class="fas fa-archive"></i> Archived Employees</h2>
    <a href="employees.php" class="btn ghost">
      <i class="fas fa-arrow-left"></i> Back to Employees
    </a>
  </div>

  <div class="content-card">
    <table class="table">
      <thead>
        <tr>
          <th><i class="fas fa-user"></i> Name</th>
          <th><i class="fas fa-briefcase"></i> Position</th>
          <th><i class="fas fa-building"></i> Department</th>
          <th><i class="fas fa-money-bill-wave"></i> Salary</th>
          <th><i class="fas fa-calendar-alt"></i> Archived Date</th>
          <th><i class="fas fa-cog"></i> Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($archived_employees->num_rows): while ($row = $archived_employees->fetch_assoc()): ?>
          <tr>
            <td><?= htmlspecialchars($row['emp_name']) ?></td>
            <td><?= htmlspecialchars($row['position']) ?></td>
            <td><?= htmlspecialchars($row['department']) ?></td>
            <td>₱<?= number_format($row['salary'], 2) ?></td>
            <td><?= date('M d, Y H:i', strtotime($row['deleted_at'])) ?></td>
            <td>
              <button class="action-link restore" onclick="restoreEmployee(<?= $row['id'] ?>)">
                <i class="fas fa-undo"></i> Restore
              </button>
            </td>
          </tr>
        <?php endwhile; else: ?>
          <tr>
            <td colspan="6" class="empty-state">
              <i class="fas fa-box-open" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
              No archived employees
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
</div>

<script>
function restoreEmployee(empId) {
  if (!confirm('Are you sure you want to restore this employee?')) return;
  
  fetch('update_employee_status.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'action=restore&emp_id=' + empId
  })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      alert(data.message);
      location.reload();
    } else {
      alert('Error: ' + data.message);
    }
  })
  .catch(err => alert('Error: ' + err.message));
}
</script>

<?php include '../includes/footer.php'; ?>
</body>
</html>
