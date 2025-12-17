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

// Get reopened ticket count
$reopened_query = "SELECT COUNT(*) as reopened_count FROM tickets WHERE is_reopened = 1 AND status_id NOT IN (6, 7)";
$reopened_stmt = mysqli_prepare($conn, $reopened_query);
mysqli_stmt_execute($reopened_stmt);
$reopened_result = mysqli_stmt_get_result($reopened_stmt);
$reopened_data = mysqli_fetch_assoc($reopened_result);
$reopened_count = $reopened_data['reopened_count'];

// Get reassignment requests count
$reassign_query = "SELECT COUNT(*) as reassign_count FROM tickets WHERE status_id = 4";
$reassign_stmt = mysqli_prepare($conn, $reassign_query);
mysqli_stmt_execute($reassign_stmt);
$reassign_result = mysqli_stmt_get_result($reassign_stmt);
$reassign_data = mysqli_fetch_assoc($reassign_result);
$reassign_count = $reassign_data['reassign_count'];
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
            <i class="fas fa-user-shield"></i>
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
        
        <a href="tickets.php" class="menu-item <?php echo $current_page == 'tickets.php' ? 'active' : ''; ?>">
            <i class="fas fa-ticket-alt"></i>
            <span>Tickets</span>
            <?php if ($reopened_count > 0 || $reassign_count > 0): ?>
                <span class="badge"><?php echo $reopened_count + $reassign_count; ?></span>
            <?php endif; ?>
        </a>
        
        <a href="users.php" class="menu-item <?php echo $current_page == 'users.php' ? 'active' : ''; ?>">
            <i class="fas fa-users"></i>
            <span>Users</span>
        </a>
        
        <a href="categories.php" class="menu-item <?php echo $current_page == 'categories.php' ? 'active' : ''; ?>">
            <i class="fas fa-tags"></i>
            <span>Categories</span>
        </a>
        
        <a href="departments.php" class="menu-item <?php echo $current_page == 'departments.php' ? 'active' : ''; ?>">
            <i class="fas fa-building"></i>
            <span>Departments</span>
        </a>
        
        <a href="reports.php" class="menu-item <?php echo $current_page == 'reports.php' ? 'active' : ''; ?>">
            <i class="fas fa-file-alt"></i>
            <span>Reports</span>
        </a>
        
        <a href="analytics.php" class="menu-item <?php echo $current_page == 'analytics.php' ? 'active' : ''; ?>">
            <i class="fas fa-chart-bar"></i>
            <span>Analytics</span>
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