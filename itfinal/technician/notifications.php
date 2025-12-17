<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is a technician
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 2) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Auto-mark all unread notifications as read when viewing this page
$auto_mark_query = "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0";
$auto_mark_stmt = mysqli_prepare($conn, $auto_mark_query);
mysqli_stmt_bind_param($auto_mark_stmt, "i", $user_id);
mysqli_stmt_execute($auto_mark_stmt);
mysqli_stmt_close($auto_mark_stmt);

// Handle delete notification
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $notification_id = intval($_GET['delete']);
    $delete_query = "DELETE FROM notifications WHERE notification_id = ? AND user_id = ?";
    $delete_stmt = mysqli_prepare($conn, $delete_query);
    mysqli_stmt_bind_param($delete_stmt, "ii", $notification_id, $user_id);
    mysqli_stmt_execute($delete_stmt);
    mysqli_stmt_close($delete_stmt);
    header("Location: notifications.php?success=deleted");
    exit();
}

// Get all notifications
$notifications_query = "SELECT 
    n.*,
    t.ticket_number
FROM notifications n
LEFT JOIN tickets t ON n.ticket_id = t.ticket_id
WHERE n.user_id = ?
ORDER BY n.created_at DESC";

$notifications_stmt = mysqli_prepare($conn, $notifications_query);
mysqli_stmt_bind_param($notifications_stmt, "i", $user_id);
mysqli_stmt_execute($notifications_stmt);
$notifications_result = mysqli_stmt_get_result($notifications_stmt);

// Set page title
$page_title = "Notifications";
$page_subtitle = "All notifications marked as read";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    
    <style>
        .notification-item {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: var(--shadow);
            margin-bottom: 15px;
            display: flex;
            gap: 15px;
            transition: all 0.3s ease;
            border-left: 4px solid var(--border-color);
        }
        
        .notification-item:hover {
            box-shadow: var(--shadow-md);
            transform: translateX(5px);
        }
        
        .notification-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            flex-shrink: 0;
        }
        
        .notification-icon.assignment {
            background: rgba(220, 38, 38, 0.1);
            color: var(--primary-color);
        }
        
        .notification-icon.comment {
            background: rgba(59, 130, 246, 0.1);
            color: var(--info-color);
        }
        
        .notification-icon.status {
            background: rgba(16, 185, 129, 0.1);
            color: var(--secondary-color);
        }
        
        .notification-icon.reopen {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning-color);
        }
        
        .notification-content {
            flex: 1;
        }
        
        .notification-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 5px;
        }
        
        .notification-message {
            font-size: 14px;
            color: var(--text-secondary);
            margin-bottom: 10px;
        }
        
        .notification-meta {
            display: flex;
            gap: 15px;
            font-size: 12px;
            color: var(--text-muted);
        }
        
        .notification-actions {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .filter-buttons {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .filter-btn {
            padding: 8px 16px;
            border: 2px solid var(--border-color);
            background: white;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            color: var(--text-secondary);
            transition: all 0.3s ease;
        }
        
        .filter-btn.active,
        .filter-btn:hover {
            background: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <?php if (isset($_GET['success']) && $_GET['success'] == 'deleted'): ?>
                <div style="padding: 16px; background: #D1FAE5; color: #065F46; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #10B981;">
                    <i class="fas fa-check-circle"></i>
                    Notification deleted successfully!
                </div>
            <?php endif; ?>
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">Notifications</h2>
                    <p style="color: var(--text-secondary); margin-top: 5px;">
                        <i class="fas fa-info-circle"></i>
                        All notifications are automatically marked as read when you view this page
                    </p>
                </div>
            </div>
            
            <!-- Notifications List -->
            <?php if (mysqli_num_rows($notifications_result) > 0): ?>
                <?php while ($notification = mysqli_fetch_assoc($notifications_result)): ?>
                    <div class="notification-item">
                        <div class="notification-icon <?php echo strtolower($notification['notification_type']); ?>">
                            <?php
                            switch(strtolower($notification['notification_type'])) {
                                case 'assignment':
                                    echo '<i class="fas fa-user-check"></i>';
                                    break;
                                case 'comment':
                                    echo '<i class="fas fa-comment"></i>';
                                    break;
                                case 'status':
                                    echo '<i class="fas fa-sync-alt"></i>';
                                    break;
                                case 'reopen':
                                    echo '<i class="fas fa-exclamation-triangle"></i>';
                                    break;
                                default:
                                    echo '<i class="fas fa-bell"></i>';
                            }
                            ?>
                        </div>
                        
                        <div class="notification-content">
                            <div class="notification-title">
                                <?php echo htmlspecialchars($notification['title']); ?>
                            </div>
                            <div class="notification-message">
                                <?php echo htmlspecialchars($notification['message']); ?>
                            </div>
                            <div class="notification-meta">
                                <?php if ($notification['ticket_number']): ?>
                                    <span>
                                        <i class="fas fa-ticket-alt"></i>
                                        <?php echo htmlspecialchars($notification['ticket_number']); ?>
                                    </span>
                                <?php endif; ?>
                                <span>
                                    <i class="fas fa-clock"></i>
                                    <?php echo date('M d, Y h:i A', strtotime($notification['created_at'])); ?>
                                </span>
                                <?php if ($notification['read_at']): ?>
                                    <span>
                                        <i class="fas fa-check"></i>
                                        Read on <?php echo date('M d, Y', strtotime($notification['read_at'])); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="notification-actions">
                            <?php if ($notification['ticket_id']): ?>
                                <a href="view_ticket.php?id=<?php echo $notification['ticket_id']; ?>" 
                                   class="btn-action" 
                                   title="View Ticket">
                                    <i class="fas fa-eye"></i>
                                </a>
                            <?php endif; ?>
                            
                            <a href="notifications.php?delete=<?php echo $notification['notification_id']; ?>" 
                               class="btn-action" 
                               title="Delete"
                               style="background: var(--danger-color); color: white;"
                               onclick="return confirm('Delete this notification?')">
                                <i class="fas fa-trash"></i>
                            </a>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-bell-slash"></i>
                    <p>No notifications yet</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
</body>
</html>

<?php
mysqli_stmt_close($notifications_stmt);
mysqli_close($conn);
?>