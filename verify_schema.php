<?php
require_once './config/db.php';

// Get the actual table structure
$result = $conn->query("SHOW COLUMNS FROM payrolls");

echo "<h2>Payrolls Table Columns:</h2>";
echo "<pre>";
$columns = [];
while ($row = $result->fetch_assoc()) {
    $columns[] = $row['Field'];
    echo $row['Field'] . " (" . $row['Type'] . ")\n";
}
echo "</pre>";

echo "<h2>Expected columns in code:</h2>";
echo "<pre>";
echo "employee_id\n";
echo "pay_date\n";
echo "basic_pay\n";
echo "hours_worked\n";
echo "overtime_hours\n";
echo "gross_pay\n";
echo "net_pay\n";
echo "total_deductions\n";
echo "</pre>";

echo "<h2>Actual vs Expected:</h2>";
$expected = ['employee_id', 'pay_date', 'basic_pay', 'hours_worked', 'overtime_hours', 'gross_pay', 'net_pay', 'total_deductions'];
foreach ($expected as $col) {
    if (in_array($col, $columns)) {
        echo "✅ $col\n";
    } else {
        echo "❌ $col (MISSING)\n";
    }
}

echo "<h2>Extra columns in table:</h2>";
foreach ($columns as $col) {
    if (!in_array($col, $expected) && $col !== 'id' && $col !== 'created_at' && $col !== 'updated_at') {
        echo "⚠️ $col\n";
    }
}

$conn->close();
?>
