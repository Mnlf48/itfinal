// =====================================================
// E-CORPORATION IT TICKETING SYSTEM - MAIN JAVASCRIPT
// =====================================================

// Toggle password visibility
function togglePassword(inputId) {
    const input = document.getElementById(inputId);
    const icon = input.nextElementSibling.querySelector('i');
    
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}

// Show alert messages
function showAlert(type, message) {
    const alertContainer = document.getElementById('alertContainer');
    
    const alert = document.createElement('div');
    alert.className = `alert alert-${type}`;
    
    let icon = '';
    switch(type) {
        case 'success':
            icon = '<i class="fas fa-check-circle"></i>';
            break;
        case 'error':
            icon = '<i class="fas fa-exclamation-circle"></i>';
            break;
        case 'info':
            icon = '<i class="fas fa-info-circle"></i>';
            break;
    }
    
    alert.innerHTML = `
        ${icon}
        <span>${message}</span>
    `;
    
    alertContainer.appendChild(alert);
    
    // Auto remove after 5 seconds
    setTimeout(() => {
        alert.style.animation = 'slideOut 0.3s ease';
        setTimeout(() => {
            alert.remove();
        }, 300);
    }, 5000);
}

// Prevent multiple form submissions
let isSubmitting = false;

document.addEventListener('DOMContentLoaded', function() {
    // Form validation for login
    const loginForm = document.getElementById('loginFormElement');
    
    if (loginForm) {
        loginForm.addEventListener('submit', function(e) {
            if (isSubmitting) {
                e.preventDefault();
                return false;
            }
            
            const username = document.getElementById('login_username').value.trim();
            const password = document.getElementById('login_password').value;
            
            if (!username || !password) {
                e.preventDefault();
                showAlert('error', 'Please fill in all fields!');
                return false;
            }
            
            isSubmitting = true;
            
            // Re-enable after 3 seconds
            setTimeout(() => {
                isSubmitting = false;
            }, 3000);
        });
    }
    
    // Check for URL parameters for alerts
    const urlParams = new URLSearchParams(window.location.search);
    const error = urlParams.get('error');
    const success = urlParams.get('success');
    
    if (error) {
        let errorMessage = 'An error occurred';
        
        switch(error) {
            case 'invalid':
                errorMessage = 'Invalid username or password!';
                break;
            case 'empty':
                errorMessage = 'Please fill in all fields!';
                break;
            case 'inactive':
                errorMessage = 'Your account is inactive. Please contact administrator.';
                break;
            case 'logout':
                errorMessage = 'You have been logged out.';
                break;
        }
        
        showAlert('error', errorMessage);
    }
    
    if (success) {
        let successMessage = 'Success!';
        
        switch(success) {
            case 'logout':
                successMessage = 'You have been logged out successfully.';
                break;
        }
        
        showAlert('success', successMessage);
    }
});