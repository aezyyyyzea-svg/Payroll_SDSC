<?php
require __DIR__ . '/../config/db.php';
$month = date('m');
$year = date('Y');
$department = '';
$sql = "SELECT e.employee_id as emp_code, e.emp_name, e.department, e.position, e.salary as basic_salary, COALESCE(p.tax,0) as tax, p.net_pay, p.pay_date FROM payrolls p JOIN employees e ON p.emp_id = e.id WHERE MONTH(p.pay_date) = ? AND YEAR(p.pay_date) = ? " . ($department ? "AND e.department = ?" : "") . " ORDER BY e.emp_name ASC";
$stmt = $conn->prepare($sql);
if (!$stmt) { echo "PREPARE ERROR: " . $conn->error . PHP_EOL; exit(1); }
if ($department) {
    $stmt->bind_param("iis", $month, $year, $department);
} else {
    $stmt->bind_param("ii", $month, $year);
}
if (!$stmt->execute()) { echo "EXECUTE ERROR: " . $stmt->error . PHP_EOL; exit(1); }
$res = $stmt->get_result();
if (!$res) { echo "GET_RESULT FAILED\n"; var_dump($stmt->error); exit(1); }
$rows = [];
while($r = $res->fetch_assoc()) { $rows[] = $r; }
echo "rows_returned=" . count($rows) . PHP_EOL;
foreach ($rows as $r) {
    echo $r['emp_code'] . ' | ' . $r['emp_name'] . ' | ' . $r['pay_date'] . ' | net=' . $r['net_pay'] . PHP_EOL;
}
