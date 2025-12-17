<?php
// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);

// Get unread notification count
$notification_query = "SELECT COUNT(*) as unread_count FROM notifications WHERE user_id = ? AND is_read = 0";
$notification_stmt = mysqli_prepare($conn, $notification_query);
mysqli_stmt_bind_param($notification_stmt, "i", $_SESSION['user_id']);
mysqli_stmt_execute($notification_stmt);
$notification_result = mysqli_stmt_get_result($notification_stmt);
$notification_data = mysqli_fetch_assoc($notification_result);
$unread_notifications = $notification_data['unread_count'];

// Get unassigned ticket count
$unassigned_query = "SELECT COUNT(*) as unassigned_count FROM tickets WHERE assigned_to IS NULL AND status_id = 1";
$unassigned_stmt = mysqli_prepare($conn, $unassigned_query);
mysqli_stmt_execute($unassigned_stmt);
$unassigned_result = mysqli_stmt_get_result($unassigned_stmt);
$unassigned_data = mysqli_fetch_assoc($unassigned_result);
$unassigned_count = $unassigned_data['unassigned_count'];
?>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="logo">
            <i class="fas fa-ticket-alt"></i>
            <h2>E-Corporation</h2>
        </div>
        <button class="sidebar-toggle" onclick="toggleSidebar()">
            <i class="fas fa-times"></i>
        </button>
    </div>
    
    <div class="user-info">
        <div class="user-avatar">
            <i class="fas fa-user-cog"></i>
        </div>
        <div class="user-details">
            <h4><?php echo htmlspecialchars($_SESSION['full_name']); ?></h4>
            <span class="user-role"><?php echo htmlspecialchars($_SESSION['role_name']); ?></span>
        </div>
    </div>
    
    <nav class="sidebar-menu">
        <a href="dashboard.php" class="menu-item <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-home"></i>
            <span>Dashboard</span>
        </a>
        
        <a href="assigned_tickets.php" class="menu-item <?php echo $current_page == 'assigned_tickets.php' || $current_page == 'view_ticket.php' ? 'active' : ''; ?>">
            <i class="fas fa-tasks"></i>
            <span>Assigned Tickets</span>
        </a>
        
        <a href="unassigned_tickets.php" class="menu-item <?php echo $current_page == 'unassigned_tickets.php' ? 'active' : ''; ?>">
            <i class="fas fa-inbox"></i>
            <span>Unassigned Tickets</span>
            <?php if ($unassigned_count > 0): ?>
                <span class="badge"><?php echo $unassigned_count; ?></span>
            <?php endif; ?>
        </a>
        
        <a href="all_tickets.php" class="menu-item <?php echo $current_page == 'all_tickets.php' ? 'active' : ''; ?>">
            <i class="fas fa-list"></i>
            <span>All Tickets</span>
        </a>
        
        <a href="notifications.php" class="menu-item <?php echo $current_page == 'notifications.php' ? 'active' : ''; ?>">
            <i class="fas fa-bell"></i>
            <span>Notifications</span>
            <?php if ($unread_notifications > 0): ?>
                <span class="badge"><?php echo $unread_notifications; ?></span>
            <?php endif; ?>
        </a>
        
        <a href="profile.php" class="menu-item <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>">
            <i class="fas fa-user-circle"></i>
            <span>Profile</span>
        </a>
        
        <a href="../logout.php" class="menu-item" onclick="return confirm('Are you sure you want to logout?')">
            <i class="fas fa-sign-out-alt"></i>
            <span>Logout</span>
        </a>
    </nav>
</aside>