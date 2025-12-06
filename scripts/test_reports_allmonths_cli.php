<?php
require __DIR__ . '/../config/db.php';

$month = 'all';
$year = 'all';
$department = '';

$whereParts = [];
if ($month !== 'all') {
    $whereParts[] = "MONTH(p.pay_date) = " . (int)$month;
}
if ($year !== 'all') {
    $whereParts[] = "YEAR(p.pay_date) = " . (int)$year;
}
if ($department) {
    $whereParts[] = "e.department = '" . $conn->real_escape_string($department) . "'";
}
$where_sql = count($whereParts) ? 'WHERE ' . implode(' AND ', $whereParts) : '';

$sql = "SELECT e.employee_id as emp_code, e.emp_name, p.pay_date, p.net_pay FROM payrolls p JOIN employees e ON p.emp_id = e.id " . $where_sql . " ORDER BY p.pay_date DESC";

$res = $conn->query($sql);
if (!$res) {
    echo "Query error: " . $conn->error . PHP_EOL;
    exit(1);
}

$rows = [];
while ($r = $res->fetch_assoc()) {
    $rows[] = $r;
}

echo "rows_returned=" . count($rows) . PHP_EOL;
foreach ($rows as $r) {
    echo "{$r['emp_code']} | {$r['emp_name']} | {$r['pay_date']} | net={$r['net_pay']}" . PHP_EOL;
}

return 0;
