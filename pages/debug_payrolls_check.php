<?php
include '../config/db.php';
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

// Simple diagnostics page for payroll table
header('Content-Type: text/html; charset=utf-8');

echo "<h2>Payrolls Debug — Diagnostics</h2>";

// Row counts
$countAll = $conn->query("SELECT COUNT(*) AS c FROM payrolls")->fetch_assoc()['c'] ?? 0;
$countThisMonth = $conn->query("SELECT COUNT(*) AS c FROM payrolls WHERE DATE_FORMAT(pay_date,'%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')")->fetch_assoc()['c'] ?? 0;
$countThisYear = $conn->query("SELECT COUNT(*) AS c FROM payrolls WHERE YEAR(pay_date) = YEAR(CURDATE())")->fetch_assoc()['c'] ?? 0;

echo "<ul>";
echo "<li>Total payroll rows: <strong>".intval($countAll)."</strong></li>";
echo "<li>Payrolls this month: <strong>".intval($countThisMonth)."</strong></li>";
echo "<li>Payrolls this year: <strong>".intval($countThisYear)."</strong></li>";
echo "</ul>";

// Latest 20 rows
$res = $conn->query("SELECT p.id, p.emp_id, p.pay_date, p.basic_pay, p.hours_worked, p.tax, p.sss, p.philhealth, p.pagibig, p.deductions, p.net_pay, e.emp_name FROM payrolls p LEFT JOIN employees e ON p.emp_id = e.id ORDER BY p.id DESC LIMIT 20");

echo "<h3>Latest payroll rows (up to 20)</h3>";
if (!$res) {
    echo "<p style='color: red;'>Query error: " . htmlspecialchars($conn->error) . "</p>";
    exit;
}

if ($res->num_rows === 0) {
    echo "<p>No rows found in payrolls table.</p>";
} else {
    echo "<table border=1 cellpadding=6 cellspacing=0 style='border-collapse:collapse'>";
    echo "<tr><th>id</th><th>emp_id</th><th>emp_name</th><th>pay_date</th><th>basic_pay</th><th>hours_worked</th><th>tax</th><th>sss</th><th>philhealth</th><th>pagibig</th><th>deductions</th><th>net_pay</th></tr>";
    while($r = $res->fetch_assoc()) {
        echo "<tr>";
        echo "<td>".htmlspecialchars($r['id'])."</td>";
        echo "<td>".htmlspecialchars($r['emp_id'])."</td>";
        echo "<td>".htmlspecialchars($r['emp_name'])."</td>";
        echo "<td>".htmlspecialchars($r['pay_date'])."</td>";
        echo "<td style='text-align:right;'>".number_format((float)$r['basic_pay'],2)."</td>";
        echo "<td style='text-align:right;'>".htmlspecialchars($r['hours_worked'])."</td>";
        echo "<td style='text-align:right;'>".number_format((float)$r['tax'],2)."</td>";
        echo "<td style='text-align:right;'>".number_format((float)$r['sss'],2)."</td>";
        echo "<td style='text-align:right;'>".number_format((float)$r['philhealth'],2)."</td>";
        echo "<td style='text-align:right;'>".number_format((float)$r['pagibig'],2)."</td>";
        echo "<td style='text-align:right;'>".number_format((float)$r['deductions'],2)."</td>";
        echo "<td style='text-align:right; font-weight:700; color:#166534;'>".number_format((float)$r['net_pay'],2)."</td>";
        echo "</tr>";
    }
    echo "</table>";
}

echo "<p><a href='../pages/dashboard.php'>Back to Dashboard</a> | <a href='../pages/reports.php'>Reports</a></p>";

$conn->close();
