<?php
require 'config/db.php';

header('Content-Type: text/html; charset=utf-8');

$emp_id = isset($_GET['emp_id']) ? intval($_GET['emp_id']) : 0;
$type = isset($_GET['type']) ? strtolower(trim($_GET['type'])) : '';
$print = isset($_GET['print']) && $_GET['print'] == '1';

$valid = ['sss','philhealth','pagibig'];
if (!$emp_id || !in_array($type, $valid)) {
    echo '<div style="color:#c00;font-weight:600;">Invalid request</div>';
    exit;
}

// Map to payrolls column
$col = $type;

$stmt = $conn->prepare("SELECT id, pay_date, basic_pay, COALESCE($col,0) AS ee, COALESCE(deductions,0) AS deductions, COALESCE(net_pay,0) AS net_pay FROM payrolls WHERE emp_id = ? ORDER BY pay_date DESC, id DESC");
$stmt->bind_param('i', $emp_id);
$stmt->execute();
$res = $stmt->get_result();

$emp = $conn->query("SELECT employee_id, emp_name FROM employees WHERE id = " . intval($emp_id))->fetch_assoc();

// For print mode include full HTML wrapper and styles
if ($print) {
  $titleMap = ['sss' => 'SSS Contribution', 'pagibig' => 'Pag-IBIG Contribution', 'philhealth' => 'PhilHealth Contribution'];
  $title = $titleMap[$type] ?? 'Contribution Records';

  // collect records for print output
  $records = [];
  while ($r = $res->fetch_assoc()) {
    $records[] = $r;
  }

  // render printable HTML similar to payroll records export
  echo '<!doctype html><html><head><meta charset="utf-8"><title>' . htmlspecialchars($title) . ' - ' . htmlspecialchars($emp['emp_name'] ?? '') . '</title>';
  // include main stylesheet for consistent look
  echo '<link rel="stylesheet" href="../style.css">';
  echo '<style>@media print{ .no-print{display:none!important;} body{margin:0;padding:0;} .page{padding:12mm;} }';
  echo 'body{font-family: Poppins, Arial, Helvetica, sans-serif; color:#222;} .print-header{display:flex;align-items:center;gap:12px;margin-bottom:6px;justify-content:center;text-align:center;} .print-header img{height:48px;} .print-title{font-size:1.3rem;color:var(--primary);font-weight:700;} .info{font-size:0.98rem;margin-bottom:8px;} table{width:100%;border-collapse:collapse;font-size:0.95rem;margin-top:8px;} th,td{border:1px solid #e6e6e6;padding:10px;text-align:left;} th{background:#fafafa;color:#333;}';
  echo '</style></head><body><div class="page">';

  // header with logo and app title
  $logoPath = '../images/Logo.png';
  if (file_exists(__DIR__ . '/../images/Logo.png')) {
    echo '<div class="print-header"><img src="' . $logoPath . '" alt="Logo"><div class="print-title">SDSC Payroll System</div></div>';
  } else {
    echo '<div class="print-header"><div class="print-title">SDSC Payroll System</div></div>';
  }

  // Employee details
  echo '<div class="info">';
  echo '<div style="margin-bottom:6px;"><strong>Employee:</strong> ' . htmlspecialchars($emp['emp_name'] ?? '-') . ' (' . htmlspecialchars($emp['employee_id'] ?? '-') . ')</div>';
  echo '<div style="margin-bottom:6px;"><strong>Contribution:</strong> ' . htmlspecialchars($title) . '</div>';
  echo '</div>';

  if (empty($records)) {
    echo '<div style="color:#666;">No contribution records found for this employee.</div>';
    echo '</div></body></html>';
    exit;
  }

  // render table depending on contribution type
  if ($type === 'sss') {
    echo '<table><thead><tr><th>Payroll ID</th><th>Payroll Month</th><th>Employee ID</th><th>Salary</th><th>Salary Credit Regular</th><th>Salary Credit WISP</th><th>Employer Regular</th><th>Employer WISP</th><th>Employer EC</th><th>Employee Regular</th><th>Employee WISP</th><th>Employer Total</th><th>Employee Total</th><th>Total Contribution</th></tr></thead><tbody>';
    $sum_emp_reg = 0.0; $sum_emp_wisp = 0.0; $sum_emp_total = 0.0; $sum_employer_total = 0.0; $sum_total_contrib = 0.0;
    foreach ($records as $r) {
      $month = date('M', strtotime($r['pay_date']));
      $year = date('Y', strtotime($r['pay_date']));
      $salary_val = floatval($r['basic_pay']);
      $employee_regular = floatval($r['ee']);
      // missing detailed fields
      $salary_credit_regular = '-';
      $salary_credit_wisp = '-';
      $employer_regular = 0.0;
      $employer_wisp = 0.0;
      $employer_ec = 0.0;
      $employee_wisp = 0.0;

      $employer_total = $employer_regular + $employer_wisp + $employer_ec;
      $employee_total = $employee_regular + $employee_wisp;
      $total_contribution = $employer_total + $employee_total;

      $sum_emp_reg += $employee_regular;
      $sum_emp_wisp += $employee_wisp;
      $sum_emp_total += $employee_total;
      $sum_employer_total += $employer_total;
      $sum_total_contrib += $total_contribution;

      echo '<tr>';
      echo '<td>' . htmlspecialchars($r['id']) . '</td>';
      echo '<td>' . $month . ' ' . $year . '</td>';
      echo '<td>' . htmlspecialchars($emp['employee_id'] ?? '-') . '</td>';
      echo '<td style="text-align:right;">₱' . number_format($salary_val,2) . '</td>';
      echo '<td style="text-align:right;">-</td>';
      echo '<td style="text-align:right;">-</td>';
      echo '<td style="text-align:right;">-</td>';
      echo '<td style="text-align:right;">-</td>';
      echo '<td style="text-align:right;">-</td>';
      echo '<td style="text-align:right;">₱' . number_format($employee_regular,2) . '</td>';
      echo '<td style="text-align:right;">-</td>';
      echo '<td style="text-align:right;">' . ($employer_total ? '₱'.number_format($employer_total,2) : '-') . '</td>';
      echo '<td style="text-align:right;">₱' . number_format($employee_total,2) . '</td>';
      echo '<td style="text-align:right;">₱' . number_format($total_contribution,2) . '</td>';
      echo '</tr>';
    }
    echo '</tbody></table>';

    // totals block
    echo '<div style="margin-top:12px;padding:12px;border:1px solid #eee;border-radius:6px;background:#fafafa;font-size:0.95rem;">';
    echo '<table style="width:100%;border-collapse:collapse;font-size:0.95rem;"><tbody>';
    echo '<tr><td style="padding:6px 8px;width:50%;border-bottom:1px solid #eee;"><strong>Total Employee Regular</strong></td><td style="padding:6px 8px;width:50%;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($sum_emp_reg,2) . '</td></tr>';
    echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total Employee WISP</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($sum_emp_wisp,2) . '</td></tr>';
    echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total Employer (all)</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($sum_employer_total,2) . '</td></tr>';
    echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total Contribution</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($sum_total_contrib,2) . '</td></tr>';
    echo '</tbody></table>';
    echo '</div>';

    echo '<script>window.onload = function(){ setTimeout(()=>window.print(),400); }</script>';
    echo '</div></body></html>';
    exit;
  } else {
    // default output for other contribution types
    echo '<table><thead><tr><th>Payroll ID</th><th>Payroll Month</th><th>Salary Basis</th><th>Employee Share (EE)</th><th>Employer Share (ER)</th><th>EC</th><th>Total</th></tr></thead><tbody>';
    $sum_ee = 0.0; $sum_total = 0.0;
    foreach ($records as $r) {
      $month = date('M', strtotime($r['pay_date']));
      $year = date('Y', strtotime($r['pay_date']));
      $salary = number_format($r['basic_pay'],2);
      $ee = floatval($r['ee']);
      $total = $ee; // ER/EC not available
      $sum_ee += $ee;
      $sum_total += $total;
      echo '<tr>';
      echo '<td> ' . htmlspecialchars($r['id']) . '</td>';
      echo '<td>' . $month . ' ' . $year . '</td>';
      echo '<td style="text-align:right;">₱' . number_format($r['basic_pay'],2) . '</td>';
      echo '<td style="text-align:right;">₱' . number_format($ee,2) . '</td>';
      echo '<td style="text-align:right;">-</td>';
      echo '<td style="text-align:right;">-</td>';
      echo '<td style="text-align:right;">₱' . number_format($total,2) . '</td>';
      echo '</tr>';
    }
    echo '</tbody></table>';

    // totals block
    echo '<div style="margin-top:12px;padding:12px;border:1px solid #eee;border-radius:6px;background:#fafafa;font-size:0.95rem;">';
    echo '<table style="width:100%;border-collapse:collapse;font-size:0.95rem;"><tbody>';
    echo '<tr><td style="padding:6px 8px;width:50%;border-bottom:1px solid #eee;"><strong>Total Employee Share (EE)</strong></td><td style="padding:6px 8px;width:50%;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($sum_ee,2) . '</td></tr>';
    echo '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;"><strong>Total Contribution (EE+ER)</strong></td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">₱' . number_format($sum_total,2) . '</td></tr>';
    echo '</tbody></table>';
    echo '</div>';

    echo '<script>window.onload = function(){ setTimeout(()=>window.print(),400); }</script>';
    echo '</div></body></html>';
    exit;
  }
}

ob_start();
?>
<div style="text-align:left;">
  <div style="margin-bottom:8px;font-weight:600;">Contribution records</div>
  <?php if (!$print): ?>
    <div style="text-align:right;margin-bottom:8px;"><a href="../get_employee_contributions.php?emp_id=<?= $emp_id ?>&type=<?= htmlspecialchars($type) ?>&print=1" target="_blank" class="btn small" style="background:#dc3545;color:#fff;text-decoration:none;padding:6px 10px;border-radius:4px;"><i class="fas fa-file-pdf"></i> Export PDF</a></div>
  <?php endif; ?>

  <?php if ($res->num_rows): ?>

    <?php if ($type === 'sss'): ?>
      <table style="width:100%;border-collapse:collapse;font-size:0.95rem;">
        <thead>
          <tr style="background:#f6f6f6;font-weight:700;text-align:left;">
            <th style="padding:8px;border:1px solid #e6e6e6;">Payroll ID</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Payroll Month</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Employee ID</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Salary</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Salary Credit Regular</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Salary Credit WISP</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Employer Regular</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Employer WISP</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Employer EC</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Employee Regular</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Employee WISP</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Employer Total</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Employee Total</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Total Contribution</th>
          </tr>
        </thead>
        <tbody>
        <?php
          $sum_emp_reg = 0.0; $sum_emp_wisp = 0.0; $sum_emp_total = 0.0;
          $sum_employer_total = 0.0; $sum_total_contrib = 0.0;
          while ($r = $res->fetch_assoc()):
            $pay_date = $r['pay_date'];
            $month = date('M', strtotime($pay_date));
            $year = date('Y', strtotime($pay_date));
            $salary_val = floatval($r['basic_pay']);
            $salary = number_format($salary_val,2);
            // employee regular contribution stored in payrolls.sss as 'ee' in this query
            $employee_regular = floatval($r['ee']);
            // other fields (MSC, WISP, ER, EC) are not stored in payrolls by default
            $salary_credit_regular = '-';
            $salary_credit_wisp = '-';
            $employer_regular = 0.0;
            $employer_wisp = 0.0;
            $employer_ec = 0.0;
            $employee_wisp = 0.0;

            $employer_total = $employer_regular + $employer_wisp + $employer_ec;
            $employee_total = $employee_regular + $employee_wisp;
            $total_contribution = $employer_total + $employee_total;

            $sum_emp_reg += $employee_regular;
            $sum_emp_wisp += $employee_wisp;
            $sum_emp_total += $employee_total;
            $sum_employer_total += $employer_total;
            $sum_total_contrib += $total_contribution;
        ?>
          <tr>
            <td style="padding:8px;border:1px solid #e6e6e6;"><?= htmlspecialchars($r['id']) ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;"><?= $month ?> <?= $year ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;"><?= htmlspecialchars($emp['employee_id'] ?? '-') ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= $salary ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;"><?= $salary_credit_regular === '-' ? '-' : '₱'.number_format($salary_credit_regular,2) ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;"><?= $salary_credit_wisp === '-' ? '-' : '₱'.number_format($salary_credit_wisp,2) ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;"><?= $employer_regular ? '₱'.number_format($employer_regular,2) : '-' ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;"><?= $employer_wisp ? '₱'.number_format($employer_wisp,2) : '-' ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;"><?= $employer_ec ? '₱'.number_format($employer_ec,2) : '-' ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= number_format($employee_regular,2) ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;"><?= $employee_wisp ? '₱'.number_format($employee_wisp,2) : '-' ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;"><?= $employer_total ? '₱'.number_format($employer_total,2) : '-' ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= number_format($employee_total,2) ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= number_format($total_contribution,2) ?></td>
          </tr>
        <?php endwhile; ?>
        </tbody>
        <tfoot>
          <tr style="background:#fafafa;font-weight:700;">
            <td colspan="9" style="padding:8px;border:1px solid #e6e6e6;text-align:right;">Totals</td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= number_format($sum_emp_reg,2) ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= number_format($sum_emp_wisp,2) ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= number_format($sum_employer_total,2) ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= number_format($sum_emp_total,2) ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= number_format($sum_total_contrib,2) ?></td>
          </tr>
        </tfoot>
      </table>

    <?php else: ?>
      <!-- default table for non-SSS types (keeps previous layout) -->
      <table style="width:100%;border-collapse:collapse;font-size:0.95rem;">
        <thead>
          <tr style="background:#f6f6f6;font-weight:700;text-align:left;">
            <th style="padding:8px;border:1px solid #e6e6e6;">Payroll ID</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Payroll Month</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Salary Basis</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Employee Share (EE)</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Employer Share (ER)</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">EC</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Total</th>
            <th style="padding:8px;border:1px solid #e6e6e6;">Notes</th>
          </tr>
        </thead>
        <tbody>
        <?php while ($r = $res->fetch_assoc()):
            $pay_date = $r['pay_date'];
            $month = date('M', strtotime($pay_date));
            $year = date('Y', strtotime($pay_date));
            $salary = number_format($r['basic_pay'],2);
            $ee = number_format($r['ee'],2);
            $er_display = '-';
            $ec_display = '-';
            $total = number_format((float)$r['ee'],2);
        ?>
          <tr>
            <td style="padding:8px;border:1px solid #e6e6e6;"><?= htmlspecialchars($r['id']) ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;"><?= $month ?> <?= $year ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= $salary ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= $ee ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;"><?= $er_display ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;"><?= $ec_display ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;text-align:right;">₱<?= $total ?></td>
            <td style="padding:8px;border:1px solid #e6e6e6;">From payrolls table. Payment status not tracked.</td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    <?php endif; ?>

  <?php else: ?>
    <div style="color:#666;padding:8px;">No contribution records found for this employee.</div>
  <?php endif; ?>

  <div style="margin-top:8px;font-size:0.85rem;color:#666;">Note: Some fields (Salary Credit, Employer shares, EC, WISP and payment status) are not stored in the `payrolls` table by default and are shown as '-' when unavailable. To include them, persist contribution breakdowns into dedicated contribution tables.</div>
</div>
<?php
$stmt->close();
$html = ob_get_clean();

if ($print) {
    echo $html;
    echo "</div></body></html>";
    exit;
} else {
    echo $html;
    exit;
}

