<?php
require __DIR__ . '/../config/db.php';
// Debug helper: print payrolls count
$res = $conn->query("SELECT COUNT(*) AS c FROM payrolls");
if (!$res) {
    echo "ERROR: " . $conn->error . PHP_EOL;
    exit(1);
}
$row = $res->fetch_assoc();
$c = isset($row['c']) ? $row['c'] : 0;
echo "payroll_count=" . $c . PHP_EOL;
