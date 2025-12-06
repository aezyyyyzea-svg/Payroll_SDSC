document.addEventListener('DOMContentLoaded', function() {
    // Add save button next to net pay if it doesn't exist
    const netPayInput = document.getElementById('net_pay_total');
    const form = document.getElementById('payrollForm');
    
    if (netPayInput && !document.getElementById('savePayrollBtn') && form) {
        // Create button wrapper div
        const buttonWrapper = document.createElement('div');
        buttonWrapper.className = 'd-flex justify-content-end mt-4';
        buttonWrapper.style.marginTop = '2rem';

        // Create save button
        const saveBtn = document.createElement('button');
        saveBtn.id = 'savePayrollBtn';
        saveBtn.className = 'btn btn-success';
        saveBtn.type = 'button';
        saveBtn.innerHTML = '<i class="fas fa-save"></i> Save Payroll';
        saveBtn.style.cssText = 'background:#2e7d32; color:white; padding:12px 24px; border:none; border-radius:4px; cursor:pointer; font-weight:600; display:flex; align-items:center; gap:8px; transition:all 0.2s ease;';

        // Add hover effect
        saveBtn.onmouseover = function() {
            this.style.backgroundColor = '#1b5e20';
            this.style.transform = 'translateY(-1px)';
            this.style.boxShadow = '0 4px 8px rgba(0,0,0,0.1)';
        };
        saveBtn.onmouseout = function() {
            this.style.backgroundColor = '#2e7d32';
            this.style.transform = 'none';
            this.style.boxShadow = 'none';
        };
        
        // Add button to wrapper
        buttonWrapper.appendChild(saveBtn);
        
        // Add wrapper to form
        form.appendChild(buttonWrapper);

        // Add click handler
        saveBtn.addEventListener('click', function() {
            // Get required fields
            const empSelect = document.getElementById('emp_select');
            const workHours = document.getElementById('work_hours');

            // Validate required fields
            if (!empSelect || !empSelect.value) {
                alert('Please select an employee');
                empSelect?.focus();
                return;
            }

            if (!workHours || !workHours.value || parseFloat(workHours.value) <= 0) {
                alert('Please enter valid work hours');
                workHours?.focus();
                return;
            }

            // Show loading state
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';

            // Create FormData from form
            const formData = new FormData(form);
            
            // Helper to clean number values
            const cleanNumber = (value) => {
                if (!value) return '0';
                return value.toString().replace(/[₱,]/g, '').trim();
            };

            // All fields to be included
            const fields = {
                // Control field for backend
                'add_payroll': '1',
                // Main fields
                'emp_select': document.getElementById('emp_select')?.value || '',
                'basic_pay': cleanNumber(document.getElementById('basic_pay_input')?.value),
                'gross_pay': cleanNumber(document.getElementById('gross_pay_input')?.value),
                'final_net_pay': cleanNumber(document.getElementById('net_pay_input')?.value),
                'work_hours': cleanNumber(document.getElementById('work_hours_input')?.value),
                'overtime_hours': cleanNumber(document.getElementById('overtime_hours_input')?.value),
                'absent_hours': cleanNumber(document.getElementById('absent_hours_input')?.value),
                'late_minutes': cleanNumber(document.getElementById('late_minutes_input')?.value),
                'pay_date': document.getElementById('pay_date')?.value || new Date().toISOString().split('T')[0],

                // Time-related fields
                'overtime_hours': cleanNumber(document.getElementById('overtime_hours')?.value),
                'absent_hours': cleanNumber(document.getElementById('absent_hours')?.value),
                'late_minutes': cleanNumber(document.getElementById('late_minutes')?.value),

                // Payment fields
                'gross_pay': cleanNumber(document.getElementById('gross_pay_total')?.value),
                'final_net_pay': cleanNumber(document.getElementById('net_pay_total')?.value),

                // Deductions
                'sss': cleanNumber(document.getElementById('sss')?.value),
                'philhealth': cleanNumber(document.getElementById('philhealth')?.value),
                'pagibig': cleanNumber(document.getElementById('pagibig')?.value),
                'tax': cleanNumber(document.getElementById('tax')?.value),
                'total_deductions': cleanNumber(document.getElementById('total_deductions')?.value)
            };

            // Add all fields to FormData
            for (const [key, value] of Object.entries(fields)) {
                formData.append(key, value);
            }

            // Add additional computed fields
            formData.append('work_days', (parseFloat(fields.work_hours) / 8).toFixed(2));

            // Submit form
            fetch('save_payroll.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('HTTP error! status: ' + response.status);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Show success message
                    const successMsg = document.createElement('div');
                    successMsg.className = 'alert alert-success';
                    successMsg.style.cssText = 'position:fixed; top:20px; right:20px; z-index:9999; padding:1rem; background:#28a745; color:white; border-radius:4px; box-shadow:0 4px 8px rgba(0,0,0,0.1); display:flex; align-items:center; gap:8px;';
                    successMsg.innerHTML = 
                        '<i class="fas fa-check-circle" style="font-size:1.2rem;"></i>' +
                        '<div>' +
                            '<div style="font-weight:600;">' + data.message + '</div>' +
                            '<div style="font-size:0.9rem;opacity:0.9;">Redirecting to records page...</div>' +
                        '</div>';
                    document.body.appendChild(successMsg);

                    // Update success message container
                    const successMessageContainer = document.getElementById('successMessage');
                    if (successMessageContainer) {
                        successMessageContainer.style.display = 'block';
                        const viewRecordBtn = document.getElementById('viewRecordBtn');
                        const viewReportBtn = document.getElementById('viewReportBtn');
                        if (viewRecordBtn && data.record_url) viewRecordBtn.href = data.record_url;
                        if (viewReportBtn && data.report_url) viewReportBtn.href = data.report_url;
                    }

                    // Redirect after delay
                    setTimeout(() => {
                        window.location.href = data.report_url || 'reports.php';
                    }, 2000);
                } else {
                    // Show error message
                    const errorMsg = document.getElementById('errorMessage');
                    const errorText = document.getElementById('errorText');
                    if (errorMsg && errorText) {
                        errorText.textContent = data.message || 'Error saving payroll';
                        errorMsg.style.display = 'block';
                        setTimeout(() => errorMsg.style.display = 'none', 5000);
                    } else {
                        alert(data.message || 'Error saving payroll');
                    }
                    // Reset button
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = '<i class="fas fa-save"></i> Save Payroll';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                // Show error message
                const errorMsg = document.getElementById('errorMessage');
                const errorText = document.getElementById('errorText');
                if (errorMsg && errorText) {
                    errorText.textContent = 'Error occurred while saving payroll';
                    errorMsg.style.display = 'block';
                    setTimeout(() => errorMsg.style.display = 'none', 5000);
                } else {
                    alert('Error occurred while saving payroll');
                }
                // Reset button
                saveBtn.disabled = false;
                saveBtn.innerHTML = '<i class="fas fa-save"></i> Save Payroll';
            });
        });
    } else {
        console.warn('Could not find required elements:', {
            netPayInput: !!netPayInput,
            form: !!form,
            saveBtn: !!document.getElementById('savePayrollBtn')
        });
    }
});