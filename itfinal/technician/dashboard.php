<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is a technician
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 2) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get ticket statistics
$stats_query = "SELECT 
    COUNT(*) as total_assigned,
    SUM(CASE WHEN status_id = 3 THEN 1 ELSE 0 END) as in_progress,
    SUM(CASE WHEN status_id = 5 THEN 1 ELSE 0 END) as resolved,
    SUM(CASE WHEN priority_id = 4 THEN 1 ELSE 0 END) as urgent_tickets
FROM tickets 
WHERE assigned_to = ?";

$stats_stmt = mysqli_prepare($conn, $stats_query);
mysqli_stmt_bind_param($stats_stmt, "i", $user_id);
mysqli_stmt_execute($stats_stmt);
$stats_result = mysqli_stmt_get_result($stats_stmt);
$stats = mysqli_fetch_assoc($stats_result);

// Get unassigned ticket count
$unassigned_query = "SELECT COUNT(*) as unassigned_count FROM tickets WHERE assigned_to IS NULL AND status_id = 1";
$unassigned_stmt = mysqli_prepare($conn, $unassigned_query);
mysqli_stmt_execute($unassigned_stmt);
$unassigned_result = mysqli_stmt_get_result($unassigned_stmt);
$unassigned_data = mysqli_fetch_assoc($unassigned_result);
$unassigned_count = $unassigned_data['unassigned_count'];

// Get recent tickets
$recent_query = "SELECT 
    t.ticket_id,
    t.ticket_number,
    t.title,
    t.created_at,
    t.updated_at,
    s.status_name,
    c.category_name,
    p.priority_name,
    p.color_code,
    u.full_name as created_by
FROM tickets t
LEFT JOIN statuses s ON t.status_id = s.status_id
LEFT JOIN categories c ON t.category_id = c.category_id
LEFT JOIN priorities p ON t.priority_id = p.priority_id
LEFT JOIN users u ON t.user_id = u.user_id
WHERE t.assigned_to = ?
ORDER BY t.updated_at DESC
LIMIT 5";

$recent_stmt = mysqli_prepare($conn, $recent_query);
mysqli_stmt_bind_param($recent_stmt, "i", $user_id);
mysqli_stmt_execute($recent_stmt);
$recent_result = mysqli_stmt_get_result($recent_stmt);

// Get performance data
$performance_query = "SELECT 
    COUNT(*) as total_resolved,
    COALESCE(AVG(resolution_time_minutes), 0) as avg_resolution_time,
    COALESCE(SUM(resolution_time_minutes), 0) as total_time_spent
FROM technician_performance 
WHERE technician_id = ? AND resolved_at IS NOT NULL";

$performance_stmt = mysqli_prepare($conn, $performance_query);
mysqli_stmt_bind_param($performance_stmt, "i", $user_id);
mysqli_stmt_execute($performance_stmt);
$performance_result = mysqli_stmt_get_result($performance_stmt);
$performance = mysqli_fetch_assoc($performance_result);

// Calculate hours and minutes from total time
$total_hours = floor($performance['total_time_spent'] / 60);
$total_minutes = $performance['total_time_spent'] % 60;

// Set page title
$page_title = "Dashboard";
$page_subtitle = "Welcome back, " . htmlspecialchars($_SESSION['full_name']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Technician Dashboard - E-Corporation</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/dashboard.css">
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <!-- Statistics Grid -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon primary">
                        <i class="fas fa-tasks"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['total_assigned']; ?></h3>
                        <p>Assigned Tickets</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon warning">
                        <i class="fas fa-spinner"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['in_progress']; ?></h3>
                        <p>In Progress</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['resolved']; ?></h3>
                        <p>Resolved</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(239, 68, 68, 0.1); color: #EF4444;">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['urgent_tickets']; ?></h3>
                        <p>Urgent Tickets</p>
                    </div>
                </div>
            </div>
            
            <!-- Performance Summary -->
            <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); margin-bottom: 30px;">
                <div class="stat-card">
                    <div class="stat-icon info">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo round($performance['avg_resolution_time']); ?> min</h3>
                        <p>Avg Resolution Time</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon success">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $performance['total_resolved']; ?></h3>
                        <p>Total Resolved</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon primary">
                        <i class="fas fa-hourglass-half"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $total_hours; ?>h <?php echo $total_minutes; ?>m</h3>
                        <p>Total Time Spent</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon warning">
                        <i class="fas fa-inbox"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $unassigned_count; ?></h3>
                        <p>Unassigned Tickets</p>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <section class="quick-actions">
                <h2 class="section-title">Quick Actions</h2>
                <div class="actions-grid">
                    <a href="unassigned_tickets.php" class="action-card">
                        <i class="fas fa-inbox"></i>
                        <h3>Claim Tickets</h3>
                        <p>View and claim unassigned tickets</p>
                    </a>
                    
                    <a href="assigned_tickets.php" class="action-card">
                        <i class="fas fa-tasks"></i>
                        <h3>My Tickets</h3>
                        <p>View tickets assigned to you</p>
                    </a>
                    
                    <a href="all_tickets.php" class="action-card">
                        <i class="fas fa-list"></i>
                        <h3>All Tickets</h3>
                        <p>Browse all tickets in the system</p>
                    </a>
                </div>
            </section>
            
            <!-- Recent Tickets -->
            <section>
                <div class="section-header">
                    <h2 class="section-title">Recently Updated Tickets</h2>
                    <a href="assigned_tickets.php" class="btn-link">
                        View All
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Ticket #</th>
                                <th>Title</th>
                                <th>Created By</th>
                                <th>Category</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th>Updated</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($recent_result) > 0): ?>
                                <?php while ($ticket = mysqli_fetch_assoc($recent_result)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($ticket['ticket_number']); ?></td>
                                        <td>
                                            <div style="max-width: 300px;">
                                                <?php echo htmlspecialchars($ticket['title']); ?>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($ticket['created_by']); ?></td>
                                        <td>
                                            <span class="badge-category">
                                                <?php echo htmlspecialchars($ticket['category_name']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge-priority priority-<?php echo strtolower($ticket['priority_name']); ?>">
                                                <?php echo htmlspecialchars($ticket['priority_name']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge-status status-<?php echo strtolower(str_replace(' ', '-', $ticket['status_name'])); ?>">
                                                <?php echo htmlspecialchars($ticket['status_name']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="font-size: 13px;">
                                                <?php echo date('M d, Y', strtotime($ticket['updated_at'])); ?>
                                                <br>
                                                <small style="color: var(--text-secondary);">
                                                    <?php echo date('h:i A', strtotime($ticket['updated_at'])); ?>
                                                </small>
                                            </div>
                                        </td>
                                        <td>
                                            <a href="view_ticket.php?id=<?php echo $ticket['ticket_id']; ?>" 
                                               class="btn-action" 
                                               title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted">
                                        No tickets assigned yet. Check unassigned tickets to claim some!
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
    
    <!-- Custom JavaScript -->
    <script src="../assets/js/dashboard.js"></script>
</body>
</html>

<?php
mysqli_stmt_close($stats_stmt);
mysqli_stmt_close($unassigned_stmt);
mysqli_stmt_close($recent_stmt);
mysqli_stmt_close($performance_stmt);
mysqli_close($conn);
?>