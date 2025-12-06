<?php
require_once '../config/db.php';

header('Content-Type: application/json');

try {
    // Query to get all payroll records ordered by latest first
    $query = "SELECT p.id, p.emp_id, p.pay_date, p.hours_worked, p.basic_pay, 
                     p.sss, p.philhealth, p.pagibig, p.deductions, p.net_pay,
                     e.emp_name, e.surname, e.first_name, e.middle_initial, e.employee_id, e.department
              FROM payrolls p
              LEFT JOIN employees e ON p.emp_id = e.id
              ORDER BY p.pay_date DESC, p.id DESC";
    
    $result = $conn->query($query);
    
    if (!$result) {
        throw new Exception("Query error: " . $conn->error);
    }
    
    $records = array();
    
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            // Build formatted name
            $emp_name = $row['emp_name'] ?: 'Unknown';
            if ($row['surname'] && $row['first_name']) {
                $emp_name = $row['surname'] . ', ' . $row['first_name'];
                if ($row['middle_initial']) {
                    $middle_parts = explode(' ', trim($row['middle_initial']));
                    $emp_name .= ' ' . strtoupper(substr($middle_parts[0], 0, 1)) . '.';
                }
            }
            
            $records[] = array(
                'id' => $row['id'],
                'emp_id' => $row['emp_id'],
                'emp_name' => $emp_name,
                'employee_id' => $row['employee_id'],
                'department' => $row['department'] ?: 'N/A',
                'pay_date' => $row['pay_date'],
                'hours_worked' => $row['hours_worked'],
                'basic_pay' => $row['basic_pay'],
                'sss' => $row['sss'],
                'philhealth' => $row['philhealth'],
                'pagibig' => $row['pagibig'],
                'deductions' => $row['deductions'],
                'net_pay' => $row['net_pay']
            );
        }
    }
    
    echo json_encode(array(
        'success' => true,
        'data' => $records,
        'count' => count($records)
    ));
    
} catch (Exception $e) {
    echo json_encode(array(
        'success' => false,
        'message' => $e->getMessage()
    ));
}

$conn->close();
?>
