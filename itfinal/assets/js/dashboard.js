// =====================================================
// E-CORPORATION IT TICKETING SYSTEM - ENHANCED DASHBOARD JAVASCRIPT
// With Auto-Refresh Notifications and Banner Display
// =====================================================

// Toggle Sidebar (Mobile)
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    sidebar.classList.toggle('active');
}

// Close sidebar when clicking outside (Mobile)
document.addEventListener('click', function(e) {
    const sidebar = document.getElementById('sidebar');
    const toggleBtn = document.querySelector('.sidebar-toggle');
    
    if (window.innerWidth <= 768) {
        if (sidebar && toggleBtn && !sidebar.contains(e.target) && !toggleBtn.contains(e.target)) {
            sidebar.classList.remove('active');
        }
    }
});

// Show alert messages
function showAlert(type, message, duration = 5000) {
    const alertContainer = document.createElement('div');
    alertContainer.className = 'alert-container';
    alertContainer.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 9999;
        max-width: 400px;
    `;
    
    const alert = document.createElement('div');
    alert.className = `alert alert-${type}`;
    alert.style.cssText = `
        padding: 16px 20px;
        border-radius: 8px;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 12px;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        animation: slideIn 0.3s ease;
    `;
    
    let icon = '';
    let bgColor = '';
    let textColor = '';
    let borderColor = '';
    
    switch(type) {
        case 'success':
            icon = '<i class="fas fa-check-circle"></i>';
            bgColor = '#D1FAE5';
            textColor = '#065F46';
            borderColor = '#10B981';
            break;
        case 'error':
            icon = '<i class="fas fa-exclamation-circle"></i>';
            bgColor = '#FEE2E2';
            textColor = '#991B1B';
            borderColor = '#EF4444';
            break;
        case 'warning':
            icon = '<i class="fas fa-exclamation-triangle"></i>';
            bgColor = '#FEF3C7';
            textColor = '#92400E';
            borderColor = '#F59E0B';
            break;
        case 'info':
            icon = '<i class="fas fa-info-circle"></i>';
            bgColor = '#DBEAFE';
            textColor = '#1E40AF';
            borderColor = '#3B82F6';
            break;
    }
    
    alert.style.background = bgColor;
    alert.style.color = textColor;
    alert.style.borderLeft = `4px solid ${borderColor}`;
    
    alert.innerHTML = `
        ${icon}
        <span>${message}</span>
    `;
    
    alertContainer.appendChild(alert);
    document.body.appendChild(alertContainer);
    
    // Auto remove after duration
    setTimeout(() => {
        alert.style.animation = 'slideOut 0.3s ease';
        setTimeout(() => {
            alertContainer.remove();
        }, 300);
    }, duration);
}

// Add CSS animations
const style = document.createElement('style');
style.textContent = `
    @keyframes slideIn {
        from {
            transform: translateX(100%);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
    
    @keyframes slideOut {
        from {
            transform: translateX(0);
            opacity: 1;
        }
        to {
            transform: translateX(100%);
            opacity: 0;
        }
    }
    
    @keyframes pulse {
        0%, 100% {
            transform: scale(1);
        }
        50% {
            transform: scale(1.1);
        }
    }
    
    @keyframes slideDown {
        from {
            transform: translateY(-100%);
            opacity: 0;
        }
        to {
            transform: translateY(0);
            opacity: 1;
        }
    }
    
    /* Notification Banner Styles */
    .notification-banner {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 15px 20px;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        z-index: 10000;
        animation: slideDown 0.3s ease;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 15px;
    }
    
    .notification-banner-content {
        display: flex;
        align-items: center;
        gap: 12px;
        flex: 1;
    }
    
    .notification-banner-icon {
        font-size: 24px;
        animation: pulse 2s infinite;
    }
    
    .notification-banner-text {
        flex: 1;
    }
    
    .notification-banner-title {
        font-size: 16px;
        font-weight: 600;
        margin-bottom: 3px;
    }
    
    .notification-banner-message {
        font-size: 14px;
        opacity: 0.9;
    }
    
    .notification-banner-actions {
        display: flex;
        gap: 10px;
    }
    
    .notification-banner-btn {
        padding: 8px 16px;
        border-radius: 6px;
        border: none;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
    }
    
    .notification-banner-btn-primary {
        background: white;
        color: #667eea;
    }
    
    .notification-banner-btn-primary:hover {
        background: #f3f4f6;
    }
    
    .notification-banner-btn-close {
        background: rgba(255, 255, 255, 0.2);
        color: white;
        padding: 8px 12px;
    }
    
    .notification-banner-btn-close:hover {
        background: rgba(255, 255, 255, 0.3);
    }
    
    /* Notification Dropdown Styles */
    .notification-dropdown {
        position: absolute;
        top: 100%;
        right: 0;
        margin-top: 10px;
        width: 380px;
        max-height: 500px;
        overflow-y: auto;
        background: white;
        border-radius: 12px;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
        z-index: 1000;
        display: none;
        animation: slideDown 0.3s ease;
    }
    
    .notification-dropdown-header {
        padding: 15px 20px;
        border-bottom: 1px solid #e5e7eb;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    
    .notification-dropdown-title {
        font-size: 16px;
        font-weight: 600;
        color: #111827;
    }
    
    .notification-dropdown-clear {
        font-size: 13px;
        color: #6b7280;
        cursor: pointer;
        transition: color 0.3s ease;
    }
    
    .notification-dropdown-clear:hover {
        color: #DC2626;
    }
    
    .notification-dropdown-item {
        padding: 15px 20px;
        border-bottom: 1px solid #f3f4f6;
        cursor: pointer;
        transition: background 0.3s ease;
    }
    
    .notification-dropdown-item:hover {
        background: #f9fafb;
    }
    
    .notification-dropdown-item-header {
        display: flex;
        justify-content: space-between;
        align-items: start;
        margin-bottom: 5px;
    }
    
    .notification-dropdown-item-title {
        font-size: 14px;
        font-weight: 600;
        color: #111827;
    }
    
    .notification-dropdown-item-time {
        font-size: 12px;
        color: #9ca3af;
    }
    
    .notification-dropdown-item-message {
        font-size: 13px;
        color: #6b7280;
        line-height: 1.5;
    }
    
    .notification-dropdown-empty {
        padding: 40px 20px;
        text-align: center;
        color: #9ca3af;
    }
    
    .notification-dropdown-empty i {
        font-size: 48px;
        margin-bottom: 10px;
        opacity: 0.5;
    }
    
    @media (max-width: 768px) {
        .notification-banner {
            flex-direction: column;
            align-items: stretch;
        }
        
        .notification-banner-actions {
            flex-direction: column;
        }
        
        .notification-dropdown {
            width: 320px;
        }
    }
`;
document.head.appendChild(style);

// =====================================================
// NOTIFICATION SYSTEM
// =====================================================

let lastNotificationCheck = 0;
let notificationCheckInterval = null;
let shownNotifications = new Set();

// Initialize notification system
function initNotificationSystem() {
    // Check notifications immediately
    refreshNotifications();
    
    // Set up auto-refresh every 30 seconds
    notificationCheckInterval = setInterval(refreshNotifications, 30000);
    
    // Set up notification bell click handler
    setupNotificationDropdown();
}

// Refresh notifications
function refreshNotifications() {
    fetch('../ajax/get_notifications.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                updateNotificationBadges(data.unread_count);
                handleNewNotifications(data.notifications);
                updateExtraData(data.extra_data, data.role_id);
            }
        })
        .catch(error => console.error('Error refreshing notifications:', error));
}

// Update notification badges
function updateNotificationBadges(count) {
    const badges = document.querySelectorAll('.notification-badge, .badge');
    badges.forEach(badge => {
        if (badge.closest('.menu-item[href*="notifications"]') || badge.closest('.btn-icon[href*="notifications"]')) {
            if (count > 0) {
                badge.textContent = count;
                badge.style.display = 'flex';
            } else {
                badge.style.display = 'none';
            }
        }
    });
}

// Handle new notifications
function handleNewNotifications(notifications) {
    notifications.forEach(notification => {
        const notifKey = `${notification.id}-${notification.created_at}`;
        
        // Check if this notification is new (not shown before)
        if (!shownNotifications.has(notifKey)) {
            shownNotifications.add(notifKey);
            
            // Show banner for new notification
            showNotificationBanner(notification);
            
            // Play notification sound (optional)
            playNotificationSound();
        }
    });
    
    // Clean up old notification keys (keep last 50)
    if (shownNotifications.size > 50) {
        const array = Array.from(shownNotifications);
        shownNotifications = new Set(array.slice(-50));
    }
}

// Show notification banner
function showNotificationBanner(notification) {
    // Remove existing banner if any
    const existingBanner = document.querySelector('.notification-banner');
    if (existingBanner) {
        existingBanner.remove();
    }
    
    // Create banner
    const banner = document.createElement('div');
    banner.className = 'notification-banner';
    
    // Get icon based on notification type
    let icon = '<i class="fas fa-bell"></i>';
    switch(notification.type.toLowerCase()) {
        case 'new_ticket':
            icon = '<i class="fas fa-ticket-alt"></i>';
            break;
        case 'assignment':
            icon = '<i class="fas fa-user-check"></i>';
            break;
        case 'comment':
            icon = '<i class="fas fa-comment"></i>';
            break;
        case 'status':
            icon = '<i class="fas fa-sync-alt"></i>';
            break;
        case 'resolution':
            icon = '<i class="fas fa-check-circle"></i>';
            break;
        case 'reopen':
            icon = '<i class="fas fa-redo"></i>';
            break;
        case 'reassignment':
            icon = '<i class="fas fa-exchange-alt"></i>';
            break;
    }
    
    banner.innerHTML = `
        <div class="notification-banner-content">
            <div class="notification-banner-icon">${icon}</div>
            <div class="notification-banner-text">
                <div class="notification-banner-title">${escapeHtml(notification.title)}</div>
                <div class="notification-banner-message">${escapeHtml(notification.message)}</div>
            </div>
        </div>
        <div class="notification-banner-actions">
            ${notification.ticket_id ? `
                <button class="notification-banner-btn notification-banner-btn-primary" onclick="viewNotificationTicket(${notification.ticket_id})">
                    <i class="fas fa-eye"></i> View Ticket
                </button>
            ` : ''}
            <button class="notification-banner-btn notification-banner-btn-close" onclick="closeBanner(this)">
                <i class="fas fa-times"></i>
            </button>
        </div>
    `;
    
    document.body.appendChild(banner);
    
    // Auto-hide after 10 seconds
    setTimeout(() => {
        if (banner.parentElement) {
            banner.style.animation = 'slideOut 0.3s ease';
            setTimeout(() => banner.remove(), 300);
        }
    }, 10000);
}

// Close notification banner
function closeBanner(button) {
    const banner = button.closest('.notification-banner');
    if (banner) {
        banner.style.animation = 'slideOut 0.3s ease';
        setTimeout(() => banner.remove(), 300);
    }
}

// View notification ticket
function viewNotificationTicket(ticketId) {
    const currentPath = window.location.pathname;
    let viewPath = 'view_ticket.php';
    
    if (currentPath.includes('/admin/')) {
        viewPath = 'view_ticket.php';
    } else if (currentPath.includes('/technician/')) {
        viewPath = 'view_ticket.php';
    } else if (currentPath.includes('/employee/')) {
        viewPath = 'view_ticket.php';
    }
    
    window.location.href = `${viewPath}?id=${ticketId}`;
}

// Update extra data (role-specific counts)
function updateExtraData(extraData, roleId) {
    if (roleId == 1) { // Admin
        // Update reopened tickets badge
        const reopenedBadges = document.querySelectorAll('.menu-item[href*="tickets"] .badge');
        const totalBadge = extraData.reopened_tickets + extraData.reassignment_requests;
        reopenedBadges.forEach(badge => {
            if (totalBadge > 0) {
                badge.textContent = totalBadge;
                badge.style.display = 'flex';
            } else {
                badge.style.display = 'none';
            }
        });
    } else if (roleId == 2) { // Technician
        // Update unassigned tickets badge
        const unassignedBadges = document.querySelectorAll('.menu-item[href*="unassigned"] .badge');
        unassignedBadges.forEach(badge => {
            if (extraData.unassigned_tickets > 0) {
                badge.textContent = extraData.unassigned_tickets;
                badge.style.display = 'flex';
            } else {
                badge.style.display = 'none';
            }
        });
    }
}

// Setup notification dropdown
function setupNotificationDropdown() {
    const notificationBells = document.querySelectorAll('.btn-icon[href*="notifications"]');
    
    notificationBells.forEach(bell => {
        bell.addEventListener('click', function(e) {
            e.preventDefault();
            toggleNotificationDropdown(this);
        });
    });
}

// Toggle notification dropdown
function toggleNotificationDropdown(element) {
    let dropdown = document.querySelector('.notification-dropdown');
    
    if (dropdown) {
        dropdown.remove();
        return;
    }
    
    dropdown = document.createElement('div');
    dropdown.className = 'notification-dropdown';
    
    // Position relative to bell icon
    const rect = element.getBoundingClientRect();
    dropdown.style.position = 'fixed';
    dropdown.style.top = (rect.bottom + 10) + 'px';
    dropdown.style.right = (window.innerWidth - rect.right) + 'px';
    
    // Fetch and display notifications
    fetch('../ajax/get_notifications.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                let html = `
                    <div class="notification-dropdown-header">
                        <div class="notification-dropdown-title">
                            <i class="fas fa-bell"></i> Notifications
                        </div>
                        <a href="notifications.php" class="notification-dropdown-clear">
                            View All
                        </a>
                    </div>
                `;
                
                if (data.notifications && data.notifications.length > 0) {
                    data.notifications.forEach(notif => {
                        html += `
                            <div class="notification-dropdown-item" onclick="viewNotificationTicket(${notif.ticket_id})">
                                <div class="notification-dropdown-item-header">
                                    <div class="notification-dropdown-item-title">${escapeHtml(notif.title)}</div>
                                    <div class="notification-dropdown-item-time">${notif.time_ago}</div>
                                </div>
                                <div class="notification-dropdown-item-message">${escapeHtml(notif.message)}</div>
                            </div>
                        `;
                    });
                } else {
                    html += `
                        <div class="notification-dropdown-empty">
                            <i class="fas fa-bell-slash"></i>
                            <div>No new notifications</div>
                        </div>
                    `;
                }
                
                dropdown.innerHTML = html;
                dropdown.style.display = 'block';
            }
        })
        .catch(error => {
            dropdown.innerHTML = `
                <div class="notification-dropdown-empty">
                    <i class="fas fa-exclamation-circle"></i>
                    <div>Failed to load notifications</div>
                </div>
            `;
            dropdown.style.display = 'block';
        });
    
    document.body.appendChild(dropdown);
    
    // Close dropdown when clicking outside
    setTimeout(() => {
        document.addEventListener('click', closeDropdownOnClickOutside);
    }, 100);
}

// Close dropdown on click outside
function closeDropdownOnClickOutside(e) {
    const dropdown = document.querySelector('.notification-dropdown');
    const bell = e.target.closest('.btn-icon[href*="notifications"]');
    
    if (dropdown && !dropdown.contains(e.target) && !bell) {
        dropdown.remove();
        document.removeEventListener('click', closeDropdownOnClickOutside);
    }
}

// Play notification sound
function playNotificationSound() {
    // Create a subtle notification sound using Web Audio API
    try {
        const audioContext = new (window.AudioContext || window.webkitAudioContext)();
        const oscillator = audioContext.createOscillator();
        const gainNode = audioContext.createGain();
        
        oscillator.connect(gainNode);
        gainNode.connect(audioContext.destination);
        
        oscillator.frequency.value = 800;
        oscillator.type = 'sine';
        
        gainNode.gain.setValueAtTime(0.1, audioContext.currentTime);
        gainNode.gain.exponentialRampToValueAtTime(0.01, audioContext.currentTime + 0.1);
        
        oscillator.start(audioContext.currentTime);
        oscillator.stop(audioContext.currentTime + 0.1);
    } catch (error) {
        // Silently fail if audio is not supported
    }
}

// Escape HTML to prevent XSS
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// =====================================================
// OTHER UTILITY FUNCTIONS
// =====================================================

// Confirm delete/action
function confirmAction(message, callback) {
    if (confirm(message)) {
        callback();
    }
}

// Format file size
function formatFileSize(bytes) {
    if (bytes === 0) return '0 Bytes';
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
}

// Character counter for textarea
function updateCharCount(textareaId, counterId, maxLength) {
    const textarea = document.getElementById(textareaId);
    const counter = document.getElementById(counterId);
    
    if (textarea && counter) {
        textarea.addEventListener('input', function() {
            const length = this.value.length;
            counter.textContent = `${length} / ${maxLength}`;
            
            if (length >= maxLength) {
                counter.style.color = '#EF4444';
            } else {
                counter.style.color = '#6B7280';
            }
        });
    }
}

// Handle form submission with loading state
function handleFormSubmit(formId, buttonId) {
    const form = document.getElementById(formId);
    const button = document.getElementById(buttonId);
    
    if (form && button) {
        form.addEventListener('submit', function() {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
        });
    }
}

// Copy to clipboard
function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(function() {
        showAlert('success', 'Copied to clipboard!');
    }, function() {
        showAlert('error', 'Failed to copy');
    });
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    console.log('Dashboard initialized');
    
    // Initialize notification system
    initNotificationSystem();
    
    // Check for URL parameters for alerts
    const urlParams = new URLSearchParams(window.location.search);
    const success = urlParams.get('success');
    const error = urlParams.get('error');
    
    if (success) {
        let successMessage = 'Operation successful!';
        
        switch(success) {
            case 'ticket_created':
                successMessage = 'Ticket created successfully!';
                break;
            case 'profile_updated':
                successMessage = 'Profile updated successfully!';
                break;
            case 'password_changed':
                successMessage = 'Password changed successfully!';
                break;
        }
        
        showAlert('success', successMessage);
    }
    
    if (error) {
        let errorMessage = 'An error occurred';
        
        switch(error) {
            case 'invalid_file':
                errorMessage = 'Invalid file type or size!';
                break;
            case 'upload_failed':
                errorMessage = 'File upload failed!';
                break;
            case 'db_error':
                errorMessage = 'Database error occurred!';
                break;
        }
        
        showAlert('error', errorMessage);
    }
});

// Clean up on page unload
window.addEventListener('beforeunload', function() {
    if (notificationCheckInterval) {
        clearInterval(notificationCheckInterval);
    }
});

// Print function
function printPage() {
    window.print();
}

// Export table to CSV
function exportTableToCSV(tableId, filename) {
    const table = document.getElementById(tableId);
    if (!table) return;
    
    let csv = [];
    const rows = table.querySelectorAll('tr');
    
    rows.forEach(row => {
        const cols = row.querySelectorAll('td, th');
        const csvRow = [];
        cols.forEach(col => {
            csvRow.push('"' + col.textContent.trim() + '"');
        });
        csv.push(csvRow.join(','));
    });
    
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename || 'export.csv';
    a.click();
    window.URL.revokeObjectURL(url);
}

// Debounce function for search
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

// Search/Filter table
function filterTable(inputId, tableId) {
    const input = document.getElementById(inputId);
    const table = document.getElementById(tableId);
    
    if (!input || !table) return;
    
    input.addEventListener('keyup', debounce(function() {
        const filter = this.value.toLowerCase();
        const rows = table.querySelectorAll('tbody tr');
        
        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            row.style.display = text.includes(filter) ? '' : 'none';
        });
    }, 300));
}

// File upload handler
function handleFileUpload(inputId, listId) {
    const input = document.getElementById(inputId);
    const list = document.getElementById(listId);
    
    if (!input || !list) return;
    
    input.addEventListener('change', function() {
        list.innerHTML = '';
        const files = this.files;
        
        for (let i = 0; i < files.length; i++) {
            const file = files[i];
            const fileItem = document.createElement('div');
            fileItem.className = 'file-item';
            
            const icon = getFileIcon(file.type);
            
            fileItem.innerHTML = `
                <i class="${icon}"></i>
                <div class="file-info">
                    <div class="file-name">${file.name}</div>
                    <div class="file-size">${formatFileSize(file.size)}</div>
                </div>
                <button type="button" class="remove-file" onclick="removeFile(${i}, '${inputId}', '${listId}')">
                    <i class="fas fa-times"></i>
                </button>
            `;
            
            list.appendChild(fileItem);
        }
    });
}

function getFileIcon(fileType) {
    if (fileType.startsWith('image/')) return 'fas fa-file-image';
    if (fileType === 'application/pdf') return 'fas fa-file-pdf';
    if (fileType.includes('word')) return 'fas fa-file-word';
    if (fileType.includes('excel') || fileType.includes('spreadsheet')) return 'fas fa-file-excel';
    if (fileType.includes('zip') || fileType.includes('rar')) return 'fas fa-file-archive';
    return 'fas fa-file';
}

function removeFile(index, inputId, listId) {
    const input = document.getElementById(inputId);
    const list = document.getElementById(listId);
    
    const dt = new DataTransfer();
    const files = input.files;
    
    for (let i = 0; i < files.length; i++) {
        if (i !== index) {
            dt.items.add(files[i]);
        }
    }
    
    input.files = dt.files;
    
    // Trigger change event to update display
    const event = new Event('change', { bubbles: true });
    input.dispatchEvent(event);
}