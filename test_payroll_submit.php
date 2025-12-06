<?php
/**
 * Test Payroll Submission
 * Quick test to verify payroll submission is working correctly
 */

require_once './config/db.php';
session_start();

// Quick security check (can use test user)
if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1; // Allow test access
}

// Check database structure
echo "<h2>Database Structure Check</h2>";
echo "<h3>Payrolls Table Columns:</h3>";

$result = $conn->query("DESCRIBE payrolls");
if ($result) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['Field'] . "</td>";
        echo "<td>" . $row['Type'] . "</td>";
        echo "<td>" . $row['Null'] . "</td>";
        echo "<td>" . $row['Key'] . "</td>";
        echo "<td>" . $row['Default'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "Error: " . $conn->error;
}

echo "<h2>Employee Check</h2>";
echo "<p>Checking if employees exist in database...</p>";

$empResult = $conn->query("SELECT id, emp_name, employee_id, salary FROM employees LIMIT 5");
if ($empResult && $empResult->num_rows > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Name</th><th>Employee ID</th><th>Salary</th></tr>";
    while ($emp = $empResult->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $emp['id'] . "</td>";
        echo "<td>" . $emp['emp_name'] . "</td>";
        echo "<td>" . $emp['employee_id'] . "</td>";
        echo "<td>" . $emp['salary'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'><strong>⚠️ No employees found in database!</strong></p>";
    echo "<p>Please add employees first before submitting payroll.</p>";
}

echo "<h2>Recent Payroll Records</h2>";
echo "<p>Last 5 submitted payroll records:</p>";

$payResult = $conn->query("SELECT p.id, p.employee_id, p.pay_date, p.gross_pay, p.net_pay, e.emp_name 
                           FROM payrolls p 
                           LEFT JOIN employees e ON p.employee_id = e.id 
                           ORDER BY p.created_at DESC LIMIT 5");
if ($payResult && $payResult->num_rows > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Employee</th><th>Pay Date</th><th>Gross</th><th>Net</th></tr>";
    while ($pay = $payResult->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $pay['id'] . "</td>";
        echo "<td>" . $pay['emp_name'] . "</td>";
        echo "<td>" . $pay['pay_date'] . "</td>";
        echo "<td>₱" . number_format($pay['gross_pay'], 2) . "</td>";
        echo "<td>₱" . number_format($pay['net_pay'], 2) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No payroll records yet. Submit one from the payroll form.</p>";
}

$conn->close();
?>

<style>
body {
    font-family: Arial, sans-serif;
    margin: 20px;
    background-color: #f5f5f5;
}
h2 {
    color: #333;
    border-bottom: 2px solid #1e8f4a;
    padding-bottom: 10px;
}
h3 {
    color: #555;
}
table {
    background-color: white;
    border-collapse: collapse;
    margin: 10px 0;
    width: 100%;
}
th {
    background-color: #1e8f4a;
    color: white;
    padding: 10px;
    text-align: left;
}
td {
    padding: 8px;
}
tr:nth-child(even) {
    background-color: #f9f9f9;
}
p {
    margin: 10px 0;
}
</style>
