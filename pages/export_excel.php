<?php
// export_excel.php
// Professional Excel export with summary row (totals)

// Include database connection
$included = false;
$paths = [
    __DIR__ . '/../config/db.php',
    __DIR__ . '/config/db.php'
];
foreach ($paths as $p) {
    if (file_exists($p)) {
        include $p;
        $included = true;
        break;
    }
}

if (!$included || !isset($conn)) {
    header('Content-Type: text/plain; charset=utf-8');
    echo "Database connection not found. Please check ../config/db.php.";
    exit;
}

// Get and validate filter parameters
$type = isset($_GET['type']) ? $_GET['type'] : 'reports';
$month = isset($_GET['month']) ? (int)$_GET['month'] : date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$dept_name = isset($_GET['department']) ? trim($_GET['department']) : '';

// Set headers for Excel
$filename = 'Payroll_Report_' . date('F_Y') . '.xls';
header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

// UTF-8 BOM for Excel
echo "\xEF\xBB\xBF";

// Top Header
echo "<table border='0' cellpadding='3' cellspacing='0' style='font-family:Segoe UI, Arial, sans-serif;'>";
echo "<tr><td colspan='11' style='font-size:18pt;font-weight:bold;text-align:center;'>St. Dominic Savio College</td></tr>";
echo "<tr><td colspan='11' style='font-size:12pt;text-align:center;'>Payroll Report - " . date('F Y') . "</td></tr>";
echo "<tr><td colspan='11'>&nbsp;</td></tr>";

// Column Header Style
$thStyle = "style='background:#1976d2;color:#fff;font-weight:bold;padding:8px;border:1px solid #ccc;text-align:left;'";

// Table Headers
$headers = [
    'Payroll ID',
    'Payroll Date',
    'Payroll Period',
    'Employee ID',
    'Employee Name',
    'Department',
    'Position',
    'Basic Pay',
    'Deductions',
    'Net Pay',
    'Date Hired'
];

echo "<tr>";
foreach ($headers as $h) {
    echo "<th $thStyle>" . htmlspecialchars($h) . "</th>";
}
echo "</tr>";

// Fetch Payroll Data
// Build SQL query as a string
$sql = "SELECT p.id AS payroll_id, p.pay_date, DATE_FORMAT(p.pay_date, '%M %Y') AS payroll_period, e.id AS employee_id, e.emp_name, COALESCE(d.name, e.department) AS department, e.position, p.basic_pay, p.deductions, p.net_pay, e.date_hired FROM payrolls p LEFT JOIN employees e ON p.emp_id = e.id LEFT JOIN departments d ON e.department = d.id ORDER BY p.pay_date DESC, e.emp_name ASC";

$result = $conn->query($sql);

$total_basic = 0;
$total_deductions = 0;
$total_net = 0;

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $total_basic += (float)$row['basic_pay'];
        $total_deductions += (float)$row['deductions'];
        $total_net += (float)$row['net_pay'];
        echo "<tr>";
        echo "<td style='border:1px solid #ddd;padding:6px;'>" . htmlspecialchars($row['payroll_id']) . "</td>";
        echo "<td style='border:1px solid #ddd;padding:6px;'>" . htmlspecialchars($row['pay_date']) . "</td>";
        echo "<td style='border:1px solid #ddd;padding:6px;'>" . htmlspecialchars($row['payroll_period']) . "</td>";
        echo "<td style='border:1px solid #ddd;padding:6px;'>" . htmlspecialchars($row['employee_id']) . "</td>";
        echo "<td style='border:1px solid #ddd;padding:6px;'>" . htmlspecialchars($row['emp_name']) . "</td>";
        echo "<td style='border:1px solid #ddd;padding:6px;'>" . htmlspecialchars($row['department'] ?? 'N/A') . "</td>";
        echo "<td style='border:1px solid #ddd;padding:6px;'>" . htmlspecialchars($row['position']) . "</td>";
        echo "<td style='border:1px solid #ddd;padding:6px;text-align:right;mso-number-format:\"#,##0.00\";'>" . number_format((float)$row['basic_pay'], 2) . "</td>";
        echo "<td style='border:1px solid #ddd;padding:6px;text-align:right;mso-number-format:\"#,##0.00\";'>" . number_format((float)$row['deductions'], 2) . "</td>";
        echo "<td style='border:1px solid #ddd;padding:6px;text-align:right;mso-number-format:\"#,##0.00\";'>" . number_format((float)$row['net_pay'], 2) . "</td>";
        echo "<td style='border:1px solid #ddd;padding:6px;'>" . htmlspecialchars($row['date_hired']) . "</td>";
        echo "</tr>";
    }

    // Summary row (totals)
    echo "<tr style='background:#e3f2fd;font-weight:bold;'>";
    echo "<td colspan='7' style='border:1px solid #ccc;padding:8px;text-align:right;'>TOTALS:</td>";
    echo "<td style='border:1px solid #ccc;padding:8px;text-align:right;mso-number-format:\"#,##0.00\";'>" . number_format($total_basic, 2) . "</td>";
    echo "<td style='border:1px solid #ccc;padding:8px;text-align:right;mso-number-format:\"#,##0.00\";'>" . number_format($total_deductions, 2) . "</td>";
    echo "<td style='border:1px solid #ccc;padding:8px;text-align:right;mso-number-format:\"#,##0.00\";'>" . number_format($total_net, 2) . "</td>";
    echo "<td style='border:1px solid #ccc;padding:8px;'></td>";
    echo "</tr>";

} else {
    echo "<tr><td colspan='11' style='text-align:center;padding:10px;'>No payroll records found.</td></tr>";
}

echo "</table>";
exit;
?>
