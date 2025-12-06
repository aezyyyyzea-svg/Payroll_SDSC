<?php
include '../config/db.php';
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

// Get current hour and set timezone
date_default_timezone_set('Asia/Manila');
$hour = (int)date('H');

// Define greeting based on time
if ($hour >= 5 && $hour < 12) {
    $timeOfDay = 'morning';
} elseif ($hour >= 12 && $hour < 17) {
    $timeOfDay = 'afternoon';
} elseif ($hour >= 17 && $hour < 19) {
    $timeOfDay = 'evening';
} else {
    $timeOfDay = 'night';
}

$greet = 'Good ' . $timeOfDay;

// Basic Statistics
$totalEmployees = $conn->query("SELECT COUNT(*) AS t FROM employees WHERE deleted_at IS NULL")->fetch_assoc()['t'] ?? 0;
$totalPayrolls = $conn->query("SELECT COUNT(*) AS t FROM payrolls WHERE YEAR(pay_date) = YEAR(CURDATE())")->fetch_assoc()['t'] ?? 0;
$totalPayrollsMonth = $conn->query("SELECT COUNT(*) AS t FROM payrolls WHERE DATE_FORMAT(pay_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')")->fetch_assoc()['t'] ?? 0;
// Total payroll records ever (all time)
$totalPayrollsAll = $conn->query("SELECT COUNT(*) AS t FROM payrolls")->fetch_assoc()['t'] ?? 0;
$totalDepartments = $conn->query("SELECT COUNT(*) AS t FROM departments WHERE COALESCE(status, 'active') = 'active'")->fetch_assoc()['t'] ?? 0;

// Overall (all payroll records) aggregates — use for dashboard totals to match reports
$overall_q = "SELECT 
    COUNT(*) AS total_records,
    COUNT(DISTINCT e.id) AS total_employees,
    COALESCE(SUM(p.net_pay),0) AS total_payroll,
    COALESCE(SUM(p.deductions),0) AS total_deductions,
    COALESCE(AVG(p.net_pay),0) AS avg_salary
    FROM payrolls p
    JOIN employees e ON p.emp_id = e.id";
$overall = $conn->query($overall_q)->fetch_assoc();
$overall_total_records = (int)($overall['total_records'] ?? 0);
$overall_total_employees = (int)($overall['total_employees'] ?? 0);
$overall_total_payroll = (float)($overall['total_payroll'] ?? 0);
$overall_total_deductions = (float)($overall['total_deductions'] ?? 0);
$overall_avg_salary = (float)($overall['avg_salary'] ?? 0);

// Current Month Summary
// Current month summary (net pay and deductions)
// Robust month and year aggregates using payroll records (join employees for consistency)
$summary = $conn->query("SELECT 
        COALESCE(SUM(p.net_pay), 0) AS total_net,
        COALESCE(SUM(p.deductions), 0) AS total_ded,
        COUNT(*) as count_processed
    FROM payrolls p
    JOIN employees e ON p.emp_id = e.id
    WHERE DATE_FORMAT(p.pay_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')
")->fetch_assoc();

$total_net = (float)($summary['total_net'] ?? 0);
$total_ded = (float)($summary['total_ded'] ?? 0);

// Year-to-date aggregates (net and deductions)
$summary_year = $conn->query("SELECT 
        COALESCE(SUM(p.net_pay),0) AS total_net_year,
        COALESCE(SUM(p.deductions),0) AS total_ded_year,
        COUNT(*) AS count_year
    FROM payrolls p
    JOIN employees e ON p.emp_id = e.id
    WHERE YEAR(p.pay_date) = YEAR(CURDATE())
")->fetch_assoc();
$total_net_year = (float)($summary_year['total_net_year'] ?? 0);
$total_ded_year = (float)($summary_year['total_ded_year'] ?? 0);

// Average salary should reflect employees' salaries (active employees)
$avg_row = $conn->query("SELECT COALESCE(AVG(salary),0) as avg_salary FROM employees WHERE deleted_at IS NULL")->fetch_assoc();
$avg_salary = (float)($avg_row['avg_salary'] ?? 0);

// Also compute average basic_pay from payrolls for current month and year (to compare payroll averages)
$avg_payroll_month_row = $conn->query("SELECT COALESCE(AVG(basic_pay),0) AS avg_basic_month FROM payrolls WHERE DATE_FORMAT(pay_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')")->fetch_assoc();
$avg_basic_month = (float)($avg_payroll_month_row['avg_basic_month'] ?? 0);
$avg_payroll_year_row = $conn->query("SELECT COALESCE(AVG(basic_pay),0) AS avg_basic_year FROM payrolls WHERE YEAR(pay_date) = YEAR(CURDATE())")->fetch_assoc();
$avg_basic_year = (float)($avg_payroll_year_row['avg_basic_year'] ?? 0);

// Get highest paid employee
$top = $conn->query("
    SELECT 
        emp_name,
        salary,
        position,
        department
    FROM employees 
    WHERE deleted_at IS NULL 
    ORDER BY salary DESC 
    LIMIT 1
")->fetch_assoc();

// Get monthly payroll chart data
$months = []; $totals = []; $deductions = [];
$res = $conn->query("
    SELECT 
        DATE_FORMAT(pay_date, '%b') AS m,
        COALESCE(SUM(net_pay), 0) AS s,
        COALESCE(SUM(deductions), 0) AS d
    FROM payrolls 
    WHERE pay_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(pay_date, '%Y-%m')
    ORDER BY pay_date ASC
");
while($r = $res->fetch_assoc()) {
    $months[] = $r['m'];
    $totals[] = (float)$r['s'];
    $deductions[] = (float)$r['d'];
}


// Get department distribution data
$deptLabels = []; $deptTotals = [];
$res2 = $conn->query("
    SELECT 
        department,
        COUNT(*) as total
    FROM employees 
    WHERE deleted_at IS NULL 
    AND department IS NOT NULL 
    GROUP BY department 
    ORDER BY total DESC
");
while($r2 = $res2->fetch_assoc()) {
    $deptLabels[] = $r2['department'];
    $deptTotals[] = (int)$r2['total'];
}

// Alias the year totals computed above for use in charts
$total_deductions_year = (float)($total_ded_year ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard - Payroll System</title>
    <link rel="stylesheet" href="../style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .greeting {
            background: linear-gradient(135deg, #2e7d32 0%, #3cbb44ff 100%);
            color: white;
            padding: 30px;
            border-radius: 20px;
            margin-bottom: 25px;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(46,125,50,0.2);
            border: 1px solid rgba(255,255,255,0.1);
        }

        .greeting h2 {
            margin: 0;
            font-size: 1.8rem;
        }

        .greeting p {
            margin: 5px 0 0;
            opacity: 0.9;
        }

        .cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .stat-card {
            background: linear-gradient(145deg, #ffffff, #f8f9fa);
            padding: 24px;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            border-left: 4px solid #2e7d32;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }

        .stat-card h4 {
            margin: 0;
            color: #1b5e20;
            font-weight: 600;
            font-size: 1rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .stat-card h4 i {
            font-size: 1.2rem;
            background: #e8f5e9;
            color: #2e7d32;
            padding: 10px;
            border-radius: 12px;
        }

        .stat-card p {
            margin: 15px 0 5px;
            font-size: 2rem;
            font-weight: 700;
            color: #1b5e20;
        }

        .stat-card small {
            color: #66bb6a;
            font-size: 0.9rem;
            font-weight: 500;
        }

        .charts {
            display: grid;
            grid-template-columns: 1fr; /* monthly chart on its own full-width row */
            gap: 20px;
            align-items: start;
        }

        .chart-row {
            display: grid;
            grid-template-columns: 1fr 1fr; /* two small charts side-by-side */
            gap: 20px;
        }

        /* Ensure first chart-box (monthly) spans full width */
        .charts > .chart-box:first-child {
            grid-column: 1 / -1;
            width: 100%;
        }

        /* Place the chart-row below and make it full width */
        .charts > .chart-row {
            grid-column: 1 / -1;
        }

        .chart-box {
            background: linear-gradient(145deg, #ffffff, #f8f9fa);
            padding: 25px;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            min-height: 350px;
            max-width: none; /* allow full width to match greeting */
            width: 100%;
            border: 1px solid rgba(46,125,50,0.1);
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .chart-box canvas {
            max-width: none;
            max-height: 400px;
            width: 100% !important;
            height: 400px !important;
        }

        /* Make monthly chart taller for better visual weight when wider */
        .charts > .chart-box:first-child canvas {
            height: 520px !important;
        }

        .chart-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(46,125,50,0.15);
        }

        .chart-box h4 {
            margin: 0 0 20px;
            color: #1b5e20;
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
            padding-bottom: 15px;
            border-bottom: 2px solid rgba(46,125,50,0.1);
        }

        .chart-box h4 i {
            background: #e8f5e9;
            color: #2e7d32;
            padding: 10px;
            border-radius: 12px;
            font-size: 1.2rem;
        }

        .table-wrap {
            margin-top: 20px;
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            overflow: hidden;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
        }

        .table th, .table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e8f5e9;
        }

        .table th {
            background: #f8f9fa;
            color: #1b5e20;
            font-weight: 600;
        }

        .table tbody tr:hover {
            background: #f8f9fa;
        }

        @media (max-width: 768px) {
            .charts {
                grid-template-columns: 1fr;
            }
            
            .stat-card {
                padding: 20px;
            }
            
            .greeting {
                padding: 20px;
            }
            .greeting .greeting-icon { display: none; }
        }

        /* Greeting icon to the right (sun / moon) */
        .greeting .greeting-content { max-width: calc(100% - 120px); }
        .greeting .greeting-icon {
            position: absolute;
            right: 22px;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(255,255,255,0.12);
            padding: 14px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(4px);
        }
        .greeting .greeting-icon i { font-size: 1.8rem; color: rgba(255,255,255,0.98); }
    </style>
</head>
<body>
    <?php include '../includes/sidebar.php'; ?>
    <div class="main-area">
        <?php include '../includes/header.php'; ?>
        
        <section class="content">
            <div class="content-card">
                <!-- Greeting Section -->
                <?php
                // Choose icon based on time of day (sun for day, moon for night)
                $iconClass = ($timeOfDay === 'night') ? 'fa-moon' : 'fa-sun';
                $iconTitle = ($timeOfDay === 'night') ? 'Night' : ucfirst($timeOfDay);
                ?>
                <div class="greeting <?= $timeOfDay ?>">
                    <div class="greeting-content">
                        <h2><?= $greet ?>, <?= htmlspecialchars($_SESSION['username'] ?? 'Admin') ?>!</h2>
                        <p>Here's your payroll system overview for today.</p>
                    </div>
                    <div class="greeting-icon" title="<?= htmlspecialchars($iconTitle) ?>">
                        <i class="fas <?= $iconClass ?>" aria-hidden="true"></i>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="cards">
                    <div class="stat-card">
                        <h4><i class="fas fa-users"></i> Total Payroll Records</h4>
                        <p><?= number_format($overall_total_records) ?></p>
                        <small>Distinct employees: <?= number_format($overall_total_employees) ?></small>
                    </div>
                    <div class="stat-card">
                        <h4><i class="fas fa-building"></i> Departments</h4>
                        <p><?= number_format($totalDepartments) ?></p>
                        <small>Active departments</small>
                    </div>
                    <div class="stat-card">
                        <h4><i class="fas fa-file-invoice-dollar"></i> Total Net Pay</h4>
                        <p>₱<?= number_format($overall_total_payroll, 2) ?></p>
                        <small>All payroll records</small>
                    </div>
                    <div class="stat-card">
                        <h4><i class="fas fa-chart-line"></i> Average Salary</h4>
                        <p>₱<?= number_format($overall_avg_salary, 2) ?></p>
                        <small>Average net pay per payroll record</small>
                    </div>
                </div>

                <!-- Monthly Summary -->
                <div class="cards">
                    <div class="stat-card">
                        <h4><i class="fas fa-money-bill-wave"></i> Total Net Pay</h4>
                        <p>₱<?= number_format($overall_total_payroll, 2) ?></p>
                        <small>All payroll records</small>
                    </div>
                    <div class="stat-card">
                        <h4><i class="fas fa-calculator"></i> Total Deductions</h4>
                        <p>₱<?= number_format($overall_total_deductions, 2) ?></p>
                        <small>All payroll records</small>
                    </div>
                    <div class="stat-card">
                        <h4><i class="fas fa-trophy"></i> Top Earner</h4>
                        <p><?= htmlspecialchars($top['emp_name'] ?? 'N/A') ?></p>
                        <small>₱<?= number_format($top['salary'] ?? 0, 2) ?> monthly</small>
                    </div>
                </div>

                                <!-- Charts -->
                                <div class="charts">
                                    <!-- Monthly Payroll Distribution: full width bar chart -->
                                    <div class="chart-box">
                                        <h4><i class="fas fa-chart-bar"></i> Monthly Payroll Distribution</h4>
                                        <canvas id="payrollChart"></canvas>
                                    </div>
                                    <!-- Department Distribution & Salary vs Deductions: side-by-side doughnut/pie charts -->
                                    <div class="chart-row">
                                        <div class="chart-box">
                                            <h4><i class="fas fa-chart-pie"></i> Department Distribution</h4>
                                            <canvas id="deptChart"></canvas>
                                        </div>
                                        <div class="chart-box">
                                            <h4><i class="fas fa-balance-scale"></i> Salary vs Deductions</h4>
                                            <canvas id="salaryChart"></canvas>
                                        </div>
                                    </div>
                                </div>

                

    <script>
        // Chart.js Configurations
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
                        font: { 
                            size: 12,
                            family: "'Segoe UI', 'Arial', sans-serif"
                        },
                        generateLabels: function(chart) {
                            const data = chart.data;
                            if (data.labels.length && data.datasets.length) {
                                return data.labels.map((label, i) => ({
                                    text: `${label} (${data.datasets[0].data[i].toLocaleString()})`,
                                    fillStyle: data.datasets[0].backgroundColor[i],
                                    strokeStyle: data.datasets[0].backgroundColor[i],
                                    lineWidth: 1,
                                    hidden: false,
                                    index: i
                                }));
                            }
                            return [];
                        }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    titleFont: {
                        size: 13,
                        family: "'Segoe UI', 'Arial', sans-serif"
                    },
                    bodyFont: {
                        size: 12,
                        family: "'Segoe UI', 'Arial', sans-serif"
                    },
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

                const rawData = <?= json_encode($totals) ?>;
                const deductionsData = <?= json_encode($deductions) ?>;
                const movingAvg = rawData.map((v, i, arr) => {
                    const window = arr.slice(Math.max(0, i-2), i+1);
                    const sum = window.reduce((a,b) => a + (b||0), 0);
                    return +(sum / window.length).toFixed(2);
                });

                new Chart(payrollCtx, {
                    type: 'line',
                    data: {
                        labels: <?= json_encode($months) ?>,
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
                                data: deductionsData,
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

                // Department Distribution Chart (doughnut) - distinct color palette + percent tooltips
                function generatePalette(n) {
                    const colors = [];
                    for (let i=0;i<n;i++) {
                        const hue = Math.round((i * 360) / n);
                        // use HSL to generate bright distinct colors
                        colors.push(`hsl(${hue}, 65%, 45%)`);
                    }
                    return colors;
                }

                const deptLabels = <?= json_encode($deptLabels) ?>;
                const deptData = <?= json_encode($deptTotals) ?>;
                const palette = generatePalette(deptLabels.length);

                const deptChart = new Chart(document.getElementById('deptChart'), {
                    type: 'doughnut',
                    data: {
                        labels: deptLabels,
                        datasets: [{
                            data: deptData,
                            backgroundColor: palette,
                            borderColor: '#fff',
                            borderWidth: 2
                        }]
                    },
                    options: {
                        ...chartConfig,
                        maintainAspectRatio: true,
                        aspectRatio: 1.2,
                        plugins: {
                            legend: { position: 'right' },
                            tooltip: {
                                callbacks: {
                                    label: function(ctx) {
                                        const total = ctx.dataset.data.reduce((a,b)=>a+b,0);
                                        const value = ctx.raw;
                                        const pct = total ? ((value/total)*100).toFixed(1) : 0;
                                        return ctx.label + ': ' + value.toLocaleString() + ' (' + pct + '%)';
                                    }
                                }
                            }
                        }
                    }
                });

                // Salary vs Deductions Chart (pie) - year-to-date Net Pay vs Deductions
                const salaryChart = new Chart(document.getElementById('salaryChart'), {
                    type: 'pie',
                    data: {
                        labels: ['Total Net Pay (Year)', 'Total Deductions (Year)'],
                        datasets: [{
                            data: [<?= $total_net_year ?>, <?= $total_deductions_year ?>],
                            backgroundColor: [
                                'rgba(46, 125, 50, 0.85)',
                                'rgba(211, 47, 47, 0.85)'
                            ],
                            borderColor: '#fff',
                            borderWidth: 2
                        }]
                    },
                    options: {
                        ...chartConfig,
                        maintainAspectRatio: true,
                        aspectRatio: 1.2,
                        plugins: {
                            legend: { position: 'bottom' },
                            tooltip: {
                                callbacks: {
                                    label: function(ctx) {
                                        const total = ctx.dataset.data.reduce((a,b)=>a+b,0);
                                        const value = ctx.raw || 0;
                                        const pct = total ? ((value/total)*100).toFixed(1) : 0;
                                        return ctx.label + ': ₱' + Number(value).toLocaleString() + ' (' + pct + '%)';
                                    }
                                }
                            }
                        }
                    }
                });
    </script>
</body>
</html>
