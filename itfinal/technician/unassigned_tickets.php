<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is a technician
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 2) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle claim ticket
if (isset($_POST['claim_ticket']) && isset($_POST['ticket_id'])) {
    $ticket_id = intval($_POST['ticket_id']);
    
    // Update ticket assignment
    $claim_query = "UPDATE tickets SET assigned_to = ?, status_id = 2, updated_at = NOW() WHERE ticket_id = ? AND assigned_to IS NULL";
    $claim_stmt = mysqli_prepare($conn, $claim_query);
    mysqli_stmt_bind_param($claim_stmt, "ii", $user_id, $ticket_id);
    
    if (mysqli_stmt_execute($claim_stmt)) {
        // Insert history
        $history_query = "INSERT INTO ticket_history (ticket_id, user_id, action_type, field_changed, new_value) VALUES (?, ?, 'ASSIGNED', 'assigned_to', ?)";
        $history_stmt = mysqli_prepare($conn, $history_query);
        mysqli_stmt_bind_param($history_stmt, "iii", $ticket_id, $user_id, $user_id);
        mysqli_stmt_execute($history_stmt);
        mysqli_stmt_close($history_stmt);
        
        // Insert performance record
        $perf_query = "INSERT INTO technician_performance (technician_id, ticket_id, assigned_at) VALUES (?, ?, NOW())";
        $perf_stmt = mysqli_prepare($conn, $perf_query);
        mysqli_stmt_bind_param($perf_stmt, "ii", $user_id, $ticket_id);
        mysqli_stmt_execute($perf_stmt);
        mysqli_stmt_close($perf_stmt);
        
        // Get ticket details for notification
        $ticket_info_query = "SELECT t.ticket_number, t.title, u.user_id FROM tickets t LEFT JOIN users u ON t.user_id = u.user_id WHERE t.ticket_id = ?";
        $ticket_info_stmt = mysqli_prepare($conn, $ticket_info_query);
        mysqli_stmt_bind_param($ticket_info_stmt, "i", $ticket_id);
        mysqli_stmt_execute($ticket_info_stmt);
        $ticket_info_result = mysqli_stmt_get_result($ticket_info_stmt);
        $ticket_info = mysqli_fetch_assoc($ticket_info_result);
        
        // Notify ticket creator
        $notif_message = "Your ticket #{$ticket_info['ticket_number']} has been assigned to a technician";
        $notif_query = "INSERT INTO notifications (user_id, ticket_id, title, message, notification_type) VALUES (?, ?, 'Ticket Assigned', ?, 'ASSIGNMENT')";
        $notif_stmt = mysqli_prepare($conn, $notif_query);
        mysqli_stmt_bind_param($notif_stmt, "iis", $ticket_info['user_id'], $ticket_id, $notif_message);
        mysqli_stmt_execute($notif_stmt);
        mysqli_stmt_close($notif_stmt);
        mysqli_stmt_close($ticket_info_stmt);
        
        header("Location: unassigned_tickets.php?success=ticket_claimed");
        exit();
    }
    mysqli_stmt_close($claim_stmt);
}

// Get filter parameters
$filter_priority = isset($_GET['priority']) ? intval($_GET['priority']) : 0;
$filter_category = isset($_GET['category']) ? intval($_GET['category']) : 0;
$filter_department = isset($_GET['department']) ? intval($_GET['department']) : 0;

// Build query with filters - UPDATED: Show reopened badge and sort reopened to top
$query = "SELECT 
    t.ticket_id,
    t.ticket_number,
    t.title,
    t.description,
    t.created_at,
    t.updated_at,
    t.is_reopened,
    t.reopen_count,
    s.status_name,
    c.category_name,
    p.priority_name,
    p.priority_level,
    p.color_code,
    u.full_name as created_by,
    u.email as user_email,
    d.department_name,
    (SELECT COUNT(*) FROM ticket_comments WHERE ticket_id = t.ticket_id) as comment_count,
    (SELECT COUNT(*) FROM ticket_attachments WHERE ticket_id = t.ticket_id) as attachment_count
FROM tickets t
LEFT JOIN statuses s ON t.status_id = s.status_id
LEFT JOIN categories c ON t.category_id = c.category_id
LEFT JOIN priorities p ON t.priority_id = p.priority_id
LEFT JOIN users u ON t.user_id = u.user_id
LEFT JOIN departments d ON u.department_id = d.department_id
WHERE t.assigned_to IS NULL AND t.status_id = 1";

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

if ($filter_department > 0) {
    $query .= " AND u.department_id = ?";
    $params[] = $filter_department;
    $types .= "i";
}

// IMPORTANT: Sort reopened tickets to top, then by priority, then by creation date
$query .= " ORDER BY t.is_reopened DESC, p.priority_level DESC, t.created_at ASC";

if (count($params) > 0) {
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $tickets_result = mysqli_stmt_get_result($stmt);
} else {
    $tickets_result = mysqli_query($conn, $query);
}

// Get priorities for filter
$priorities_query = "SELECT priority_id, priority_name FROM priorities ORDER BY priority_level";
$priorities_result = mysqli_query($conn, $priorities_query);

// Get categories for filter
$categories_query = "SELECT category_id, category_name FROM categories WHERE is_active = 1 ORDER BY category_name";
$categories_result = mysqli_query($conn, $categories_query);

// Get departments for filter
$departments_query = "SELECT department_id, department_name FROM departments WHERE is_active = 1 ORDER BY department_name";
$departments_result = mysqli_query($conn, $departments_query);

// Set page title
$page_title = "Unassigned Tickets";
$page_subtitle = "Claim open tickets to work on";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unassigned Tickets - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    
    <style>
        /* Reopened Badge Styles */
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
        
        /* Highlight reopened tickets */
        tr.reopened-row {
            background: #FEF3C7 !important;
        }
        
        tr.reopened-row:hover {
            background: #FDE68A !important;
        }
        
        .claim-btn {
            background: var(--secondary-color);
            color: white;
            padding: 8px 16px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
        }
        
        .claim-btn:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        
        .ticket-row {
            transition: all 0.3s ease;
        }
        
        .ticket-row:hover {
            background: var(--light-color);
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <?php if (isset($_GET['success']) && $_GET['success'] == 'ticket_claimed'): ?>
                <div style="padding: 16px; background: #D1FAE5; color: #065F46; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #10B981;">
                    <i class="fas fa-check-circle"></i>
                    Ticket claimed successfully! It has been assigned to you.
                </div>
            <?php endif; ?>
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">Unassigned Tickets</h2>
                </div>
                <button onclick="location.reload()" class="btn btn-secondary">
                    <i class="fas fa-sync-alt"></i>
                    Refresh
                </button>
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
                    </div>
                    
                    <?php if ($filter_priority > 0 || $filter_category > 0 || $filter_department > 0): ?>
                        <div style="margin-top: 10px;">
                            <a href="unassigned_tickets.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i>
                                Clear Filters
                            </a>
                        </div>
                    <?php endif; ?>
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
                            <th>Comments</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($tickets_result) > 0): ?>
                            <?php while ($ticket = mysqli_fetch_assoc($tickets_result)): ?>
                                <tr <?php echo $ticket['is_reopened'] ? 'class="reopened-row"' : 'class="ticket-row"'; ?>>
                                    <td>
                                        <div>
                                            <strong><?php echo htmlspecialchars($ticket['ticket_number']); ?></strong>
                                            <?php if ($ticket['is_reopened']): ?>
                                                <br>
                                                <span class="reopened-badge">
                                                    <i class="fas fa-redo"></i> Reopened (<?php echo $ticket['reopen_count']; ?>x)
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="max-width: 250px;">
                                            <?php echo htmlspecialchars($ticket['title']); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div>
                                            <?php echo htmlspecialchars($ticket['created_by']); ?>
                                            <br>
                                            <small style="color: var(--text-secondary);">
                                                <?php echo htmlspecialchars($ticket['user_email']); ?>
                                            </small>
                                        </div>
                                    </td>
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
                                            <button 
                                                onclick="showQuickView(<?php echo $ticket['ticket_id']; ?>)"
                                                class="btn-action" 
                                                title="Quick View">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <?php if ($ticket['attachment_count'] > 0): ?>
                                                <span class="btn-action" 
                                                      title="<?php echo $ticket['attachment_count']; ?> attachment(s)"
                                                      style="background: var(--info-color); color: white;">
                                                    <i class="fas fa-paperclip"></i>
                                                </span>
                                            <?php endif; ?>
                                            <form method="POST" style="display: inline;" onsubmit="return confirm('Claim this ticket?')">
                                                <input type="hidden" name="ticket_id" value="<?php echo $ticket['ticket_id']; ?>">
                                                <button type="submit" name="claim_ticket" class="claim-btn">
                                                    <i class="fas fa-hand-paper"></i>
                                                    Claim
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9">
                                    <div class="empty-state">
                                        <i class="fas fa-check-circle"></i>
                                        <p>No unassigned tickets</p>
                                        <small style="color: var(--text-secondary);">All tickets have been assigned or there are no open tickets</small>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Quick View Modal -->
    <div id="quickViewModal" style="display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); animation: fadeIn 0.3s ease;">
        <div style="position: relative; margin: 5% auto; width: 90%; max-width: 800px; background: white; border-radius: 12px; padding: 30px; animation: slideDown 0.3s ease;">
            <button onclick="closeQuickView()" style="position: absolute; top: 15px; right: 15px; background: none; border: none; font-size: 24px; cursor: pointer; color: var(--text-secondary);">
                <i class="fas fa-times"></i>
            </button>
            <div id="quickViewContent">
                <div style="text-align: center; padding: 40px;">
                    <i class="fas fa-spinner fa-spin" style="font-size: 48px; color: var(--primary-color);"></i>
                    <p style="margin-top: 20px;">Loading ticket details...</p>
                </div>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        filterTable('searchInput', 'ticketsTable');
        
        function showQuickView(ticketId) {
            const modal = document.getElementById('quickViewModal');
            const content = document.getElementById('quickViewContent');
            
            modal.style.display = 'block';
            
            fetch(`get_ticket_details.php?id=${ticketId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const ticket = data.ticket;
                        const reopenedBadge = ticket.is_reopened ? `<span class="reopened-badge"><i class="fas fa-redo"></i> Reopened (${ticket.reopen_count}x)</span>` : '';
                        
                        content.innerHTML = `
                            <h2 style="margin-bottom: 20px; color: var(--primary-color);">
                                <i class="fas fa-ticket-alt"></i> ${ticket.ticket_number}
                            </h2>
                            <div style="margin-bottom: 20px;">
                                <h3 style="font-size: 20px; margin-bottom: 10px;">${ticket.title}</h3>
                                <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 15px;">
                                    <span class="badge-status status-open">${ticket.status_name}</span>
                                    <span class="badge-priority priority-${ticket.priority_name.toLowerCase()}">${ticket.priority_name}</span>
                                    <span class="badge-category">${ticket.category_name}</span>
                                    ${reopenedBadge}
                                </div>
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 20px; padding: 15px; background: var(--light-color); border-radius: 8px;">
                                <div>
                                    <small style="color: var(--text-secondary);">Created By</small>
                                    <div style="font-weight: 600;">${ticket.created_by}</div>
                                    <small>${ticket.user_email}</small>
                                </div>
                                <div>
                                    <small style="color: var(--text-secondary);">Department</small>
                                    <div style="font-weight: 600;">${ticket.department_name}</div>
                                </div>
                                <div>
                                    <small style="color: var(--text-secondary);">Created</small>
                                    <div style="font-weight: 600;">${new Date(ticket.created_at).toLocaleDateString()}</div>
                                </div>
                            </div>
                            <div style="margin-bottom: 20px;">
                                <h4 style="margin-bottom: 10px; color: var(--text-primary);">Description</h4>
                                <div style="padding: 15px; background: var(--light-color); border-radius: 8px; line-height: 1.6;">
                                    ${ticket.description.replace(/\n/g, '<br>')}
                                </div>
                            </div>
                            <div style="display: flex; gap: 10px; justify-content: flex-end;">
                                <button onclick="closeQuickView()" class="btn btn-secondary">
                                    Close
                                </button>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Claim this ticket?')">
                                    <input type="hidden" name="ticket_id" value="${ticket.ticket_id}">
                                    <button type="submit" name="claim_ticket" class="btn btn-primary">
                                        <i class="fas fa-hand-paper"></i> Claim Ticket
                                    </button>
                                </form>
                            </div>
                        `;
                    } else {
                        content.innerHTML = `
                            <div style="text-align: center; padding: 40px;">
                                <i class="fas fa-exclamation-circle" style="font-size: 48px; color: var(--danger-color);"></i>
                                <p style="margin-top: 20px;">Failed to load ticket details</p>
                                <button onclick="closeQuickView()" class="btn btn-secondary" style="margin-top: 15px;">Close</button>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    content.innerHTML = `
                        <div style="text-align: center; padding: 40px;">
                            <i class="fas fa-exclamation-circle" style="font-size: 48px; color: var(--danger-color);"></i>
                            <p style="margin-top: 20px;">Error loading ticket</p>
                            <button onclick="closeQuickView()" class="btn btn-secondary" style="margin-top: 15px;">Close</button>
                        </div>
                    `;
                });
        }
        
        function closeQuickView() {
            document.getElementById('quickViewModal').style.display = 'none';
        }
        
        // Close on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeQuickView();
            }
        });
        
        // Close on outside click
        document.getElementById('quickViewModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeQuickView();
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