    // Searchable dropdown functionality
    const deptSearch = document.getElementById('dept_search');
    const deptDropdown = document.getElementById('dept_dropdown');
    const deptItems = deptDropdown.querySelectorAll('.dropdown-item');
    
    const empSearch = document.getElementById('emp_search');
    const empDropdown = document.getElementById('emp_dropdown');
    const empItems = empDropdown.querySelectorAll('.dropdown-item');
    
    const empIdInput = document.getElementById('emp_id');
    const empPositionInput = document.getElementById('emp_position');
    const basicPayInput = document.getElementById('basic_pay');
    const employeeDetails = document.getElementById('employee_details');
    
    // Department search
    deptSearch.addEventListener('focus', function() {
        deptDropdown.style.display = 'block';
    });
    
    deptSearch.addEventListener('input', function(e) {
        const searchText = e.target.value.toLowerCase();
        deptItems.forEach(item => {
            if (item.textContent.toLowerCase().includes(searchText) || searchText === '') {
                item.style.display = 'block';
            } else {
                item.style.display = 'none';
            }
        });
    });
    
    deptItems.forEach(item => {
        item.addEventListener('click', function() {
            deptSearch.value = this.dataset.dept;
            deptDropdown.style.display = 'none';
            
            // Filter employees by department
            empItems.forEach(empItem => {
                if (empItem.dataset.dept === this.dataset.dept || this.dataset.dept === '') {
                    empItem.style.display = 'block';
                } else {
                    empItem.style.display = 'none';
                }
            });
        });
    });
    
    // Employee search
    empSearch.addEventListener('focus', function() {
        empDropdown.style.display = 'block';
    });
    
    empSearch.addEventListener('input', function(e) {
        const searchText = e.target.value.toLowerCase();
        empItems.forEach(item => {
            if (item.textContent.toLowerCase().includes(searchText) || searchText === '') {
                item.style.display = 'block';
            } else {
                item.style.display = 'none';
            }
        });
    });
    
    empItems.forEach(item => {
        item.addEventListener('click', function() {
            const empName = this.textContent.split('(')[0].trim();
            empSearch.value = empName;
            empIdInput.value = this.dataset.id;
            empPositionInput.value = this.dataset.position;
            basicPayInput.value = this.dataset.salary;
            empDropdown.style.display = 'none';
            employeeDetails.style.display = 'block';
            
            // Check if employee is inactive
            if (this.dataset.status === 'inactive') {
                showInactiveNotification(empName);
            }
        });
    });
    
    // Close dropdowns when clicking outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.search-container') && !e.target.closest('.dropdown-menu')) {
            deptDropdown.style.display = 'none';
            empDropdown.style.display = 'none';
        }
    });
    
    // Notification modal functionality
    function showInactiveNotification(employeeName) {
        const modal = document.getElementById('inactiveNotificationModal');
        const modalMessage = document.getElementById('inactiveNotificationMessage');
        modalMessage.textContent = `⚠️ Employee "${employeeName}" is currently marked as INACTIVE. Please verify before processing payroll.`;
        modal.style.display = 'flex';
    }
    
    const closeNotificationBtn = document.querySelector('[data-close-notification]');
    if (closeNotificationBtn) {
        closeNotificationBtn.addEventListener('click', function() {
            document.getElementById('inactiveNotificationModal').style.display = 'none';
        });
    }
    
    // Close modal when clicking outside
    const notificationModal = document.getElementById('inactiveNotificationModal');
    if (notificationModal) {
        notificationModal.addEventListener('click', function(e) {
            if (e.target === this) {
                this.style.display = 'none';
            }
        });
    }
