<?php
// Get unread notification count for topbar
$topbar_notif_query = "SELECT COUNT(*) as unread_count FROM notifications WHERE user_id = ? AND is_read = 0";
$topbar_notif_stmt = mysqli_prepare($conn, $topbar_notif_query);
mysqli_stmt_bind_param($topbar_notif_stmt, "i", $_SESSION['user_id']);
mysqli_stmt_execute($topbar_notif_stmt);
$topbar_notif_result = mysqli_stmt_get_result($topbar_notif_stmt);
$topbar_notif_data = mysqli_fetch_assoc($topbar_notif_result);
$topbar_unread_count = $topbar_notif_data['unread_count'];
?>

<div class="topbar">
    <div class="mobile-only">
        <button class="btn-icon sidebar-toggle" onclick="toggleSidebar()">
            <i class="fas fa-bars"></i>
        </button>
    </div>
    
    <div class="page-title">
        <h1><?php echo isset($page_title) ? $page_title : 'Dashboard'; ?></h1>
        <p><?php echo isset($page_subtitle) ? $page_subtitle : 'Welcome to your dashboard'; ?></p>
    </div>
    
    <div class="topbar-actions">
        <a href="unassigned_tickets.php" class="btn-icon" title="Unassigned Tickets">
            <i class="fas fa-inbox"></i>
        </a>
        
        <a href="notifications.php" class="btn-icon">
            <i class="fas fa-bell"></i>
            <?php if ($topbar_unread_count > 0): ?>
                <span class="notification-badge"><?php echo $topbar_unread_count; ?></span>
            <?php endif; ?>
        </a>
        
        <a href="profile.php" class="btn-icon">
            <i class="fas fa-user"></i>
        </a>
    </div>
</div>