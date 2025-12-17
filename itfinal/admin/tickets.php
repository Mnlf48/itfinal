<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 1) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle ticket assignment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['assign_ticket'])) {
    $ticket_id = intval($_POST['ticket_id']);
    $technician_id = intval($_POST['technician_id']);
    
    // Call stored procedure to assign ticket
    $assign_query = "CALL sp_assign_ticket(?, ?, ?)";
    $assign_stmt = mysqli_prepare($conn, $assign_query);
    mysqli_stmt_bind_param($assign_stmt, "iii", $ticket_id, $technician_id, $user_id);
    
    if (mysqli_stmt_execute($assign_stmt)) {
        header("Location: tickets.php?success=ticket_assigned");
        exit();
    }
    mysqli_stmt_close($assign_stmt);
}

// Handle reassignment approval
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['approve_reassignment'])) {
    $ticket_id = intval($_POST['ticket_id']);
    $new_technician_id = intval($_POST['new_technician_id']);
    
    // Update ticket assignment
    $reassign_query = "UPDATE tickets SET assigned_to = ?, status_id = 2, updated_at = NOW() WHERE ticket_id = ?";
    $reassign_stmt = mysqli_prepare($conn, $reassign_query);
    mysqli_stmt_bind_param($reassign_stmt, "ii", $new_technician_id, $ticket_id);
    
    if (mysqli_stmt_execute($reassign_stmt)) {
        // Add to history
        $history_query = "INSERT INTO ticket_history (ticket_id, user_id, action_type, field_changed, new_value) VALUES (?, ?, 'REASSIGNED', 'assigned_to', ?)";
        $history_stmt = mysqli_prepare($conn, $history_query);
        mysqli_stmt_bind_param($history_stmt, "iii", $ticket_id, $user_id, $new_technician_id);
        mysqli_stmt_execute($history_stmt);
        mysqli_stmt_close($history_stmt);
        
        header("Location: tickets.php?success=reassignment_approved");
        exit();
    }
    mysqli_stmt_close($reassign_stmt);
}

// Get filter parameters
$filter_priority = isset($_GET['priority']) ? intval($_GET['priority']) : 0;
$filter_category = isset($_GET['category']) ? intval($_GET['category']) : 0;
$filter_status = isset($_GET['status']) ? intval($_GET['status']) : 0;
$filter_department = isset($_GET['department']) ? intval($_GET['department']) : 0;
$filter_technician = isset($_GET['technician']) ? intval($_GET['technician']) : 0;

// Build query with filters
$query = "SELECT 
    t.ticket_id,
    t.ticket_number,
    t.title,
    t.created_at,
    t.updated_at,
    t.is_reopened,
    s.status_name,
    c.category_name,
    p.priority_name,
    p.priority_level,
    u.full_name as created_by,
    d.department_name,
    COALESCE(tech.full_name, 'Unassigned') as assigned_to_name,
    t.assigned_to,
    (SELECT COUNT(*) FROM ticket_comments WHERE ticket_id = t.ticket_id) as comment_count,
    (SELECT COUNT(*) FROM ticket_attachments WHERE ticket_id = t.ticket_id) as attachment_count
FROM tickets t
LEFT JOIN statuses s ON t.status_id = s.status_id
LEFT JOIN categories c ON t.category_id = c.category_id
LEFT JOIN priorities p ON t.priority_id = p.priority_id
LEFT JOIN users u ON t.user_id = u.user_id
LEFT JOIN departments d ON u.department_id = d.department_id
LEFT JOIN users tech ON t.assigned_to = tech.user_id
WHERE 1=1";

$params = array();
$types = "";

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

if ($filter_technician > 0) {
    $query .= " AND t.assigned_to = ?";
    $params[] = $filter_technician;
    $types .= "i";
}

$query .= " ORDER BY t.is_reopened DESC, p.priority_level DESC, t.created_at DESC";

if (count($params) > 0) {
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $tickets_result = mysqli_stmt_get_result($stmt);
} else {
    $tickets_result = mysqli_query($conn, $query);
}

// Get filter options
$priorities_result = mysqli_query($conn, "SELECT priority_id, priority_name FROM priorities ORDER BY priority_level");
$categories_result = mysqli_query($conn, "SELECT category_id, category_name FROM categories WHERE is_active = 1 ORDER BY category_name");
$statuses_result = mysqli_query($conn, "SELECT status_id, status_name FROM statuses ORDER BY status_order");
$departments_result = mysqli_query($conn, "SELECT department_id, department_name FROM departments WHERE is_active = 1 ORDER BY department_name");
$technicians_result = mysqli_query($conn, "SELECT user_id, full_name FROM users WHERE role_id = 2 AND is_active = 1 ORDER BY full_name");

// Get all technicians for assignment
$all_technicians_query = "SELECT user_id, full_name FROM users WHERE role_id = 2 AND is_active = 1 ORDER BY full_name";
$all_technicians_result = mysqli_query($conn, $all_technicians_query);

// Set page title
$page_title = "Ticket Management";
$page_subtitle = "Manage all tickets in the system";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tickets - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    
    <style>
        .reopened-badge {
            background: #FEE2E2;
            color: #991B1B;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .assign-btn {
            background: var(--secondary-color);
            color: white;
            padding: 6px 12px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .assign-btn:hover {
            background: #059669;
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
        }
        
        .modal-content {
            position: relative;
            margin: 5% auto;
            width: 90%;
            max-width: 600px;
            background: white;
            border-radius: 12px;
            padding: 30px;
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <?php if (isset($_GET['success'])): ?>
                <div style="padding: 16px; background: #D1FAE5; color: #065F46; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #10B981;">
                    <i class="fas fa-check-circle"></i>
                    <?php
                    switch($_GET['success']) {
                        case 'ticket_assigned':
                            echo 'Ticket assigned successfully!';
                            break;
                        case 'reassignment_approved':
                            echo 'Ticket reassigned successfully!';
                            break;
                    }
                    ?>
                </div>
            <?php endif; ?>
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">All Tickets</h2>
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
                            <label for="technician">
                                <i class="fas fa-user-cog"></i>
                                Technician
                            </label>
                            <select id="technician" name="technician" class="form-control" onchange="document.getElementById('filterForm').submit()">
                                <option value="0">All Technicians</option>
                                <?php while ($tech = mysqli_fetch_assoc($technicians_result)): ?>
                                    <option value="<?php echo $tech['user_id']; ?>" <?php echo $filter_technician == $tech['user_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($tech['full_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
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
                            <?php if ($filter_priority > 0 || $filter_category > 0 || $filter_status > 0 || $filter_department > 0 || $filter_technician > 0): ?>
                                <a href="tickets.php" class="btn btn-secondary" style="width: 100%;">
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
                                        <div>
                                            <strong><?php echo htmlspecialchars($ticket['ticket_number']); ?></strong>
                                            <?php if ($ticket['is_reopened']): ?>
                                                <br>
                                                <span class="reopened-badge">
                                                    <i class="fas fa-redo"></i> Reopened
                                                </span>
                                            <?php endif; ?>
                                        </div>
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
                                        <div style="display: flex; gap: 5px; align-items: center;">
                                            <a href="view_ticket.php?id=<?php echo $ticket['ticket_id']; ?>" 
                                               class="btn-action" 
                                               title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($ticket['assigned_to'] == null || $ticket['status_name'] == 'Pending User'): ?>
                                                <button onclick="showAssignModal(<?php echo $ticket['ticket_id']; ?>, '<?php echo htmlspecialchars($ticket['ticket_number'], ENT_QUOTES); ?>')" 
                                                       class="assign-btn">
                                                    <i class="fas fa-user-plus"></i>
                                                    Assign
                                                </button>
                                            <?php endif; ?>
                                        </div>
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
    
    <!-- Assignment Modal -->
    <div id="assignModal" class="modal">
        <div class="modal-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3><i class="fas fa-user-plus"></i> Assign Ticket</h3>
                <button onclick="closeAssignModal()" style="background: none; border: none; font-size: 24px; cursor: pointer; color: var(--text-secondary);">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <form method="POST" id="assignForm">
                <input type="hidden" name="ticket_id" id="assign_ticket_id">
                
                <div class="form-group">
                    <label>Ticket Number</label>
                    <input type="text" class="form-control" id="assign_ticket_number" disabled>
                </div>
                
                <div class="form-group">
                    <label for="technician_id">
                        <i class="fas fa-user-cog"></i>
                        Select Technician <span class="required">*</span>
                    </label>
                    <select name="technician_id" id="technician_id" class="form-control" required>
                        <option value="">-- Select Technician --</option>
                        <?php while ($tech = mysqli_fetch_assoc($all_technicians_result)): ?>
                            <option value="<?php echo $tech['user_id']; ?>">
                                <?php echo htmlspecialchars($tech['full_name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px;">
                    <button type="button" onclick="closeAssignModal()" class="btn btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" name="assign_ticket" class="btn btn-primary">
                        <i class="fas fa-check"></i>
                        Assign Ticket
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        filterTable('searchInput', 'ticketsTable');
        
        function showAssignModal(ticketId, ticketNumber) {
            document.getElementById('assign_ticket_id').value = ticketId;
            document.getElementById('assign_ticket_number').value = ticketNumber;
            document.getElementById('assignModal').style.display = 'block';
        }
        
        function closeAssignModal() {
            document.getElementById('assignModal').style.display = 'none';
        }
        
        // Close on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeAssignModal();
            }
        });
        
        // Close on outside click
        document.getElementById('assignModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeAssignModal();
            }
        });
    </script>
</body>
</html>

<?php
if (isset($stmt)) {
    mysqli_stmt_close($stmt);
}
mysqli_close($conn);
?>