<?php
require_once '../config/db.php';
include '../includes/header.php';
include '../includes/sidebar.php';
include '../includes/notifications.php';
?>

<style>
/* Payroll Records Table Styles */
.payroll-table-wrapper {
    padding: 10px;
}

#payrollRecords {
    font-size: 13px;
    background-color: #fff;
}

#payrollRecords thead {
    background: linear-gradient(135deg, #1e8f4a 0%, #1a7a40 100%);
    color: white;
}

#payrollRecords thead th {
    padding: 12px 8px;
    font-weight: 600;
    text-align: center;
    border: 1px solid #159838;
}

#payrollRecords tbody tr {
    transition: all 0.2s ease;
}

#payrollRecords tbody tr:hover {
    background-color: #f5f5f5;
    box-shadow: 0 2px 4px rgba(30, 143, 74, 0.1);
}

#payrollRecords tbody td {
    padding: 10px 8px;
    vertical-align: middle;
    border: 1px solid #e0e0e0;
    text-align: center;
}

#payrollRecords tbody td:first-child {
    text-align: left;
    font-weight: 500;
    color: #1e8f4a;
}

/* Make specific columns easier to read */
#payrollRecords td[data-type="currency"] {
    text-align: right;
    font-weight: 600;
    color: #2c3e50;
}

#payrollRecords td[data-type="date"] {
    font-weight: 500;
}

#payrollRecords td[data-type="number"] {
    text-align: right;
}

/* Action buttons styling */
#payrollRecords .btn-sm {
    padding: 4px 8px;
    font-size: 11px;
    margin: 2px;
}

#payrollRecords .btn-info {
    background-color: #007bff;
    border-color: #0062cc;
}

#payrollRecords .btn-info:hover {
    background-color: #0056b3;
}

#payrollRecords .btn-warning {
    background-color: #ffc107;
    border-color: #e0a800;
}

#payrollRecords .btn-warning:hover {
    background-color: #ffb300;
}

/* Status badge styling */
.label {
    padding: 5px 10px;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 600;
    display: inline-block;
}

.label-warning {
    background-color: #ffc107;
    color: #333;
}

.label-success {
    background-color: #1e8f4a;
    color: white;
}

.label-danger {
    background-color: #dc3545;
    color: white;
}

/* Modal styles for details */
.payroll-details {
    padding: 20px;
    font-size: 14px;
}

.detail-row {
    display: grid;
    grid-template-columns: 200px 1fr;
    padding: 10px 0;
    border-bottom: 1px solid #e0e0e0;
    align-items: center;
}

.detail-row strong {
    color: #1e8f4a;
    font-weight: 600;
}

.detail-header {
    font-weight: bold;
    font-size: 15px;
    margin-top: 15px;
    margin-bottom: 10px;
    color: #1e8f4a;
    text-transform: uppercase;
    border-bottom: 2px solid #1e8f4a;
    padding-bottom: 8px;
}

.detail-divider {
    border-top: 2px solid #1e8f4a;
    margin: 15px 0;
}

.badge {
    padding: 5px 12px;
    border-radius: 3px;
    font-size: 12px;
    font-weight: 600;
}

.badge-success {
    background-color: #1e8f4a;
    color: white;
}

.badge-danger {
    background-color: #dc3545;
    color: white;
}

.badge-warning {
    background-color: #ffc107;
    color: #333;
}

/* DataTables custom styling */
.dataTables_wrapper {
    margin-top: 10px;
}

.dataTables_filter input {
    border: 1px solid #ddd;
    border-radius: 3px;
    padding: 5px 8px;
}

.dataTables_paginate .paginate_button {
    padding: 5px 10px;
    margin: 2px;
}

.dataTables_paginate .paginate_button.current {
    background-color: #1e8f4a !important;
    color: white !important;
}
</style>

<div class="content-wrapper">
    <section class="content-header">
        <h1>Payroll Records</h1>
        <ol class="breadcrumb">
            <li><a href="#"><i class="fa fa-dashboard"></i> Home</a></li>
            <li class="active">Payroll Records</li>
        </ol>
    </section>

    <section class="content">
        <div class="row">
            <div class="col-xs-12">
                <div class="box">
                    <div class="box-header with-border" style="background-color: #f5f5f5; border-bottom: 3px solid #1e8f4a;">
                        <h3 class="box-title" style="color: #1e8f4a; font-weight: bold;">📋 All Payroll Records</h3>
                        <div class="box-tools pull-right">
                            <small style="color: #666;">
                                <i class="fa fa-info-circle"></i> Click "View" to see detailed breakdown
                            </small>
                        </div>
                    </div>
                    <div class="box-body payroll-table-wrapper">
                        <table id="payrollRecords" class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr>
                                    <th style="width: 20%;">Employee Name</th>
                                    <th style="width: 12%;">Pay Period</th>
                                    <th style="width: 12%;">Days Worked</th>
                                    <th style="width: 13%;">Basic Pay</th>
                                    <th style="width: 13%;">Deductions</th>
                                    <th style="width: 14%;">Net Pay</th>
                                    <th style="width: 8%;">Status</th>
                                    <th style="width: 8%;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                // Query the payrolls table with proper joins
                                $query = "SELECT p.id, p.emp_id, p.pay_date, p.hours_worked, p.basic_pay, 
                                                 p.sss, p.philhealth, p.pagibig, p.deductions, p.net_pay,
                                                 e.emp_name, e.employee_id as emp_code
                                         FROM payrolls p
                                         LEFT JOIN employees e ON p.emp_id = e.id
                                         ORDER BY p.pay_date DESC LIMIT 1000";
                                
                                $result = $conn->query($query);
                                
                                if ($result && $result->num_rows > 0) {
                                    while ($row = $result->fetch_assoc()) {
                                        $emp_name = !empty($row['emp_name']) ? $row['emp_name'] : 'Unknown';
                                        $work_days = isset($row['hours_worked']) ? round($row['hours_worked'] / 8, 2) : 0;
                                        
                                        echo "<tr>";
                                        // Employee Name
                                        echo "<td><strong>" . htmlspecialchars($emp_name) . "</strong>";
                                        if (!empty($row['emp_code'])) {
                                            echo "<br/><small style='color: #666;'>" . htmlspecialchars($row['emp_code']) . "</small>";
                                        }
                                        echo "</td>";
                                        
                                        // Pay Date
                                        echo "<td data-type='date'>" . date('M d, Y', strtotime($row['pay_date'])) . "</td>";
                                        
                                        // Days/Hours Worked
                                        echo "<td data-type='number'><strong>" . $work_days . "</strong> days<br/><small>(" . $row['hours_worked'] . " hrs)</small></td>";
                                        
                                        // Basic Pay
                                        echo "<td data-type='currency'>₱" . number_format($row['basic_pay'], 2) . "</td>";
                                        
                                        // Total Deductions
                                        echo "<td data-type='currency'>₱" . number_format($row['deductions'], 2) . "</td>";
                                        
                                        // Net Pay
                                        echo "<td data-type='currency' style='background-color: #f0f0f0; font-weight: bold; color: #1e8f4a; font-size: 14px;'>₱" . number_format($row['net_pay'], 2) . "</td>";
                                        
                                        // Status
                                        echo "<td style='text-align: center;'><span class='label label-warning'><i class='fa fa-clock-o'></i> Pending</span></td>";
                                        
                                        // Actions
                                        echo "<td style='text-align: center;'>";
                                        echo "<button type='button' class='btn btn-info btn-sm view-record' data-id='" . $row['id'] . "' title='View Details'>";
                                        echo "<i class='fa fa-eye'></i></button> ";
                                        echo "<button type='button' class='btn btn-warning btn-sm edit-record' data-id='" . $row['id'] . "' title='Edit Record'>";
                                        echo "<i class='fa fa-edit'></i></button>";
                                        echo "</td>";
                                        echo "</tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='8' style='text-align: center; padding: 40px; color: #999;'>";
                                    echo "<i class='fa fa-inbox' style='font-size: 30px; margin-bottom: 10px;'></i><br/>";
                                    echo "No payroll records found</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- View Record Modal -->
<div class="modal fade" id="viewRecordModal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #1e8f4a 0%, #1a7a40 100%); color: white; border-bottom: 3px solid #1e8f4a;">
                <button type="button" class="close" data-dismiss="modal" style="color: white; opacity: 0.8;">&times;</button>
                <h4 class="modal-title">
                    <i class="fa fa-file-text"></i> Payroll Record Details
                </h4>
            </div>
            <div class="modal-body" id="recordDetails" style="max-height: 600px; overflow-y: auto;">
                <!-- Content will be loaded dynamically -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-info"><i class="fa fa-download"></i> Download</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Initialize DataTable
    $('#payrollRecords').DataTable({
        "order": [[1, "desc"]],
        "responsive": true,
        "pageLength": 15,
        "dom": '<"top"lf>rt<"bottom"ip>',
        "language": {
            "search": "🔍 Search Records:",
            "lengthMenu": "Show _MENU_ records",
            "info": "Showing _START_ to _END_ of _TOTAL_ records"
        }
    });

    // View Record Modal Handler
    $('.view-record').on('click', function() {
        var recordId = $(this).data('id');
        
        $.ajax({
            url: 'get_payroll_details.php',
            type: 'POST',
            data: { payroll_id: recordId },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    var data = response.data;
                    
                    // Safe getter function
                    var get = function(obj, path, def) {
                        var keys = path.split('.');
                        var result = obj;
                        for (var i = 0; i < keys.length; i++) {
                            result = result[keys[i]] || {};
                        }
                        return result || def || '₱0.00';
                    };
                    
                    var html = `
                        <div class="payroll-details">
                            <!-- EMPLOYEE INFORMATION SECTION -->
                            <div class="detail-header">👤 Employee Information</div>
                            <div class="detail-row">
                                <strong>Employee Name:</strong>
                                <span>${get(data, 'employee.name', 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <strong>Employee ID:</strong>
                                <span>${get(data, 'employee.id', 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <strong>Department:</strong>
                                <span>${get(data, 'employee.department', 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <strong>Position:</strong>
                                <span>${get(data, 'employee.position', 'N/A')}</span>
                            </div>
                            
                            <div class="detail-divider"></div>
                            
                            <!-- PAYROLL PERIOD SECTION -->
                            <div class="detail-header">📅 Pay Period</div>
                            <div class="detail-row">
                                <strong>Pay Date:</strong>
                                <span>${get(data, 'period.pay_date', 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <strong>Hours Worked:</strong>
                                <span>${get(data, 'earnings.hours_worked', '0')} hours</span>
                            </div>
                            <div class="detail-row">
                                <strong>Days Worked:</strong>
                                <span>${(parseFloat(get(data, 'earnings.hours_worked', '0')) / 8).toFixed(2)} days</span>
                            </div>
                            
                            <div class="detail-divider"></div>
                            
                            <!-- EARNINGS SECTION -->
                            <div class="detail-header">💰 Earnings</div>
                            <div class="detail-row">
                                <strong>Basic Pay:</strong>
                                <span style="color: #1e8f4a; font-weight: bold;">₱${parseFloat(get(data, 'earnings.basic_pay', '0')).toFixed(2)}</span>
                            </div>
                            <div class="detail-row">
                                <strong>Overtime Hours:</strong>
                                <span>${get(data, 'earnings.overtime_hours', '0')} hours</span>
                            </div>
                            <div class="detail-row">
                                <strong>Gross Pay:</strong>
                                <span style="color: #1e8f4a; font-weight: bold;">₱${parseFloat(get(data, 'earnings.gross_pay', '0')).toFixed(2)}</span>
                            </div>
                            
                            <div class="detail-divider"></div>
                            
                            <!-- DEDUCTIONS SECTION -->
                            <div class="detail-header">📉 Deductions</div>
                            <div class="detail-row">
                                <strong>SSS (4%):</strong>
                                <span>₱${parseFloat(get(data, 'deductions.sss', '0')).toFixed(2)}</span>
                            </div>
                            <div class="detail-row">
                                <strong>PhilHealth (2.5%):</strong>
                                <span>₱${parseFloat(get(data, 'deductions.philhealth', '0')).toFixed(2)}</span>
                            </div>
                            <div class="detail-row">
                                <strong>Pag-IBIG (1%):</strong>
                                <span>₱${parseFloat(get(data, 'deductions.pagibig', '0')).toFixed(2)}</span>
                            </div>
                            <div class="detail-row">
                                <strong>Tardiness Deduction:</strong>
                                <span>₱${parseFloat(get(data, 'deductions.tardiness', '0')).toFixed(2)}</span>
                            </div>
                            <div class="detail-row">
                                <strong>Other Deductions:</strong>
                                <span>₱${parseFloat(get(data, 'deductions.other', '0')).toFixed(2)}</span>
                            </div>
                            <div class="detail-row" style="background-color: #f9f9f9; padding: 12px; border-radius: 3px; margin: 10px 0;">
                                <strong style="font-size: 15px;">Total Deductions:</strong>
                                <span style="font-size: 15px; color: #dc3545; font-weight: bold;">₱${parseFloat(get(data, 'deductions.total', '0')).toFixed(2)}</span>
                            </div>
                            
                            <div class="detail-divider"></div>
                            
                            <!-- NET PAY SECTION -->
                            <div class="detail-row" style="background: linear-gradient(135deg, #f0f9f6 0%, #e8f7f2 100%); padding: 15px; border-radius: 5px; margin: 15px 0; border: 2px solid #1e8f4a;">
                                <strong style="font-size: 16px;">💵 NET PAY:</strong>
                                <span style="font-size: 18px; color: #1e8f4a; font-weight: bold;">₱${parseFloat(data.net_pay || '0').toFixed(2)}</span>
                            </div>
                            
                            <div class="detail-divider"></div>
                            
                            <!-- STATUS & REMARKS SECTION -->
                            <div class="detail-header">📝 Status & Notes</div>
                            <div class="detail-row">
                                <strong>Status:</strong>
                                <span class="badge badge-${(data.status || 'pending') === 'approved' ? 'success' : (data.status || 'pending') === 'rejected' ? 'danger' : 'warning'}">
                                    ${(data.status || 'PENDING').toUpperCase()}
                                </span>
                            </div>
                            <div class="detail-row">
                                <strong>Remarks:</strong>
                                <span>${data.remarks || 'No remarks'}</span>
                            </div>
                            <div class="detail-row">
                                <strong>Created:</strong>
                                <span><small>${get(data, 'period.created_at', 'N/A')}</small></span>
                            </div>
                            <div class="detail-row">
                                <strong>Last Updated:</strong>
                                <span><small>${get(data, 'period.updated_at', 'N/A')}</small></span>
                            </div>
                        </div>
                    `;
                    $('#recordDetails').html(html);
                    $('#viewRecordModal').modal('show');
                } else {
                    alert('Error loading record details: ' + (response.message || 'Unknown error'));
                }
            },
            error: function(xhr, status, error) {
                alert('Error loading record details: ' + error);
            }
        });
    });
});
</script>

<?php include '../includes/footer.php'; ?>
