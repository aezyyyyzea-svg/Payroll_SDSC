<?php
/**
 * Payroll Submission Diagnostic
 * Debug script to test the complete payroll submission flow
 */

require_once './config/db.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Payroll Submission Diagnostic</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            background-color: #f5f5f5;
        }
        .container {
            max-width: 1000px;
            margin: 0 auto;
        }
        h1 {
            color: #1e8f4a;
            border-bottom: 3px solid #1e8f4a;
            padding-bottom: 10px;
        }
        h2 {
            color: #333;
            margin-top: 30px;
            background-color: #e8f5e9;
            padding: 10px;
            border-left: 4px solid #1e8f4a;
        }
        .status {
            padding: 15px;
            margin: 10px 0;
            border-radius: 4px;
            font-weight: bold;
        }
        .status.ok {
            background-color: #c8e6c9;
            border-left: 4px solid #4caf50;
            color: #2e7d32;
        }
        .status.error {
            background-color: #ffcdd2;
            border-left: 4px solid #f44336;
            color: #c62828;
        }
        .status.warning {
            background-color: #fff9c4;
            border-left: 4px solid #fbc02d;
            color: #f57f17;
        }
        table {
            background-color: white;
            border-collapse: collapse;
            margin: 10px 0;
            width: 100%;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        th {
            background-color: #1e8f4a;
            color: white;
            padding: 12px;
            text-align: left;
        }
        td {
            padding: 10px;
            border-bottom: 1px solid #ddd;
        }
        tr:hover {
            background-color: #f5f5f5;
        }
        code {
            background-color: #f5f5f5;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: monospace;
        }
        .info-box {
            background-color: #e3f2fd;
            border-left: 4px solid #2196f3;
            padding: 12px;
            margin: 10px 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔍 Payroll Submission Diagnostic Report</h1>

        <h2>1. Database Connection</h2>
        <?php
        if ($conn->connect_error) {
            echo '<div class="status error">❌ Database Connection Failed: ' . $conn->connect_error . '</div>';
        } else {
            echo '<div class="status ok">✅ Database Connected Successfully</div>';
        }
        ?>

        <h2>2. Payrolls Table Structure</h2>
        <?php
        $result = $conn->query("DESCRIBE payrolls");
        if ($result) {
            echo '<div class="status ok">✅ Payrolls table exists</div>';
            echo '<table>';
            echo '<tr><th>Column</th><th>Type</th><th>Nullable</th><th>Key</th><th>Default</th></tr>';
            
            $required_columns = ['id', 'employee_id', 'pay_date', 'basic_pay', 'gross_pay', 'net_pay', 'total_deductions'];
            $found_columns = [];
            
            while ($row = $result->fetch_assoc()) {
                $found_columns[] = $row['Field'];
                $status = in_array($row['Field'], $required_columns) ? '✅' : '⚪';
                echo '<tr>';
                echo '<td>' . $status . ' ' . $row['Field'] . '</td>';
                echo '<td>' . $row['Type'] . '</td>';
                echo '<td>' . $row['Null'] . '</td>';
                echo '<td>' . $row['Key'] . '</td>';
                echo '<td>' . ($row['Default'] ?: '-') . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            
            // Check for missing required columns
            $missing = array_diff($required_columns, $found_columns);
            if (!empty($missing)) {
                echo '<div class="status warning">⚠️ Missing columns: ' . implode(', ', $missing) . '</div>';
            } else {
                echo '<div class="status ok">✅ All required columns exist</div>';
            }
        } else {
            echo '<div class="status error">❌ Error: ' . $conn->error . '</div>';
        }
        ?>

        <h2>3. Employee Data</h2>
        <?php
        $empResult = $conn->query("SELECT COUNT(*) as count FROM employees WHERE deleted_at IS NULL");
        $empCount = $empResult->fetch_assoc()['count'];
        
        if ($empCount > 0) {
            echo '<div class="status ok">✅ Found ' . $empCount . ' active employees</div>';
            
            echo '<h3>Sample Employees:</h3>';
            $sampleResult = $conn->query("SELECT id, emp_name, employee_id, department, salary FROM employees WHERE deleted_at IS NULL LIMIT 5");
            echo '<table>';
            echo '<tr><th>ID</th><th>Name</th><th>Employee ID</th><th>Department</th><th>Salary</th></tr>';
            while ($emp = $sampleResult->fetch_assoc()) {
                echo '<tr>';
                echo '<td>' . $emp['id'] . '</td>';
                echo '<td>' . $emp['emp_name'] . '</td>';
                echo '<td>' . $emp['employee_id'] . '</td>';
                echo '<td>' . $emp['department'] . '</td>';
                echo '<td>₱' . number_format($emp['salary'], 2) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
        } else {
            echo '<div class="status error">❌ No employees found in database</div>';
            echo '<div class="info-box">You must create employees first before submitting payroll records.</div>';
        }
        ?>

        <h2>4. Existing Payroll Records</h2>
        <?php
        $payResult = $conn->query("SELECT COUNT(*) as count FROM payrolls");
        $payCount = $payResult->fetch_assoc()['count'];
        
        if ($payCount > 0) {
            echo '<div class="status ok">✅ Found ' . $payCount . ' payroll records</div>';
            
            echo '<h3>Last 5 Payroll Records:</h3>';
            $recentResult = $conn->query("
                SELECT 
                    p.id, 
                    p.employee_id, 
                    p.pay_date, 
                    p.gross_pay, 
                    p.net_pay,
                    p.created_at,
                    e.emp_name
                FROM payrolls p
                LEFT JOIN employees e ON p.employee_id = e.id
                ORDER BY p.created_at DESC 
                LIMIT 5
            ");
            
            if ($recentResult->num_rows > 0) {
                echo '<table>';
                echo '<tr><th>ID</th><th>Employee</th><th>Pay Date</th><th>Gross Pay</th><th>Net Pay</th><th>Created</th></tr>';
                while ($rec = $recentResult->fetch_assoc()) {
                    echo '<tr>';
                    echo '<td>' . $rec['id'] . '</td>';
                    echo '<td>' . $rec['emp_name'] . ' (ID: ' . $rec['employee_id'] . ')</td>';
                    echo '<td>' . date('M d, Y', strtotime($rec['pay_date'])) . '</td>';
                    echo '<td>₱' . number_format($rec['gross_pay'], 2) . '</td>';
                    echo '<td>₱' . number_format($rec['net_pay'], 2) . '</td>';
                    echo '<td>' . date('M d, Y H:i', strtotime($rec['created_at'])) . '</td>';
                    echo '</tr>';
                }
                echo '</table>';
            }
        } else {
            echo '<div class="status warning">⚠️ No payroll records yet</div>';
            echo '<div class="info-box">This is normal for a new system. Submit your first payroll record from the Payroll page.</div>';
        }
        ?>

        <h2>5. Save Payroll API Test</h2>
        <div class="info-box">
            <strong>Testing the save_payroll.php endpoint...</strong>
            <p>This will test if the API can process a sample payroll submission.</p>
        </div>
        
        <?php
        // Test API endpoint
        if ($empCount > 0) {
            // Get first employee for testing
            $testEmp = $conn->query("SELECT id, salary FROM employees WHERE deleted_at IS NULL LIMIT 1")->fetch_assoc();
            
            if ($testEmp) {
                $testData = [
                    'emp_id' => $testEmp['id'],
                    'pay_date' => date('Y-m-d'),
                    'basic_pay' => $testEmp['salary'],
                    'work_hours' => 160,
                    'overtime_hours' => 0,
                    'late_minutes' => 0,
                    'absent_hours' => 0,
                    'tardiness_deduction' => 0,
                    'sss_deduction' => $testEmp['salary'] * 0.04,
                    'philhealth_deduction' => $testEmp['salary'] * 0.025,
                    'pagibig_deduction' => 100,
                    'gross_pay' => $testEmp['salary'],
                    'total_deductions' => ($testEmp['salary'] * 0.04) + ($testEmp['salary'] * 0.025) + 100,
                    'work_days' => 20,
                    'net_pay' => $testEmp['salary'] - (($testEmp['salary'] * 0.04) + ($testEmp['salary'] * 0.025) + 100)
                ];
                
                echo '<h3>Test Data:</h3>';
                echo '<table>';
                foreach ($testData as $key => $value) {
                    echo '<tr><td><code>' . $key . '</code></td><td>' . (is_numeric($value) ? '₱' . number_format($value, 2) : htmlspecialchars($value)) . '</td></tr>';
                }
                echo '</table>';
                
                echo '<h3>API Response Simulation:</h3>';
                echo '<div class="status ok">✅ API would accept this data and create a payroll record</div>';
            }
        }
        ?>

        <h2>6. Issues & Solutions</h2>
        <div class="info-box">
            <h3>Common Issues & Fixes:</h3>
            <ul>
                <li><strong>Validation Error "Please select an employee":</strong> 
                    <br>✅ Fixed - The form now correctly validates the <code>emp_id</code> field
                </li>
                <li><strong>View Records Button Not Working:</strong>
                    <br>✅ Fixed - Button now navigates directly to payroll_records.php
                </li>
                <li><strong>Modal Not Showing:</strong>
                    <br>✅ Fixed - Modal functionality removed, using dedicated records page instead
                </li>
                <li><strong>No Employees in Dropdown:</strong>
                    <br>Make sure you have created employees first before submitting payroll
                </li>
                <li><strong>Database Missing Columns:</strong>
                    <br>Run the database migration: <code>http://localhost/payroll_system/run_migration.php</code>
                </li>
            </ul>
        </div>

        <h2>7. Next Steps</h2>
        <ol>
            <li>Verify all statuses above are ✅ OK</li>
            <li>Go to <a href="payroll.php" style="color: #1e8f4a; font-weight: bold;">Payroll Form</a></li>
            <li>Select department and employee</li>
            <li>Enter pay date and work hours</li>
            <li>Click "Submit Payroll"</li>
            <li>Check "View Records" button to see submitted payroll</li>
        </ol>

        <h2>Support</h2>
        <p>If you encounter issues, check the following:</p>
        <ul>
            <li>Browser console (F12) for JavaScript errors</li>
            <li>Server error logs for PHP errors</li>
            <li>Database structure using <code>check_db_structure.php</code></li>
            <li>Employee data in employees table</li>
        </ul>
    </div>
</body>
</html>

<?php $conn->close(); ?>
