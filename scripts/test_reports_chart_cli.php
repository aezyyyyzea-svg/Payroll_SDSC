<?php
require __DIR__ . '/../config/db.php';

$month = isset($argv[1]) ? $argv[1] : 'all';
$year = isset($argv[2]) ? $argv[2] : date('Y');
$department = isset($argv[3]) ? $argv[3] : '';

// Build where parts as reports.php does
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

$months_chart = [];
$totals_chart = [];

if ($year !== 'all') {
    $month_labels = [];
    for ($m = 1; $m <= 12; $m++) {
        $month_labels[$m] = date('M', mktime(0,0,0,$m,1));
        $totals_chart[$m] = 0.0;
    }

    $year_int = (int)$year;
    $month_q = "SELECT MONTH(p.pay_date) AS mth, COALESCE(SUM(p.net_pay),0) AS s FROM payrolls p JOIN employees e ON p.emp_id = e.id WHERE YEAR(p.pay_date) = " . $year_int;
    if ($department) {
        $month_q .= " AND e.department = '" . $conn->real_escape_string($department) . "'";
    }
    $month_q .= " GROUP BY MONTH(p.pay_date) ORDER BY MONTH(p.pay_date) ASC";

    $res_m = $conn->query($month_q);
    while ($r = $res_m->fetch_assoc()) {
        $mi = (int)$r['mth'];
        $totals_chart[$mi] = (float)$r['s'];
    }

    foreach ($month_labels as $mi => $lbl) {
        $months_chart[] = $lbl;
        $totals_chart_values[] = isset($totals_chart[$mi]) ? $totals_chart[$mi] : 0.0;
    }
    $totals_chart = $totals_chart_values ?? [];
} else {
    $month_stmt = "SELECT DATE_FORMAT(p.pay_date, '%b') AS m, COALESCE(SUM(p.net_pay),0) AS s FROM payrolls p JOIN employees e ON p.emp_id = e.id WHERE p.pay_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)";
    if ($department) {
        $month_stmt .= " AND e.department = '" . $conn->real_escape_string($department) . "'";
    }
    $month_stmt .= " GROUP BY DATE_FORMAT(p.pay_date, '%Y-%m') ORDER BY p.pay_date ASC";
    $res_m = $conn->query($month_stmt);
    while ($r = $res_m->fetch_assoc()) {
        $months_chart[] = $r['m'];
        $totals_chart[] = (float)$r['s'];
    }
}

echo "labels=" . json_encode($months_chart) . PHP_EOL;
echo "values=" . json_encode($totals_chart) . PHP_EOL;

return 0;
