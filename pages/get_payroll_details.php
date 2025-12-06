<?php
/**
 * Get Payroll Details
 * Retrieves detailed information for a specific payroll record
 * Returns JSON format for modal viewing in payroll_records.php
 */

header('Content-Type: application/json');

try {
    require_once '../config/db.php';
    session_start();

    // Security check
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Unauthorized access');
    }

    // Get payroll ID from POST
    $payroll_id = isset($_POST['payroll_id']) ? intval($_POST['payroll_id']) : 0;

    if (!$payroll_id) {
        throw new Exception('Invalid payroll ID');
    }

    // Get payroll details
    $query = "
        SELECT 
            p.id,
            p.emp_id,
            p.pay_date,
            p.hours_worked,
            p.basic_pay,
            p.sss,
            p.philhealth,
            p.pagibig,
            p.deductions,
            p.net_pay,
            e.emp_name,
            e.employee_id as emp_code,
            e.department,
            e.position
        FROM payrolls p
        LEFT JOIN employees e ON p.emp_id = e.id
        WHERE p.id = ?
    ";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Database prepare error: ' . $conn->error);
    }

    $stmt->bind_param('i', $payroll_id);
    if (!$stmt->execute()) {
        throw new Exception('Database execute error: ' . $stmt->error);
    }

    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        throw new Exception('Payroll record not found');
    }

    $payroll = $result->fetch_assoc();

    // Calculate days worked from hours
    $days_worked = $payroll['hours_worked'] / 8;
    
    // Format the response
    $response = [
        'success' => true,
        'data' => [
            'id' => $payroll['id'],
            'employee' => [
                'id' => $payroll['emp_code'],
                'name' => $payroll['emp_name'],
                'department' => $payroll['department'] ?: 'Not specified',
                'position' => $payroll['position'] ?: 'Not specified'
            ],
            'period' => [
                'pay_date' => date('F d, Y', strtotime($payroll['pay_date'])),
            ],
            'earnings' => [
                'basic_pay' => number_format($payroll['basic_pay'], 2),
                'hours_worked' => floatval($payroll['hours_worked']),
                'days_worked' => number_format($days_worked, 2),
            ],
            'deductions' => [
                'sss' => number_format($payroll['sss'], 2),
                'philhealth' => number_format($payroll['philhealth'], 2),
                'pagibig' => number_format($payroll['pagibig'], 2),
                'total' => number_format($payroll['deductions'], 2)
            ],
            'net_pay' => number_format($payroll['net_pay'], 2),
            'status' => 'pending',
            'remarks' => 'No remarks'
        ]
    ];

    http_response_code(200);
    echo json_encode($response);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

if (isset($conn)) {
    $conn->close();
}
?>
