<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is a technician
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 2) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get filter parameters
$filter_priority = isset($_GET['priority']) ? intval($_GET['priority']) : 0;
$filter_category = isset($_GET['category']) ? intval($_GET['category']) : 0;
$filter_status = isset($_GET['status']) ? intval($_GET['status']) : 0;
$filter_department = isset($_GET['department']) ? intval($_GET['department']) : 0;

// FIXED: Modified query to show only assigned tickets to current technician OR unassigned tickets
// Technicians should NOT see tickets assigned to other technicians
$query = "SELECT 
    t.ticket_id,
    t.ticket_number,
    t.title,
    t.created_at,
    t.updated_at,
    s.status_name,
    c.category_name,
    p.priority_name,
    p.priority_level,
    u.full_name as created_by,
    d.department_name,
    COALESCE(tech.full_name, 'Unassigned') as assigned_to_name,
    (SELECT COUNT(*) FROM ticket_comments WHERE ticket_id = t.ticket_id) as comment_count
FROM tickets t
LEFT JOIN statuses s ON t.status_id = s.status_id
LEFT JOIN categories c ON t.category_id = c.category_id
LEFT JOIN priorities p ON t.priority_id = p.priority_id
LEFT JOIN users u ON t.user_id = u.user_id
LEFT JOIN departments d ON u.department_id = d.department_id
LEFT JOIN users tech ON t.assigned_to = tech.user_id
WHERE (t.assigned_to = ? OR t.assigned_to IS NULL)";

$params = array($user_id);
$types = "i";

if ($filter_priority > 0) {
    $query .= " AND t.priority_id = ?";
    $params[] = $filter_priority;
    $types .= "i";
}

if ($filter_category > 0) {
    $query .= " AND t.category_id = ?";
    $params[] = $filter_category;
    $types .= "i";
}

if ($filter_status > 0) {
    $query .= " AND t.status_id = ?";
    $params[] = $filter_status;
    $types .= "i";
}

if ($filter_department > 0) {
    $query .= " AND u.department_id = ?";
    $params[] = $filter_department;
    $types .= "i";
}

$query .= " ORDER BY p.priority_level DESC, t.created_at DESC";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$tickets_result = mysqli_stmt_get_result($stmt);

// Get filter options
$priorities_result = mysqli_query($conn, "SELECT priority_id, priority_name FROM priorities ORDER BY priority_level");
$categories_result = mysqli_query($conn, "SELECT category_id, category_name FROM categories WHERE is_active = 1 ORDER BY category_name");
$statuses_result = mysqli_query($conn, "SELECT status_id, status_name FROM statuses ORDER BY status_order");
$departments_result = mysqli_query($conn, "SELECT department_id, department_name FROM departments WHERE is_active = 1 ORDER BY department_name");

// Set page title
$page_title = "All Tickets";
$page_subtitle = "View your assigned and unassigned tickets";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Tickets - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <div class="page-header">
                <div>
                    <h2 class="section-title">All Tickets</h2>
                    <p style="color: var(--text-secondary); font-size: 14px; margin-top: 5px;">
                        Viewing your assigned tickets and unassigned tickets
                    </p>
                </div>
                <div style="display: flex; gap: 10px;">
                    <button onclick="printPage()" class="btn btn-secondary">
                        <i class="fas fa-print"></i>
                        Print
                    </button>
                    <button onclick="exportTableToCSV('ticketsTable', 'all_tickets.csv')" class="btn btn-secondary">
                        <i class="fas fa-file-csv"></i>
                        Export CSV
                    </button>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="form-card" style="margin-bottom: 20px;">
                <form method="GET" id="filterForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="priority">
                                <i class="fas fa-exclamation-triangle"></i>
                                Priority
                            </label>
                            <select id="priority" name="priority" class="form-control" onchange="document.getElementById('filterForm').submit()">
                                <option value="0">All Priorities</option>
                                <?php while ($priority = mysqli_fetch_assoc($priorities_result)): ?>
                                    <option value="<?php echo $priority['priority_id']; ?>" <?php echo $filter_priority == $priority['priority_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($priority['priority_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="category">
                                <i class="fas fa-tag"></i>
                                Category
                            </label>
                            <select id="category" name="category" class="form-control" onchange="document.getElementById('filterForm').submit()">
                                <option value="0">All Categories</option>
                                <?php while ($category = mysqli_fetch_assoc($categories_result)): ?>
                                    <option value="<?php echo $category['category_id']; ?>" <?php echo $filter_category == $category['category_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="status">
                                <i class="fas fa-info-circle"></i>
                                Status
                            </label>
                            <select id="status" name="status" class="form-control" onchange="document.getElementById('filterForm').submit()">
                                <option value="0">All Statuses</option>
                                <?php while ($status = mysqli_fetch_assoc($statuses_result)): ?>
                                    <option value="<?php echo $status['status_id']; ?>" <?php echo $filter_status == $status['status_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($status['status_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="department">
                                <i class="fas fa-building"></i>
                                Department
                            </label>
                            <select id="department" name="department" class="form-control" onchange="document.getElementById('filterForm').submit()">
                                <option value="0">All Departments</option>
                                <?php while ($department = mysqli_fetch_assoc($departments_result)): ?>
                                    <option value="<?php echo $department['department_id']; ?>" <?php echo $filter_department == $department['department_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($department['department_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="searchInput">
                                <i class="fas fa-search"></i>
                                Search
                            </label>
                            <input 
                                type="text" 
                                id="searchInput" 
                                class="form-control" 
                                placeholder="Search tickets..."
                            >
                        </div>
                        
                        <div class="form-group" style="display: flex; align-items: flex-end;">
                            <?php if ($filter_priority > 0 || $filter_category > 0 || $filter_status > 0 || $filter_department > 0): ?>
                                <a href="all_tickets.php" class="btn btn-secondary" style="width: 100%;">
                                    <i class="fas fa-times"></i>
                                    Clear Filters
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
            
            <div class="table-container">
                <table class="data-table" id="ticketsTable">
                    <thead>
                        <tr>
                            <th>Ticket #</th>
                            <th>Title</th>
                            <th>Created By</th>
                            <th>Department</th>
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
                                        <div style="max-width: 250px;">
                                            <?php echo htmlspecialchars($ticket['title']); ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($ticket['created_by']); ?></td>
                                    <td>
                                        <span class="badge-category">
                                            <?php echo htmlspecialchars($ticket['department_name']); ?>
                                        </span>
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
                                <td colspan="11">
                                    <div class="empty-state">
                                        <i class="fas fa-inbox"></i>
                                        <p>No tickets found</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        filterTable('searchInput', 'ticketsTable');
    </script>
</body>
</html>

<?php
mysqli_stmt_close($stmt);
mysqli_close($conn);
?>