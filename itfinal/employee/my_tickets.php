<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an employee
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 3) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get all tickets for this user
$tickets_query = "SELECT 
    t.ticket_id,
    t.ticket_number,
    t.title,
    t.description,
    t.created_at,
    t.updated_at,
    s.status_name,
    c.category_name,
    p.priority_name,
    p.priority_level,
    p.color_code,
    COALESCE(u.full_name, 'Unassigned') as assigned_to_name,
    (SELECT COUNT(*) FROM ticket_comments WHERE ticket_id = t.ticket_id) as comment_count,
    (SELECT COUNT(*) FROM ticket_attachments WHERE ticket_id = t.ticket_id) as attachment_count
FROM tickets t
LEFT JOIN statuses s ON t.status_id = s.status_id
LEFT JOIN categories c ON t.category_id = c.category_id
LEFT JOIN priorities p ON t.priority_id = p.priority_id
LEFT JOIN users u ON t.assigned_to = u.user_id
WHERE t.user_id = ?
ORDER BY t.created_at DESC";

$tickets_stmt = mysqli_prepare($conn, $tickets_query);
mysqli_stmt_bind_param($tickets_stmt, "i", $user_id);
mysqli_stmt_execute($tickets_stmt);
$tickets_result = mysqli_stmt_get_result($tickets_stmt);

// Set page title
$page_title = "My Tickets";
$page_subtitle = "View and manage all your submitted tickets";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Tickets - E-Corporation</title>
    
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
            <div class="page-header">
                <div>
                    <h2 class="section-title">My Tickets</h2>
                </div>
                <a href="create_ticket.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i>
                    Create New Ticket
                </a>
            </div>
            
            <!-- Search Bar -->
            <div class="form-card" style="margin-bottom: 20px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="searchInput">
                        <i class="fas fa-search"></i>
                        Search Tickets
                    </label>
                    <input 
                        type="text" 
                        id="searchInput" 
                        class="form-control" 
                        placeholder="Search by ticket number, title, or category..."
                    >
                </div>
            </div>
            
            <div class="table-container">
                <table class="data-table" id="ticketsTable">
                    <thead>
                        <tr>
                            <th>Ticket #</th>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Assigned To</th>
                            <th>Comments</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($tickets_result) > 0): ?>
                            <?php while ($ticket = mysqli_fetch_assoc($tickets_result)): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($ticket['ticket_number']); ?></strong>
                                    </td>
                                    <td>
                                        <div style="max-width: 300px;">
                                            <?php echo htmlspecialchars($ticket['title']); ?>
                                        </div>
                                    </td>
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
                                    <td class="text-center">
                                        <?php if ($ticket['comment_count'] > 0): ?>
                                            <span class="badge-category">
                                                <i class="fas fa-comments"></i>
                                                <?php echo $ticket['comment_count']; ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="color: var(--text-muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-size: 13px;">
                                            <?php echo date('M d, Y', strtotime($ticket['created_at'])); ?>
                                            <br>
                                            <small style="color: var(--text-secondary);">
                                                <?php echo date('h:i A', strtotime($ticket['created_at'])); ?>
                                            </small>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="display: flex; gap: 5px;">
                                            <a href="view_ticket.php?id=<?php echo $ticket['ticket_id']; ?>" 
                                               class="btn-action" 
                                               title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($ticket['attachment_count'] > 0): ?>
                                                <span class="btn-action" 
                                                      title="<?php echo $ticket['attachment_count']; ?> attachment(s)"
                                                      style="background: var(--info-color); color: white;">
                                                    <i class="fas fa-paperclip"></i>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9">
                                    <div class="empty-state">
                                        <i class="fas fa-inbox"></i>
                                        <p>No tickets found</p>
                                        <a href="create_ticket.php" class="btn btn-primary">
                                            <i class="fas fa-plus"></i>
                                            Create Your First Ticket
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Custom JavaScript -->
    <script src="../assets/js/dashboard.js"></script>
    <script>
        // Initialize table search
        filterTable('searchInput', 'ticketsTable');
    </script>
</body>
</html>

<?php
mysqli_stmt_close($tickets_stmt);
mysqli_close($conn);
?>