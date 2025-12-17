<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an employee
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 3) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get ticket statistics
$stats_query = "SELECT 
    COUNT(*) as total_tickets,
    SUM(CASE WHEN status_id = 1 THEN 1 ELSE 0 END) as open_tickets,
    SUM(CASE WHEN status_id IN (2, 3, 4) THEN 1 ELSE 0 END) as in_progress_tickets,
    SUM(CASE WHEN status_id = 5 THEN 1 ELSE 0 END) as resolved_tickets
FROM tickets 
WHERE user_id = ?";

$stats_stmt = mysqli_prepare($conn, $stats_query);
mysqli_stmt_bind_param($stats_stmt, "i", $user_id);
mysqli_stmt_execute($stats_stmt);
$stats_result = mysqli_stmt_get_result($stats_stmt);
$stats = mysqli_fetch_assoc($stats_result);

// Get recent tickets
$recent_query = "SELECT 
    t.ticket_id,
    t.ticket_number,
    t.title,
    t.created_at,
    s.status_name,
    c.category_name,
    p.priority_name,
    p.color_code,
    COALESCE(u.full_name, 'Unassigned') as assigned_to_name
FROM tickets t
LEFT JOIN statuses s ON t.status_id = s.status_id
LEFT JOIN categories c ON t.category_id = c.category_id
LEFT JOIN priorities p ON t.priority_id = p.priority_id
LEFT JOIN users u ON t.assigned_to = u.user_id
WHERE t.user_id = ?
ORDER BY t.created_at DESC
LIMIT 5";

$recent_stmt = mysqli_prepare($conn, $recent_query);
mysqli_stmt_bind_param($recent_stmt, "i", $user_id);
mysqli_stmt_execute($recent_stmt);
$recent_result = mysqli_stmt_get_result($recent_stmt);

// Set page title
$page_title = "Dashboard";
$page_subtitle = "Welcome back, " . htmlspecialchars($_SESSION['full_name']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Dashboard - E-Corporation</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS - CORRECT PATHS -->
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
                        <i class="fas fa-tasks"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $stats['in_progress_tickets']; ?></h3>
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
            
            <!-- Quick Actions -->
            <section class="quick-actions">
                <h2 class="section-title">Quick Actions</h2>
                <div class="actions-grid">
                    <a href="create_ticket.php" class="action-card">
                        <i class="fas fa-plus-circle"></i>
                        <h3>Create Ticket</h3>
                        <p>Submit a new IT support request</p>
                    </a>
                    
                    <a href="my_tickets.php" class="action-card">
                        <i class="fas fa-list"></i>
                        <h3>View My Tickets</h3>
                        <p>Track all your submitted tickets</p>
                    </a>
                    
                    <a href="profile.php" class="action-card">
                        <i class="fas fa-user-circle"></i>
                        <h3>My Profile</h3>
                        <p>Update your personal information</p>
                    </a>
                </div>
            </section>
            
            <!-- Recent Tickets -->
            <section>
                <div class="section-header">
                    <h2 class="section-title">Recent Tickets</h2>
                    <a href="my_tickets.php" class="btn-link">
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
                                <th>Category</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th>Assigned To</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($recent_result) > 0): ?>
                                <?php while ($ticket = mysqli_fetch_assoc($recent_result)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($ticket['ticket_number']); ?></td>
                                        <td><?php echo htmlspecialchars($ticket['title']); ?></td>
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
                                        <td><?php echo htmlspecialchars($ticket['assigned_to_name']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($ticket['created_at'])); ?></td>
                                        <td>
                                            <a href="view_ticket.php?id=<?php echo $ticket['ticket_id']; ?>" class="btn-action" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted">
                                        No tickets found. Create your first ticket to get started!
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
    
    <!-- Custom JavaScript - CORRECT PATH -->
    <script src="../assets/js/dashboard.js"></script>
</body>
</html>

<?php
mysqli_stmt_close($stats_stmt);
mysqli_stmt_close($recent_stmt);
mysqli_close($conn);
?>