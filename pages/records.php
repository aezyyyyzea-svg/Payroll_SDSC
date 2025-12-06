<?php
include '../config/db.php';
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

// Fetch payroll records joined with employee names
$sql = "
    SELECT r.*, e.emp_name, e.employee_id as emp_code
    FROM payroll_records r
    LEFT JOIN employees e ON r.emp_id = e.id
    ORDER BY r.created_at DESC, r.id DESC
";
$result = $conn->query($sql);

?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Payroll Records - Payroll System</title>
<link rel="stylesheet" href="../style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
<?php include '../includes/sidebar.php'; ?>
<div class="main-area">
<?php include '../includes/header.php'; ?>
<section class="content">
  <div class="content-card">
    <h2>Payroll Records</h2>
    <div style="margin-bottom:10px; display:flex; justify-content:flex-end; gap:8px;">
      <a href="payroll.php" class="btn"><i class="fas fa-arrow-left"></i> Back to Payroll</a>
      <button class="btn" onclick="window.location.reload();"><i class="fas fa-sync"></i> Refresh</button>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>#</th>
            <th>Employee</th>
            <th>Emp Code</th>
            <th>Pay Date</th>
            <th>Hours</th>
            <th>Gross</th>
            <th>Deductions</th>
            <th>Net Pay</th>
            <th>Created</th>
          </tr>
        </thead>
        <tbody>
<?php
if ($result && $result->num_rows > 0) {
  $i = 1;
  while ($row = $result->fetch_assoc()) {
    echo '<tr>';
    echo '<td>' . ($i++) . '</td>';
    echo '<td>' . htmlspecialchars($row['emp_name'] ?? 'Unknown') . '</td>';
    echo '<td>' . htmlspecialchars($row['emp_code'] ?? '') . '</td>';
    echo '<td>' . htmlspecialchars(date('M d, Y', strtotime($row['pay_date']))) . '</td>';
    echo '<td>' . htmlspecialchars(number_format(floatval($row['hours_worked'] ?? 0),2)) . '</td>';
    echo '<td>₱' . number_format(floatval($row['gross_pay'] ?? 0),2) . '</td>';
    echo '<td>₱' . number_format(floatval($row['total_deductions'] ?? 0),2) . '</td>';
    echo '<td><b>₱' . number_format(floatval($row['net_pay'] ?? 0),2) . '</b></td>';
    echo '<td>' . htmlspecialchars(date('M d, Y H:i', strtotime($row['created_at'] ?? $row['pay_date']))) . '</td>';
    echo '</tr>';
  }
} else {
  echo '<tr><td colspan="9" style="text-align:center; padding:20px;">No payroll records found.</td></tr>';
}
?>
        </tbody>
      </table>
    </div>
  </div>
</section>
</div>
</body>
</html>