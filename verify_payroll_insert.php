<?php
include 'config/db.php';

// Check if payrolls table exists and show recent records
$result = $conn->query("SELECT * FROM payrolls ORDER BY id DESC LIMIT 5");

if ($result) {
    echo "<h3>Recent Payroll Records (Last 5)</h3>";
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>ID</th><th>Emp ID</th><th>Pay Date</th><th>Basic Pay</th><th>Hours Worked</th><th>Tax</th><th>SSS</th><th>PhilHealth</th><th>Pag-IBIG</th><th>Deductions</th><th>Net Pay</th></tr>";
    
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . $row['emp_id'] . "</td>";
        echo "<td>" . $row['pay_date'] . "</td>";
        echo "<td>₱" . number_format($row['basic_pay'], 2) . "</td>";
        echo "<td>" . $row['hours_worked'] . "</td>";
        echo "<td>₱" . number_format($row['tax'], 2) . "</td>";
        echo "<td>₱" . number_format($row['sss'], 2) . "</td>";
        echo "<td>₱" . number_format($row['philhealth'], 2) . "</td>";
        echo "<td>₱" . number_format($row['pagibig'], 2) . "</td>";
        echo "<td>₱" . number_format($row['deductions'], 2) . "</td>";
        echo "<td><strong>₱" . number_format($row['net_pay'], 2) . "</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "Error: " . $conn->error;
}

// Also check table structure
echo "<hr><h3>Payroll Table Structure</h3>";
$columns = $conn->query("DESCRIBE payrolls");
if ($columns) {
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    while ($col = $columns->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $col['Field'] . "</td>";
        echo "<td>" . $col['Type'] . "</td>";
        echo "<td>" . $col['Null'] . "</td>";
        echo "<td>" . $col['Key'] . "</td>";
        echo "<td>" . $col['Default'] . "</td>";
        echo "<td>" . $col['Extra'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}
?>
