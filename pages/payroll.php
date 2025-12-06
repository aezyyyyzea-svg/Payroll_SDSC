<?php 
include '../config/db.php';
include '../includes/holidays.php';
session_start();

// Security checks
if (!isset($_SESSION['user_id'])) { 
    header("Location: login.php"); 
    exit; 
}

// Generate CSRF token if not exists
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fetch unique departments from employees
$departments = $conn->query("
    SELECT DISTINCT department FROM employees 
    WHERE department IS NOT NULL AND department != ''
    ORDER BY department
");

// Fetch employees
$employees = $conn->query("
    SELECT 
        e.id,
        e.emp_name,
        TRIM(e.department) as department,
        TRIM(e.position) as position,
        e.salary,
        e.deleted_at
    FROM employees e 
    WHERE e.deleted_at IS NULL
    ORDER BY TRIM(e.department), e.emp_name
");

// Group employees by department for JavaScript
$employeesByDept = [];
while($emp = $employees->fetch_assoc()) {
    $dept = trim($emp['department']);
    if (!isset($employeesByDept[$dept])) {
        $employeesByDept[$dept] = [];
    }
    $employeesByDept[$dept][] = [
        'id' => $emp['id'],
        'name' => $emp['emp_name'],
        'position_name' => $emp['position'],
        'position_salary' => $emp['salary']
    ];
}

// --- HELPER FUNCTIONS ---
function sanitize_numeric($value, $min = 0, $default = 0) {
    $value = filter_var($value, FILTER_VALIDATE_FLOAT);
    return ($value !== false && $value >= $min) ? $value : $default;
}

function get_working_days($month, $year) {
    $working_days = 0;
    $holidays = get_holidays($month, $year);
    $num_days = cal_days_in_month(CAL_GREGORIAN, $month, $year);
    
    for ($day = 1; $day <= $num_days; $day++) {
        $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
        $weekday = date('N', strtotime($date));
        
        // Check if it's a weekday (1-5 represents Monday-Friday)
        if ($weekday <= 5 && !in_array($date, array_column($holidays, 'date'))) {
            $working_days++;
        }
    }
    
    return $working_days;
}

function get_holiday_pay($basic_pay, $holidays) {
    $daily_rate = $basic_pay / 22; // Standard monthly days
    $holiday_pay = 0;
    
    foreach ($holidays as $holiday) {
        switch ($holiday['type']) {
            case 'regular':
                $holiday_pay += $daily_rate * 2; // 200% of daily rate
                break;
            case 'special':
                $holiday_pay += $daily_rate * 1.3; // 130% of daily rate
                break;
        }
    }
    
    return round($holiday_pay, 2);
}

// --- PAYROLL COMPUTATION FUNCTIONS ---

// Constants for payroll calculations
const WORKING_DAYS_PER_MONTH = 26;  // Standard 26 working days per month
const HOURS_PER_DAY = 8;
const MINUTES_PER_HOUR = 60;
const OVERTIME_RATE = 1.25;  // 25% additional for overtime
const TAX_RATE = 0.10;       // 10% tax
const SSS_RATE = 0.045;         // 4.5% SSS (employee share)
const PHILHEALTH_RATE = 0.025;  // 2.5% PhilHealth (employee share = half of 5%)
const PAGIBIG_RATE = 0.02;      // 2% Pag-IBIG (employee share)
const PAGIBIG_MAX = 100;        // Pag-IBIG capped at ₱100

// Compute withholding tax using progressive brackets (BIR tables)
function compute_withholding_tax($taxable) {
  $t = floatval($taxable);
  if ($t <= 20833) {
    return 0.0;
  } elseif ($t <= 33333) {
    return round(($t - 20833) * 0.15, 2);
  } elseif ($t <= 66667) {
    return round(1875 + ($t - 33333) * 0.20, 2);
  } elseif ($t <= 166667) {
    return round(8541 + ($t - 66667) * 0.25, 2);
  } elseif ($t <= 666667) {
    return round(33541 + ($t - 166667) * 0.30, 2);
  } else {
    return round(183541 + ($t - 666667) * 0.35, 2);
  }
}

// Helper function to calculate daily rate
// rate_per_day = monthly_salary / 26
function calculate_daily_rate($monthly_salary) {
    return $monthly_salary / WORKING_DAYS_PER_MONTH;
}

// Helper function to calculate hourly rate
// rate_per_hour = rate_per_day / 8
function calculate_hourly_rate($monthly_salary) {
    $daily_rate = calculate_daily_rate($monthly_salary);
    return $daily_rate / HOURS_PER_DAY;
}

// Helper function to calculate days from hours
function calculate_working_days($hours) {
    return round($hours / HOURS_PER_DAY, 2);
}

// Main computation function with improved validation and calculations
function compute_payroll($monthly_salary, $hours_worked, $absent_hours = 0, $late_minutes = 0, $overtime_hours = 0, $is_exempt = false) {
    // Sanitize and validate all inputs
    $monthly_salary = sanitize_numeric($monthly_salary, 0.01);
    $hours_worked = sanitize_numeric($hours_worked);
    $absent_hours = sanitize_numeric($absent_hours);
    $late_minutes = sanitize_numeric($late_minutes);
    $overtime_hours = sanitize_numeric($overtime_hours);
    $is_exempt = (bool) $is_exempt;

    // Return error if basic validation fails
    if ($monthly_salary <= 0 || $hours_worked < 0) {
        return [
            'status' => 'error',
            'message' => 'Invalid salary or work hours',
            'gross' => 0,
            'work_days' => 0,
            'deductions' => 0,
            'net_pay' => 0
        ];
    }

    // Calculate rates
    $daily_rate = calculate_daily_rate($monthly_salary);
    $hourly_rate = calculate_hourly_rate($monthly_salary);
    $minute_rate = $hourly_rate / MINUTES_PER_HOUR;
    
    // 1. Calculate Working Days
    $work_days = calculate_working_days($hours_worked);
    
    // 2. Calculate base compensation based on hours worked
    // Pay for actual hours worked (regular rate)
    $base_pay = round($hours_worked * $hourly_rate, 2);
    
    // 3. Overtime Pay Calculation (1.25x rate for overtime hours)
    $overtime_pay = 0;
    if ($overtime_hours > 0) {
        $overtime_rate = $hourly_rate * OVERTIME_RATE;
        $overtime_pay = round($overtime_hours * $overtime_rate, 2);
    }
    
    // 4. Deductions for Tardiness and Absences
    $late_deduction = round($late_minutes * $minute_rate, 2);
    $absent_deduction = round($absent_hours * $hourly_rate, 2);
    
    // 5. Calculate Gross Pay (base + overtime, before deductions)
    // Gross pay includes what was actually worked, NOT reduced by absences
    $gross_pay = round($base_pay + $overtime_pay, 2);
    
    // 6. Apply attendance deductions (absences and tardiness reduce gross pay)
    $attendance_deductions = $late_deduction + $absent_deduction;
    $adjusted_gross = round($gross_pay - $attendance_deductions, 2);
    
    // 7. Calculate Mandatory Deductions (based on adjusted gross)
    // If employee is exempt, set all statutory deductions to 0
    if ($is_exempt) {
        $tax = 0;
        $sss = 0;
        $philhealth = 0;
        $pagibig = 0;
    } else {
      // Tax remains based on adjusted gross (BIR withholding) using progressive brackets
      $tax = compute_withholding_tax($adjusted_gross);

      // Government contributions (employee share) calculated from monthly salary
      $sss = round($monthly_salary * SSS_RATE, 2);
      $philhealth = round($monthly_salary * PHILHEALTH_RATE, 2);
      $pagibig = min(round($monthly_salary * PAGIBIG_RATE, 2), PAGIBIG_MAX);
    }
    
    // 8. Total Deductions Calculation
    $statutory_deductions = $tax + $sss + $philhealth + $pagibig;
    $total_deductions = round($attendance_deductions + $statutory_deductions, 2);
    
    // 9. Calculate Net Pay
    $net_pay = round($adjusted_gross - $statutory_deductions, 2);

    return [
        'status' => 'success',
        'gross' => $gross_pay,
        'work_days' => $work_days,
        'overtime_pay' => $overtime_pay,
        'late_deduction' => $late_deduction,
        'absent_deduction' => $absent_deduction,
        'tax' => $tax,
        'sss' => $sss,
        'philhealth' => $philhealth,
        'pagibig' => $pagibig,
        'attendance_deductions' => $attendance_deductions,
        'statutory_deductions' => $statutory_deductions,
        'total_deductions' => $total_deductions,
        'net_pay' => $net_pay
    ];
}

// --- ADD PAYROLL ---
if (isset($_POST['add_payroll']) && isset($_POST['csrf_token']) && $_POST['csrf_token'] === $_SESSION['csrf_token']) {
    // Sanitize inputs
    $emp_id = filter_var($_POST['emp_id'], FILTER_VALIDATE_INT);
    $pay_date = htmlspecialchars($_POST['pay_date'], ENT_QUOTES, 'UTF-8');
    $basic_pay = sanitize_numeric($_POST['basic_pay'], 0.01);
    $hours_worked = sanitize_numeric($_POST['work_hours'], 0);
    $absent_hours = sanitize_numeric($_POST['absent_hours'] ?? 0);
    $late_minutes = sanitize_numeric($_POST['late_minutes'] ?? 0);
    $overtime_hours = sanitize_numeric($_POST['overtime_hours'] ?? 0);
    $is_exempt = isset($_POST['is_exempt']) && $_POST['is_exempt'] === '1' ? true : false;

    if ($emp_id && $pay_date && strtotime($pay_date)) {
        try {
            // Begin transaction
            $conn->begin_transaction();

            // Compute payroll with exempt status
            $calc = compute_payroll($basic_pay, $hours_worked, $absent_hours, $late_minutes, $overtime_hours, $is_exempt);
            
            if ($calc['status'] === 'error') {
                throw new Exception($calc['message']);
            }

            // Allow client-side withholding override (if provided) for updates as well
            $withholding_override = isset($_POST['withholding_amount']) ? sanitize_numeric($_POST['withholding_amount'], 0.0) : 0.0;
            if (!$is_exempt && $withholding_override > 0) {
              $calc['tax'] = $withholding_override;
              $calc['statutory_deductions'] = $calc['sss'] + $calc['philhealth'] + $calc['pagibig'] + $calc['tax'];
              $calc['total_deductions'] = round($calc['attendance_deductions'] + $calc['statutory_deductions'], 2);
              $calc['net_pay'] = round($calc['gross'] - $calc['statutory_deductions'], 2);
            }

            // Allow client-side withholding override (if provided). If withholding_amount is sent
            // and > 0 we'll apply it instead of the computed withholding and adjust totals.
            $withholding_override = isset($_POST['withholding_amount']) ? sanitize_numeric($_POST['withholding_amount'], 0.0) : 0.0;
            if (!$is_exempt && $withholding_override > 0) {
              $calc['tax'] = $withholding_override;
              $calc['statutory_deductions'] = $calc['sss'] + $calc['philhealth'] + $calc['pagibig'] + $calc['tax'];
              $calc['total_deductions'] = round($calc['attendance_deductions'] + $calc['statutory_deductions'], 2);
              $calc['net_pay'] = round($calc['gross'] - $calc['statutory_deductions'], 2);
            }

            // Prepare and execute insert statement
            $stmt = $conn->prepare("INSERT INTO payrolls 
                (emp_id, pay_date, basic_pay, hours_worked, tax, sss, philhealth, 
                 pagibig, deductions, net_pay)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }

            $stmt->bind_param("isdddddddd",
                $emp_id, $pay_date, $basic_pay, $hours_worked,
                $calc['tax'], $calc['sss'], $calc['philhealth'], $calc['pagibig'],
                $calc['total_deductions'], $calc['net_pay']
            );

            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }

            $stmt->close();
            $conn->commit();

            $_SESSION['success_msg'] = "Payroll record added successfully.";
            header("Location: payroll.php");
            exit;

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error_msg'] = "Error: " . $e->getMessage();
            header("Location: payroll.php");
            exit;
        }
    } else {
        $_SESSION['error_msg'] = "Invalid input data provided.";
        header("Location: payroll.php");
        exit;
    }
}

// --- UPDATE PAYROLL ---
if (isset($_POST['update_payroll']) && isset($_POST['csrf_token']) && $_POST['csrf_token'] === $_SESSION['csrf_token']) {
    // Sanitize inputs
    $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
    $emp_id = filter_var($_POST['emp_id'], FILTER_VALIDATE_INT);
    $pay_date = filter_var($_POST['pay_date'], FILTER_SANITIZE_STRING);
    $basic_pay = sanitize_numeric($_POST['basic_pay'], 0.01);
    $hours_worked = sanitize_numeric($_POST['work_hours'], 0);
    $absent_hours = sanitize_numeric($_POST['absent_hours'] ?? 0);
    $late_minutes = sanitize_numeric($_POST['late_minutes'] ?? 0);
    $overtime_hours = sanitize_numeric($_POST['overtime_hours'] ?? 0);
    $is_exempt = isset($_POST['is_exempt']) && $_POST['is_exempt'] === '1' ? true : false;

    if ($id && $emp_id && $pay_date && strtotime($pay_date)) {
        try {
            // Begin transaction
            $conn->begin_transaction();

            // Compute payroll with exempt status
            $calc = compute_payroll($basic_pay, $hours_worked, $absent_hours, $late_minutes, $overtime_hours, $is_exempt);
            
            if ($calc['status'] === 'error') {
                throw new Exception($calc['message']);
            }

            // Prepare and execute update statement
            $stmt = $conn->prepare("UPDATE payrolls 
                SET emp_id=?, pay_date=?, basic_pay=?, hours_worked=?, 
                    tax=?, sss=?, philhealth=?, pagibig=?, 
                    deductions=?, net_pay=?
                WHERE id=?");
            
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }

            $stmt->bind_param("isdddddddddi",
                $emp_id, $pay_date, $basic_pay, $hours_worked,
                $calc['tax'], $calc['sss'], $calc['philhealth'], $calc['pagibig'], 
                $calc['total_deductions'], $calc['net_pay'], $id
            );

            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }

            $stmt->close();
            $conn->commit();

            $_SESSION['success_msg'] = "Payroll record updated successfully.";
            header("Location: payroll.php");
            exit;

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error_msg'] = "Error: " . $e->getMessage();
            header("Location: payroll.php");
            exit;
        }
    } else {
        $_SESSION['error_msg'] = "Invalid input data provided.";
        header("Location: payroll.php");
        exit;
    }
}

// --- DELETE PAYROLL ---
if (isset($_GET['delete']) && isset($_GET['csrf_token']) && $_GET['csrf_token'] === $_SESSION['csrf_token']) {
    $id = filter_var($_GET['delete'], FILTER_VALIDATE_INT);
    
    if ($id) {
        try {
            $conn->begin_transaction();
            
            // Use prepared statement for delete
            $stmt = $conn->prepare("DELETE FROM payrolls WHERE id = ?");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $stmt->bind_param("i", $id);
            
            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }
            
            $stmt->close();
            $conn->commit();
            
            $_SESSION['success_msg'] = "Payroll record deleted successfully.";
            
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error_msg'] = "Error deleting record: " . $e->getMessage();
        }
    } else {
        $_SESSION['error_msg'] = "Invalid payroll record ID.";
    }
    
    header("Location: payroll.php");
    exit;
}

// --- EDIT PAYROLL ---
$edit = null;
if (isset($_GET['edit'])) {
    $id = intval($_GET['edit']);
    if ($id) $edit = $conn->query("SELECT * FROM payrolls WHERE id=$id")->fetch_assoc();
}

// --- FETCH DATA ---
$payrolls = $conn->query("
    SELECT p.*, e.emp_name, e.department 
    FROM payrolls p 
    JOIN employees e ON e.id = p.emp_id
    ORDER BY p.id DESC
");

// Get employees with their department and position information
$employees = $conn->query("
    SELECT 
        e.id,
        e.emp_name,
        e.department,
        e.position,
        e.salary
    FROM employees e 
    WHERE e.deleted_at IS NULL
    ORDER BY e.department ASC, e.emp_name ASC
");
if ($firstEmployee = $employees->fetch_assoc()) {
    error_log("First employee data: " . print_r($firstEmployee, true));
    // Reset the pointer back to the beginning
    $employees->data_seek(0);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Payroll - SDSC</title>
<link rel="stylesheet" href="../style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<style>
:root {
  --primary: #1e8f4a;
  --primary-dark: #166c36;
  --secondary: #6c757d;
  --secondary-dark: #545b62;
  --light: #f8f9fa;
  --border: #dee2e6;
  --danger: #dc3545;
  --danger-dark: #c82333;
  --info: #17a2b8;
  --info-dark: #138496;
  --warning: #ffc107;
  --warning-dark: #e0a800;
  --success: #28a745;
  --success-dark: #218838;
  --card-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
}

body { 
  font-family: "Poppins", sans-serif; 
  background: var(--light); 
  margin: 0; 
  min-height: 100vh;
}

.content-card { 
  background: #fff;
  border-radius: 0.5rem;
  padding: 1.5rem;
  box-shadow: var(--card-shadow);
  margin-bottom: 1.5rem;
  transition: box-shadow 0.3s ease;
}

.content-card:hover {
  box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
}

.section-card {
  padding: 1.25rem;
  margin-bottom: 1.25rem;
}

.section-title {
  font-size: 1.1rem;
  color: #333;
  margin: 0 0 1rem 0;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding-bottom: 0.75rem;
  border-bottom: 1px solid #ddd;
  font-weight: 500;
}

.section-title i {
  font-size: 1.1rem;
  color: #333;
}

.form-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1.25rem;
  margin-bottom: 1rem;
}

.form-row:last-child {
  margin-bottom: 0;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.form-grid input, 
.form-grid select { 
  padding: 0.75rem 1rem;
  border-radius: 0.375rem;
  border: 1px solid var(--border);
  transition: all 0.2s ease-in-out;
  font-size: 0.875rem;
  width: 100%;
}

.form-grid input:focus,
.form-grid select:focus {
  outline: none;
  border-color: var(--primary);
  box-shadow: 0 0 0 0.2rem rgba(30, 143, 74, 0.25);
}

.form-grid label {
  font-size: 0.9rem;
  color: #2e7d32;
  font-weight: 500;
  display: flex;
  align-items: center;
  gap: 8px;
}

.form-grid label i {
  font-size: 1rem;
}

.input-help {
  font-size: 0.75rem;
  color: var(--secondary);
  margin-top: 0.25rem;
}

.form-grid input:disabled,
.form-grid select:disabled {
  background-color: var(--light);
  cursor: not-allowed;
  opacity: 0.7;
}

    .content-card { 
      background: #fff;
      border-radius: 0.5rem;
      padding: 1.5rem;
      box-shadow: var(--card-shadow);
      margin-bottom: 1.5rem;
      transition: box-shadow 0.3s ease;
    }

    .content-card:hover {
      box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
    }

    .form-grid { 
      display: grid; 
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
      gap: 1rem; 
      margin-top: 1rem;
    }

    .form-group {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
      position: relative;
    }

    .form-row {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 1rem;
      margin-bottom: 1rem;
    }

    @media (max-width: 1200px) {
      .form-row {
        grid-template-columns: repeat(2, 1fr);
      }
    }

    @media (max-width: 768px) {
      .form-row {
        grid-template-columns: 1fr;
      }
    }

    /* Specific layout for deductions row to fit 6 inline fields */
    .deductions-row {
      display: grid;
      grid-template-columns: repeat(6, 1fr);
      gap: 1rem;
    }

    @media (max-width: 1200px) {
      .deductions-row {
        grid-template-columns: repeat(3, 1fr);
      }
    }

    @media (max-width: 768px) {
      .deductions-row {
        grid-template-columns: 1fr;
      }
    }

    #employee_group {
      transition: all 0.3s ease;
    }

    .form-group select:disabled {
      background-color: #f5f5f5;
      cursor: not-allowed;
      opacity: 0.5;
    }

    .form-group select {
      height: 42px;
      padding: 0 1rem;
      border: 1px solid var(--border);
      border-radius: 0.375rem;
      background-color: white;
      cursor: pointer;
      font-size: 0.9rem;
      transition: all 0.2s ease;
    }

    .form-group select:not(:disabled):hover {
      border-color: var(--primary);
    }

    .form-group select:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(46,125,50,0.1);
    }

    .form-group label {
      font-size: 0.9rem;
      color: #333;
      font-weight: 500;
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 0.5rem;
    }

    .form-group label i {
      font-size: 0.9rem;
      color: #333;
    }

    .form-group:hover label i {
      color: #666;
    }

    .form-group input,
    .form-group select {
      width: 100%;
      padding: 8px 12px;
      border: 1px solid #ddd;
      border-radius: 4px;
      font-size: 0.95rem;
      transition: border-color 0.2s;
      background: white;
      color: #333;
      height: 40px;
    }

    .form-group input:hover,
    .form-group select:hover {
      border-color: #999;
    }

    .form-group input:focus,
    .form-group select:focus {
      border-color: #666;
      outline: none;
    }

    .form-group select {
      appearance: none;
      background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%232e7d32' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
      background-repeat: no-repeat;
      background-position: right 15px center;
      background-size: 15px;
      padding-right: 45px;
    }

    .form-group select:disabled {
      background-color: #f5f5f5;
      cursor: not-allowed;
      opacity: 0.7;
    }

    #employee_group {
      opacity: 0;
      transform: translateY(-10px);
      transition: all 0.3s ease;
    }

    #employee_group.visible {
      opacity: 1;
      transform: translateY(0);
    }

    .input-help {
      color: #666;
      font-size: 0.8rem;
      margin-top: 4px;
    }

    .info-box {
      background: #e8f5e9;
      padding: 12px;
      border-radius: 8px;
      color: #2e7d32;
      font-size: 0.9rem;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .info-box i {
      font-size: 1.1rem;
    }

    input[readonly], input:disabled {
      background-color: #f8f9fa;
      cursor: not-allowed;
      border-color: #dee2e6 !important;
      opacity: 0.7;
    }

    input:disabled + .input-help {
      color: #6c757d;
      font-style: italic;
    }

    .form-group.disabled label {
      color: #6c757d;
    }

    .form-group.disabled label i {
      background: #f8f9fa;
      color: #6c757d;
    }

    /* Pay Breakdown Styling */
    .pay-breakdown {
      background: #f8f9fa;
      border: 1px solid #e9ecef;
      border-radius: 6px;
      padding: 8px 12px;
      margin: 8px 0;
      font-size: 0.9rem;
    }

    .breakdown-item {
      display: flex;
      justify-content: space-between;
      padding: 4px 0;
      color: #2e7d32;
    }

    .breakdown-item + .breakdown-item {
      border-top: 1px dashed #e9ecef;
      margin-top: 4px;
      padding-top: 8px;
    }

    .breakdown-item span:last-child {
      font-weight: 500;
    }

    .form-actions {
      display: flex;
      gap: 10px;
      margin-top: 10px;
    }

    .btn { 
  background: var(--primary);
  color: #fff;
  border: none;
  padding: 0.75rem 1.25rem;
  border-radius: 0.375rem;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  transition: all 0.2s ease-in-out;
  font-size: 0.875rem;
  font-weight: 500;
  text-decoration: none;
  box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.btn:hover { 
  background: var(--primary-dark);
  transform: translateY(-1px);
  box-shadow: 0 4px 6px rgba(0,0,0,0.12);
}

.btn:active {
  transform: translateY(0);
  box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.btn i {
  font-size: 0.9rem;
}

.btn.ghost { 
  background: transparent; 
  border: 1px solid var(--primary); 
  color: var(--primary);
  box-shadow: none;
}

.btn.ghost:hover { 
  background: var(--primary); 
  color: white;
}

    .table-container {
      overflow-x: auto;
      margin-top: 20px;
    }

    .table {
      width: 100%;
      border-collapse: separate;
      border-spacing: 0;
      background: white;
      border-radius: 12px;
      overflow: hidden;
    }

    .table th,
    .table td {
      padding: 14px 16px;
      text-align: left;
      border-bottom: 1px solid #e8f5e9;
    }

    .table th {
      background: linear-gradient(135deg, #2e7d32, #1b5e20);
      color: white;
      font-weight: 600;
      font-size: 0.9rem;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      position: sticky;
      top: 0;
      z-index: 10;
    }

    .table th i {
      margin-left: 4px;
      opacity: 0.8;
    }

    .table tbody tr {
      transition: all 0.2s ease;
    }

    .table tbody tr:hover {
      background: #f1f8e9;
      transform: scale(1.002);
    }

    .table td {
      font-size: 0.95rem;
      color: #333;
    }

    .table td b {
      color: #2e7d32;
      font-weight: 600;
    }

    .table td:first-child {
      font-weight: 500;
      color: #1b5e20;
    }

    .table td .actions {
      display: flex;
      gap: 8px;
      opacity: 0;
      transition: opacity 0.2s ease;
    }

    .table tr:hover .actions {
      opacity: 1;
    }

    .table td .actions a {
      padding: 6px;
      border-radius: 8px;
      color: white;
      text-decoration: none;
      font-size: 1rem;
      display: flex;
      align-items: center;
      justify-content: center;
      width: 32px;
      height: 32px;
      transition: all 0.2s ease;
    }

    .table td .actions .edit {
      background: #1976d2;
    }

    .table td .actions .delete {
      background: #d32f2f;
    }

    .table td .actions a:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    /* Word-based action buttons arranged 2 rows x 3 columns */
    .actions-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 6px 8px;
      row-gap: 6px;
      max-width: 320px;
      align-items: center;
    }

    .action-word-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 4px 6px;
      border-radius: 4px;
      font-size: 0.95rem;
      font-weight: 600;
      background: transparent;
      text-decoration: none;
      border: none;
      cursor: pointer;
      width: 100%;
      box-shadow: none;
      justify-self: center;
    }

    /* Text-style colors instead of filled buttons */
    .action-word-btn.edit { color: var(--info); }
    .action-word-btn.archive { color: var(--danger); }
    .action-word-btn.records { color: #856404; }
    .action-word-btn.sss { color: #0b6b2a; }
    .action-word-btn.pagibig { color: #0b57a4; }
    .action-word-btn.philhealth { color: #b71c1c; }

    .action-word-btn:hover {
      text-decoration: underline;
      transform: none;
    }

    /* Remove the cell border so the two rows look contiguous */
    .table td.actions-cell {
      border-bottom: none;
      padding: 6px 8px;
      vertical-align: middle;
    }

    /* Ensure inner grid has no internal borders */
    .table td.actions-cell .actions-grid {
      border: none;
      background: transparent;
      padding: 0;
    }

    .table td .actions {
      display: flex;
      gap: 8px;
    }

    .table td .actions a {
      padding: 6px 10px;
      border-radius: 4px;
      color: white;
      text-decoration: none;
      font-size: 0.9rem;
      transition: all 0.2s;
    }

    .table td .actions a:hover {
      transform: translateY(-1px);
    }

    .table td .actions .edit {
      background: var(--blue);
    }

    .table td .actions .delete {
      background: var(--red);
    }

    /* Modal Popup Styles */
    .modal-overlay {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.5);
      z-index: 1000;
      justify-content: center;
      align-items: center;
      backdrop-filter: blur(4px);
      opacity: 0;
      visibility: hidden;
      transition: all 0.3s ease;
    }

    .modal-overlay.active,
    .modal-overlay[style*="display: flex"] {
      display: flex !important;
      opacity: 1;
      visibility: visible;
    }

    .modal {
      background: #ffffff;
      border-radius: 12px;
      padding: 2rem;
      width: 90%;
      max-width: 900px;
      max-height: 90vh;
      overflow-y: auto;
      position: relative;
      box-shadow: 0 10px 25px rgba(0,0,0,0.2);
      animation: modalFadeIn 0.3s ease;
    }

    .modal .close-modal {
      position: absolute;
      top: 1rem;
      right: 1rem;
      background: none;
      border: none;
      font-size: 1.5rem;
      color: #666;
      cursor: pointer;
      padding: 0.5rem;
      border-radius: 4px;
      transition: all 0.2s;
    }

    .modal .close-modal:hover {
      background: #f8f9fa;
      color: #333;
    }

    #modalOverlay {
      opacity: 0;
      visibility: hidden;
      transition: all 0.3s ease;
    }

    #modalOverlay.active {
      opacity: 1;
      visibility: visible;
    }

    .records-modal {
      max-width: 1100px !important;
    }

    #recordsModalOverlay {
      z-index: 1100;
    }

    .records-modal .table {
      margin-bottom: 0;
      background: white;
      border-radius: 8px;
      overflow: hidden;
    }

    .records-modal .table th {
      background: #f8f9fa;
      color: #2e7d32;
      font-weight: 600;
      padding: 1rem;
      border-bottom: 2px solid #e9ecef;
    }

    .records-modal .table td {
      padding: 0.75rem 1rem;
      vertical-align: middle;
    }

    .records-modal .table tbody tr:hover {
      background-color: rgba(46, 125, 50, 0.05);
    }

    .records-modal .actions {
      display: flex;
      gap: 0.5rem;
      justify-content: flex-end;
    }

    .records-modal .btn-sm {
      padding: 0.25rem 0.75rem;
      font-size: 0.875rem;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      border-radius: 4px;
      transition: all 0.2s ease;
    }

    .records-modal .btn-primary {
      background-color: #1976d2;
      color: white;
    }

    .records-modal .btn-danger {
      background-color: #dc3545;
      color: white;
    }

    .records-modal .btn-sm:hover {
      transform: translateY(-1px);
      box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    .records-modal {
      width: 95%;
      max-width: 1200px;
    }

    .modal h3 {
      margin: 0 0 1.5rem;
      color: #1b5e20;
      font-size: 1.5rem;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }

    .modal h3 i {
      background: #e8f5e9;
      color: #2e7d32;
      padding: 0.75rem;
      border-radius: 8px;
      font-size: 1.1rem;
    }

    @keyframes modalFadeIn {
      from {
        opacity: 0;
        transform: translateY(-20px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    .computation-section {
      background: white;
      border-radius: 12px;
      padding: 20px;
      margin: 15px 0;
      box-shadow: 0 2px 8px rgba(0,0,0,0.05);
    }

    .computation-section h4 {
      margin: 0 0 15px;
      color: #2e7d32;
      font-size: 1.1rem;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .computation-section h4 i {
      background: #e8f5e9;
      padding: 8px;
      border-radius: 8px;
      font-size: 1rem;
    }

    .summary-table {
      width: 100%;
      border-collapse: collapse;
    }

    .summary-table th,
    .summary-table td {
      padding: 10px;
      border-bottom: 1px solid #e8f5e9;
    }

    .summary-table th {
      text-align: left;
      color: #666;
      font-weight: 500;
      width: 60%;
    }

    .summary-table td {
      text-align: right;
      font-weight: 600;
      color: #2e7d32;
    }

    .total-row th,
    .total-row td {
      font-size: 1.2rem;
      color: #1b5e20;
      border-top: 2px solid #2e7d32;
    }

    @keyframes popup {
      from { transform: scale(0.9); opacity: 0; }
      to { transform: scale(1); opacity: 1; }
    }

    .modal h3 {
      margin: 0 0 20px;
      font-size: 24px;
      color: #1b5e20;
      font-weight: 700;
      text-align: center;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
    }

    .modal h3 i {
      font-size: 1.2rem;
      background: #e8f5e9;
      color: #2e7d32;
      padding: 10px;
      border-radius: 12px;
    }

    .modal table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 20px;
      background: white;
      border-radius: 12px;
      overflow: hidden;
      box-shadow: 0 2px 12px rgba(0,0,0,0.05);
    }

    .modal tr {
      transition: all 0.2s ease;
    }

    .modal tr:hover {
      background: #f1f8e9;
    }

    .modal th, .modal td {
      text-align: left;
      padding: 12px 16px;
      font-size: 15px;
      border-bottom: 1px solid #e8f5e9;
    }

    .modal th { 
      width: 60%; 
      color: #2e7d32;
      font-weight: 600;
    }

    .modal td {
      font-weight: 500;
      color: #333;
    }

    .modal tr:last-child {
      background: #e8f5e9;
      font-weight: 700;
    }

    .modal tr:last-child th,
    .modal tr:last-child td {
      color: #1b5e20;
      font-size: 1.1rem;
    }

    .modal-footer {
      display: flex;
      justify-content: flex-end;
      gap: 12px;
      margin-top: 20px;
    }
  </style>
  <?php include '../includes/notifications.php'; ?>
</head>
<body>
<?php include '../includes/sidebar.php'; ?>
<div class="main-area">
  <?php include '../includes/header.php'; ?>

  <section class="content">
    <div class="content-card">
      <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 20px;">
        <div style="background: #e8f5e9; width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center;">
          <i class="fas fa-file-invoice-dollar" style="font-size: 1.2rem; color: #2e7d32;"></i>
        </div>
        <h2 style="margin: 0; color: #1b5e20;"><?= $edit ? 'Edit Payroll Record' : 'Create New Payroll' ?></h2>
      </div>
      <form method="POST" id="payrollForm">
        <input type="hidden" name="id" value="<?= $edit['id'] ?? '' ?>">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        
        <!-- Employee Selection Section -->
        <div class="section-card">
          <h3 class="section-title">
            <i class="fas fa-user-tie"></i> Employee Information
          </h3>
          <div class="form-row">
            <!-- Department Selection with Search -->
            <div class="form-group">
              <label for="dept_search">
                <i class="fas fa-building"></i> Department
              </label>
              <div class="search-dropdown-container">
                <input type="text" id="dept_search" class="search-input" placeholder="Search or select department..." autocomplete="off">
                <input type="hidden" name="department" id="dept_value" required>
                <div id="dept_dropdown" class="search-dropdown" style="display: none;">
                  <div class="dropdown-options">
                    <?php
                    if ($departments && $departments->num_rows > 0) {
                        while($dept = $departments->fetch_assoc()):
                            echo '<div class="dropdown-option" data-value="' . htmlspecialchars($dept['department']) . '">' . htmlspecialchars($dept['department']) . '</div>';
                        endwhile;
                    }
                    ?>
                  </div>
                </div>
              </div>
              <small class="input-help">Type to search departments</small>
            </div>

            <!-- Employee Selection with Search -->
            <div class="form-group">
              <label for="emp_search">
                <i class="fas fa-user"></i> Employee
              </label>
              <div class="search-dropdown-container">
                <input type="text" id="emp_search" class="search-input" placeholder="Search or select employee..." autocomplete="off" disabled>
                <input type="hidden" name="emp_id" id="emp_id" required>
                <div id="emp_dropdown" class="search-dropdown" style="display: none;">
                  <div class="dropdown-options"></div>
                </div>
              </div>
              <small class="input-help">Select from chosen department</small>
            </div>
          </div>

          <!-- Employee Details Section -->
          <div id="employee_details" style="display: none;" class="details-row">
            <div class="form-row deductions-row">
              <div class="form-group">
                <label>
                  <i class="fas fa-briefcase"></i> Position
                </label>
                <input type="text" id="emp_position" placeholder="Auto-populated" autocomplete="off" readonly>
                <small class="input-help">Employee's position</small>
              </div>
              <div class="form-group">
                <label>
                  <i class="fas fa-money-bill"></i> Monthly Base Salary
                </label>
                <input type="number" step="0.01" name="basic_pay" id="basic_pay" placeholder="Auto-populated" autocomplete="off" readonly>
                <small class="input-help">Position salary</small>
              </div>
            </div>
          </div>

          <style>
          /* Selection containers alignment */
          .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
          }

          .form-group {
            display: flex;
            flex-direction: column;
            min-height: 90px;
          }

          .form-group select {
            width: 100%;
            height: 45px;
            padding: 0 1rem;
            border: 1px solid #ced4da;
            border-radius: 0.375rem;
            font-size: 0.9rem;
            transition: all 0.2s;
            background-color: white;
          }

          .form-group label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
            color: #2e7d32;
            font-weight: 500;
            height: 32px;
          }

          .form-group label i {
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e8f5e9;
            border-radius: 8px;
            font-size: 0.9rem;
            transition: all 0.2s;
          }

          .form-group:hover label i {
            background: #2e7d32;
            color: white;
            transform: scale(1.05);
          }

          .form-group select:hover:not(:disabled) {
            border-color: #2e7d32;
          }

          .form-group select:focus {
            border-color: #2e7d32;
            box-shadow: 0 0 0 0.2rem rgba(46,125,50,0.25);
            outline: none;
          }

          .form-group select:disabled {
            background-color: #f8f9fa;
            cursor: not-allowed;
            opacity: 0.75;
          }

          .input-help {
            font-size: 0.8rem;
            color: #6c757d;
            margin-top: 0.25rem;
            line-height: 1.2;
          }

          /* Details row styling */
          .details-row {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px dashed #dee2e6;
            animation: fadeIn 0.3s ease;
          }

          .details-row input[readonly] {
            background-color: #f8f9fa;
            border: 1px solid #e9ecef;
            color: #495057;
            cursor: not-allowed;
          }

          @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
          }

          #employee_group {
            opacity: 0.5;
            transition: all 0.3s ease;
          }
          
          #employee_group.active {
            opacity: 1;
          }

          .form-row {
            display: flex;
            gap: 1.5rem;
            margin-bottom: 1rem;
          }

          .form-group {
            flex: 1;
          }

          .form-group select {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ced4da;
            border-radius: 0.375rem;
            font-size: 0.9rem;
            transition: all 0.2s;
          }

          .form-group select:disabled {
            background-color: #e9ecef;
            cursor: not-allowed;
          }

          .form-group label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
            color: #2e7d32;
            font-weight: 500;
          }

          .form-group label i {
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e8f5e9;
            border-radius: 6px;
            font-size: 0.8rem;
            transition: all 0.2s;
          }

          .form-group:hover label i {
            background: #2e7d32;
            color: white;
          }

          .input-help {
            font-size: 0.8rem;
            color: #6c757d;
            margin-top: 0.25rem;
          }

          /* Notification Modal Styles */
          .notification-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
          }
          
          .notification-content {
            background: white;
            border-radius: 0.5rem;
            padding: 2rem;
            max-width: 500px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            animation: slideIn 0.3s ease-out;
          }
          
          @keyframes slideIn {
            from {
              transform: translateY(-30px);
              opacity: 0;
            }
            to {
              transform: translateY(0);
              opacity: 1;
            }
          }
          
          .notification-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            border-bottom: 2px solid #dc3545;
            padding-bottom: 1rem;
          }
          
          .notification-header h3 {
            margin: 0;
            color: #dc3545;
            font-size: 1.25rem;
          }
          
          .close-notification {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6c757d;
            padding: 0;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
          }
          
          .close-notification:hover {
            color: #dc3545;
            background-color: #ffe5e5;
            border-radius: 4px;
          }
          
          .notification-message {
            color: #333;
            font-size: 0.95rem;
            line-height: 1.6;
            margin-bottom: 1.5rem;
            padding: 1rem;
            background-color: #fff5f5;
            border-left: 4px solid #dc3545;
            border-radius: 0.25rem;
          }
          
          .notification-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
          }
          
          .btn-acknowledge {
            padding: 0.5rem 1.5rem;
            background-color: #dc3545;
            color: white;
            border: none;
            border-radius: 0.375rem;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.2s;
          }
          
          .btn-acknowledge:hover {
            background-color: #c82333;
          }

          /* Searchable dropdown styles */
          .search-dropdown-container {
            position: relative;
            width: 100%;
          }

          .search-input {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ced4da;
            border-radius: 0.375rem;
            font-size: 0.9rem;
            background-color: white;
            transition: all 0.2s;
          }

          .search-input:focus {
            outline: none;
            border-color: #2e7d32;
            box-shadow: 0 0 0 0.2rem rgba(46, 125, 50, 0.25);
          }

          .search-input:disabled {
            background-color: #f8f9fa;
            cursor: not-allowed;
            opacity: 0.75;
          }

          .search-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            margin-top: 0.25rem;
            background-color: white;
            border: 1px solid #ced4da;
            border-radius: 0.375rem;
            max-height: 250px;
            overflow-y: auto;
            z-index: 1000;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
          }

          .dropdown-options {
            padding: 0.5rem 0;
          }

          .dropdown-option {
            padding: 0.75rem 1rem;
            cursor: pointer;
            transition: all 0.15s;
            border-left: 3px solid transparent;
          }

          .dropdown-option:hover {
            background-color: #f0f0f0;
            border-left-color: #2e7d32;
            padding-left: 1rem;
          }

          .dropdown-option:active {
            background-color: #e8f5e9;
          }

          /* Exempt button styles */
          .btn-exempt {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 0.375rem;
            font-size: 0.85rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
          }

          .btn-exempt:hover {
            background-color: #5a6268;
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0,0,0,0.15);
          }

          .btn-exempt:active {
            transform: translateY(0);
          }

          .btn-exempt.active {
            background-color: #28a745;
            color: white;
          }

          .btn-exempt.active i {
            color: #fff;
          }
          </style>

                    <script>
          // Employee data by department (from PHP backend)
          const employeesByDept = <?php echo json_encode($employeesByDept); ?>;

          // Searchable dropdown functionality
          document.addEventListener('DOMContentLoaded', function() {
              const empPosition = document.getElementById('emp_position');
              const basicPay = document.getElementById('basic_pay');
              const empDetails = document.getElementById('employee_details');

              // Department dropdown setup
              const deptSearch = document.getElementById('dept_search');
              const deptValue = document.getElementById('dept_value');
              const deptDropdown = document.getElementById('dept_dropdown');
              const deptOptions = deptDropdown.querySelectorAll('.dropdown-option');

              // Employee dropdown setup
              const empSearch = document.getElementById('emp_search');
              const empId = document.getElementById('emp_id');
              const empDropdown = document.getElementById('emp_dropdown');
              const empContainer = empDropdown.querySelector('.dropdown-options');

              // Department search handler
              deptSearch.addEventListener('focus', function() {
                  deptDropdown.style.display = 'block';
              });

              deptSearch.addEventListener('input', function(e) {
                  const searchTerm = e.target.value.toLowerCase();
                  deptOptions.forEach(option => {
                      const text = option.textContent.toLowerCase();
                      option.style.display = text.includes(searchTerm) ? 'block' : 'none';
                  });
              });

              deptOptions.forEach(option => {
                  option.addEventListener('click', function() {
                      const deptName = this.getAttribute('data-value');
                      deptSearch.value = deptName;
                      deptValue.value = deptName;
                      deptDropdown.style.display = 'none';

                      // Clear and populate employee dropdown
                      empContainer.innerHTML = '';
                      empSearch.value = '';
                      empId.value = '';
                      empSearch.disabled = false;
                      empPosition.value = '';
                      basicPay.value = '';
                      empDetails.style.display = 'none';

                      if (employeesByDept[deptName]) {
                          employeesByDept[deptName].forEach(emp => {
                              const div = document.createElement('div');
                              div.className = 'dropdown-option';
                              div.setAttribute('data-id', emp.id);
                              div.setAttribute('data-name', emp.name);
                              div.setAttribute('data-position', emp.position_name);
                              div.setAttribute('data-salary', emp.position_salary);
                              div.textContent = emp.name;
                              empContainer.appendChild(div);
                          });
                      }
                  });
              });

              // Employee search handler
              empSearch.addEventListener('focus', function() {
                  if (!this.disabled) {
                      empDropdown.style.display = 'block';
                  }
              });

              empSearch.addEventListener('input', function(e) {
                  const searchTerm = e.target.value.toLowerCase();
                  const empOptions = empContainer.querySelectorAll('.dropdown-option');
                  empOptions.forEach(option => {
                      const text = option.textContent.toLowerCase();
                      option.style.display = text.includes(searchTerm) ? 'block' : 'none';
                  });
              });

              // Employee option click handler
              empContainer.addEventListener('click', function(e) {
                  if (e.target.classList.contains('dropdown-option')) {
                      const empName = e.target.getAttribute('data-name');
                      const empIdVal = e.target.getAttribute('data-id');
                      const position = e.target.getAttribute('data-position');
                      const salary = e.target.getAttribute('data-salary');

                      empSearch.value = empName;
                      empId.value = empIdVal;
                      empPosition.value = position;
                      basicPay.value = parseFloat(salary || 0).toFixed(2);
                      empDetails.style.display = 'block';
                      empDropdown.style.display = 'none';
                  }
              });

              // Close dropdowns when clicking outside
              document.addEventListener('click', function(e) {
                  if (!e.target.closest('.search-dropdown-container')) {
                      deptDropdown.style.display = 'none';
                      empDropdown.style.display = 'none';
                  }
              });
          });

          // Calculate working hours from days
          function calculateWorkingHoursFromDays(days) {
              const daysNum = parseFloat(days) || 0;
              const hoursNum = daysNum * 8;
              const workHoursInput = document.getElementById('work_hours');
              if (workHoursInput) {
                  workHoursInput.value = Math.round(hoursNum);
              }
          }
          </script>

          <style>
            .selection-container {
              display: flex;
              gap: 1.5rem;
              margin-bottom: 1rem;
            }

            .selection-box {
              flex: 1;
              display: flex;
              align-items: flex-start;
              gap: 1rem;
              min-width: 0;
            }

            .selection-box .icon-wrapper {
              flex-shrink: 0;
              width: 40px;
              height: 40px;
              display: flex;
              align-items: center;
              justify-content: center;
            }

            .selection-box:hover .icon-wrapper {
              background: #2e7d32;
            }

            .selection-box:hover .icon-wrapper i {
              color: white;
            }

            .selection-box .icon-wrapper i {
              font-size: 1.1rem;
              color: #2e7d32;
              transition: all 0.2s ease;
            }

            .selection-content {
              flex: 1;
              min-width: 0;
            }

            .selection-content label {
              display: block;
              font-size: 0.85rem;
              font-weight: 500;
              color: #2e7d32;
              margin-bottom: 0.35rem;
            }

            .selection-content select {
              width: 100%;
              padding: 0.5rem;
              border: 1px solid #ced4da;
              border-radius: 0.375rem;
              font-size: 0.9rem;
              transition: all 0.2s;
            }

            .selection-content select:hover {
              border-color: #2e7d32;
            }

            .selection-content select:focus {
              border-color: #2e7d32;
              box-shadow: 0 0 0 0.2rem rgba(46,125,50,0.25);
              outline: none;
            }

          /* Notification Modal Styles */
          .notification-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
          }
          
          .notification-content {
            background: white;
            border-radius: 0.5rem;
            padding: 2rem;
            max-width: 500px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            animation: slideIn 0.3s ease-out;
          }
          
          @keyframes slideIn {
            from {
              transform: translateY(-30px);
              opacity: 0;
            }
            to {
              transform: translateY(0);
              opacity: 1;
            }
          }
          
          .notification-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            border-bottom: 2px solid #dc3545;
            padding-bottom: 1rem;
          }
          
          .notification-header h3 {
            margin: 0;
            color: #dc3545;
            font-size: 1.25rem;
          }
          
          .close-notification {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6c757d;
            padding: 0;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
          }
          
          .close-notification:hover {
            color: #dc3545;
            background-color: #ffe5e5;
            border-radius: 4px;
          }
          
          .notification-message {
            color: #333;
            font-size: 0.95rem;
            line-height: 1.6;
            margin-bottom: 1.5rem;
            padding: 1rem;
            background-color: #fff5f5;
            border-left: 4px solid #dc3545;
            border-radius: 0.25rem;
          }
          
          .notification-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
          }
          
          .btn-acknowledge {
            padding: 0.5rem 1.5rem;
            background-color: #dc3545;
            color: white;
            border: none;
            border-radius: 0.375rem;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.2s;
          }
          
          .btn-acknowledge:hover {
            background-color: #c82333;
          }
          </style>

          <!-- Employee Details (Position and ID) -->
          <div class="form-row" id="employee_details" style="display: none;">
            <div class="form-group">
              <label>
                <div class="icon-wrapper">
                  <i class="fas fa-briefcase"></i>
                </div>
                Position
              </label>
              <input type="text" id="emp_position" placeholder="Will auto-populate" autocomplete="off">
            </div>
            <div class="form-group">
              <label>
                <div class="icon-wrapper">
                  <i class="fas fa-hashtag"></i>
                </div>
                Employee ID
              </label>
              <input type="text" id="emp_id_display" placeholder="Will auto-populate" autocomplete="off">
            </div>
          </div>
        </div>

        <style>
        .icon-wrapper {
          width: 32px;
          height: 32px;
          background: #e8f5e9;
          border-radius: 8px;
          display: inline-flex;
          align-items: center;
          justify-content: center;
          margin-right: 8px;
          transition: all 0.2s ease;
        }

        .icon-wrapper i {
          color: #2e7d32;
          font-size: 1rem;
        }

        .form-group:hover .icon-wrapper {
          background: #2e7d32;
        }

        .form-group:hover .icon-wrapper i {
          color: white;
        }

        .input-with-icon {
          position: relative;
        }

        .input-with-icon select {
          width: 100%;
          padding-right: 40px;
        }

        #employee_details {
          margin-top: 1rem;
          padding-top: 1rem;
          border-top: 1px dashed #e0e0e0;
          animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
          from { opacity: 0; transform: translateY(-10px); }
          to { opacity: 1; transform: translateY(0); }
        }
        </style>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const empSelect = document.getElementById('emp_select');
            const empDetails = document.getElementById('employee_details');
            const empPosition = document.getElementById('emp_position');
            const empIdDisplay = document.getElementById('emp_id_display');

            empSelect.addEventListener('change', function() {
                const selectedOption = this.options[this.selectedIndex];
                if (selectedOption && selectedOption.value) {
                    empPosition.value = selectedOption.getAttribute('data-position');
                    empIdDisplay.value = selectedOption.value;
                    empDetails.style.display = 'grid';
                } else {
                    empDetails.style.display = 'none';
                }
            });

            // Show details if employee is already selected (edit mode)
            if (empSelect.value) {
                empSelect.dispatchEvent(new Event('change'));
            }
        });
        </script>

          <!-- Work Period Section -->
        <div class="section-card">
          <h3 class="section-title"><i class="fas fa-calendar-alt"></i> Work Period Details</h3>
          <div class="form-row">
            <!-- Pay Period -->
            <div class="form-group">
              <label for="pay_date">
                <i class="fas fa-calendar"></i> Pay Period Start
              </label>
              <input type="date" id="pay_date" name="pay_date" 
                     value="<?= htmlspecialchars($edit['pay_date'] ?? date('Y-m-d')) ?>" required>
            </div>

            <!-- Total Work Days -->
            <div class="form-group">
              <label for="work_days">
                <i class="fas fa-calendar-check"></i> Working Days
              </label>
              <input type="number" id="work_days" name="work_days" step="0.5" min="0" max="31"
                     value="0.00"
                     placeholder="Auto-calculated or enter days"
                onchange="calculateWorkingHoursFromDays(this.value); onWorkDaysInput();"
                oninput="calculateWorkingHoursFromDays(this.value); onWorkDaysInput();"
                     title="Enter working days or auto-calculated from hours">
              <small class="input-help">8 hours = 1 day (edit to sync with hours, or edit hours below)</small>
            </div>
          </div>

          <div class="form-row">
            <!-- Work Hours -->
            <div class="form-group">
              <label for="work_hours">
                <i class="fas fa-clock"></i> Total Hours of Work
              </label>
              <input type="number" id="work_hours" name="work_hours" step="1" min="0" max="744"
                     value="<?= htmlspecialchars($edit['work_hours'] ?? '0') ?>" required
                     onchange="calculateWorkingDays(this.value)"
                     oninput="calculateWorkingDays(this.value)"
                     title="Enter total hours worked">
              <small class="input-help">Enter total hours worked (8 hours = 1 working day)</small>
            </div>

            <script>
            function calculateWorkingDays(hours) {
                const workDaysInput = document.getElementById('work_days');
                if (workDaysInput) {
                    const hoursNum = parseFloat(hours) || 0;
                    const days = hoursNum / 8;
                    workDaysInput.value = days.toFixed(2);
                }
            }
            
            // Calculate initial value
            document.addEventListener('DOMContentLoaded', function() {
                const workHours = document.getElementById('work_hours');
                if (workHours) {
                    calculateWorkingDays(workHours.value);
                }
            });
            </script>            <!-- Overtime Hours -->
            <div class="form-group">
              <label for="overtime_hours">
                <i class="fas fa-business-time"></i> Overtime Hours
              </label>
              <input type="number" id="overtime_hours" name="overtime_hours" step="0.5" min="0" 
                     value="<?= htmlspecialchars($edit['overtime_hours'] ?? '0') ?>"
                     onchange="handleOvertimeChange()"
                     oninput="handleOvertimeChange()"
                     title="Cannot input overtime when there are late minutes or absences">
              <small class="input-help">Additional hours (disabled if late/absent)</small>
            </div>

            <script>
            function handleOvertimeChange() {
                const overtimeHours = parseFloat(document.getElementById('overtime_hours').value) || 0;
                const lateMinutesInput = document.getElementById('late_minutes');
                const absentHoursInput = document.getElementById('absent_hours');

                // If there's overtime, disable and clear tardiness inputs
                if (overtimeHours > 0) {
                    lateMinutesInput.value = '0';
                    absentHoursInput.value = '0';
                    lateMinutesInput.disabled = true;
                    absentHoursInput.disabled = true;
                } else {
                    lateMinutesInput.disabled = false;
                    absentHoursInput.disabled = false;
                }
            }

            // Initialize on page load
            document.addEventListener('DOMContentLoaded', function() {
                handleOvertimeChange();
            });
            </script>
          </div>
        </div>

          <!-- Attendance Section -->
        <div class="section-card">
          <h3 class="section-title"><i class="fas fa-user-clock"></i> Tardiness</h3>
          <div class="form-row">
            <!-- Late Minutes -->
            <div class="form-group">
              <label for="late_minutes">
                <i class="fas fa-hourglass-half"></i> Late Minutes
              </label>
              <input type="number" id="late_minutes" name="late_minutes" min="0" 
                     value="<?= htmlspecialchars($edit['late_minutes'] ?? '0') ?>"
                     onchange="handleTardinessChange()"
                     oninput="handleTardinessChange()"
                     title="Cannot input late minutes when overtime is recorded">
              <small class="input-help">Total minutes of tardiness (disabled if overtime exists)</small>
            </div>

            <!-- Absent Hours -->
            <div class="form-group">
              <label for="absent_hours">
                <i class="fas fa-user-clock"></i> Absent Hours
              </label>
              <input type="number" id="absent_hours" name="absent_hours" step="0.5" min="0" 
                     value="<?= htmlspecialchars($edit['absent_hours'] ?? '0') ?>"
                     onchange="handleTardinessChange()"
                     oninput="handleTardinessChange()"
                     title="Cannot input absent hours when overtime is recorded">
              <small class="input-help">Total hours of absence (disabled if overtime exists)</small>
            </div>
          </div>

          <script>
          function handleTardinessChange() {
              const lateMinutes = parseFloat(document.getElementById('late_minutes').value) || 0;
              const absentHours = parseFloat(document.getElementById('absent_hours').value) || 0;
              const overtimeInput = document.getElementById('overtime_hours');

              // If there's any tardiness, disable overtime
              if (lateMinutes > 0 || absentHours > 0) {
                  overtimeInput.value = '0';
                  overtimeInput.disabled = true;
              } else {
                  overtimeInput.disabled = false;
              }
          }
          
          // Initialize on page load
          document.addEventListener('DOMContentLoaded', function() {
              handleTardinessChange();
          });
          </script>
        </div>        <!-- Deductions Section -->
          <div class="section-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
              <div></div>
              <button type="button" id="exempt_btn" class="btn-exempt" title="Click to exempt employee from SSS, PhilHealth, and Pag-IBIG">
                <i class="fas fa-shield-alt"></i> Exempt
              </button>
            </div>

            <div class="form-row">
              <!-- Tardiness (Late + Absent) -->
              <div class="form-group"> 
                <label for="tardiness_deduction">
                  <i class="fas fa-hourglass-end"></i> Tardiness Deduction
                </label>
                  <input type="number" step="0.01" id="tardiness_deduction" name="tardiness_deduction" 
                    placeholder="Auto-calculated" autocomplete="off"
                    style="background-color: #fff;">
                <small class="input-help">Late + Absent (auto-calculated)</small>
              </div>

              <!-- SSS -->
              <div class="form-group">
                <label for="sss_deduction">
                  <i class="fas fa-briefcase"></i> SSS
                </label>
                  <input type="number" step="0.01" id="sss_deduction" name="sss" 
                    placeholder="Auto-calculated" autocomplete="off" style="background-color: #fff;">
                <small class="input-help">4% (auto-calculated)</small>
              </div>

              <!-- PhilHealth -->
              <div class="form-group">
                <label for="philhealth_deduction">
                  <i class="fas fa-heart"></i> PhilHealth
                </label>
                <input type="number" step="0.01" id="philhealth_deduction" name="philhealth" placeholder="Auto-calculated" autocomplete="off" style="background-color: #fff;">
                <small class="input-help">2.5% (auto-calculated)</small>
              </div>

              <!-- Pag-IBIG -->
              <div class="form-group">
                <label for="pagibig_deduction">
                  <i class="fas fa-coins"></i> Pag-IBIG
                </label>
                  <input type="number" step="0.01" id="pagibig_deduction" name="pagibig" 
                    placeholder="Auto-calculated" autocomplete="off" style="background-color: #fff;">
                <small class="input-help">₱100 (auto-calculated)</small>
              </div>

              <!-- Withholding Tax Percentage (editable) -->
              <div class="form-group">
                <label for="withholding_pct">
                  <i class="fas fa-percentage"></i> Withholding Tax (%)
                </label>
                <div style="display:flex; gap:0.5rem; align-items:center;">
                  <input type="number" step="0.01" id="withholding_pct" name="withholding_pct" value="0.00"
                         min="0" max="100" placeholder="0.00" autocomplete="off" style="width:100px;">
                  <input type="text" id="withholding_amount_display" readonly placeholder="₱0.00"
                           style="background-color:#f8f9fa; padding:8px 10px; border-radius:4px; border:1px solid #e9ecef; min-width:140px; text-align:right;">
                </div>
                <small class="input-help">Percentage applied to gross pay — shows computed deduction</small>
              </div>

              <!-- Total Deductions -->
              <div class="form-group">
                <label for="total_deductions">
                  Total Deductions
                </label>
                  <input type="number" step="0.01" id="total_deductions" name="total_deductions" 
                    placeholder="Will auto-populate" autocomplete="off"
                    style="background-color: #fff; font-weight: 600;">
                <small class="input-help">Sum of all deductions</small>
              </div>
            </div>

            <!-- Gross Pay and Net Pay Row -->
            <div class="form-row" style="margin-top: 1.5rem; border-top: 2px solid #e0e0e0; padding-top: 1.5rem;">
              <div class="form-group">
                <label for="gross_pay">
                  <i class="fas fa-calculator"></i> Gross Pay
                </label>
                    <input type="number" step="0.01" id="gross_pay" name="gross_pay" placeholder="Will auto-populate" autocomplete="off"
                      style="background-color: #fff; font-weight: 600;" oninput="onGrossInput()">
                <small class="input-help">Total earnings before deductions</small>
              </div>

              <div class="form-group">
                <label for="net_pay">
                  <i class="fas fa-money-bill-wave"></i> Net Pay
                </label>
                  <input type="number" step="0.01" id="net_pay" name="net_pay" placeholder="Will auto-populate" autocomplete="off"
                    style="background-color: #fff; font-weight: 600;">
                <small class="input-help">Final take-home pay</small>
              </div>
            </div>
          </div>

            <script>
            let isExempt = false; // Track exempt status
            let grossManual = false; // user-edited gross pay flag

            // If user edits the gross pay input manually, mark grossManual true
            document.addEventListener('DOMContentLoaded', function() {
              const grossInput = document.getElementById('gross_pay');
              const workDaysInput = document.getElementById('work_days');
              if (grossInput) {
                grossInput.addEventListener('input', function() {
                  grossManual = true;
                  // Recalculate dependent values when user types gross
                  calculateDeductionsAndNetPay();
                    toggleDeductionInputs();
                });
              }
              if (workDaysInput) {
                workDaysInput.addEventListener('input', function() {
                  // If user changes working days, switch back to auto-calculation
                  grossManual = false;
                  calculateDeductionsAndNetPay();
                    toggleDeductionInputs();
                });
              }
            });

            function calculateGrossPay() {
    const basicPay = parseFloat(document.getElementById('basic_pay').value) || 0;
    const workHours = parseFloat(document.getElementById('work_hours').value) || 0;
    const overtimeHours = parseFloat(document.getElementById('overtime_hours').value) || 0;
    
    // Calculate rates: daily = monthly/26, hourly = daily/8
    const dailyRate = basicPay / 26;
    const hourlyRate = dailyRate / 8;
    const overtimeRate = hourlyRate * 1.25;
    
    // Calculate regular pay and overtime pay
    const regularPay = workHours * hourlyRate;
    const overtimePay = overtimeHours * overtimeRate;
    
    // Gross pay = regular pay + overtime pay
    const grossPay = regularPay + overtimePay;
    
    // Update gross pay display
    document.getElementById('gross_pay').value = grossPay.toFixed(2);
    
    return grossPay;
}

function calculateDeductionsAndNetPay() {
    // Allow manual gross override: if user edited gross, don't overwrite it
    let grossPay = 0;
    if (grossManual) {
      grossPay = parseFloat(document.getElementById('gross_pay').value) || 0;
    } else {
      grossPay = calculateGrossPay();
    }
              
              // Get tardiness deductions
              const lateMinutes = parseFloat(document.getElementById('late_minutes').value) || 0;
              const absentHours = parseFloat(document.getElementById('absent_hours').value) || 0;
              
              // Calculate hourly rate for tardiness
              const basicPay = parseFloat(document.getElementById('basic_pay').value) || 0;
              const dailyRate = basicPay / 26;
              const hourlyRate = dailyRate / 8;
              const minuteRate = hourlyRate / 60;
              
              // Tardiness Deduction = (late minutes / 60 * hourly rate) + (absent hours * hourly rate)
              const tardinessDed = (lateMinutes * minuteRate) + (absentHours * hourlyRate);
              
                        // Calculate contributions based on monthly/basic pay (employee share)
                        const monthlySalary = parseFloat(document.getElementById('basic_pay').value) || 0;
                        const sssField = isExempt ? 0 : monthlySalary * 0.045;      // 4.5% SSS (employee share)
                        const philhealthField = isExempt ? 0 : monthlySalary * 0.025;  // 2.5% PhilHealth (employee share)
                        const pagibigField = isExempt ? 0 : Math.min(monthlySalary * 0.02, 100); // 2% capped at ₱100

                // Withholding tax percentage (editable) and computed amount from gross
                const withholdingPct = parseFloat(document.getElementById('withholding_pct').value) || 0;
                let withholdingAmount = 0;
                if (!isExempt && withholdingPct > 0) {
                  // Manual override: percentage applied to gross pay
                  withholdingAmount = grossPay * (withholdingPct / 100);
                } else if (!isExempt) {
                  // Default: use progressive withholding on taxable income
                  const taxable = Math.max(0, grossPay - tardinessDed);
                  withholdingAmount = computeWithholding(taxable);
                }
              
              // Total Deductions = tardiness + SSS + PhilHealth + Pag-IBIG + Withholding
              const totalDeductions = tardinessDed + sssField + philhealthField + pagibigField + withholdingAmount;
              
              // Net Pay = Gross Pay - Total Deductions
              const netPay = grossPay - totalDeductions;
              
              // Update displays
              document.getElementById('tardiness_deduction').value = tardinessDed.toFixed(2);
              document.getElementById('sss_deduction').value = sssField.toFixed(2);
              document.getElementById('philhealth_deduction').value = philhealthField.toFixed(2);
              document.getElementById('pagibig_deduction').value = pagibigField.toFixed(2);
                // If there's a withholding amount display element, update it (create if needed)
                let withholdingElem = document.getElementById('withholding_amount');
                if (!withholdingElem) {
                  // create a hidden input to submit withholding amount to server
                  withholdingElem = document.createElement('input');
                  withholdingElem.type = 'hidden';
                  withholdingElem.id = 'withholding_amount';
                  withholdingElem.name = 'withholding_amount';
                  document.getElementById('payrollForm').appendChild(withholdingElem);
                }
                  withholdingElem.value = withholdingAmount.toFixed(2);
                  // update visible withholding display (currency formatted)
                  const withDisplay = document.getElementById('withholding_amount_display');
                  if (withDisplay) {
                    withDisplay.value = '₱' + Number(withholdingAmount).toFixed(2);
                  }
                  // ensure withholding percentage input is disabled when exempt
                  const withPctInput = document.getElementById('withholding_pct');
                  if (withPctInput) {
                    withPctInput.disabled = !!isExempt;
                    if (isExempt) withPctInput.value = '0.00';
                  }
              document.getElementById('total_deductions').value = totalDeductions.toFixed(2);
              document.getElementById('net_pay').value = netPay.toFixed(2);
          }

          // Exempt button functionality
          document.addEventListener('DOMContentLoaded', function() {
              const exemptBtn = document.getElementById('exempt_btn');
              const sssInput = document.getElementById('sss_deduction');
              const philhealthInput = document.getElementById('philhealth_deduction');
              const pagibigInput = document.getElementById('pagibig_deduction');
              
              exemptBtn.addEventListener('click', function() {
                  isExempt = !isExempt;
                  exemptBtn.classList.toggle('active');
                  
                  if (isExempt) {
                      exemptBtn.title = 'Click to un-exempt employee';
                  } else {
                      exemptBtn.title = 'Click to exempt employee from SSS, PhilHealth, and Pag-IBIG';
                  }
                  
                    // When exempt toggled, also ensure withholding pct is set to 0 and disabled
                    const withPctInput = document.getElementById('withholding_pct');
                    if (withPctInput) {
                      if (isExempt) {
                        withPctInput.value = '0.00';
                        withPctInput.disabled = true;
                      } else {
                        withPctInput.disabled = false;
                      }
                    }

                    calculateDeductionsAndNetPay();
              });
              
              // Add event listeners for deduction field changes
              const deductionInputs = ['late_minutes', 'absent_hours'];
              deductionInputs.forEach(id => {
                  const input = document.getElementById(id);
                  if (input) {
                      input.addEventListener('input', calculateDeductionsAndNetPay);
                      input.addEventListener('change', calculateDeductionsAndNetPay);
                  }
              });
              
              const inputs = ['work_hours', 'overtime_hours', 'basic_pay'];
              inputs.forEach(id => {
                  const input = document.getElementById(id);
                  if (input) {
                      input.addEventListener('input', calculateDeductionsAndNetPay);
                      input.addEventListener('change', calculateDeductionsAndNetPay);
                  }
              });

                // Also update when withholding percentage changes
                const withholdingInput = document.getElementById('withholding_pct');
                if (withholdingInput) {
                  withholdingInput.addEventListener('input', calculateDeductionsAndNetPay);
                  withholdingInput.addEventListener('change', calculateDeductionsAndNetPay);
                }
              
              // Initial calculation
              calculateDeductionsAndNetPay();
                // Ensure deduction fields enabled/disabled according to gross value
                toggleDeductionInputs();
          });
          </script>


        </div>
        
          <!-- Summary and Action Buttons -->
        <div class="action-section">
          <!-- Payroll Summary -->
          <div class="computation-preview" id="summaryBox" style="display: none;">
            <div class="summary-row">
              <span>Gross Pay:</span>
              <strong id="summary_gross">?0.00</strong>
            </div>
            <div class="summary-row">
              <span>Total Deductions:</span>
              <strong id="summary_deductions">?0.00</strong>
            </div>
            <div class="summary-row total">
              <span>Net Pay:</span>
              <strong id="summary_net">?0.00</strong>
            </div>
          </div>

          <!-- Action Buttons -->
          <div class="button-group">
            <div class="action-buttons">
              <input type="hidden" name="is_exempt" id="is_exempt" value="0">
              <input type="hidden" name="add_payroll" id="add_payroll" value="1">
              <button type="button" class="btn primary" id="submitBtn" onclick="submitPayroll()">
                <i class="fas fa-paper-plane"></i> Submit Payroll
              </button>
              <!-- View Records button removed per request -->
            </div>
          </div>

          <script>
          function submitPayroll() {
              // Validate employee selection
              const empSelect = document.getElementById('emp_id');
              if (!empSelect || !empSelect.value) {
                  showValidationError('Please select an employee');
                  return;
              }

              // Validate pay date
              const payDate = document.getElementById('pay_date');
              if (!payDate || !payDate.value) {
                  showValidationError('Please select a pay date');
                  return;
              }

              // Get all the form values
              const formData = {
                  emp_id: empSelect.value,
                  pay_date: payDate.value,
                  basic_pay: document.getElementById('basic_pay').value || 0,
                  work_hours: document.getElementById('work_hours').value || 0,
                  work_days: document.getElementById('work_days').value || 0,
                  overtime_hours: document.getElementById('overtime_hours').value || 0,
                  late_minutes: document.getElementById('late_minutes').value || 0,
                  absent_hours: document.getElementById('absent_hours').value || 0,
                  tardiness_deduction: document.getElementById('tardiness_deduction').value || 0,
                  sss_deduction: document.getElementById('sss_deduction').value || 0,
                  philhealth_deduction: document.getElementById('philhealth_deduction').value || 0,
                  pagibig_deduction: document.getElementById('pagibig_deduction').value || 0,
                  gross_pay: document.getElementById('gross_pay').value || 0,
                  total_deductions: document.getElementById('total_deductions').value || 0,
                  net_pay: document.getElementById('net_pay').value || 0
              };

              // Validate numeric fields
              const basicPay = parseFloat(formData.basic_pay);
              const workHours = parseFloat(formData.work_hours);
              const grossPay = parseFloat(formData.gross_pay);

              if (basicPay <= 0) {
                  showValidationError('Please enter a valid basic pay amount');
                  return;
              }

              if (workHours <= 0) {
                  showValidationError('Please enter valid work hours');
                  return;
              }

              if (grossPay <= 0) {
                  showValidationError('Gross pay must be calculated (greater than zero)');
                  return;
              }

              // Confirm submission
              showConfirm('Confirm Submission', 'Are you sure you want to submit this payroll record?', 'Submit').then(result => {
                  if (!result.isConfirmed) return;

                    // Submit the form to this page so server-side handler (add_payroll) runs
                    const submitBtn = document.getElementById('submitBtn');
                    const originalText = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';

                    // Make sure computed totals are present in form fields before submit
                    document.getElementById('total_deductions').value = formData.total_deductions;
                    document.getElementById('net_pay').value = formData.net_pay;
                    document.getElementById('gross_pay').value = formData.gross_pay;
                    document.getElementById('is_exempt').value = isExempt ? '1' : '0';

                    // Submit the native form so the PHP add handler will receive POST values
                    document.getElementById('payrollForm').submit();
              });
          }
          </script>
          </div>
        </div>

        <script>
            // Store employees data for filtering
            const employeesByDept = <?= json_encode($employeesByDept) ?>;

            // Wait for the document to be ready
            document.addEventListener('DOMContentLoaded', function() {
                // Get the input elements
                const workHoursInput = document.getElementById('work_hours');
                const workDaysInput = document.getElementById('work_days');

                // Simple function to calculate and update working days
                function calculateDays() {
                    // Get hours value and convert to number
                    let hours = workHoursInput.value;
                    hours = parseFloat(hours) || 0;
                    
                    // Calculate days (8 hours = 1 day)
                    let days = hours / 8;
                    
                    // Update the working days input with 2 decimal places
                    workDaysInput.value = days.toFixed(2);
                }

                // Add the event listener to work hours input
                if (workHoursInput) {
                    workHoursInput.addEventListener('input', calculateDays);
                    
                    // Calculate initial value if exists
                    calculateDays();
                } else {
                    console.error('Work hours input not found!');
                }
            });

            // Calculation functions and event handlers
            document.addEventListener('DOMContentLoaded', function() {
                // Main input elements
                const basicPayInput = document.getElementById('basic_pay');
                const workHoursInput = document.getElementById('work_hours');
                const workDaysInput = document.getElementById('work_days');
                const dailyRateInput = document.getElementById('daily_rate');
                const hourlyRateInput = document.getElementById('hourly_rate');
                const overtimeInput = document.getElementById('overtime_hours');
                const lateInput = document.getElementById('late_minutes');
                const absentInput = document.getElementById('absent_hours');

                // Handle conflicts between overtime and tardiness
                overtimeInput.addEventListener('input', function() {
                    const overtimeValue = parseFloat(this.value) || 0;
                    // Can't have overtime if there are late minutes or absences
                    if (overtimeValue > 0) {
                        lateInput.value = '0';
                        absentInput.value = '0';
                        lateInput.disabled = true;
                        absentInput.disabled = true;
                    } else {
                        lateInput.disabled = false;
                        absentInput.disabled = false;
                    }
                    calculateSalary();
                });

                lateInput.addEventListener('input', function() {
                    const lateValue = parseFloat(this.value) || 0;
                    if (lateValue > 0) {
                        // Disable and reset overtime
                        overtimeInput.value = '0';
                        overtimeInput.disabled = true;
                        // Keep absent hours enabled
                        absentInput.disabled = false;
                    } else if (parseFloat(absentInput.value || 0) === 0) {
                        // Enable overtime only if both late and absent are zero
                        overtimeInput.disabled = false;
                    }
                    calculateSalary();
                });

                absentInput.addEventListener('input', function() {
                    const absentValue = parseFloat(this.value) || 0;
                    if (absentValue > 0) {
                        // Disable and reset overtime
                        overtimeInput.value = '0';
                        overtimeInput.disabled = true;
                        // Keep late minutes enabled
                        lateInput.disabled = false;
                    } else if (parseFloat(lateInput.value || 0) === 0) {
                        // Enable overtime only if both late and absent are zero
                        overtimeInput.disabled = false;
                    }
                    calculateSalary();
                });

                // Add event listener for work hours input
                workHoursInput.addEventListener('input', function() {
                    updateWorkingDays();
                    calculateSalary();
                });

                // Calculate rates whenever basic pay changes
                basicPayInput.addEventListener('input', calculateRates);
                
                // Add input handler for work hours that triggers salary calculation
                workHoursInput.addEventListener('input', function() {
                    calculateSalary();
                });

                // Initial calculation if value exists
                if (workHoursInput.value) {
                    workHoursInput.dispatchEvent(new Event('input'));
                }

                // Function to format currency
                function formatCurrency(amount) {
                    return '?' + parseFloat(amount).toFixed(2);
                }

                // Function to handle overtime and attendance conflicts
                function handleAttendanceConflicts() {
                    const overtimeInput = document.getElementById('overtime_hours');
                    const lateInput = document.getElementById('late_minutes');
                    const absentInput = document.getElementById('absent_hours');

                    // Function to reset input value
                    function resetInput(input) {
                        input.value = '0';
                        input.disabled = true;
                    }

                    // Function to enable input
                    function enableInput(input) {
                        input.disabled = false;
                    }

                    // When overtime is entered
                    overtimeInput.addEventListener('input', function() {
                        if (parseFloat(this.value) > 0) {
                            // If overtime has value, disable and reset both late and absent
                            resetInput(lateInput);
                            resetInput(absentInput);
                        } else {
                            // If overtime is empty/zero, enable both
                            enableInput(lateInput);
                            enableInput(absentInput);
                        }
                        calculateSalary();
                    });

                    // When late minutes are entered
                    lateInput.addEventListener('input', function() {
                        if (parseFloat(this.value) > 0) {
                            // If late minutes has value, disable overtime but keep absent enabled
                            resetInput(overtimeInput);
                            enableInput(absentInput);
                        } else if (parseFloat(absentInput.value) === 0) {
                            // Only enable overtime if both late and absent are zero
                            enableInput(overtimeInput);
                        }
                        calculateSalary();
                    });

                    // When absent hours are entered
                    absentInput.addEventListener('input', function() {
                        if (parseFloat(this.value) > 0) {
                            // If absent hours has value, disable overtime but keep late enabled
                            resetInput(overtimeInput);
                            enableInput(lateInput);
                        } else if (parseFloat(lateInput.value) === 0) {
                            // Only enable overtime if both late and absent are zero
                            enableInput(overtimeInput);
                        }
                        calculateSalary();
                    });
                }

                // Compute withholding tax using progressive brackets (client-side)
                function computeWithholding(taxable) {
                  let t = Number(taxable) || 0;
                  if (t <= 20833) return 0.00;
                  if (t <= 33333) return +( (t - 20833) * 0.15 ).toFixed(2);
                  if (t <= 66667) return +( 1875 + (t - 33333) * 0.20 ).toFixed(2);
                  if (t <= 166667) return +( 8541 + (t - 66667) * 0.25 ).toFixed(2);
                  if (t <= 666667) return +( 33541 + (t - 166667) * 0.30 ).toFixed(2);
                  return +( 183541 + (t - 666667) * 0.35 ).toFixed(2);
                }

                // Function to calculate all salary components
                function calculateSalary() {
                    // Constants
                    const HOURS_PER_DAY = 8;
                    const WORKING_DAYS = 26;  // 26 working days per month
                    const OVERTIME_RATE = 1.25; // 25% additional for overtime
                    const PAGIBIG_RATE = 0.02; // 2% Pag-IBIG
                    const PAGIBIG_MAX = 100;   // cap at ₱100
                    
                    // Get all input values
                    const monthlySalary = parseFloat(basicPayInput.value) || 0;
                    const workHours = parseFloat(workHoursInput.value) || 0;
                    const absentHours = parseFloat(document.getElementById('absent_hours').value) || 0;
                    const lateMinutes = parseFloat(document.getElementById('late_minutes').value) || 0;
                    const overtimeHours = parseFloat(document.getElementById('overtime_hours').value) || 0;
                    
                    // Calculate hourly rate: daily_rate = monthly/26, hourly_rate = daily/8
                    const dailyRate = monthlySalary / WORKING_DAYS;
                    const hourlyRate = dailyRate / HOURS_PER_DAY;
                    const minuteRate = hourlyRate / 60;
                    
                    // Get work hours for calculation
                    const totalWorkHours = parseFloat(workHoursInput.value) || 0;
                    
                    // Log for debugging
                    console.log('Work Hours:', totalWorkHours, 'Days:', calculatedWorkDays.toFixed(2));
                    
                    // Calculate regular hours pay
                    const regularPay = hourlyRate * workHours;
                    
                    // Calculate overtime pay (only if no tardiness)
                    let overtimePay = 0;
                    if (overtimeHours > 0 && lateMinutes === 0 && absentHours === 0) {
                        overtimePay = (hourlyRate * OVERTIME_RATE) * overtimeHours;
                    }
                    
                    // Calculate deductions for tardiness and absences
                    const lateDeduction = minuteRate * lateMinutes;
                    const absentDeduction = hourlyRate * absentHours;
                    
                    // Calculate gross pay (regular + overtime)
                    const grossPay = regularPay + overtimePay;
                    
                    // 2. Calculate overtime pay (125% of regular rate)
                    const overtimePay = overtimeHours * (hourlyRate * 1.25);
                    
                    // 3. Calculate total gross pay
                    const grossPay = regularHoursPay + overtimePay;

                    // Update gross pay display
                    document.getElementById('gross_pay').value = grossPay.toFixed(2);
                    
                    // Update breakdown display
                    document.getElementById('regular_hours_text').textContent = 
                        `${workHours} hrs ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¯ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¿ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â½ ?${hourlyRate.toFixed(2)} = ?${regularHoursPay.toFixed(2)}`;
                    
                    document.getElementById('overtime_hours_text').textContent = 
                        overtimeHours > 0 
                            ? `${overtimeHours} hrs ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¯ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¿ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â½ ?${(hourlyRate * 1.25).toFixed(2)} = ?${overtimePay.toFixed(2)}`
                            : 'No overtime';

                    // Calculate attendance deductions
                    const attendanceDeductions = lateDeduction + absentDeduction;

                    // Taxable income = gross pay minus attendance deductions
                    const taxable = Math.max(0, grossPay - attendanceDeductions);

                    // Calculate statutory deductions (employee shares computed from monthly salary)
                    const tax = computeWithholding(taxable); // progressive withholding
                    const sss = monthlySalary * 0.045; // SSS employee share (4.5% of monthly salary)
                    const philHealth = monthlySalary * 0.025; // PhilHealth employee share (2.5% of monthly salary)
                    const pagibig = Math.min(monthlySalary * 0.02, 100); // Pag-IBIG 2% capped at ₱100

                    // Calculate total deductions
                    const totalDeductions = tax + sss + philHealth + pagibig + attendanceDeductions;

                    // Calculate net pay
                    const netPay = grossPay - totalDeductions;

                    // Update all display fields with proper formatting
                    document.getElementById('gross_pay').value = grossPay.toFixed(2);
                    document.getElementById('total_deductions').value = totalDeductions.toFixed(2);
                    document.getElementById('net_pay').value = netPay.toFixed(2);
                    
                    // Update working days display
                    const workDays = workHours / HOURS_PER_DAY;
                    workDaysInput.value = workDays.toFixed(2);
                    
                    // Update breakdown display
                    document.getElementById('regular_hours_text').textContent = 
                        `${workHours} hrs ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¯ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¿ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â½ ?${hourlyRate.toFixed(2)} = ?${regularPay.toFixed(2)}`;
                    
                    document.getElementById('overtime_hours_text').textContent = 
                        overtimeHours > 0 
                            ? `${overtimeHours} hrs ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¯ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¿ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â½ ?${(hourlyRate * OVERTIME_RATE).toFixed(2)} = ?${overtimePay.toFixed(2)}`
                            : 'No overtime';

                    // Update computation preview if elements exist
                    const previewElements = {
                        'p_workdays': workDays.toFixed(2) + ' days',
                        'p_std_hours': workHours.toFixed(2) + ' hours',
                        'p_absent_hours': absentHours.toFixed(2) + ' hours',
                        'p_late_mins': lateMinutes + ' mins',
                        'p_actual_hours': (workHours - absentHours).toFixed(2) + ' hours',
                        'p_hourly_rate': formatCurrency(hourlyRateBasic),
                        'p_gross': formatCurrency(grossPay),
                        'p_tax': formatCurrency(tax),
                        'p_sss': formatCurrency(sss),
                        'p_ph': formatCurrency(philHealth),
                        'p_pagibig': formatCurrency(pagibig),
                        'p_deduct': formatCurrency(totalDeductions),
                        'p_net': formatCurrency(netPay)
                    };

                    // Update each preview element if it exists
                    Object.entries(previewElements).forEach(([id, value]) => {
                        const element = document.getElementById(id);
                        if (element) {
                            element.textContent = value;
                        }
                    });

                    // Enable/disable submit button based on required fields
                    const submitBtn = document.getElementById('submitBtn');
                    if(submitBtn) {
                        submitBtn.disabled = !(basicPay > 0 && workHours > 0);
                    }
                }

                // Initialize attendance conflict handling
                handleAttendanceConflicts();

                // Attach event listeners for real-time calculation
                const inputFields = ['work_hours', 'basic_pay'];
                inputFields.forEach(fieldId => {
                    const element = document.getElementById(fieldId);
                    if(element) {
                        element.addEventListener('input', calculateSalary);
                    }
                });

                // Calculate on employee selection change
                document.getElementById('emp_select').addEventListener('change', calculateSalary);

                // Initial calculation
                calculateSalary();

                // View Records button - removed to avoid conflicts
                // (managed at bottom of page)
            });
        </script>

        <style>
        .action-buttons {
            display: flex;
            gap: 0.75rem;
            margin-left: auto;
        }

        #viewRecordsBtn {
            background: #1976d2;
            color: white;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 500;
        }

        #viewRecordsBtn:hover {
            background: #1565c0;
            transform: translateY(-1px);
            box-shadow: 0 4px 6px rgba(0,0,0,0.12);
        }

        #viewRecordsBtn:disabled {
            background: #90caf9;
            cursor: not-allowed;
            transform: none;
        }

        #viewRecordsBtn i {
            font-size: 0.9rem;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid #e9ecef;
        }

        .btn.primary {
            background: #2e7d32;
        }

        .btn.primary:hover {
            background: #1b5e20;
        }

        .computation-preview {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 0.375rem;
            border: 1px solid var(--border);
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.25rem 0;
            font-size: 0.875rem;
        }

        .summary-row.total {
            border-top: 1px solid var(--border);
            margin-top: 0.5rem;
            padding-top: 0.5rem;
            font-size: 1rem;
            font-weight: 500;
        }

        .summary-row strong {
            color: var(--primary);
        }

        .summary-row.total strong {
            font-size: 1.1rem;
        }
        </style>


      </form>
    </div>

    <div class="table-container content-card" style="display: none;">
      <div class="table-responsive">
        <table class="table" id="payrollTable">
          <thead>
            <tr>
              <th onclick="sortTable(0)">Employee <i class="fas fa-sort"></i></th>
              <th onclick="sortTable(1)">Department <i class="fas fa-sort"></i></th>
              <th onclick="sortTable(2)">Date <i class="fas fa-sort"></i></th>
              <th>Rate Type</th>
              <th>Days</th>
              <th>Hours</th>
              <th onclick="sortTable(6)">Gross <i class="fas fa-sort"></i></th>
              <th>Tax</th>
              <th>SSS</th>
              <th>PhilHealth</th>
              <th>Pag-IBIG</th>
              <th onclick="sortTable(11)">Deductions <i class="fas fa-sort"></i></th>
              <th onclick="sortTable(12)">Net Pay <i class="fas fa-sort"></i></th>
              <th>Action</th>
            </tr>
          </thead>
        <tbody>
          <?php 
          $total_gross = $total_deductions = $total_net = 0;
          if($payrolls->num_rows): 
            while($r=$payrolls->fetch_assoc()):
              $total_gross += $r['basic_pay'];
              $total_deductions += $r['deductions'];
              $total_net += $r['net_pay'];
          ?>
            <tr>
              <td><?= htmlspecialchars($r['emp_name']) ?></td>
              <td><?= htmlspecialchars($r['department']) ?></td>
              <td><?= htmlspecialchars($r['pay_date']) ?></td>
              <td><?= htmlspecialchars(ucfirst($r['rate_type'])) ?></td>
              <td><?= htmlspecialchars($r['days_worked']) ?></td>
              <td><?= htmlspecialchars($r['hours_worked']) ?></td>
              <td>?<?= number_format($r['basic_pay'],2) ?></td>
              <td>?<?= number_format($r['tax'],2) ?></td>
              <td>?<?= number_format($r['sss'],2) ?></td>
              <td>?<?= number_format($r['philhealth'],2) ?></td>
              <td>?<?= number_format($r['pagibig'],2) ?></td>
              <td>?<?= number_format($r['deductions'],2) ?></td>
              <td><b>?<?= number_format($r['net_pay'],2) ?></b></td>
              <td class="actions-cell">
                <div class="actions-grid" role="group" aria-label="Payroll actions">
                  <a class="action-word-btn edit" href="payroll.php?edit=<?= $r['id'] ?>">Edit</a>
                  <a class="action-word-btn archive" href="payroll.php?delete=<?= $r['id'] ?>" onclick="return confirm('Delete this payroll?')">Archive</a>
                  <button type="button" class="action-word-btn records" onclick="window.viewRecordDetails(<?= $r['id'] ?>)">Records</button>

                  <a class="action-word-btn sss" href="#" onclick="openContribution(<?= $r['emp_id'] ?>, 'sss'); return false;">SSS</a>
                  <a class="action-word-btn pagibig" href="#" onclick="openContribution(<?= $r['emp_id'] ?>, 'pagibig'); return false;">Pag-IBIG</a>
                  <a class="action-word-btn philhealth" href="#" onclick="openContribution(<?= $r['emp_id'] ?>, 'philhealth'); return false;">PhilHealth</a>
                </div>
              </td>
            </tr>
          <?php endwhile; else: ?>
            <tr><td colspan="14">No payroll records found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<!-- Payroll Records Modal -->
<div class="modal-overlay" id="recordsModalOverlay">
  <div class="modal records-modal">
    <h3><i class="fas fa-history"></i> Payroll Records</h3>
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Employee</th>
            <th>Department</th>
            <th>Date</th>
            <th>Net Pay</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="modalPayrollRecords">
          <!-- Records will be populated dynamically -->
        </tbody>
      </table>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn ghost close-records-modal" onclick="window.closeRecordsModal()">
        <i class="fas fa-times"></i> Close
      </button>
    </div>
  </div>
</div>

<!-- Computation Preview Modal -->
<div class="modal-overlay" id="modalOverlay">
  <div class="modal">
    <h3><i class="fas fa-file-invoice-dollar"></i> Payroll Computation Preview</h3>
    
    <div class="computation-section">
      <h4><i class="fas fa-clock"></i> Attendance Summary</h4>
      <table class="summary-table">
        <tr><th>Total Working Days:</th><td id="p_workdays">0 days</td></tr>
        <tr><th>Standard Hours:</th><td id="p_std_hours">0 hours</td></tr>
        <tr><th>Absent Hours:</th><td id="p_absent_hours">0 hours</td></tr>
        <tr><th>Late Minutes:</th><td id="p_late_mins">0 mins</td></tr>
        <tr><th>Actual Hours Worked:</th><td id="p_actual_hours">0 hours</td></tr>
        <tr><th>Hourly Rate:</th><td id="p_hourly_rate">?0.00</td></tr>
      </table>
    </div>

    <div class="computation-section">
      <h4><i class="fas fa-calculator"></i> Salary Computation</h4>
      <table class="summary-table">
        <tr><th>Gross Pay:</th><td id="p_gross">?0.00</td></tr>
        <tr><th>Tax (10%):</th><td id="p_tax">?0.00</td></tr>
        <tr><th>SSS (4.5%):</th><td id="p_sss">?0.00</td></tr>
        <tr><th>PhilHealth (2.5%):</th><td id="p_ph">?0.00</td></tr>
        <tr><th>Pag-IBIG:</th><td id="p_pagibig">?0.00</td></tr>
        <tr><th>Total Deductions:</th><td id="p_deduct">?0.00</td></tr>
        <tr class="total-row"><th>Net Pay:</th><td id="p_net">?0.00</td></tr>
      </table>
    </div>
    <div class="modal-footer">
      <button class="btn ghost" id="closeModal">Exit</button>
      <button class="btn" id="savePayroll">Save</button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/xlsx/dist/xlsx.full.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Get all input elements
    const workHoursInput = document.getElementById('work_hours');
    const workDaysInput = document.getElementById('work_days');
    const overtimeInput = document.getElementById('overtime_hours');
    const lateMinutesInput = document.getElementById('late_minutes');
    const absentHoursInput = document.getElementById('absent_hours');
    
    // Function to calculate working days
    function calculateWorkingDays() {
        const hours = parseFloat(workHoursInput.value) || 0;
        const days = hours / 8; // 8 hours = 1 day
        workDaysInput.value = days.toFixed(2);
        console.log('Calculating working days:', hours, 'hours =', days.toFixed(2), 'days');
    }
    
    // Function to handle overtime restrictions
    function handleOvertime() {
        const overtimeHours = parseFloat(overtimeInput.value) || 0;
        
        if (overtimeHours > 0) {
            // Disable and clear late/absent inputs
            lateMinutesInput.value = '0';
            absentHoursInput.value = '0';
            lateMinutesInput.disabled = true;
            absentHoursInput.disabled = true;
        } else {
            // Enable late/absent inputs
            lateMinutesInput.disabled = false;
            absentHoursInput.disabled = false;
        }
    }
    
    // Function to handle late minutes restrictions
    function handleLateMinutes() {
        const lateMinutes = parseFloat(lateMinutesInput.value) || 0;
        
        if (lateMinutes > 0) {
            // Disable and clear overtime
            overtimeInput.value = '0';
            overtimeInput.disabled = true;
        } else if (parseFloat(absentHoursInput.value || 0) === 0) {
            // Enable overtime only if no absences
            overtimeInput.disabled = false;
        }
    }
    
    // Function to handle absent hours restrictions
    function handleAbsentHours() {
        const absentHours = parseFloat(absentHoursInput.value) || 0;
        
        if (absentHours > 0) {
            // Disable and clear overtime
            overtimeInput.value = '0';
            overtimeInput.disabled = true;
        } else if (parseFloat(lateMinutesInput.value || 0) === 0) {
            // Enable overtime only if no late minutes
            overtimeInput.disabled = false;
        }
    }
    
    // Main update function that triggers everything
    function updateAll() {
        calculateWorkingDays();
        handleOvertime();
        handleLateMinutes();
        handleAbsentHours();
        
        // Trigger payroll computation if it exists
        if (typeof computePayroll === 'function') {
            computePayroll();
        }
    }
    
    // Add event listeners to all inputs
    workHoursInput.addEventListener('input', updateAll);
    overtimeInput.addEventListener('input', updateAll);
    lateMinutesInput.addEventListener('input', updateAll);
    absentHoursInput.addEventListener('input', updateAll);
    
    // Initial calculation
    updateAll();
});
    const workHoursInput = document.getElementById('work_hours');
    const workDaysInput = document.getElementById('work_days');

    // Function to calculate working days from hours
    function updateWorkingDays() {
        const hours = parseFloat(workHoursInput.value) || 0;
        const workDays = hours / 8; // 8 hours = 1 day
        workDaysInput.value = workDays.toFixed(2);
        console.log('Hours:', hours, 'Days:', workDays.toFixed(2));
        calculateSalary(); // Update salary calculations
    }

    // Add event listeners for work hours input
    workHoursInput.addEventListener('input', updateWorkingDays);
    workHoursInput.addEventListener('change', updateWorkingDays);
    
    // Initial calculation if there's a value
    if (workHoursInput.value) {
        updateWorkingDays();
    }
}

// Initialize everything when the document is ready
document.addEventListener('DOMContentLoaded', function() {
    initializePayrollCalculations();
    
    // Test the working days calculation
    const workHoursInput = document.getElementById('work_hours');
    workHoursInput.value = "8";
    workHoursInput.dispatchEvent(new Event('input'));
});

function calculateSalary() {
    const workHours = parseFloat(document.getElementById('work_hours').value) || 0;
    const workDays = workHours / 8;
    document.getElementById('work_days').value = workDays.toFixed(2);
    computePayroll();
}

// Employee selection handling
document.addEventListener('DOMContentLoaded', function() {
    const deptSelect = document.getElementById('dept_select');
    const empSelect = document.getElementById('emp_select');
    const employeeGroup = document.getElementById('employee_group');
    const basicPayInput = document.getElementById('basic_pay');
    
    // Initially show but disable employee selection
    employeeGroup.style.opacity = '0.5';
    empSelect.disabled = true;
    
    // Department change handler
    deptSelect.addEventListener('change', function() {
        const selectedDeptId = this.value;
        empSelect.innerHTML = '<option value="">Select employee</option>';
        
        if (!selectedDeptId) {
            employeeGroup.style.opacity = '0.5';
            empSelect.disabled = true;
            basicPayInput.value = '';
            return;
        }

        // Get employees for selected department
        const employees = employeesByDept[selectedDeptId] || [];
        if (employees.length > 0) {
            employees.forEach(emp => {
                const option = document.createElement('option');
                option.value = emp.id;
                option.text = `${emp.name} - ${emp.position}`;
                option.setAttribute('data-salary', emp.salary);
                empSelect.appendChild(option);
            });
            
            // Enable and show employee selection with animation
            empSelect.disabled = false;
            employeeGroup.style.opacity = '1';
            empSelect.focus();
        }
    });
    
    // Employee change handler
    empSelect.addEventListener('change', function() {
        const selectedOption = this.options[this.selectedIndex];
        if (selectedOption && selectedOption.value) {
            const salary = selectedOption.getAttribute('data-salary');
            if (salary) {
                basicPayInput.value = parseFloat(salary).toFixed(2);
                
                // Calculate working days
                const today = new Date();
                const year = today.getFullYear();
                const month = today.getMonth() + 1;
                const daysInMonth = new Date(year, month, 0).getDate();
                let workingDays = 0;
                
                // Count Monday to Friday only
                for (let day = 1; day <= daysInMonth; day++) {
                    const date = new Date(year, month - 1, day);
                    if (date.getDay() !== 0 && date.getDay() !== 6) { // 0 = Sunday, 6 = Saturday
                        workingDays++;
                    }
                }
                
                // Update working days display
                document.getElementById('working_days_display').value = workingDays + ' days';
                
                // Calculate and display hourly rate
                const hourlyRate = salary / (workingDays * 8); // 8 hours per day
                document.getElementById('hourly_rate_display').value = '?' + hourlyRate.toFixed(2);
                
                // Trigger computation
                computePayroll();
            }
        } else {
            basicPayInput.value = '';
        }
    });
    
    // Calculate working days in the current month
    const daysInMonth = new Date(year, month, 0).getDate();
    let workingDays = 0;
    
    for(let day = 1; day <= daysInMonth; day++) {
      const date = new Date(year, month - 1, day);
      if(date.getDay() !== 0 && date.getDay() !== 6) { // Exclude weekends
        workingDays++;
      }
    }
    
    document.getElementById('working_days_display').value = workingDays + ' days';
    computePayroll();
    
    // Calculate and display hourly rate
    const hourlyRate = salary / (workingDays * 8); // 8 hours per day
    document.getElementById('hourly_rate_display').value = '?' + hourlyRate.toFixed(2);
  }
});

// Auto-compute when any relevant field changes
['rate_type', 'basic_pay', 'days_worked', 'hours_worked', 'late_minutes', 'absent_hours'].forEach(id => {
  document.getElementById(id).addEventListener('input', computePayroll);
});

function computePayroll() {
  // Validate required fields
  const requiredFields = {
    'emp_select': 'Please select an employee',
    'basic_pay': 'Please select an employee with a valid salary',
    'work_days': 'Please enter the number of working days',
    'work_hours': 'Please enter total work hours'
  };

  for (const [fieldId, message] of Object.entries(requiredFields)) {
    const field = document.getElementById(fieldId);
    if (!field.value) {
      showValidationError(message);
      field.focus();
      return null;
    }
  }

  // Constants for calculations
  const TAX_RATE = 0.10;         // 10% tax
  const SSS_RATE = 0.045;        // 4.5% SSS (employee share)
  const PHILHEALTH_RATE = 0.025; // 2.5% PhilHealth (employee share)
  const PAGIBIG_RATE = 0.02;     // 2% Pag-IBIG (employee share)
  const PAGIBIG_MAX = 100;       // cap at ₱100
  const STANDARD_HOURS = {
    weekday: 9, // 8:00 AM to 5:00 PM
    saturday: 6 // 8:00 AM to 2:00 PM
  };
  const OVERTIME_RATE = 1.25;    // 125% of regular rate
  const LATE_RATE = 1;           // ?1 per minute late
  
  // Get input values
  const monthlySalary = parseFloat(document.getElementById('basic_pay').value) || 0;
  const workDays = parseInt(document.getElementById('work_days').value) || 22;
  
  // Calculate standard hours for the month
  const weekdays = workDays - Math.floor(workDays / 6); // Subtract Saturdays
  const saturdays = Math.floor(workDays / 6);
  const standardHours = (weekdays * STANDARD_HOURS.weekday) + (saturdays * STANDARD_HOURS.saturday);
  
  const overtimeHours = parseFloat(document.getElementById('overtime_hours').value) || 0;
  const lateMinutes = parseFloat(document.getElementById('late_minutes').value) || 0;
  const absentHours = parseFloat(document.getElementById('absent_hours').value) || 0;

  // Calculate rates based on total standard hours in a month
  const monthlyStandardHours = ((52/12) * 5 * STANDARD_HOURS.weekday) + ((52/12) * STANDARD_HOURS.saturday);
  const hourlyRate = monthlySalary / monthlyStandardHours;
  const dailyRate = hourlyRate * STANDARD_HOURS.weekday; // Based on regular weekday
  const minuteRate = hourlyRate / 60;
  
  // Update display rates
  document.getElementById('daily_rate').value = dailyRate.toFixed(2);
  
  // Calculate actual work hours and deductions
  const standardWorkHours = standardHours - absentHours;
  const lateHours = lateMinutes / 60;
  const totalDeductibleHours = absentHours + lateHours;
  
  // Calculate various pay components
  const regularPay = standardWorkHours * hourlyRate;
  const overtimePay = overtimeHours * hourlyRate * OVERTIME_RATE;
  const deductions = totalDeductibleHours * hourlyRate;
  
  // Calculate gross pay (regular + overtime - deductions)
  const grossPay = regularPay + overtimePay - deductions;
  
  // Calculate government mandated deductions (employee shares based on monthly salary)
  const tax = computeWithholding(grossPay);
  const sss = monthlySalary * SSS_RATE;
  const philhealth = monthlySalary * PHILHEALTH_RATE;
  const pagibig = Math.min(monthlySalary * PAGIBIG_RATE, PAGIBIG_MAX);
  
  // Calculate total deductions
  const governmentDeductions = tax + sss + philhealth + pagibig;
  const totalDeductions = governmentDeductions;
  
  // Calculate net pay
  const netPay = grossPay - totalDeductions;
  
  // Format currency for display
  const formatter = new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
    minimumFractionDigits: 2
  });

  // Update computation preview
  document.getElementById('p_workdays').textContent = `${workDays} days (${weekdays} weekdays, ${saturdays} Saturdays)`;
  document.getElementById('p_std_hours').textContent = `${standardHours} hours`;
  document.getElementById('p_absent_hours').textContent = `${absentHours} hours`;
  document.getElementById('p_late_mins').textContent = `${lateMinutes} mins`;
  document.getElementById('p_actual_hours').textContent = `${standardWorkHours} hours`;
  document.getElementById('p_hourly_rate').textContent = formatter.format(hourlyRate);
  
  document.getElementById('p_gross').textContent = formatter.format(grossPay);
  document.getElementById('p_tax').textContent = formatter.format(tax);
  document.getElementById('p_sss').textContent = formatter.format(sss);
  document.getElementById('p_ph').textContent = formatter.format(philhealth);
  document.getElementById('p_pagibig').textContent = formatter.format(pagibig);
  document.getElementById('p_deduct').textContent = formatter.format(totalDeductions);
  document.getElementById('p_net').textContent = formatter.format(netPay);

  // Show modal and enable save button
  document.getElementById('modalOverlay').style.display = 'flex';
  document.getElementById('savePayroll').style.display = 'inline-flex';

  return {
    gross: grossPay,
    deductions: {
      tax,
      sss,
      philhealth,
      pagibig
    },
    totalDeductions,
    netPay,
    rates: {
      daily: dailyRate,
      hourly: hourlyRate
    }
  };

  // Update attendance summary
  document.getElementById('p_workdays').innerText = `${workDays} days`;
  document.getElementById('p_std_hours').innerText = `${standardHours} hours`;
  document.getElementById('p_absent_hours').innerText = `${absentHours} hours`;
  document.getElementById('p_late_mins').innerText = `${lateMinutes} mins`;
  document.getElementById('p_actual_hours').innerText = `${actualWorkHours} hours`;
  document.getElementById('p_hourly_rate').innerText = formatter.format(hourlyRate);
  
  // Update salary computation details
  document.getElementById('p_gross').innerText = formatter.format(grossPay);
  document.getElementById('p_tax').innerText = formatter.format(tax);
  document.getElementById('p_sss').innerText = formatter.format(sss);
  document.getElementById('p_ph').innerText = formatter.format(philhealth);
  document.getElementById('p_pagibig').innerText = formatter.format(pagibig);
  document.getElementById('p_deduct').innerText = formatter.format(totalDeductions);
  document.getElementById('p_net').innerText = formatter.format(netPay);

  // Show preview panels
  document.getElementById('modalOverlay').style.display = 'flex';
  document.getElementById('summaryBox').style.display = 'block';
  document.getElementById('submitBtn').style.display = 'inline-flex';
}

// Handle calculation and preview
document.getElementById('computeBtn').addEventListener('click', function() {
  const result = computePayroll();
  if (!result) return;

  // Update summary display
  document.getElementById('summary_gross').textContent = formatCurrency(result.gross);
  document.getElementById('summary_deductions').textContent = formatCurrency(result.totalDeductions);
  document.getElementById('summary_net').textContent = formatCurrency(result.netPay);

  // Show summary and submit button
  document.getElementById('summaryBox').style.display = 'block';
  document.getElementById('submitBtn').style.display = 'inline-flex';
  
        // Change calculate button to "Recalculate"
        this.innerHTML = '<i class="fas fa-sync"></i> Recalculate';
      });

      // Automatically calculate working days from hours
      document.getElementById('work_hours').addEventListener('input', function() {
          const hours = parseFloat(this.value) || 0;
          const hoursPerDay = 8;
          const days = hours / hoursPerDay; // 8 hours = 1 day
          document.getElementById('work_days').value = days.toFixed(2);
          // Trigger salary calculation
          calculateSalary();
      });

      // VIEW RECORDS BUTTON - LOADS MODAL WITH RECORDS
      const viewRecordsBtn = document.getElementById('viewRecordsBtn');
      if (viewRecordsBtn) {
          viewRecordsBtn.addEventListener('click', function(e) {
              e.preventDefault();
              e.stopPropagation();
              console.log('✅ View Records clicked!');
              const btn = this;
              const originalText = btn.innerHTML;
              btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Loading...';
              btn.disabled = true;
              
              loadPayrollRecords().then(() => {
                  btn.innerHTML = originalText;
                  btn.disabled = false;
                  console.log('✅ Records loaded and modal displayed');
              }).catch((error) => {
                  console.error('❌ Error loading records:', error);
                  btn.innerHTML = originalText;
                  btn.disabled = false;
              });
              return false;
          });
          console.log('✅ View Records button initialized');
      } else {
          console.warn('⚠️ View Records button not found');
      }
  });
});


          .then(response => {
              console.log('Response status:', response.status);
              if (!response.ok) {
                  throw new Error('Network response was not ok: ' + response.statusText);
              }
              return response.json();
          })
          .then(data => {
              console.log('Received data:', data);
              if (data.success) {
                  displayRecords(data.data);
                  recordsModal.style.display = 'flex';
                  console.log('Records displayed successfully');
              } else {
                  alert('Error: ' + data.message);
              }
          })
          .catch(error => {
              console.error('Fetch error:', error);
              alert('Error loading records: ' + error.message);
          });
      }

      // Function to display records in modal table
      // REMOVED - Duplicate function (using window.displayRecords instead)
              body: formData,
              headers: {
                  'Accept': 'application/json'
              }
          })
          .then(response => {
              if (!response.ok) {
                  throw new Error('Network response was not ok: ' + response.statusText);
              }
              return response.json();
          })
          .then(data => {
              console.log('Received record details:', data);
              if (data.success) {
                  displayRecordDetails(data.data);
              } else {
                  alert('Error: ' + data.message);
              }
          })
          .catch(error => {
              console.error('Fetch error:', error);
              alert('Error loading record details: ' + error.message);
          });
      }

      // Function to display record details
      function displayRecordDetails(data) {
          console.log('Displaying record details');
          
          // Close records modal
          recordsModal.style.display = 'none';

          // Create details modal
          const detailsModal = document.createElement('div');
          detailsModal.id = 'detailsModalOverlay';
          detailsModal.className = 'modal-overlay';
          detailsModal.style.display = 'flex';
          detailsModal.style.zIndex = '2000';

          const get = function(obj, path, def) {
              const keys = path.split('.');
              let result = obj;
              for (let i = 0; i < keys.length; i++) {
                  result = result[keys[i]] || {};
              }
              return result || def || '₱0.00';
          };

          const basicPay = parseFloat(get(data, 'earnings.basic_pay', '0')).toFixed(2);
          const grossPay = parseFloat(get(data, 'earnings.gross_pay', '0')).toFixed(2);
          const hoursWorked = get(data, 'earnings.hours_worked', '0');
          const daysWorked = (parseFloat(hoursWorked) / 8).toFixed(2);

          detailsModal.innerHTML = `
              <div class="modal details-modal" style="max-width: 600px; max-height: 90vh; overflow-y: auto;">
                  <h3 style="border-bottom: 2px solid #2e7d32; padding-bottom: 10px; margin-bottom: 20px;">
                      <i class="fas fa-file-invoice-dollar"></i> Payroll Details
                  </h3>
                  
                  <div>
                      <h4 style="color: #2e7d32; margin-top: 15px;">📋 Employee Information</h4>
                      <table class="detail-table" style="width: 100%; border-collapse: collapse;">
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Name:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${get(data, 'employee.name', 'N/A')}</td></tr>
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Employee ID:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${get(data, 'employee.id', 'N/A')}</td></tr>
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Department:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${get(data, 'employee.department', 'N/A')}</td></tr>
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Position:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${get(data, 'employee.position', 'N/A')}</td></tr>
                      </table>

                      <h4 style="color: #2e7d32; margin-top: 15px;">📅 Pay Period</h4>
                      <table class="detail-table" style="width: 100%; border-collapse: collapse;">
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Pay Date:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${get(data, 'period.pay_date', 'N/A')}</td></tr>
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Hours Worked:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${hoursWorked} hours</td></tr>
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Days Worked:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${daysWorked} days</td></tr>
                      </table>

                      <h4 style="color: #2e7d32; margin-top: 15px;">💰 Earnings</h4>
                      <table class="detail-table" style="width: 100%; border-collapse: collapse;">
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Basic Pay:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right;"><strong>₱${basicPay}</strong></td></tr>
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Gross Pay:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right;"><strong>₱${grossPay}</strong></td></tr>
                      </table>

                      <h4 style="color: #2e7d32; margin-top: 15px;">📉 Deductions</h4>
                      <table class="detail-table" style="width: 100%; border-collapse: collapse;">
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>SSS (4%):</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right;">₱${parseFloat(get(data, 'deductions.sss', '0')).toFixed(2)}</td></tr>
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>PhilHealth (2.5%):</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right;">₱${parseFloat(get(data, 'deductions.philhealth', '0')).toFixed(2)}</td></tr>
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Pag-IBIG (2%):</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right;">₱${parseFloat(get(data, 'deductions.pagibig', '0')).toFixed(2)}</td></tr>
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Total Deductions:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right; font-weight: bold; color: #dc3545;">₱${parseFloat(get(data, 'deductions.total', '0')).toFixed(2)}</td></tr>
                      </table>

                      <div style="background: linear-gradient(135deg, #f0f9f6 0%, #e8f7f2 100%); padding: 15px; border-radius: 5px; margin: 15px 0; border: 2px solid #2e7d32;">
                          <strong style="font-size: 16px;">💵 NET PAY: </strong>
                          <span style="font-size: 18px; color: #2e7d32; font-weight: bold;">₱${parseFloat(data.net_pay || '0').toFixed(2)}</span>
                      </div>

                      <h4 style="color: #2e7d32; margin-top: 15px;">📝 Status</h4>
                      <table class="detail-table" style="width: 100%; border-collapse: collapse;">
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Status:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;"><span class="badge badge-${(data.status || 'pending') === 'approved' ? 'success' : (data.status || 'pending') === 'rejected' ? 'danger' : 'warning'}">${(data.status || 'PENDING').toUpperCase()}</span></td></tr>
                          <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Remarks:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${data.remarks || 'No remarks'}</td></tr>
                      </table>
                  </div>

                  <div class="modal-footer" style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #eee;">
                      <button type="button" class="btn btn-secondary" onclick="closeDetailsModal()">
                          <i class="fas fa-arrow-left"></i> Back
                      </button>
                      <button type="button" class="btn" onclick="window.print()">
                          <i class="fas fa-print"></i> Print
                      </button>
                  </div>
              </div>
          `;

          document.body.appendChild(detailsModal);

          // Handle modal close
          detailsModal.addEventListener('click', function(e) {
              if (e.target === detailsModal) {
                  detailsModal.remove();
                  recordsModal.style.display = 'flex';
              }
          });
      }

      // Function to close details modal
      function closeDetailsModal() {
          const detailsModal = document.getElementById('detailsModalOverlay');
          if (detailsModal) {
              detailsModal.remove();
              recordsModal.style.display = 'flex';
          }
      }

      // Close records modal
      const closeBtn = document.querySelector('.close-records-modal');
      if (closeBtn) {
          closeBtn.addEventListener('click', function() {
              recordsModal.style.display = 'none';
          });
      }

      if (recordsModal) {
          recordsModal.addEventListener('click', function(e) {
              if (e.target === recordsModal) {
                  recordsModal.style.display = 'none';
              }
          });
      }
  });
});

// Global function definitions (outside DOMContentLoaded)
window.loadPayrollRecords = function() {
    console.log('Loading payroll records...');
    const recordsModal = document.getElementById('recordsModalOverlay');
    const tbody = document.getElementById('modalPayrollRecords');
    
    fetch('get_payroll_records.php', {
        method: 'GET',
        headers: {
            'Accept': 'application/json'
        }
    })
    .then(response => {
        console.log('Response status:', response.status);
        if (!response.ok) {
            throw new Error('Network response was not ok: ' + response.statusText);
        }
        return response.json();
    })
    .then(data => {
        console.log('Received data:', data);
        if (data.success) {
            window.displayRecords(data.data);
            recordsModal.style.display = 'flex';
            console.log('Records displayed successfully');
        } else {
            alert('Error: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Fetch error:', error);
        alert('Error loading records: ' + error.message);
    });
};

window.displayRecords = function(records) {
    console.log('Displaying records, count:', records.length);
    const tbody = document.getElementById('modalPayrollRecords');
    tbody.innerHTML = '';

    if (records.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; padding: 20px;">No payroll records found</td></tr>';
        return;
    }

    records.forEach(function(record) {
        const row = document.createElement('tr');
        const payDate = new Date(record.pay_date);
        const formattedDate = payDate.toLocaleDateString('en-US', {year: 'numeric', month: 'short', day: '2-digit'});
        
        row.innerHTML = `
            <td><strong>${record.emp_name || 'Unknown'}</strong></td>
            <td>${record.department || 'N/A'}</td>
            <td>${formattedDate}</td>
            <td style="text-align: right;"><strong>₱${parseFloat(record.net_pay || 0).toFixed(2)}</strong></td>
            <td style="text-align: center;">
                <div class="actions">
                    <button class="btn btn-sm btn-primary" onclick="window.viewRecordDetails(${record.id})" style="padding: 4px 8px; font-size: 11px;">
                        <i class="fas fa-eye"></i> View
                    </button>
                </div>
            </td>
        `;
        tbody.appendChild(row);
    });
};

// Close Records Modal
window.closeRecordsModal = function() {
    const recordsModal = document.getElementById('recordsModalOverlay');
    recordsModal.classList.remove('active');
    recordsModal.style.display = 'none';
    recordsModal.style.opacity = '0';
    recordsModal.style.visibility = 'hidden';
};

// Close Details Modal
window.closeDetailsModal = function() {
    const detailsModal = document.getElementById('detailsModal');
    if (detailsModal) {
        detailsModal.remove();
    }
    // Show records modal again
    const recordsModal = document.getElementById('recordsModalOverlay');
    recordsModal.classList.add('active');
    recordsModal.style.display = 'flex';
    recordsModal.style.opacity = '1';
    recordsModal.style.visibility = 'visible';
};

// Initialize modal close buttons when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    // Close button for records modal
    const closeRecordsBtn = document.querySelector('.close-records-modal');
    if (closeRecordsBtn) {
        closeRecordsBtn.addEventListener('click', window.closeRecordsModal);
    }
    
    // Close overlay when clicking outside modal
    const recordsOverlay = document.getElementById('recordsModalOverlay');
    if (recordsOverlay) {
        recordsOverlay.addEventListener('click', function(e) {
            if (e.target === recordsOverlay) {
                window.closeRecordsModal();
            }
        });
    }
});

window.viewRecordDetails = function(recordId) {
    console.log('Viewing record details for ID:', recordId);
    
    const formData = new FormData();
    formData.append('payroll_id', recordId);
    
    fetch('get_payroll_details.php', {
        method: 'POST',
        body: formData,
        headers: {
            'Accept': 'application/json'
        }
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('Network response was not ok: ' + response.statusText);
        }
        return response.json();
    })
    .then(data => {
        console.log('Received record details:', data);
        if (data.success) {
            window.displayRecordDetails(data.data);
        } else {
            alert('Error: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Fetch error:', error);
        alert('Error loading record details: ' + error.message);
    });
};

window.displayRecordDetails = function(data) {
    console.log('Displaying record details');
    const recordsModal = document.getElementById('recordsModalOverlay');
    
    // Close records modal
    recordsModal.style.display = 'none';

    // Create details modal
    const detailsModal = document.createElement('div');
    detailsModal.id = 'detailsModalOverlay';
    detailsModal.className = 'modal-overlay';
    detailsModal.style.display = 'flex';
    detailsModal.style.zIndex = '2000';

    const get = function(obj, path, def) {
        const keys = path.split('.');
        let result = obj;
        for (let i = 0; i < keys.length; i++) {
            result = result[keys[i]] || {};
        }
        return result || def || '₱0.00';
    };

    const basicPay = parseFloat(get(data, 'earnings.basic_pay', '0')).toFixed(2);
    const grossPay = parseFloat(get(data, 'earnings.gross_pay', '0')).toFixed(2);
    const hoursWorked = get(data, 'earnings.hours_worked', '0');
    const daysWorked = (parseFloat(hoursWorked) / 8).toFixed(2);

    detailsModal.innerHTML = `
        <div class="modal details-modal" style="max-width: 600px; max-height: 90vh; overflow-y: auto;">
            <h3 style="border-bottom: 2px solid #2e7d32; padding-bottom: 10px; margin-bottom: 20px;">
                <i class="fas fa-file-invoice-dollar"></i> Payroll Details
            </h3>
            
            <div>
                <h4 style="color: #2e7d32; margin-top: 15px;">📋 Employee Information</h4>
                <table class="detail-table" style="width: 100%; border-collapse: collapse;">
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Name:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${get(data, 'employee.name', 'N/A')}</td></tr>
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Employee ID:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${get(data, 'employee.id', 'N/A')}</td></tr>
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Department:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${get(data, 'employee.department', 'N/A')}</td></tr>
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Position:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${get(data, 'employee.position', 'N/A')}</td></tr>
                </table>

                <h4 style="color: #2e7d32; margin-top: 15px;">📅 Pay Period</h4>
                <table class="detail-table" style="width: 100%; border-collapse: collapse;">
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Pay Date:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${get(data, 'period.pay_date', 'N/A')}</td></tr>
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Hours Worked:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${hoursWorked} hours</td></tr>
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Days Worked:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${daysWorked} days</td></tr>
                </table>

                <h4 style="color: #2e7d32; margin-top: 15px;">💰 Earnings</h4>
                <table class="detail-table" style="width: 100%; border-collapse: collapse;">
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Basic Pay:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right;"><strong>₱${basicPay}</strong></td></tr>
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Gross Pay:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right;"><strong>₱${grossPay}</strong></td></tr>
                </table>

                <h4 style="color: #2e7d32; margin-top: 15px;">📉 Deductions</h4>
                <table class="detail-table" style="width: 100%; border-collapse: collapse;">
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>SSS (4%):</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right;">₱${parseFloat(get(data, 'deductions.sss', '0')).toFixed(2)}</td></tr>
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>PhilHealth (2.5%):</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right;">₱${parseFloat(get(data, 'deductions.philhealth', '0')).toFixed(2)}</td></tr>
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Pag-IBIG (2%):</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right;">₱${parseFloat(get(data, 'deductions.pagibig', '0')).toFixed(2)}</td></tr>
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Total Deductions:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee; text-align: right; font-weight: bold; color: #dc3545;">₱${parseFloat(get(data, 'deductions.total', '0')).toFixed(2)}</td></tr>
                </table>

                <div style="background: linear-gradient(135deg, #f0f9f6 0%, #e8f7f2 100%); padding: 15px; border-radius: 5px; margin: 15px 0; border: 2px solid #2e7d32;">
                    <strong style="font-size: 16px;">💵 NET PAY: </strong>
                    <span style="font-size: 18px; color: #2e7d32; font-weight: bold;">₱${parseFloat(data.net_pay || '0').toFixed(2)}</span>
                </div>

                <h4 style="color: #2e7d32; margin-top: 15px;">📝 Status</h4>
                <table class="detail-table" style="width: 100%; border-collapse: collapse;">
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Status:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;"><span class="badge badge-${(data.status || 'pending') === 'approved' ? 'success' : (data.status || 'pending') === 'rejected' ? 'danger' : 'warning'}">${(data.status || 'PENDING').toUpperCase()}</span></td></tr>
                    <tr><td style="padding: 8px; border-bottom: 1px solid #eee;"><strong>Remarks:</strong></td><td style="padding: 8px; border-bottom: 1px solid #eee;">${data.remarks || 'No remarks'}</td></tr>
                </table>
            </div>

            <div class="modal-footer" style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #eee;">
                <button type="button" class="btn btn-secondary" onclick="window.closeDetailsModal()">
                    <i class="fas fa-arrow-left"></i> Back
                </button>
                <button type="button" class="btn" onclick="window.print()">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
        </div>
    `;

    document.body.appendChild(detailsModal);

    // Handle modal close
    detailsModal.addEventListener('click', function(e) {
        if (e.target === detailsModal) {
            detailsModal.remove();
            recordsModal.style.display = 'flex';
        }
    });
};

window.closeDetailsModal = function() {
    const detailsModal = document.getElementById('detailsModalOverlay');
    const recordsModal = document.getElementById('recordsModalOverlay');
    if (detailsModal) {
        detailsModal.remove();
        recordsModal.style.display = 'flex';
    }
};

      function formatCurrency(amount) {
        return new Intl.NumberFormat('en-PH', {
          style: 'currency',
          currency: 'PHP'
        }).format(amount);
      }

      // Function to handle all calculations
      function updateAllCalculations() {
          const workHours = parseFloat(document.getElementById('work_hours').value) || 0;
          const workDays = workHours / 8;
          document.getElementById('work_days').value = workDays.toFixed(2);

          // Trigger salary calculation
          if (typeof computePayroll === 'function') {
              computePayroll();
          }
      }

      // Handle overtime input
      function handleOvertimeInput(value) {
          const overtimeHours = parseFloat(value) || 0;
          const lateMinutesInput = document.getElementById('late_minutes');
          const absentHoursInput = document.getElementById('absent_hours');

          if (overtimeHours > 0) {
              // If overtime exists, disable and clear late/absent inputs
              lateMinutesInput.value = '0';
              absentHoursInput.value = '0';
              lateMinutesInput.disabled = true;
              absentHoursInput.disabled = true;
          } else {
              // If no overtime, enable late/absent inputs
              lateMinutesInput.disabled = false;
              absentHoursInput.disabled = false;
          }
          updateAllCalculations();
      }

      // Handle late minutes input
      function handleLateMinutesInput(value) {
          const lateMinutes = parseFloat(value) || 0;
          const overtimeInput = document.getElementById('overtime_hours');

          if (lateMinutes > 0) {
              // If late minutes exist, disable and clear overtime
              overtimeInput.value = '0';
              overtimeInput.disabled = true;
          } else {
              // Check if absent hours also allow enabling overtime
              const absentHours = parseFloat(document.getElementById('absent_hours').value) || 0;
              if (absentHours === 0) {
                  overtimeInput.disabled = false;
              }
          }
          updateAllCalculations();
      }

      // Handle absent hours input
      function handleAbsentHoursInput(value) {
          const absentHours = parseFloat(value) || 0;
          const overtimeInput = document.getElementById('overtime_hours');

          if (absentHours > 0) {
              // If absent hours exist, disable and clear overtime
              overtimeInput.value = '0';
              overtimeInput.disabled = true;
          } else {
              // Check if late minutes also allow enabling overtime
              const lateMinutes = parseFloat(document.getElementById('late_minutes').value) || 0;
              if (lateMinutes === 0) {
                  overtimeInput.disabled = false;
              }
          }
          updateAllCalculations();
      }

      // Initialize all calculations on page load
      document.addEventListener('DOMContentLoaded', function() {
          // Set initial states
          updateAllCalculations();
          handleOvertimeInput(document.getElementById('overtime_hours').value);
          handleLateMinutesInput(document.getElementById('late_minutes').value);
          handleAbsentHoursInput(document.getElementById('absent_hours').value);
      });

      // Modal functionality
const modalOverlay = document.getElementById('modalOverlay');
const closeModal = document.getElementById('closeModal');
    // Close modal when clicking close button or outside
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('close-modal') || 
            (e.target === modalOverlay && !e.target.closest('.modal'))) {
            modalOverlay.style.display = 'none';
        }
    });

// Prevent modal from closing when clicking inside
document.querySelector('.modal').addEventListener('click', function(e) {
    e.stopPropagation();
});

      // Work hours input triggers automatic calculation of working days
      document.getElementById('work_hours').addEventListener('input', function() {
          const hours = parseFloat(this.value) || 0;
          const hoursPerDay = 8;
          const days = hours / hoursPerDay; // 8 hours = 1 day
          document.getElementById('work_days').value = days.toFixed(2);
          // Trigger salary calculation
          calculateSalary();
      });

      // Handle Calculate Preview button
      document.getElementById('computeBtn').addEventListener('click', function() {
          const monthlySalary = parseFloat(document.getElementById('basic_pay').value);
          if (!monthlySalary) {
              showValidationError('Please select an employee first');
              return;
          }

          // Calculate daily and hourly rates
          const standardDays = 22; // Standard working days per month
          const dailyRate = monthlySalary / standardDays;
          const hourlyRate = dailyRate / 8; // 8 hours per day

          // Get attendance values
          const workDays = parseInt(document.getElementById('work_days').value) || 0;
          const workHours = workDays * 8; // Automatically calculate total work hours
          const absentHours = parseFloat(document.getElementById('absent_hours').value) || 0;
          const lateMinutes = parseFloat(document.getElementById('late_minutes').value) || 0;
          const overtimeHours = parseFloat(document.getElementById('overtime_hours').value) || 0;

          // Calculate deductions
          const lateDeductions = (lateMinutes / 60) * hourlyRate;
          const absentDeductions = absentHours * hourlyRate;
          const attendanceDeductions = lateDeductions + absentDeductions;

          // Calculate overtime pay
          const overtimePay = overtimeHours * (hourlyRate * 1.25);

          // Calculate gross pay
          const regularPay = workHours * hourlyRate;
          const grossPay = regularPay + overtimePay - attendanceDeductions;

          // Calculate government deductions (employee shares based on monthly salary)
          const tax = computeWithholding(grossPay); // progressive withholding applied to taxable income
          const sss = monthlySalary * 0.045; // 4.5% SSS (employee share)
          const philhealth = monthlySalary * 0.025; // 2.5% PhilHealth (employee share)
          const pagibig = Math.min(monthlySalary * 0.02, 100); // 2% Pag-IBIG capped at ₱100
          const totalDeductions = tax + sss + philhealth + pagibig;

          // Calculate net pay
          const netPay = grossPay - totalDeductions;

          // Update preview modal
          document.getElementById('p_workdays').textContent = workDays + ' days';
          document.getElementById('p_std_hours').textContent = workHours + ' hours';
          document.getElementById('p_absent_hours').textContent = absentHours + ' hours';
          document.getElementById('p_late_mins').textContent = lateMinutes + ' mins';
          document.getElementById('p_actual_hours').textContent = (workHours - absentHours) + ' hours';
          document.getElementById('p_hourly_rate').textContent = '?' + hourlyRate.toFixed(2);

          document.getElementById('p_gross').textContent = '?' + grossPay.toFixed(2);
          document.getElementById('p_tax').textContent = '?' + tax.toFixed(2);
          document.getElementById('p_sss').textContent = '?' + sss.toFixed(2);
          document.getElementById('p_ph').textContent = '?' + philhealth.toFixed(2);
          document.getElementById('p_pagibig').textContent = '?' + pagibig.toFixed(2);
          document.getElementById('p_deduct').textContent = '?' + totalDeductions.toFixed(2);
          document.getElementById('p_net').textContent = '?' + netPay.toFixed(2);

          // Show the modal
          document.getElementById('modalOverlay').style.display = 'flex';
          
          // Update summary box
          document.getElementById('summaryBox').style.display = 'block';
          document.getElementById('summary_gross').textContent = '?' + grossPay.toFixed(2);
          document.getElementById('summary_deductions').textContent = '?' + totalDeductions.toFixed(2);
          document.getElementById('summary_net').textContent = '?' + netPay.toFixed(2);
          
          // Show submit button
          document.getElementById('submitBtn').style.display = 'inline-flex';
          
          // Change calculate button to "Recalculate"
          this.innerHTML = '<i class="fas fa-sync"></i> Recalculate';
      });

      // Search functionality
      document.getElementById('searchInput').addEventListener('input', function() {
        const searchText = this.value.toLowerCase();
        const rows = document.querySelectorAll('#payrollTable tbody tr');
        
        rows.forEach(row => {
          const text = row.textContent.toLowerCase();
          row.style.display = text.includes(searchText) ? '' : 'none';
        });
      });// Sort table
function sortTable(columnIndex) {
  const table = document.getElementById('payrollTable');
  const rows = Array.from(table.querySelectorAll('tbody tr'));
  const headers = table.querySelectorAll('th');
  const currentHeader = headers[columnIndex];
  const isAscending = !currentHeader.classList.contains('sort-asc');

  // Reset all headers
  headers.forEach(header => {
    header.classList.remove('sort-asc', 'sort-desc');
  });

  // Set new sort direction
  currentHeader.classList.add(isAscending ? 'sort-asc' : 'sort-desc');

  rows.sort((a, b) => {
    const aValue = a.cells[columnIndex].textContent.trim();
    const bValue = b.cells[columnIndex].textContent.trim();
    
    // Handle currency values
    if (aValue.startsWith('?')) {
      const aNum = parseFloat(aValue.replace(/[?,]/g, ''));
      const bNum = parseFloat(bValue.replace(/[?,]/g, ''));
      return isAscending ? aNum - bNum : bNum - aNum;
    }
    
    // Handle regular text
    return isAscending ? 
      aValue.localeCompare(bValue) : 
      bValue.localeCompare(aValue);
  });

  // Reorder table rows
  const tbody = table.querySelector('tbody');
  rows.forEach(row => tbody.appendChild(row));
}

// Export to Excel
function exportToExcel() {
  const table = document.getElementById('payrollTable');
  const wb = XLSX.utils.book_new();
  const ws = XLSX.utils.table_to_sheet(table);
  
  // Style the worksheet
  ws['!cols'] = [
    {wch: 20}, // Employee
    {wch: 15}, // Department
    {wch: 12}, // Date
    {wch: 10}, // Rate Type
    {wch: 8},  // Days
    {wch: 8},  // Hours
    {wch: 12}, // Gross
    {wch: 12}, // Tax
    {wch: 12}, // SSS
    {wch: 12}, // PhilHealth
    {wch: 12}, // Pag-IBIG
    {wch: 12}, // Deductions
    {wch: 12}, // Net Pay
  ];

  XLSX.book_append_sheet(wb, ws, 'Payroll Report');
  XLSX.writeFile(wb, `Payroll_Report_${new Date().toISOString().split('T')[0]}.xlsx`);
}
</script>

<script>
// Modal handling
document.getElementById('closeModal').addEventListener('click', function() {
  document.getElementById('modalOverlay').style.display = 'none';
});

document.getElementById('savePayroll').addEventListener('click', function() {
  document.getElementById('modalOverlay').style.display = 'none';
  document.getElementById('payrollForm').submit();
});

// Close modal when clicking outside
document.getElementById('modalOverlay').addEventListener('click', function(e) {
  if (e.target === this) {
    this.style.display = 'none';
  }
});

// Handle automatic salary update when employee is selected
document.addEventListener('DOMContentLoaded', function() {
    const empSelect = document.querySelector('select[name="emp_id"]');
    const basicPayInput = document.getElementById('basic_pay');

    function updateSalary() {
        const selectedOption = empSelect.options[empSelect.selectedIndex];
        if (selectedOption && selectedOption.value) {
            // Get the salary from the data attribute
            const salary = selectedOption.getAttribute('data-salary');
            console.log('Employee selected:', selectedOption.text);
            console.log('Salary value:', salary);
            
            // Update the basic pay input
            if (salary) {
                basicPayInput.value = parseFloat(salary).toFixed(2);
                // Trigger input event to update calculations
                basicPayInput.dispatchEvent(new Event('input'));
            }
        } else {
            basicPayInput.value = '';
        }
    }

    // Add event listeners
    empSelect.addEventListener('change', updateSalary);
    
    // If there's a selected employee on page load (edit mode)
    if (empSelect.value) {
        updateSalary();
    }
});

// ============================================
// GLOBAL FUNCTIONS FOR VIEW RECORDS MODAL
// ============================================

function loadPayrollRecords() {
    console.log('🔄 Loading payroll records...');
    const recordsModal = document.getElementById('recordsModalOverlay');
    
    if (!recordsModal) {
        console.error('❌ Records modal overlay not found!');
        return Promise.reject(new Error('Modal not found'));
    }
    
    return new Promise((resolve, reject) => {
        fetch('get_payroll_records.php')
            .then(response => {
                console.log('📡 Response status:', response.status);
                if (!response.ok) throw new Error('Failed to load records: ' + response.status);
                return response.json();
            })
            .then(data => {
                console.log('✅ Records loaded successfully:', data.data.length, 'records');
                if (data.success && data.data !== undefined) {
                    window.displayRecords(data.data);
                    // Ensure modal is visible with proper styling
                    recordsModal.classList.add('active');
                    recordsModal.style.display = 'flex';
                    recordsModal.style.opacity = '1';
                    recordsModal.style.visibility = 'visible';
                    recordsModal.style.zIndex = '1100';
                    console.log('✅ Modal displayed successfully');
                    resolve(data);
                } else {
                    const errorMsg = data.message || 'No records found';
                    console.warn('⚠️ API returned error:', errorMsg);
                    showError('Error Loading Records', errorMsg);
                    reject(new Error(errorMsg));
                }
            })
            .catch(error => {
                console.error('❌ Fetch error:', error);
                showError('Error Loading Records', 'Error: ' + error.message);
                reject(error);
            });
    });
}

// Helper to open contribution pages in a new window/tab from payroll rows
function openContribution(empId, type) {
  try {
    if (!empId) {
      alert('Employee not found for this payroll record.');
      return;
    }
    const url = `../get_employee_contributions.php?emp_id=${encodeURIComponent(empId)}&type=${encodeURIComponent(type)}`;
    // Open in a new window so user can view/print; could be replaced with modal later
    window.open(url, '_blank', 'noopener');
  } catch (e) {
    console.error('openContribution error', e);
    alert('Unable to open contribution details.');
  }
}

// Using window.displayRecords and window.viewRecordDetails from above

function displayRecordDetails(data) {
    const recordsModal = document.getElementById('recordsModalOverlay');
    recordsModal.style.display = 'none';

    const modal = document.createElement('div');
    modal.id = 'detailsModal';
    modal.className = 'modal-overlay';
    modal.style.display = 'flex';
    modal.style.zIndex = '3000';

    const get = (obj, path, def) => {
        const keys = path.split('.');
        let result = obj;
        for (let k of keys) result = result?.[k];
        return result || def || 'N/A';
    };

    const basicPay = parseFloat(get(data, 'earnings.basic_pay', '0')).toFixed(2);
    const hoursWorked = parseFloat(get(data, 'earnings.hours_worked', '0'));
    const daysWorked = (hoursWorked / 8).toFixed(2);
    const totalDeductions = parseFloat(get(data, 'deductions.total', '0')).toFixed(2);
    const netPay = parseFloat(data.net_pay || '0').toFixed(2);

    modal.innerHTML = `
        <div class="modal" style="max-width: 600px; background: white; border-radius: 8px; overflow: hidden;">
            <div style="background: linear-gradient(135deg, #1e8f4a 0%, #1a7a40 100%); color: white; padding: 20px;">
                <h3 style="margin: 0;"><i class="fas fa-file-invoice"></i> Payroll Details</h3>
            </div>
            
            <div style="padding: 20px; max-height: 70vh; overflow-y: auto;">
                <h4 style="color: #1e8f4a; border-bottom: 2px solid #1e8f4a; padding-bottom: 10px;">📋 Employee</h4>
                <table style="width: 100%; margin-bottom: 20px;">
                    <tr><td style="padding: 8px; font-weight: bold;">Name:</td><td>${get(data, 'employee.name', 'N/A')}</td></tr>
                    <tr><td style="padding: 8px; font-weight: bold;">Department:</td><td>${get(data, 'employee.department', 'N/A')}</td></tr>
                    <tr><td style="padding: 8px; font-weight: bold;">Position:</td><td>${get(data, 'employee.position', 'N/A')}</td></tr>
                </table>

                <h4 style="color: #1e8f4a; border-bottom: 2px solid #1e8f4a; padding-bottom: 10px;">📅 Pay Period</h4>
                <table style="width: 100%; margin-bottom: 20px;">
                    <tr><td style="padding: 8px; font-weight: bold;">Date:</td><td>${get(data, 'period.pay_date', 'N/A')}</td></tr>
                    <tr><td style="padding: 8px; font-weight: bold;">Hours:</td><td>${hoursWorked} hours (${daysWorked} days)</td></tr>
                </table>

                <h4 style="color: #1e8f4a; border-bottom: 2px solid #1e8f4a; padding-bottom: 10px;">💰 Earnings</h4>
                <table style="width: 100%; margin-bottom: 20px;">
                    <tr><td style="padding: 8px; font-weight: bold;">Basic Pay:</td><td style="text-align: right;">₱${basicPay}</td></tr>
                </table>

                <h4 style="color: #1e8f4a; border-bottom: 2px solid #1e8f4a; padding-bottom: 10px;">📉 Deductions</h4>
                <table style="width: 100%; margin-bottom: 20px;">
                    <tr><td style="padding: 8px;">SSS (4%):</td><td style="text-align: right;">₱${parseFloat(get(data, 'deductions.sss', '0')).toFixed(2)}</td></tr>
                    <tr><td style="padding: 8px;">PhilHealth (2.5%):</td><td style="text-align: right;">₱${parseFloat(get(data, 'deductions.philhealth', '0')).toFixed(2)}</td></tr>
                    <tr><td style="padding: 8px;">Pag-IBIG (2%):</td><td style="text-align: right;">₱${parseFloat(get(data, 'deductions.pagibig', '0')).toFixed(2)}</td></tr>
                    <tr style="border-top: 2px solid #ddd; font-weight: bold; background: #f9f9f9;"><td style="padding: 8px;">TOTAL:</td><td style="text-align: right; padding: 8px;">₱${totalDeductions}</td></tr>
                </table>

                <div style="background: linear-gradient(135deg, #f0f9f6 0%, #e8f7f2 100%); padding: 15px; border-radius: 5px; border: 2px solid #1e8f4a; text-align: center;">
                    <div style="font-size: 12px; color: #666;">NET PAY</div>
                    <div style="font-size: 24px; color: #1e8f4a; font-weight: bold;">₱${netPay}</div>
                </div>
            </div>

            <div style="padding: 15px; border-top: 1px solid #ddd; display: flex; gap: 10px; justify-content: flex-end;">
                <button class="btn btn-secondary" onclick="closeDetailsModal()" style="padding: 8px 15px;">Back</button>
                <button class="btn btn-primary" onclick="window.print()" style="padding: 8px 15px;">Print</button>
            </div>
        </div>
    `;

    modal.onclick = (e) => {
        if (e.target === modal) closeDetailsModal();
    };

    document.body.appendChild(modal);
}

function closeDetailsModal() {
    const modal = document.getElementById('detailsModal');
    const recordsModal = document.getElementById('recordsModalOverlay');
    
    if (modal) modal.remove();
    if (recordsModal) recordsModal.style.display = 'flex';
}
</script>
<script>
// Ensure deduction and gross/net fields update reliably — bind inputs to calculation
document.addEventListener('DOMContentLoaded', function() {
  const ids = ['late_minutes','absent_hours','work_hours','overtime_hours','basic_pay','withholding_pct','tardiness_deduction','sss_deduction','philhealth_deduction','pagibig_deduction','total_deductions','gross_pay','net_pay','work_days'];
  ids.forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('input', function() {
      try { calculateDeductionsAndNetPay(); } catch (e) { console.error('calc error', e); }
    });
    el.addEventListener('change', function() {
      try { calculateDeductionsAndNetPay(); } catch (e) { console.error('calc error', e); }
    });
  });

  // Trigger one initial calculation to populate fields
  try { calculateDeductionsAndNetPay(); } catch (e) { console.error('initial calc error', e); }
});

// Robust listener wiring: ensure deductions update on all relevant input changes
document.addEventListener('DOMContentLoaded', function() {
  function safeRecalc() {
    try { calculateDeductionsAndNetPay(); } catch (e) { console.error('safeRecalc calc error', e); }
    try { toggleDeductionInputs(); } catch (e) { console.error('safeRecalc toggle error', e); }
  }

  const watchIds = ['basic_pay','work_hours','work_days','overtime_hours','late_minutes','absent_hours','gross_pay','withholding_pct','emp_id'];
  watchIds.forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('input', safeRecalc);
    el.addEventListener('change', safeRecalc);
  });

  // also call once on load to ensure correct state
  safeRecalc();
});

// === Authoritative immediate recalculation (runs in capture phase) ===
function ensureGrossAndDeductions() {
  try {
    // Basic inputs
    const basicPay = parseFloat(document.getElementById('basic_pay')?.value) || 0;
    const workHours = parseFloat(document.getElementById('work_hours')?.value) || 0;
    const overtimeHours = parseFloat(document.getElementById('overtime_hours')?.value) || 0;
    const lateMinutes = parseFloat(document.getElementById('late_minutes')?.value) || 0;
    const absentHours = parseFloat(document.getElementById('absent_hours')?.value) || 0;

    // Rates
    const dailyRate = basicPay / 26 || 0;
    const hourlyRate = dailyRate / 8 || 0;
    const minuteRate = hourlyRate / 60 || 0;

    // Compute gross (unless manual flag set)
    let gross = 0;
    if (typeof grossManual !== 'undefined' && grossManual) {
      gross = parseFloat(document.getElementById('gross_pay')?.value) || 0;
    } else {
      const regularPay = workHours * hourlyRate;
      const overtimePay = overtimeHours * (hourlyRate * 1.25);
      gross = regularPay + overtimePay;
      const grossEl = document.getElementById('gross_pay');
      if (grossEl) grossEl.value = gross.toFixed(2);
    }

    // Tardiness
    const tardinessDed = (lateMinutes * minuteRate) + (absentHours * hourlyRate);
    const tardEl = document.getElementById('tardiness_deduction'); if (tardEl) tardEl.value = tardinessDed.toFixed(2);

    // Statutory
    const sss = (typeof isExempt !== 'undefined' && isExempt) ? 0 : basicPay * 0.045;
    const ph = (typeof isExempt !== 'undefined' && isExempt) ? 0 : basicPay * 0.025;
    const pagibig = (typeof isExempt !== 'undefined' && isExempt) ? 0 : Math.min(basicPay * 0.02, 100);
    const sssEl = document.getElementById('sss_deduction'); if (sssEl) sssEl.value = sss.toFixed(2);
    const phEl = document.getElementById('philhealth_deduction'); if (phEl) phEl.value = ph.toFixed(2);
    const pagEl = document.getElementById('pagibig_deduction'); if (pagEl) pagEl.value = pagibig.toFixed(2);

    // Withholding
    const withPct = parseFloat(document.getElementById('withholding_pct')?.value) || 0;
    let withholdingAmount = 0;
    if (!(typeof isExempt !== 'undefined' && isExempt) && withPct > 0) {
      withholdingAmount = gross * (withPct / 100);
    } else if (!(typeof isExempt !== 'undefined' && isExempt)) {
      const taxable = Math.max(0, gross - tardinessDed);
      if (typeof computeWithholding === 'function') withholdingAmount = computeWithholding(taxable);
    }
    let withDisplay = document.getElementById('withholding_amount_display');
    if (withDisplay) withDisplay.value = '₱' + Number(withholdingAmount).toFixed(2);
    let withHidden = document.getElementById('withholding_amount');
    if (!withHidden) {
      withHidden = document.createElement('input'); withHidden.type = 'hidden'; withHidden.id = 'withholding_amount'; withHidden.name = 'withholding_amount';
      document.getElementById('payrollForm')?.appendChild(withHidden);
    }
    if (withHidden) withHidden.value = withholdingAmount.toFixed(2);

    // Totals
    const totalDeductions = tardinessDed + sss + ph + pagibig + withholdingAmount;
    const totalEl = document.getElementById('total_deductions'); if (totalEl) totalEl.value = totalDeductions.toFixed(2);
    const netEl = document.getElementById('net_pay'); if (netEl) netEl.value = (gross - totalDeductions).toFixed(2);

    // Ensure deduction inputs enabled when appropriate
    try { toggleDeductionInputs(); } catch (e) { /* ignore */ }
  } catch (e) {
    console.error('ensureGrossAndDeductions error', e);
  }
}

// attach capture-phase listeners to ensure immediate update before other handlers
document.addEventListener('DOMContentLoaded', function() {
  const form = document.getElementById('payrollForm') || document;
  const handler = function(e) {
    const watch = ['basic_pay','work_hours','work_days','overtime_hours','late_minutes','absent_hours','gross_pay','withholding_pct','emp_id'];
    const id = e.target && e.target.id;
    if (!id || watch.indexOf(id) === -1) return;
    ensureGrossAndDeductions();
  };
  // use capture so it runs before other bubble listeners
  form.addEventListener('input', handler, true);
  form.addEventListener('change', handler, true);
  // one initial run
  ensureGrossAndDeductions();
});
</script>
<script>
// Enable/disable deduction inputs depending on gross or working days presence
function toggleDeductionInputs() {
  const grossEl = document.getElementById('gross_pay');
  const workDaysEl = document.getElementById('work_days');
  const gross = grossEl ? parseFloat(grossEl.value) || 0 : 0;
  const workDays = workDaysEl ? parseFloat(workDaysEl.value) || 0 : 0;
  const enable = gross > 0 || workDays > 0;
  const ids = ['tardiness_deduction','sss_deduction','philhealth_deduction','pagibig_deduction','total_deductions','net_pay'];
  ids.forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    el.disabled = !enable;
    // visually style disabled fields
    if (el.disabled) el.style.backgroundColor = '#f8f9fa'; else el.style.backgroundColor = '#fff';
  });
}

document.addEventListener('DOMContentLoaded', function() {
  const gross = document.getElementById('gross_pay');
  const workDays = document.getElementById('work_days');
  if (gross) gross.addEventListener('input', toggleDeductionInputs);
  if (workDays) workDays.addEventListener('input', function() { toggleDeductionInputs(); });
  // run once on load
  toggleDeductionInputs();
});
// Immediate handlers called from input attributes
function onGrossInput() {
  try {
    grossManual = true;
    // Ensure deduction inputs are enabled immediately when gross is edited
    ['tardiness_deduction','sss_deduction','philhealth_deduction','pagibig_deduction','total_deductions','net_pay'].forEach(id => {
      const el = document.getElementById(id);
      if (el) { el.disabled = false; el.style.backgroundColor = '#fff'; }
    });
    calculateDeductionsAndNetPay();
  } catch (e) { console.error(e); }
  try { toggleDeductionInputs(); } catch (e) { console.error(e); }
}
function onWorkDaysInput() {
  try {
    grossManual = false;
    // When user changes work days, ensure deduction inputs are enabled for recalculation
    ['tardiness_deduction','sss_deduction','philhealth_deduction','pagibig_deduction','total_deductions','net_pay'].forEach(id => {
      const el = document.getElementById(id);
      if (el) { el.disabled = false; el.style.backgroundColor = '#fff'; }
    });
    calculateDeductionsAndNetPay();
  } catch (e) { console.error(e); }
  try { toggleDeductionInputs(); } catch (e) { console.error(e); }
}
</script>
</body>
</html>










