<?php
// get_employee_payroll_records.php
// Returns HTML snippet (header + table) for payroll records of a given employee (modal)
require_once '../config/db.php';

$emp_id = isset($_GET['emp_id']) ? intval($_GET['emp_id']) : 0;
if (!$emp_id) {
  echo '<div style="color:red;">Invalid employee ID.</div>';
  exit;
}

$export = isset($_GET['export']) && $_GET['export'] == '1';

// Fetch employee info
$emp_q = $conn->query("SELECT employee_id, surname, first_name, middle_initial, department, position, salary FROM employees WHERE id = $emp_id");
if (!$emp_q || $emp_q->num_rows === 0) {
  echo '<div class="empty-state"><i class="fas fa-folder-open"></i> Employee not found.</div>';
  exit;
}
$emp = $emp_q->fetch_assoc();

// Fetch payroll records (include withholding and deductions if present)
// Use 'tax' column (existing) instead of non-existent 'withholding'
$rec_q = $conn->query("SELECT p.id, p.net_pay, p.pay_date, COALESCE(p.tax,0) AS tax, COALESCE(p.sss,0) AS sss, COALESCE(p.philhealth,0) AS philhealth, COALESCE(p.pagibig,0) AS pagibig, COALESCE(p.deductions,0) AS deductions, COALESCE(p.basic_pay, e.salary) as basic_salary FROM payrolls p JOIN employees e ON p.emp_id = e.id WHERE p.emp_id = $emp_id ORDER BY p.pay_date DESC");

if ($export) {
  // Printable page (user can print to PDF)
  echo '<!doctype html><html><head><meta charset="utf-8"><title>Payroll Records - ' . htmlspecialchars($emp['employee_id']) . '</title>';
  // Use main stylesheet for consistent look; add print adjustments
  echo '<link rel="stylesheet" href="../style.css">';
  echo '<style>@media print{ .no-print{display:none!important;} body{margin:0;padding:0;} .page{padding:12mm;} }';
  echo 'body{font-family: Poppins, Arial, Helvetica, sans-serif; color:#222;} .print-header{display:flex;align-items:center;gap:12px;margin-bottom:6px;justify-content:center;text-align:center;} .print-header img{height:48px;} .print-title{font-size:1.3rem;color:var(--primary);font-weight:700;} .info{font-size:0.98rem;margin-bottom:8px;} table{width:100%;border-collapse:collapse;font-size:0.95rem;margin-top:8px;} th,td{border:1px solid #e6e6e6;padding:10px;text-align:left;} th{background:#fafafa;color:#333;}';
  echo '</style>';
  echo '</head><body><div class="page">';
  // header with logo and app title centered to match system look
  $logoPath = '../images/Logo.png';
  if (file_exists(__DIR__ . '/../images/Logo.png')) {
    echo '<div class="print-header"><img src="' . $logoPath . '" alt="Logo"><div class="print-title">SDSC Payroll System</div></div>';
  } else {
    echo '<div class="print-header"><div class="print-title">SDSC Payroll System</div></div>';
  }
  // Employee details (labels on separate lines)
  echo '<div class="info">';
  echo '<div style="margin-bottom:6px;"><strong>Code:</strong> ' . htmlspecialchars($emp['employee_id']) . '</div>';
  echo '<div style="margin-bottom:6px;"><strong>Name:</strong> ' . htmlspecialchars($emp['surname'] . ', ' . $emp['first_name'] . (trim($emp['middle_initial']) ? ' ' . strtoupper(substr($emp['middle_initial'],0,1)) . '.' : '')) . '</div>';
  echo '<div style="margin-bottom:6px;"><strong>Department:</strong> ' . htmlspecialchars($emp['department']) . '</div>';
  echo '<div style="margin-bottom:10px;"><strong>Position:</strong> ' . htmlspecialchars($emp['position']) . '</div>';
  echo '</div>';

  if (!$rec_q || $rec_q->num_rows === 0) {
    echo '<div style="color:#666;">No payroll records found for this employee.</div>';
  } else {
    // collect records to compute totals and render table
    $records = [];
    while ($row = $rec_q->fetch_assoc()) {
      $records[] = $row;
    }

    echo '<table><thead><tr><th style="width:20%;">Basic Salary</th><th style="width:10%;">SSS</th><th style="width:12%;">PhilHealth</th><th style="width:10%;">Pag-IBIG</th><th style="width:12%;">Deductions</th><th style="width:10%;">Net Pay</th><th style="width:16%;">Pay Date</th></tr></thead><tbody>';
    foreach ($records as $r) {
      echo '<tr>';
      echo '<td>₱' . number_format($r['basic_salary'], 2) . '</td>';
      echo '<td>₱' . number_format($r['sss'], 2) . '</td>';
      echo '<td>₱' . number_format($r['philhealth'], 2) . '</td>';
      echo '<td>₱' . number_format($r['pagibig'], 2) . '</td>';
      echo '<td>₱' . number_format($r['deductions'], 2) . '</td>';
      echo '<td>₱' . number_format($r['net_pay'], 2) . '</td>';
      echo '<td>' . date('M d, Y', strtotime($r['pay_date'])) . '</td>';
      echo '</tr>';
    }
    echo '</tbody></table>';

    // compute summary
    $total_basic = 0.0; $total_tax = 0.0; $total_sss = 0.0; $total_ph = 0.0; $total_pagibig = 0.0; $total_deductions = 0.0; $total_net = 0.0;
    foreach ($records as $r) {
      $total_basic += floatval($r['basic_salary']);
      $total_tax += floatval($r['tax']);
      $total_sss += floatval($r['sss']);
      $total_ph += floatval($r['philhealth']);
      $total_pagibig += floatval($r['pagibig']);
      $total_deductions += floatval($r['deductions']);
      $total_net += floatval($r['net_pay']);
    }

    // simplified, easier-to-read totals table
    echo '<div style="margin-top:12px;padding:12px;border:1px solid #eee;border-radius:6px;background:#fafafa;font-size:0.95rem;">';
    echo '<table style="width:100%;border-collapse:collapse;font-size:0.95rem;">';
    echo '<tbody>';
    echo '<tr><td style="padding:6px 8px;width:50%;border-bottom:1px solid #eee;"><strong>Total Basic</strong></td><td style="padding:6px 8px;width:50%;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_basic,2) . '</td></tr>';
    echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total Tax</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_tax,2) . '</td></tr>';
    echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total SSS</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_sss,2) . '</td></tr>';
    echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total PhilHealth</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_ph,2) . '</td></tr>';
    echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total Pag-IBIG</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_pagibig,2) . '</td></tr>';
    echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total Deductions</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_deductions,2) . '</td></tr>';
    echo '<tr><td style="padding:6px 8px;"><strong>Total Net Pay</strong></td><td style="padding:6px 8px;text-align:right;">₱' . number_format($total_net,2) . '</td></tr>';
    echo '</tbody></table>';
    $count = count($records);
    $avg_net = $count ? $total_net / $count : 0;
    echo '<div style="margin-top:8px;color:#666;font-size:0.9rem;">Records: ' . $count . ' • Average Net: ₱' . number_format($avg_net,2) . '</div>';
    echo '</div>';
  }
  echo '</div>'; // .page
  echo '<script>window.onload = function(){ setTimeout(()=>window.print(),300); }</script>';
  echo '</body></html>';
  exit;
}

// Modal snippet (no main header as requested)
echo '<div style="font-size:1rem; color:#222; margin-bottom:8px;">';
echo '<div style="margin-bottom:6px;"><strong>(' . htmlspecialchars($emp['employee_id']) . ')</strong> ' . htmlspecialchars($emp['surname'] . ', ' . $emp['first_name'] . (trim($emp['middle_initial']) ? ' ' . strtoupper(substr($emp['middle_initial'],0,1)) . '.' : '')) . '</div>';
echo '<div style="margin-bottom:6px;"><strong>Department:</strong> ' . htmlspecialchars($emp['department']) . '</div>';
echo '<div style="margin-bottom:10px;"><strong>Position:</strong> ' . htmlspecialchars($emp['position']) . '</div>';
// Export button (opens printable page)
echo '<div style="text-align:right;margin-bottom:8px;"><a href="get_employee_payroll_records.php?emp_id=' . $emp_id . '&export=1" target="_blank" class="btn small" style="background:#dc3545;color:#fff;text-decoration:none;padding:6px 10px;border-radius:4px;"><i class="fas fa-file-pdf"></i> Export PDF</a></div>';

if (!$rec_q || $rec_q->num_rows === 0) {
  echo '<div class="empty-state"><i class="fas fa-inbox"></i> No payroll records found for this employee.</div>';
  exit;
}

// collect records for modal view as well
$records = [];
while ($row = $rec_q->fetch_assoc()) {
  $records[] = $row;
}

// Table with Basic Salary | Taxes | Deductions | Net Pay | Pay Date
echo '<table class="table" style="margin-top:0; font-size:0.95rem;">';
echo '<thead><tr><th style="min-width:110px;">Basic Salary</th><th>SSS</th><th>PhilHealth</th><th>Pag-IBIG</th><th>Deductions</th><th>Net Pay</th><th>Pay Date</th></tr></thead><tbody>';
foreach ($records as $r) {
  echo '<tr>';
  echo '<td>₱' . number_format($r['basic_salary'], 2) . '</td>';
  echo '<td>₱' . number_format($r['sss'], 2) . '</td>';
  echo '<td>₱' . number_format($r['philhealth'], 2) . '</td>';
  echo '<td>₱' . number_format($r['pagibig'], 2) . '</td>';
  echo '<td>₱' . number_format($r['deductions'], 2) . '</td>';
  echo '<td>₱' . number_format($r['net_pay'], 2) . '</td>';
  echo '<td>' . date('M d, Y', strtotime($r['pay_date'])) . '</td>';
  echo '</tr>';
}
echo '</tbody></table>';

// compute summary / payslip for modal
// ...existing code...
$total_basic = 0.0; $total_sss = 0.0; $total_ph = 0.0; $total_pagibig = 0.0; $total_deductions = 0.0; $total_net = 0.0;
foreach ($records as $r) {
  $total_basic += floatval($r['basic_salary']);
  $total_sss += floatval($r['sss']);
  $total_ph += floatval($r['philhealth']);
  $total_pagibig += floatval($r['pagibig']);
  $total_deductions += floatval($r['deductions']);
  $total_net += floatval($r['net_pay']);
}

echo '<div style="margin-top:12px;padding:12px;border:1px solid #eee;border-radius:6px;background:#fafafa;font-size:0.95rem;">';
echo '<table style="width:100%;border-collapse:collapse;font-size:0.95rem;">';
echo '<tbody>';
echo '<tr><td style="padding:6px 8px;width:50%;border-bottom:1px solid #eee;"><strong>Total Basic</strong></td><td style="padding:6px 8px;width:50%;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_basic,2) . '</td></tr>';
echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total SSS</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_sss,2) . '</td></tr>';
echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total PhilHealth</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_ph,2) . '</td></tr>';
echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total Pag-IBIG</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_pagibig,2) . '</td></tr>';
echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total Deductions</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($total_deductions,2) . '</td></tr>';
echo '<tr><td style="padding:6px 8px;"><strong>Total Net Pay</strong></td><td style="padding:6px 8px;text-align:right;">₱' . number_format($total_net,2) . '</td></tr>';
echo '</tbody></table>';
$count = count($records);
$avg_net = $count ? $total_net / $count : 0;
echo '<div style="margin-top:8px;color:#666;font-size:0.9rem;">Records: ' . $count . ' • Average Net: ₱' . number_format($avg_net,2) . '</div>';
echo '</div>';
?>
<script>
function editPayrollRecord(id) {
  Swal.fire('Edit Payroll Record', 'Edit functionality coming soon.', 'info');
}
function archivePayrollRecord(id) {
  Swal.fire('Archive Payroll Record', 'Archive functionality coming soon.', 'info');
}
function viewPayrollRecordDetails(id) {
  Swal.fire('Payroll Record Details', 'Details functionality coming soon.', 'info');
}
</script>
