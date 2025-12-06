<?php
require __DIR__ . '/../config/db.php';
$res = $conn->query("SELECT p.id, p.emp_id, e.emp_name, p.pay_date, p.basic_pay, p.hours_worked, p.deductions, p.net_pay FROM payrolls p LEFT JOIN employees e ON p.emp_id = e.id ORDER BY p.id DESC LIMIT 20");
if (!$res) {
    echo "ERROR: " . $conn->error . PHP_EOL;
    exit(1);
}
if ($res->num_rows === 0) {
    echo "No payroll rows found\n";
    exit(0);
}
$rows = [];
while ($r = $res->fetch_assoc()) {
    $rows[] = $r;
}
foreach ($rows as $r) {
    echo sprintf("id=%s | emp_id=%s | emp_name=%s | pay_date=%s | basic_pay=%s | hours=%s | deductions=%s | net=%s\n",
        $r['id'], $r['emp_id'], $r['emp_name'], $r['pay_date'], $r['basic_pay'], $r['hours_worked'], $r['deductions'], $r['net_pay']);
}
