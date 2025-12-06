<?php
require __DIR__ . '/../config/db.php';
$month = isset($argv[1]) ? $argv[1] : 'all';
$year = isset($argv[2]) ? $argv[2] : 'all';
$department = isset($argv[3]) ? $argv[3] : '';
$whereParts = [];
if ($month !== 'all') $whereParts[] = "MONTH(p.pay_date) = " . (int)$month;
if ($year !== 'all') $whereParts[] = "YEAR(p.pay_date) = " . (int)$year;
if ($department) $whereParts[] = "e.department = '" . $conn->real_escape_string($department) . "'";
$where_sql = count($whereParts) ? 'WHERE ' . implode(' AND ', $whereParts) : '';
$sql = "SELECT COALESCE(SUM(p.tax),0) AS total_tax, COALESCE(SUM(p.deductions),0) AS total_ded, COALESCE(SUM(p.net_pay),0) AS total_net FROM payrolls p JOIN employees e ON p.emp_id = e.id " . $where_sql;
$res = $conn->query($sql);
$r = $res->fetch_assoc();
echo "total_tax=" . number_format((float)($r['total_tax'] ?? 0),2) . PHP_EOL;
echo "total_ded=" . number_format((float)($r['total_ded'] ?? 0),2) . PHP_EOL;
echo "total_net=" . number_format((float)($r['total_net'] ?? 0),2) . PHP_EOL;
return 0;
