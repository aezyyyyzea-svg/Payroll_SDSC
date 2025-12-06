<?php
include '../config/db.php';
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

$month = isset($_GET['month']) ? $_GET['month'] : 'all';
$year = isset($_GET['year']) ? $_GET['year'] : 'all';
$department = isset($_GET['department']) ? $_GET['department'] : '';

// Get departments for filter
// Fetch available departments from employees (we store department as name on employees)
$departments = $conn->query("SELECT DISTINCT department FROM employees WHERE department IS NOT NULL AND department != '' ORDER BY department");

// Build WHERE clause honoring "all" selections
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

// Calculate overall totals
// total_records: count of payroll rows (every submitted payroll)
// total_employees: distinct employees included in the period
$totals_q = "SELECT COUNT(*) as total_records, COUNT(DISTINCT e.id) as total_employees, COALESCE(SUM(p.net_pay),0) as total_payroll, COALESCE(SUM(p.deductions),0) as total_deductions, COALESCE(AVG(p.net_pay),0) as avg_salary FROM payrolls p JOIN employees e ON p.emp_id = e.id " . $where_sql;
$totals = $conn->query($totals_q)->fetch_assoc();

// Ensure $totals has expected keys to avoid undefined index notices
if (!$totals || !is_array($totals)) {
    $totals = [
        'total_records' => 0,
        'total_employees' => 0,
        'total_payroll' => 0,
        'avg_salary' => 0
    ];
} else {
    $totals['total_records'] = isset($totals['total_records']) ? (int)$totals['total_records'] : 0;
    $totals['total_employees'] = isset($totals['total_employees']) ? (int)$totals['total_employees'] : 0;
    $totals['total_payroll'] = isset($totals['total_payroll']) ? (float)$totals['total_payroll'] : 0.0;
    $totals['avg_salary'] = isset($totals['avg_salary']) ? (float)$totals['avg_salary'] : 0.0;
}

// Get monthly payroll data for the chart. Respect selected year when provided.
// If year is specified (not 'all'), show months for that year (Jan..Dec) with sums.
// If year is 'all', fallback to last 6 months (previous behavior).

// Use separate variables for chart data to avoid overwriting $totals
$months_chart = [];
$totals_chart = [];
if ($year !== 'all') {
    // Initialize months labels Jan..Dec
    $month_labels = [];
    for ($m = 1; $m <= 12; $m++) {
        $month_labels[$m] = date('M', mktime(0,0,0,$m,1));
        $totals_chart[$m] = 0.0;
    }

    $year_int = (int)$year;
    $month_q = "SELECT MONTH(p.pay_date) AS mth, COALESCE(SUM(p.net_pay),0) AS s, COALESCE(SUM(p.deductions),0) AS d FROM payrolls p JOIN employees e ON p.emp_id = e.id WHERE YEAR(p.pay_date) = " . $year_int;
    if ($department) {
        $month_q .= " AND e.department = '" . $conn->real_escape_string($department) . "'";
    }
    $month_q .= " GROUP BY MONTH(p.pay_date) ORDER BY MONTH(p.pay_date) ASC";

    $res_m = $conn->query($month_q);
    while ($r = $res_m->fetch_assoc()) {
        $mi = (int)$r['mth'];
        $totals_chart[$mi] = (float)$r['s'];
        $totals_chart_d[$mi] = (float)$r['d'];
    }

    // Re-index labels and totals for chart consumption
    foreach ($month_labels as $mi => $lbl) {
        $months_chart[] = $lbl;
        $totals_chart_values[] = isset($totals_chart[$mi]) ? $totals_chart[$mi] : 0.0;
        $totals_chart_d_values[] = isset($totals_chart_d[$mi]) ? $totals_chart_d[$mi] : 0.0;
    }
    // Replace totals_chart with the numeric array in order
    $totals_chart = $totals_chart_values ?? [];
    $totals_chart_d = $totals_chart_d_values ?? [];
} else {
    // year == 'all' -> keep previous last-6-months behavior
    $month_stmt = "SELECT DATE_FORMAT(p.pay_date, '%b') AS m, COALESCE(SUM(p.net_pay),0) AS s, COALESCE(SUM(p.deductions),0) AS d FROM payrolls p JOIN employees e ON p.emp_id = e.id WHERE p.pay_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)";
    if ($department) {
        $month_stmt .= " AND e.department = '" . $conn->real_escape_string($department) . "'";
    }
    $month_stmt .= " GROUP BY DATE_FORMAT(p.pay_date, '%Y-%m') ORDER BY p.pay_date ASC";
    $res_m = $conn->query($month_stmt);
    while ($r = $res_m->fetch_assoc()) {
        $months_chart[] = $r['m'];
        $totals_chart[] = (float)$r['s'];
        $totals_chart_d[] = (float)$r['d'];
    }
}

// Compute total net pay and total deductions for the selected period (used by Salary vs Deductions chart)
$period_totals_q = "SELECT COALESCE(SUM(p.net_pay),0) AS total_net, COALESCE(SUM(p.deductions),0) AS total_ded FROM payrolls p JOIN employees e ON p.emp_id = e.id " . $where_sql;
$period_totals = $conn->query($period_totals_q)->fetch_assoc();
$period_total_net = (float)($period_totals['total_net'] ?? 0);
$period_total_ded = (float)($period_totals['total_ded'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reports | Payroll System</title>
    <link rel="stylesheet" href="../style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .content-wrapper {
            margin-left: 300px;
            padding: 2rem;
            background: #f8f9fa;
            min-height: 200vh;
            width: calc(100% - 300px);
            box-sizing: border-box;
        }

        .page-header {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .page-title {
            font-size: 1.5rem;
            color: #2e7d32;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1.5rem;
            margin-bottom: 2rem;
            width: 100%;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            border-left: 4px solid #2e7d32;
        }

        .stat-label {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .stat-value {
            font-size: 1.8rem;
            font-weight: bold;
            color: #2e7d32;
        }

        .filters-container {
            background: white;
            padding: 1.5rem 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            margin-bottom: 2.5rem;
            display: flex;
            gap: 2.5rem;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-group {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: fit-content;
        }

        .filter-group label {
            color: #2e7d32;
            font-size: 1rem;
            font-weight: 500;
            min-width: 24px;
            text-align: center;
        }

        .filter-group select {
            padding: 0.65rem 1rem;
            border: 1px solid #ddd;
            border-radius: 6px;
            color: #333;
            background: white;
            font-size: 0.9rem;
            font-weight: 500;
            min-width: 150px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .filter-group select:hover {
            border-color: #2e7d32;
            box-shadow: 0 2px 4px rgba(46, 125, 50, 0.1);
        }

        .filter-group select:focus {
            outline: none;
            border-color: #2e7d32;
            box-shadow: 0 0 0 3px rgba(46, 125, 50, 0.1);
        }

        /* Sortable table headers styling */
        .table thead th {
            cursor: pointer;
            transition: background-color 0.2s ease, color 0.2s ease;
            position: relative;
            white-space: nowrap;
            user-select: none;
            padding: 1rem 0.75rem;
        }

        .table thead th:hover {
            background-color: #e8f5e9;
            color: #1b5e20;
        }

        .table thead th i {
            margin-right: 0.5rem;
            font-size: 0.9rem;
        }

        .table thead th i.fas-sort,
        .table thead th i[class*="fa-sort"] {
            margin-left: 0.5rem;
            opacity: 0.8;
            transition: opacity 0.2s ease;
            font-size: 0.85rem;
            display: inline-block;
            color: #2e7d32;
        }

        .table thead th:hover i.fas-sort,
        .table thead th:hover i[class*="fa-sort"] {
            opacity: 1;
            color: #1b5e20;
        }

        /* Highlight sorted column */
        .table thead th[style*="background-color: #e8f5e9"] i.fas-sort,
        .table thead th[style*="background-color: #e8f5e9"] i[class*="fa-sort"] {
            opacity: 1;
            color: #1b5e20;
        }

        #recordCount {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: #f0f7f0;
            border-radius: 0.375rem;
            border: 1px solid #c8e6c9;
        }

        .chart-container {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 3rem;
            border-top: 4px solid #2e7d32;
        }

        .chart-title {
            color: #2e7d32;
            margin: 0 0 1.5rem 0;
            font-size: 1.3rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 1rem;
        }

        .table th {
            background: #2e7d32;
            color: white;
            padding: 0.75rem 1rem;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.875rem;
            letter-spacing: 0.5px;
            transition: all 0.2s ease-in-out;
            text-align: left;
        }

        .table th:first-child {
            border-top-left-radius: 6px;
        }

        .table th:last-child {
            border-top-right-radius: 6px;
        }

        .table th i {
            margin-right: 0.4rem;
            opacity: 0.9;
        }

        .table td {
            border: 1px solid #dee2e6;
            padding: 0.75rem 1rem;
            transition: all 0.2s ease;
            font-size: 0.875rem;
        }

        .table tr:nth-child(even) {
            background: #f8f9fa;
        }

        .table tr:hover {
            background-color: rgba(46, 125, 50, 0.05);
        }

        .table-container {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 3rem;
            overflow-x: auto;
            width: 100%;
            box-sizing: border-box;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
        }

        .btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary {
            background: #2e7d32;
            color: white;
        }

        .btn-outline {
            background: transparent;
            border: 1px solid #2e7d32;
            color: #2e7d32;
        }

        .btn:hover {
            opacity: 0.9;
        }

        @media (max-width: 768px) {
            .content-wrapper {
                margin-left: 70px;
                padding: 1rem;
                width: calc(100% - 70px);
            }
            .stats-grid {
                grid-template-columns: 1fr;
            }
            .filters-container {
                flex-direction: column;
            }
            .filter-group {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <?php include '../includes/sidebar.php'; ?>

    <div class="content-wrapper">
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-chart-bar"></i>
                Payroll Reports
            </h1>
            <div class="action-buttons">
                <button class="btn btn-outline" onclick="exportReport('pdf')">
                    <i class="fas fa-file-pdf"></i> Export PDF
                </button>
                <button class="btn btn-outline" onclick="exportReport('excel')">
                    <i class="fas fa-file-excel"></i> Export Excel
                </button>
            </div>
        </div>

        <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Total Payroll Records</div>
                    <div class="stat-value"><?= number_format($totals['total_records']) ?></div>
                    <div style="font-size:0.85rem;color:#666;margin-top:6px;">Distinct employees: <?= number_format($totals['total_employees']) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Total Net Pay</div>
                    <div class="stat-value">₱<?= number_format((float)($totals['total_payroll'] ?? 0), 2) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Total Deductions</div>
                    <div class="stat-value">₱<?= number_format((float)($totals['total_deductions'] ?? $period_total_ded ?? 0), 2) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Average Salary</div>
                    <div class="stat-value">₱<?= number_format($totals['avg_salary'], 2) ?></div>
                </div>
        </div>

        <div class="filters-container">
            <div class="filter-group">
                <label><i class="fas fa-calendar"></i></label>
                <select id="monthFilter" onchange="applyFilters()">
                    <option value="all" <?= $month == 'all' ? 'selected' : '' ?>>All Months</option>
                    <?php for($i=1; $i<=12; $i++): ?>
                            <option value="<?=$i?>" <?=$month==$i?'selected':''?>><?=date('F',mktime(0,0,0,$i,1))?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="filter-group">
                <label><i class="fas fa-calendar-alt"></i></label>
                <select id="yearFilter" onchange="applyFilters()">
                    <option value="all" <?= $year == 'all' ? 'selected' : '' ?>>All Years</option>
                    <?php for($y=2020; $y<=date('Y'); $y++): ?>
                        <option value="<?=$y?>" <?=$year==$y?'selected':''?>><?=$y?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="filter-group">
                <label><i class="fas fa-building"></i></label>
                <select id="deptFilter" onchange="applyFilters()">
                    <option value="">All Departments</option>
                    <?php while($d = $departments->fetch_assoc()): ?>
                        <?php $deptName = $d['department'] ?? $d['department']; ?>
                        <option value="<?=htmlspecialchars($deptName)?>" <?= $department===$deptName ? 'selected' : '' ?>>
                            <?=htmlspecialchars($deptName)?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
        </div>

        <div class="chart-container">
            <h2 class="chart-title">Monthly Payroll Distribution</h2>
            <canvas id="payrollChart"></canvas>
        </div>

        <!-- Salary vs Deductions chart removed from reports page -->

        <div class="table-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; padding: 0 1rem;">
                <h3 style="margin: 0; color: #2e7d32;"><i class="fas fa-list"></i> Payroll Records</h3>
                <span id="recordCount" style="font-size: 1rem; color: #666; font-weight: 500;"></span>
            </div>
            <table class="table" id="payrollTable">
                <thead>
                    <tr>
                        <th onclick="sortTable(0)" style="cursor: pointer; user-select: none;"><i class="fas fa-barcode"></i> Code <i class="fas fa-sort"></i></th>
                        <th onclick="sortTable(1)" style="cursor: pointer; user-select: none;"><i class="fas fa-user"></i> Name <i class="fas fa-sort"></i></th>
                        <th onclick="sortTable(2)" style="cursor: pointer; user-select: none;"><i class="fas fa-briefcase"></i> Position <i class="fas fa-sort"></i></th>
                        <th onclick="sortTable(3)" style="cursor: pointer; user-select: none;"><i class="fas fa-building"></i> Department <i class="fas fa-sort"></i></th>
                        <th onclick="sortTable(4)" style="cursor: pointer; user-select: none;"><i class="fas fa-money-bill-wave"></i> Basic Salary <i class="fas fa-sort"></i></th>
                        <th onclick="sortTable(5)" style="cursor: pointer; user-select: none;"><i class="fas fa-minus-circle"></i> Deductions <i class="fas fa-sort"></i></th>
                        <th onclick="sortTable(6)" style="cursor: pointer; user-select: none;"><i class="fas fa-coins"></i> Net Pay <i class="fas fa-sort"></i></th>
                        <th onclick="sortTable(8)" style="cursor: pointer; user-select: none;"><i class="fas fa-calendar-alt"></i> Pay Date <i class="fas fa-sort"></i></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Build query using payrolls joined to employees. Include employee code for display.
                    $row_sql = "
                        SELECT 
                            e.employee_id as emp_code,
                            e.emp_name,
                            e.department,
                            e.position,
                            COALESCE(p.basic_pay, e.salary) as basic_salary,
                            COALESCE(p.deductions,0) as deductions,
                            COALESCE(p.net_pay,0) as net_pay,
                            p.pay_date
                        FROM payrolls p
                        JOIN employees e ON p.emp_id = e.id
                        " . $where_sql . "
                        ORDER BY p.pay_date DESC, e.emp_name ASC";

                    $res_rows = $conn->query($row_sql);
                    $record_count = 0;
                    $total_basic = 0;
                    $total_net = 0;
                    $total_deductions = 0;

                    while ($row = $res_rows->fetch_assoc()) {
                        $display_name = htmlspecialchars($row['emp_name']);
                        $basic_salary = floatval($row['basic_salary']);
                        $net_pay = floatval($row['net_pay']);
                        $total_basic += $basic_salary;
                        $total_net += $net_pay;
                        $total_deductions += floatval($row['deductions']);
                        $record_count++;
                        
                        echo "<tr>
                                <td><strong>" . htmlspecialchars($row['emp_code'] ?? '-') . "</strong></td>
                                <td>" . $display_name . "</td>
                                <td>" . htmlspecialchars($row['position']) . "</td>
                                <td>" . htmlspecialchars($row['department']) . "</td>
                                <td>₱" . number_format($row['basic_salary'], 2) . "</td>
                                    <td>₱" . number_format($row['deductions'], 2) . "</td>
                                    <td>₱" . number_format($row['net_pay'], 2) . "</td>
                                <td>" . date('M d, Y', strtotime($row['pay_date'])) . "</td>
                            </tr>";
                    }
                    // No prepared statement to close when using direct query
                    
                    // Display totals footer or no-records message
                    if ($record_count === 0) {
                        echo "<tr><td colspan='8' style='text-align: center; padding: 2rem;'><i class='fas fa-inbox'></i> No records found</td></tr>";
                        echo "</tbody>";
                    } else {
                        // Output a footer row with totals aligned to columns
                        echo "</tbody>";
                        echo "<tfoot>";
                        echo "<tr style='background:#f1f8f1;font-weight:700;'>";
                        echo "<td colspan='4' style='text-align:right; padding-right:1rem;'>Totals:</td>";
                        echo "<td>₱" . number_format($total_basic, 2) . "</td>";
                        // Use SQL aggregates for accurate totals
                        $footer_total_net = (float)($totals['total_payroll'] ?? $period_total_net ?? 0);
                        $footer_total_ded = (float)($totals['total_deductions'] ?? $period_total_ded ?? 0);
                        echo "<td>₱" . number_format($footer_total_ded, 2) . "</td>";
                        echo "<td>₱" . number_format($footer_total_net, 2) . "</td>";
                        echo "<td></td>";
                        echo "</tr>";
                        echo "</tfoot>";
                    }
                    ?>
            </table>
            

    <script>
        // Chart.js Configurations (aligned with Dashboard monthly payroll chart)
        const chartConfig = {
            responsive: true,
            maintainAspectRatio: false,
            animation: {
                duration: 1000,
                easing: 'easeInOutQuart'
            },
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        padding: 20,
                        usePointStyle: true,
                        font: { size: 12, family: "'Segoe UI', 'Arial', sans-serif" }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    titleFont: { size: 13, family: "'Segoe UI', 'Arial', sans-serif" },
                    bodyFont: { size: 12, family: "'Segoe UI', 'Arial', sans-serif" },
                    padding: 12,
                    cornerRadius: 8
                }
            }
        };

        // Monthly Payroll Chart (line + 3-mo moving average)
        const payrollCtx = document.getElementById('payrollChart').getContext('2d');
        const gradient = payrollCtx.createLinearGradient(0, 0, 0, 520);
        gradient.addColorStop(0, 'rgba(46,125,50,0.28)');
        gradient.addColorStop(1, 'rgba(46,125,50,0)');

        const rawData = <?= json_encode($totals_chart ?? []) ?>;
        const deductionData = <?= json_encode($totals_chart_d ?? []) ?>;
        const movingAvg = rawData.map((v, i, arr) => {
            const window = arr.slice(Math.max(0, i-2), i+1);
            const sum = window.reduce((a,b) => a + (b||0), 0);
            return +(sum / window.length).toFixed(2);
        });

        new Chart(payrollCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode($months_chart ?? []) ?>,
                datasets: [
                    {
                        label: 'Net Pay (₱)',
                        data: rawData,
                        fill: true,
                        backgroundColor: gradient,
                        borderColor: 'rgba(46, 125, 50, 1)',
                        borderWidth: 3,
                        pointBackgroundColor: 'rgba(46, 125, 50, 1)',
                        pointRadius: 6,
                        pointHoverRadius: 8,
                        tension: 0.42
                    },
                    {
                        label: 'Deductions (₱)',
                        data: deductionData,
                        fill: false,
                        borderColor: 'rgba(211, 47, 47, 0.95)',
                        borderWidth: 2,
                        borderDash: [4,3],
                        pointBackgroundColor: 'rgba(211,47,47,0.95)',
                        pointRadius: 4,
                        tension: 0.42
                    },
                    {
                        label: '3-mo Avg',
                        data: movingAvg,
                        fill: false,
                        borderColor: 'rgba(27,87,20,0.9)',
                        borderWidth: 2,
                        borderDash: [6,4],
                        pointRadius: 0,
                        tension: 0.42
                    }
                ]
            },
            options: {
                ...chartConfig,
                maintainAspectRatio: true,
                aspectRatio: 2.5,
                scales: {
                    x: {
                        grid: { display: false },
                        title: { display: true, text: 'Month', font: { size: 13 } }
                    },
                    y: {
                        beginAtZero: true,
                        title: { display: true, text: 'Net Pay (₱)', font: { size: 13 } },
                        ticks: {
                            callback: value => '₱' + value.toLocaleString()
                        }
                    }
                },
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        enabled: true,
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            label: ctx => ctx.dataset.label + ': ₱' + (ctx.parsed.y ?? 0).toLocaleString()
                        }
                    }
                }
            }
        });

            // Salary vs Deductions chart removed from reports; dashboard will render it.

        // Table sorting functionality
        let sortOrder = {};
        
        function sortTable(columnIndex) {
            const table = document.getElementById('payrollTable');
            const rows = Array.from(table.querySelectorAll('tbody tr'));
            const headers = table.querySelectorAll('thead th');
            
            // Skip the totals row
            const totalsRowIndex = rows.findIndex(row => row.style.background === 'rgb(240, 247, 240)' || row.style.background === '#f0f7f0');
            if (totalsRowIndex !== -1) {
                rows.splice(totalsRowIndex, 1);
            }
            
            // Determine sort direction
            const currentOrder = sortOrder[columnIndex] || 'asc';
            const newOrder = currentOrder === 'asc' ? 'desc' : 'asc';
            sortOrder[columnIndex] = newOrder;
            
            // Reset all headers styling
            headers.forEach(header => header.style.backgroundColor = '');
            
            // Sort rows
            rows.sort((a, b) => {
                let aValue = a.cells[columnIndex].textContent.trim();
                let bValue = b.cells[columnIndex].textContent.trim();
                
                // Handle currency values
                if (aValue.includes('₱')) {
                    aValue = parseFloat(aValue.replace(/[₱,]/g, ''));
                    bValue = parseFloat(bValue.replace(/[₱,]/g, ''));
                    return newOrder === 'asc' ? aValue - bValue : bValue - aValue;
                }
                
                // Handle dates (now column 8)
                if (columnIndex === 8) {
                    const aDate = new Date(aValue);
                    const bDate = new Date(bValue);
                    return newOrder === 'asc' ? aDate - bDate : bDate - aDate;
                }
                
                // Handle numeric values (money columns)
                if (columnIndex === 4 || columnIndex === 5 || columnIndex === 6 || columnIndex === 7) {
                    const aNum = parseFloat(aValue);
                    const bNum = parseFloat(bValue);
                    if (!isNaN(aNum) && !isNaN(bNum)) {
                        return newOrder === 'asc' ? aNum - bNum : bNum - aNum;
                    }
                }
                
                // Default text comparison
                return newOrder === 'asc' 
                    ? aValue.localeCompare(bValue) 
                    : bValue.localeCompare(aValue);
            });
            
            // Re-append rows in sorted order
            const tbody = table.querySelector('tbody');
            rows.forEach(row => tbody.appendChild(row));
            
            // Highlight the sorted column header
            headers[columnIndex].style.backgroundColor = '#e8f5e9';
            
            // Update record count display
            updateRecordCount();
        }
        
        function updateRecordCount() {
            const table = document.getElementById('payrollTable');
            const visibleRows = table.querySelectorAll('tbody tr:not([style*="display: none"])');
            let count = 0;
            let text = '';
            
            // Count non-total rows
            visibleRows.forEach(row => {
                if (row.style.background !== 'rgb(240, 247, 240)' && row.style.background !== '#f0f7f0') {
                    count++;
                }
            });
            
            if (count > 0) {
                text = `<i class="fas fa-list-check"></i> Total Records: <strong>${count}</strong>`;
            } else {
                text = '<i class="fas fa-inbox"></i> No records';
            }
            
            const countElement = document.getElementById('recordCount');
            if (countElement) {
                countElement.innerHTML = text;
            }
        }
        
        // Initialize record count on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateRecordCount();
        });

        // Filter application
        function applyFilters() {
            const month = document.getElementById('monthFilter').value;
            const year = document.getElementById('yearFilter').value;
            const dept = document.getElementById('deptFilter').value;
            window.location.href = `reports.php?month=${month}&year=${year}&department=${encodeURIComponent(dept)}`;
        }

        // Export functionality: redirect to export endpoints with current filters
        function exportReport(type) {
            const month = document.getElementById('monthFilter').value;
            const year = document.getElementById('yearFilter').value;
            const dept = encodeURIComponent(document.getElementById('deptFilter').value || '');
            if (type === 'excel') {
                // pages/export_excel.php expects optional filters via querystring
                window.location.href = `export_excel.php?type=reports&month=${month}&year=${year}&department=${dept}`;
            } else if (type === 'pdf') {
                // pages/export_reports_pdf.php handles PDF generation
                window.location.href = `export_reports_pdf.php?type=reports&month=${month}&year=${year}&department=${dept}`;
            }
        }
    </script>
</body>
</html>