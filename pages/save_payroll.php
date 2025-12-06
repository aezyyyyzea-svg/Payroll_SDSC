<?php
include '../config/db.php';
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authorized']);
    exit;
}

// Get JSON data from POST request
$data = json_decode(file_get_contents('php://input'), true);

// Validate input data
if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Invalid request data']);
    exit;
}

// Log incoming data for debugging
error_log("Received payroll data: " . json_encode($data));

try {
    // Start transaction
    $conn->begin_transaction();

    // Ensure payroll_records table exists (safe-create)
    $createSql = "CREATE TABLE IF NOT EXISTS payroll_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        emp_id INT NOT NULL,
        pay_date DATE NOT NULL,
        basic_pay DECIMAL(12,2) DEFAULT 0,
        gross_pay DECIMAL(12,2) DEFAULT 0,
        tax DECIMAL(12,2) DEFAULT 0,
        sss DECIMAL(12,2) DEFAULT 0,
        philhealth DECIMAL(12,2) DEFAULT 0,
        pagibig DECIMAL(12,2) DEFAULT 0,
        tardiness DECIMAL(12,2) DEFAULT 0,
        total_deductions DECIMAL(12,2) DEFAULT 0,
        net_pay DECIMAL(12,2) DEFAULT 0,
        hours_worked DECIMAL(10,2) DEFAULT 0,
        days_worked DECIMAL(10,2) DEFAULT 0,
        overtime_hours DECIMAL(10,2) DEFAULT 0,
        late_minutes DECIMAL(10,2) DEFAULT 0,
        absent_hours DECIMAL(10,2) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(emp_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    
    if (!$conn->query($createSql)) {
        throw new Exception("Failed to create table: " . $conn->error);
    }
    
    // Extract and validate data
    $emp_id = intval($data['emp_id'] ?? 0);
    $pay_date = trim($data['pay_date'] ?? '');
    $basic_pay = floatval($data['basic_pay'] ?? 0);
    $hours_worked = floatval($data['work_hours'] ?? 0);
    $overtime_hours = floatval($data['overtime_hours'] ?? 0);
    $late_minutes = floatval($data['late_minutes'] ?? 0);
    $absent_hours = floatval($data['absent_hours'] ?? 0);
    $gross_pay = floatval($data['gross_pay'] ?? 0);
    $total_deductions = floatval($data['total_deductions'] ?? 0);
    $net_pay = floatval($data['net_pay'] ?? 0);
    $tax = floatval($data['tax'] ?? 0);
    $sss = floatval($data['sss_deduction'] ?? 0);
    $philhealth = floatval($data['philhealth_deduction'] ?? 0);
    $pagibig = floatval($data['pagibig_deduction'] ?? 0);
    $tardiness = floatval($data['tardiness_deduction'] ?? 0);
    
    // Calculate days worked from hours (8 hours per day)
    $days_worked = $hours_worked > 0 ? $hours_worked / 8 : 0;
    
    // Validate required fields
    if (!$emp_id) {
        throw new Exception("Employee ID is required");
    }
    if (!$pay_date) {
        throw new Exception("Pay date is required");
    }
    if ($basic_pay <= 0) {
        throw new Exception("Basic pay must be greater than 0");
    }
    if ($hours_worked < 0) {
        throw new Exception("Work hours cannot be negative");
    }
    
    error_log("Validation passed. Preparing INSERT statement...");
    
    // SQL to insert into payroll_records table
    $sql = "INSERT INTO payroll_records (emp_id, pay_date, basic_pay, gross_pay, tax, sss, philhealth, pagibig, tardiness, total_deductions, net_pay, hours_worked, days_worked, overtime_hours, late_minutes, absent_hours, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    
    error_log("Binding parameters: emp_id=$emp_id, pay_date=$pay_date, basic=$basic_pay, gross=$gross_pay");
    
    // Bind parameters: emp_id (i), pay_date (s), then all others as doubles (d)
    // Total: 1 int + 1 string + 14 doubles = 16 parameters
    $bind_types = 'isdddddddddddddd';
    $stmt->bind_param(
        $bind_types,
        $emp_id,
        $pay_date,
        $basic_pay,
        $gross_pay,
        $tax,
        $sss,
        $philhealth,
        $pagibig,
        $tardiness,
        $total_deductions,
        $net_pay,
        $hours_worked,
        $days_worked,
        $overtime_hours,
        $late_minutes,
        $absent_hours
    );

    // Execute the statement
    if ($stmt->execute()) {
        $conn->commit();
        $record_id = $conn->insert_id;
        error_log("Payroll record inserted successfully with ID: $record_id");
        echo json_encode([
            'success' => true,
            'message' => 'Payroll submitted successfully',
            'record_id' => $record_id
        ]);
    } else {
        throw new Exception("Error executing statement: " . $stmt->error);
    }

} catch (Exception $e) {
    $conn->rollback();
    error_log("Error in save_payroll: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

if (isset($stmt)) {
    $stmt->close();
}
$conn->close();
?>
