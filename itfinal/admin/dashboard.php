<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 1) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get ticket statistics
$stats_query = "SELECT 
    COUNT(*) as total_tickets,
    SUM(CASE WHEN status_id = 1 THEN 1 ELSE 0 END) as open_tickets,
    SUM(CASE WHEN status_id = 2 THEN 1 ELSE 0 END) as assigned_tickets,
    SUM(CASE WHEN status_id = 3 THEN 1 ELSE 0 END) as in_progress_tickets,
    SUM(CASE WHEN status_id = 5 THEN 1 ELSE 0 END) as resolved_tickets,
    SUM(CASE WHEN is_reopened = 1 THEN 1 ELSE 0 END) as reopened_tickets,
    SUM(CASE WHEN status_id = 4 THEN 1 ELSE 0 END) as pending_reassignment
FROM tickets";
$stats_result = mysqli_query($conn, $stats_query);
$stats = mysqli_fetch_assoc($stats_result);

// Get tickets by department
$dept_query = "SELECT 
    d.department_name,
    COUNT(t.ticket_id) as ticket_count
FROM departments d
LEFT JOIN users u ON d.department_id = u.department_id
LEFT JOIN tickets t ON u.user_id = t.user_id
WHERE d.is_active = 1
GROUP BY d.department_id, d.department_name
ORDER BY ticket_count DESC
LIMIT 5";
$dept_result = mysqli_query($conn, $dept_query);

// Get technician workload
$tech_query = "SELECT 
    u.full_name,
    COUNT(CASE WHEN t.status_id IN (2, 3, 4) THEN 1 END) as active_tickets,
    COUNT(CASE WHEN t.status_id = 5 THEN 1 END) as resolved_tickets,
    COUNT(t.ticket_id) as total_assigned
FROM users u
LEFT JOIN tickets t ON u.user_id = t.assigned_to
WHERE u.role_id = 2 AND u.is_active = 1
GROUP BY u.user_id, u.full_name
ORDER BY active_tickets DESC
LIMIT 5";
$tech_result = mysqli_query($conn, $tech_query);

// Get recent activities
$activity_query = "SELECT 
    th.created_at,
    th.action_type,
    th.comment,
    u.full_name,
    t.ticket_number
FROM ticket_history th
LEFT JOIN users u ON th.user_id = u.user_id
LEFT JOIN tickets t ON th.ticket_id = t.ticket_id
ORDER BY th.created_at DESC
LIMIT 10";
$activity_result = mysqli_query($conn, $activity_query);

// Get weekly trends
$weekly_query = "SELECT 
    DATE(created_at) as date,
    COUNT(*) as ticket_count
FROM tickets
WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
GROUP BY DATE(created_at)
ORDER BY date ASC";
$weekly_result = mysqli_query($conn, $weekly_query);

// Get monthly trends
$monthly_query = "SELECT 
    DATE_FORMAT(created_at, '%Y-%m') as month,
    COUNT(*) as ticket_count
FROM tickets
WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
GROUP BY DATE_FORMAT(created_at, '%Y-%m')
ORDER BY month ASC";
$monthly_result = mysqli_query($conn, $monthly_query);

// Get user statistics
$user_stats_query = "SELECT 
    SUM(CASE WHEN role_id = 1 THEN 1 ELSE 0 END) as admin_count,
    SUM(CASE WHEN role_id = 2 THEN 1 ELSE 0 END) as technician_count,
    SUM(CASE WHEN role_id = 3 THEN 1 ELSE 0 END) as employee_count,
    SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_users,
    SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive_users
FROM users";
$user_stats_result = mysqli_query($conn, $user_stats_query);
$user_stats = mysqli_fetch_assoc($user_stats_result);

// Set page title
$page_title = "Admin Dashboard";
$page_subtitle = "Welcome back, " . htmlspecialchars($_SESSION['full_name']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <!-- Main Statistics Grid -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon primary">
                        <i class="fas fa-ticket-alt"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['total_tickets']; ?></h3>
                        <p>Total Tickets</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon info">
                        <i class="fas fa-folder-open"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['open_tickets']; ?></h3>
                        <p>Open Tickets</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon warning">
                        <i class="fas fa-spinner"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['assigned_tickets'] + $stats['in_progress_tickets']; ?></h3>
                        <p>In Progress</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['resolved_tickets']; ?></h3>
                        <p>Resolved</p>
                    </div>
                </div>
            </div>
            
            <!-- Secondary Statistics -->
            <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); margin-bottom: 30px;">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(239, 68, 68, 0.1); color: #EF4444;">
                        <i class="fas fa-redo"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['reopened_tickets']; ?></h3>
                        <p>Reopened Tickets (New Entries)</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon warning">
                        <i class="fas fa-exchange-alt"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['pending_reassignment']; ?></h3>
                        <p>Pending Reassignment</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon info">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $user_stats['active_users']; ?></h3>
                        <p>Active Users</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon success">
                        <i class="fas fa-user-cog"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $user_stats['technician_count']; ?></h3>
                        <p>Technicians</p>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <section class="quick-actions">
                <h2 class="section-title">Quick Actions</h2>
                <div class="actions-grid">
                    <a href="tickets.php" class="action-card">
                        <i class="fas fa-ticket-alt"></i>
                        <h3>Manage Tickets</h3>
                        <p>View and manage all tickets</p>
                    </a>
                    
                    <a href="users.php?action=create" class="action-card">
                        <i class="fas fa-user-plus"></i>
                        <h3>Create User</h3>
                        <p>Add new employee or technician</p>
                    </a>
                    
                    <a href="reports.php" class="action-card">
                        <i class="fas fa-file-alt"></i>
                        <h3>Generate Report</h3>
                        <p>Create detailed reports</p>
                    </a>
                    
                    <a href="analytics.php" class="action-card">
                        <i class="fas fa-chart-bar"></i>
                        <h3>View Analytics</h3>
                        <p>System performance insights</p>
                    </a>
                </div>
            </section>
            
            <!-- Two Column Layout -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 20px; margin-bottom: 30px;">
                <!-- Tickets by Department -->
                <div class="table-container">
                    <div style="padding: 20px; border-bottom: 1px solid var(--border-color);">
                        <h3 style="display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-building" style="color: var(--primary-color);"></i>
                            Tickets by Department
                        </h3>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Department</th>
                                <th>Tickets</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($dept_result) > 0): ?>
                                <?php while ($dept = mysqli_fetch_assoc($dept_result)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($dept['department_name']); ?></td>
                                        <td>
                                            <strong><?php echo $dept['ticket_count']; ?></strong>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="2" class="text-center text-muted">No data available</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Technician Workload -->
                <div class="table-container">
                    <div style="padding: 20px; border-bottom: 1px solid var(--border-color);">
                        <h3 style="display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-users-cog" style="color: var(--primary-color);"></i>
                            Technician Workload
                        </h3>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Technician</th>
                                <th>Active</th>
                                <th>Resolved</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($tech_result) > 0): ?>
                                <?php while ($tech = mysqli_fetch_assoc($tech_result)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($tech['full_name']); ?></td>
                                        <td>
                                            <span class="badge-priority priority-medium">
                                                <?php echo $tech['active_tickets']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge-status status-resolved">
                                                <?php echo $tech['resolved_tickets']; ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="3" class="text-center text-muted">No technicians found</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Recent Activities -->
            <section>
                <div class="section-header">
                    <h2 class="section-title">Recent Activities</h2>
                    <a href="tickets.php" class="btn-link">
                        View All Tickets
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Ticket #</th>
                                <th>User</th>
                                <th>Action</th>
                                <th>Comment</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($activity_result) > 0): ?>
                                <?php while ($activity = mysqli_fetch_assoc($activity_result)): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($activity['ticket_number']); ?></strong>
                                        </td>
                                        <td><?php echo htmlspecialchars($activity['full_name']); ?></td>
                                        <td>
                                            <span class="badge-category">
                                                <?php echo htmlspecialchars($activity['action_type']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                                <?php echo htmlspecialchars($activity['comment'] ?: '-'); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div style="font-size: 13px;">
                                                <?php echo date('M d, Y', strtotime($activity['created_at'])); ?>
                                                <br>
                                                <small style="color: var(--text-secondary);">
                                                    <?php echo date('h:i A', strtotime($activity['created_at'])); ?>
                                                </small>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted">No recent activities</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            
            <!-- Trends Section -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 20px; margin-top: 30px;">
                <!-- Weekly Trends -->
                <div class="table-container">
                    <div style="padding: 20px; border-bottom: 1px solid var(--border-color);">
                        <h3 style="display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-chart-line" style="color: var(--primary-color);"></i>
                            Weekly Trends
                        </h3>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Tickets</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($weekly_result) > 0): ?>
                                <?php while ($week = mysqli_fetch_assoc($weekly_result)): ?>
                                    <tr>
                                        <td><?php echo date('M d, Y', strtotime($week['date'])); ?></td>
                                        <td>
                                            <strong><?php echo $week['ticket_count']; ?></strong>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="2" class="text-center text-muted">No data available</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Monthly Trends -->
                <div class="table-container">
                    <div style="padding: 20px; border-bottom: 1px solid var(--border-color);">
                        <h3 style="display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i>
                            Monthly Trends
                        </h3>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th>Tickets</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($monthly_result) > 0): ?>
                                <?php while ($month = mysqli_fetch_assoc($monthly_result)): ?>
                                    <tr>
                                        <td><?php echo date('F Y', strtotime($month['month'] . '-01')); ?></td>
                                        <td>
                                            <strong><?php echo $month['ticket_count']; ?></strong>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="2" class="text-center text-muted">No data available</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
</body>
</html>

<?php
mysqli_close($conn);
?>