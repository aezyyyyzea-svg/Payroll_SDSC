// Sweet Alert Notification System

// Success notification
function showSuccess(message, options = {}) {
    return Swal.fire({
        title: options.title || 'Success!',
        text: message,
        icon: 'success',
        confirmButtonText: options.confirmButtonText || 'OK',
        confirmButtonColor: '#2e7d32',
        ...options
    });
}

// Error notification
function showError(message, options = {}) {
    return Swal.fire({
        title: options.title || 'Error!',
        text: message,
        icon: 'error',
        confirmButtonText: options.confirmButtonText || 'OK',
        confirmButtonColor: '#dc3545',
        ...options
    });
}

// Confirmation dialog
function showConfirm(message, options = {}) {
    return Swal.fire({
        title: options.title || 'Are you sure?',
        text: message,
        icon: options.icon || 'warning',
        showCancelButton: true,
        confirmButtonText: options.confirmButtonText || 'Yes',
        cancelButtonText: options.cancelButtonText || 'No',
        confirmButtonColor: '#2e7d32',
        cancelButtonColor: '#dc3545',
        reverseButtons: true,
        ...options
    });
}

// Loading state
function showLoading(message = 'Processing...') {
    return Swal.fire({
        title: message,
        allowOutsideClick: false,
        allowEscapeKey: false,
        allowEnterKey: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });
}

// Add Employee/Department Success
function showAddSuccess(itemType, options = {}) {
    return showSuccess(
        `${itemType} has been added successfully!`,
        {
            title: 'Added Successfully!',
            ...options
        }
    );
}

// Edit/Update Success
function showUpdateSuccess(itemType, options = {}) {
    return showSuccess(
        `${itemType} has been updated successfully!`,
        {
            title: 'Updated Successfully!',
            ...options
        }
    );
}

// Delete Confirmation
function showDeleteConfirm(itemType, options = {}) {
    return showConfirm(
        `Are you sure you want to delete this ${itemType}? This action cannot be undone.`,
        {
            title: 'Confirm Deletion',
            icon: 'warning',
            confirmButtonText: 'Yes, delete it!',
            cancelButtonText: 'No, keep it',
            ...options
        }
    );
}

// Delete Success
function showDeleteSuccess(itemType, options = {}) {
    return showSuccess(
        `${itemType} has been deleted successfully!`,
        {
            title: 'Deleted Successfully!',
            ...options
        }
    );
}

// Export Confirmation
function showExportConfirm(exportType, options = {}) {
    return showConfirm(
        `Do you want to export the data as ${exportType}?`,
        {
            title: 'Confirm Export',
            icon: 'question',
            confirmButtonText: `Yes, export as ${exportType}`,
            cancelButtonText: 'Cancel',
            ...options
        }
    );
}

// Export Success
function showExportSuccess(exportType, options = {}) {
    return showSuccess(
        `Data has been exported as ${exportType} successfully!`,
        {
            title: 'Export Successful!',
            ...options
        }
    );
}

// Form Validation Error
function showValidationError(message, options = {}) {
    return showError(
        message,
        {
            title: 'Validation Error',
            ...options
        }
    );
}

// General Action Success
function showActionSuccess(action, itemType, options = {}) {
    return showSuccess(
        `${itemType} has been ${action} successfully!`,
        {
            title: `${action.charAt(0).toUpperCase() + action.slice(1)} Successful!`,
            ...options
        }
    );
}

// Toast Notification
function showToast(message, options = {}) {
    const Toast = Swal.mixin({
        toast: true,
        position: options.position || 'top-end',
        showConfirmButton: false,
        timer: options.timer || 3000,
        timerProgressBar: true,
        didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer);
            toast.addEventListener('mouseleave', Swal.resumeTimer);
        }
    });

    return Toast.fire({
        icon: options.icon || 'success',
        title: message,
        ...options
    });
}