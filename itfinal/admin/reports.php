<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 1) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get filter parameters
$filter_department = isset($_GET['department']) ? intval($_GET['department']) : 0;
$filter_status = isset($_GET['status']) ? intval($_GET['status']) : 0;
$filter_priority = isset($_GET['priority']) ? intval($_GET['priority']) : 0;
$filter_technician = isset($_GET['technician']) ? intval($_GET['technician']) : 0;
$filter_date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$filter_date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Build query with filters
$query = "SELECT 
    t.ticket_id,
    t.ticket_number,
    t.title,
    t.created_at,
    t.updated_at,
    t.resolved_at,
    s.status_name,
    c.category_name,
    p.priority_name,
    u.full_name as created_by,
    d.department_name,
    COALESCE(tech.full_name, 'Unassigned') as assigned_to_name,
    CASE 
        WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, t.created_at, t.resolved_at)
        ELSE NULL
    END as resolution_hours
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

if ($filter_department > 0) {
    $query .= " AND u.department_id = ?";
    $params[] = $filter_department;
    $types .= "i";
}

if ($filter_status > 0) {
    $query .= " AND t.status_id = ?";
    $params[] = $filter_status;
    $types .= "i";
}

if ($filter_priority > 0) {
    $query .= " AND t.priority_id = ?";
    $params[] = $filter_priority;
    $types .= "i";
}

if ($filter_technician > 0) {
    $query .= " AND t.assigned_to = ?";
    $params[] = $filter_technician;
    $types .= "i";
}

if (!empty($filter_date_from)) {
    $query .= " AND DATE(t.created_at) >= ?";
    $params[] = $filter_date_from;
    $types .= "s";
}

if (!empty($filter_date_to)) {
    $query .= " AND DATE(t.created_at) <= ?";
    $params[] = $filter_date_to;
    $types .= "s";
}

$query .= " ORDER BY t.created_at DESC";

if (count($params) > 0) {
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $tickets_result = mysqli_stmt_get_result($stmt);
} else {
    $tickets_result = mysqli_query($conn, $query);
}

// Get filter options
$departments_result = mysqli_query($conn, "SELECT department_id, department_name FROM departments WHERE is_active = 1 ORDER BY department_name");
$statuses_result = mysqli_query($conn, "SELECT status_id, status_name FROM statuses ORDER BY status_order");
$priorities_result = mysqli_query($conn, "SELECT priority_id, priority_name FROM priorities ORDER BY priority_level");
$technicians_result = mysqli_query($conn, "SELECT user_id, full_name FROM users WHERE role_id = 2 AND is_active = 1 ORDER BY full_name");

// Calculate summary statistics
$total_tickets = mysqli_num_rows($tickets_result);
$total_resolved = 0;
$total_resolution_time = 0;
$resolved_count = 0;

mysqli_data_seek($tickets_result, 0);
while ($ticket = mysqli_fetch_assoc($tickets_result)) {
    if ($ticket['status_name'] == 'Resolved' || $ticket['status_name'] == 'Closed') {
        $total_resolved++;
        if ($ticket['resolved_at'] && $ticket['resolution_hours'] !== null) {
            $total_resolution_time += $ticket['resolution_hours'];
            $resolved_count++;
        }
    }
}

$avg_resolution_time = $resolved_count > 0 ? round($total_resolution_time / $resolved_count, 2) : 0;
$resolution_rate = $total_tickets > 0 ? round(($total_resolved / $total_tickets) * 100, 1) : 0;

// Get filter labels for display
$filter_labels = array();
if ($filter_department > 0) {
    $dept_query = "SELECT department_name FROM departments WHERE department_id = ?";
    $dept_stmt = mysqli_prepare($conn, $dept_query);
    mysqli_stmt_bind_param($dept_stmt, "i", $filter_department);
    mysqli_stmt_execute($dept_stmt);
    $dept_result = mysqli_stmt_get_result($dept_stmt);
    if ($dept_row = mysqli_fetch_assoc($dept_result)) {
        $filter_labels[] = "Department: " . $dept_row['department_name'];
    }
    mysqli_stmt_close($dept_stmt);
}

if ($filter_status > 0) {
    $status_query = "SELECT status_name FROM statuses WHERE status_id = ?";
    $status_stmt = mysqli_prepare($conn, $status_query);
    mysqli_stmt_bind_param($status_stmt, "i", $filter_status);
    mysqli_stmt_execute($status_stmt);
    $status_result = mysqli_stmt_get_result($status_stmt);
    if ($status_row = mysqli_fetch_assoc($status_result)) {
        $filter_labels[] = "Status: " . $status_row['status_name'];
    }
    mysqli_stmt_close($status_stmt);
}

if ($filter_priority > 0) {
    $priority_query = "SELECT priority_name FROM priorities WHERE priority_id = ?";
    $priority_stmt = mysqli_prepare($conn, $priority_query);
    mysqli_stmt_bind_param($priority_stmt, "i", $filter_priority);
    mysqli_stmt_execute($priority_stmt);
    $priority_result = mysqli_stmt_get_result($priority_stmt);
    if ($priority_row = mysqli_fetch_assoc($priority_result)) {
        $filter_labels[] = "Priority: " . $priority_row['priority_name'];
    }
    mysqli_stmt_close($priority_stmt);
}

if ($filter_technician > 0) {
    $tech_query = "SELECT full_name FROM users WHERE user_id = ?";
    $tech_stmt = mysqli_prepare($conn, $tech_query);
    mysqli_stmt_bind_param($tech_stmt, "i", $filter_technician);
    mysqli_stmt_execute($tech_stmt);
    $tech_result = mysqli_stmt_get_result($tech_stmt);
    if ($tech_row = mysqli_fetch_assoc($tech_result)) {
        $filter_labels[] = "Technician: " . $tech_row['full_name'];
    }
    mysqli_stmt_close($tech_stmt);
}

if (!empty($filter_date_from)) {
    $filter_labels[] = "From: " . date('M d, Y', strtotime($filter_date_from));
}

if (!empty($filter_date_to)) {
    $filter_labels[] = "To: " . date('M d, Y', strtotime($filter_date_to));
}

// Reset result pointer
mysqli_data_seek($tickets_result, 0);

// Set page title
$page_title = "Reports";
$page_subtitle = "Generate and view system reports";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/forms.css">
    
    <style>
        /* Print Stylesheet - Standard Requirements */
        @media print {
            /* Hide non-printable elements */
            .sidebar,
            .topbar,
            .btn,
            .form-card,
            .page-header > div:last-child,
            .no-print {
                display: none !important;
            }
            
            /* Reset layout for print */
            body {
                background: white !important;
            }
            
            .main-content {
                margin-left: 0 !important;
                padding: 0 !important;
            }
            
            .dashboard-container {
                padding: 0 !important;
                max-width: 100% !important;
            }
            
            /* Report Header */
            .print-header {
                display: block !important;
                text-align: center;
                margin-bottom: 20px;
                padding-bottom: 10px;
                border-bottom: 2px solid #000;
            }
            
            .print-title {
                font-size: 18pt;
                font-weight: bold;
                margin-bottom: 5px;
            }
            
            .print-date {
                font-size: 10pt;
                color: #666;
            }
            
            /* Filter Summary */
            .filter-summary {
                display: block !important;
                margin-bottom: 15px;
                padding: 10px;
                background: #f5f5f5;
                border: 1px solid #ddd;
                font-size: 10pt;
            }
            
            /* Summary Stats */
            .summary-stats {
                display: table !important;
                width: 100%;
                margin-bottom: 15px;
                border-collapse: collapse;
            }
            
            .summary-stats td {
                border: 1px solid #000;
                padding: 8px;
                font-size: 10pt;
            }
            
            .summary-stats strong {
                font-size: 14pt;
            }
            
            /* Table Styling */
            .table-container {
                box-shadow: none !important;
                overflow: visible !important;
                border: none !important;
            }
            
            .data-table {
                width: 100% !important;
                border-collapse: collapse !important;
                font-size: 10pt !important;
                page-break-inside: auto !important;
            }
            
            .data-table thead {
                display: table-header-group !important;
                background: #f0f0f0 !important;
            }
            
            .data-table thead th {
                border: 1px solid #000 !important;
                padding: 8px 4px !important;
                font-weight: bold !important;
                text-align: left !important;
                background: #e0e0e0 !important;
                color: #000 !important;
            }
            
            .data-table tbody {
                display: table-row-group !important;
            }
            
            .data-table tr {
                page-break-inside: avoid !important;
                page-break-after: auto !important;
            }
            
            .data-table td {
                border: 1px solid #000 !important;
                padding: 6px 4px !important;
                text-align: left !important;
            }
            
            /* Remove background colors and badges for print */
            .badge-status,
            .badge-priority,
            .badge-category {
                background: none !important;
                border: 1px solid #000 !important;
                padding: 2px 4px !important;
                color: #000 !important;
                display: inline-block !important;
            }
            
            /* Page settings */
            @page {
                size: auto;
                margin: 1cm;
            }
            
            /* Ensure no horizontal overflow */
            * {
                max-width: 100% !important;
            }
        }
        
        /* Screen-only elements */
        .print-header {
            display: none;
        }
        
        .filter-summary {
            display: none;
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <!-- Print Header (hidden on screen) -->
            <div class="print-header">
                <div class="print-title">E-Corporation IT Support - Ticket Report</div>
                <div class="print-date">Generated: <?php echo date('F d, Y h:i A'); ?></div>
            </div>
            
            <!-- Filter Summary (hidden on screen) -->
            <?php if (!empty($filter_labels)): ?>
            <div class="filter-summary">
                <strong>Applied Filters:</strong> <?php echo implode(' | ', $filter_labels); ?>
            </div>
            <?php else: ?>
            <div class="filter-summary">
                <strong>Showing:</strong> All Tickets
            </div>
            <?php endif; ?>
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">Generate Reports</h2>
                </div>
                <button onclick="window.print()" class="btn btn-primary">
                    <i class="fas fa-print"></i>
                    Print Report
                </button>
            </div>
            
            <!-- Filters -->
            <div class="form-card no-print">
                <h3 style="margin-bottom: 20px;">Report Filters</h3>
                <form method="GET" id="filterForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="department">
                                <i class="fas fa-building"></i>
                                Department
                            </label>
                            <select id="department" name="department" class="form-control">
                                <option value="0">All Departments</option>
                                <?php 
                                mysqli_data_seek($departments_result, 0);
                                while ($dept = mysqli_fetch_assoc($departments_result)): 
                                ?>
                                    <option value="<?php echo $dept['department_id']; ?>" <?php echo $filter_department == $dept['department_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($dept['department_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="status">
                                <i class="fas fa-info-circle"></i>
                                Status
                            </label>
                            <select id="status" name="status" class="form-control">
                                <option value="0">All Statuses</option>
                                <?php 
                                mysqli_data_seek($statuses_result, 0);
                                while ($status = mysqli_fetch_assoc($statuses_result)): 
                                ?>
                                    <option value="<?php echo $status['status_id']; ?>" <?php echo $filter_status == $status['status_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($status['status_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="priority">
                                <i class="fas fa-exclamation-triangle"></i>
                                Priority
                            </label>
                            <select id="priority" name="priority" class="form-control">
                                <option value="0">All Priorities</option>
                                <?php 
                                mysqli_data_seek($priorities_result, 0);
                                while ($priority = mysqli_fetch_assoc($priorities_result)): 
                                ?>
                                    <option value="<?php echo $priority['priority_id']; ?>" <?php echo $filter_priority == $priority['priority_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($priority['priority_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="technician">
                                <i class="fas fa-user-cog"></i>
                                Technician
                            </label>
                            <select id="technician" name="technician" class="form-control">
                                <option value="0">All Technicians</option>
                                <?php 
                                mysqli_data_seek($technicians_result, 0);
                                while ($tech = mysqli_fetch_assoc($technicians_result)): 
                                ?>
                                    <option value="<?php echo $tech['user_id']; ?>" <?php echo $filter_technician == $tech['user_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($tech['full_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="date_from">
                                <i class="fas fa-calendar"></i>
                                Date From
                            </label>
                            <input type="date" id="date_from" name="date_from" class="form-control" value="<?php echo htmlspecialchars($filter_date_from); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="date_to">
                                <i class="fas fa-calendar"></i>
                                Date To
                            </label>
                            <input type="date" id="date_to" name="date_to" class="form-control" value="<?php echo htmlspecialchars($filter_date_to); ?>">
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i>
                            Apply Filters
                        </button>
                        
                        <?php if ($filter_department > 0 || $filter_status > 0 || $filter_priority > 0 || $filter_technician > 0 || !empty($filter_date_from) || !empty($filter_date_to)): ?>
                            <a href="reports.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i>
                                Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            
            <!-- Summary Statistics (prints as table) -->
            <table class="summary-stats">
                <tr>
                    <td style="text-align: center;">
                        <div style="font-size: 11px; color: #666;">Total Tickets</div>
                        <strong><?php echo $total_tickets; ?></strong>
                    </td>
                    <td style="text-align: center;">
                        <div style="font-size: 11px; color: #666;">Resolved</div>
                        <strong><?php echo $total_resolved; ?></strong>
                    </td>
                    <td style="text-align: center;">
                        <div style="font-size: 11px; color: #666;">Avg Resolution Time</div>
                        <strong><?php echo $avg_resolution_time; ?>h</strong>
                    </td>
                    <td style="text-align: center;">
                        <div style="font-size: 11px; color: #666;">Resolution Rate</div>
                        <strong><?php echo $resolution_rate; ?>%</strong>
                    </td>
                </tr>
            </table>
            
            <!-- Report Table -->
            <div class="table-container">
                <table class="data-table">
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
                            <th>Created</th>
                            <th>Resolution (hrs)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($total_tickets > 0): ?>
                            <?php while ($ticket = mysqli_fetch_assoc($tickets_result)): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($ticket['ticket_number']); ?></td>
                                    <td><?php echo htmlspecialchars($ticket['title']); ?></td>
                                    <td><?php echo htmlspecialchars($ticket['created_by']); ?></td>
                                    <td><?php echo htmlspecialchars($ticket['department_name']); ?></td>
                                    <td><?php echo htmlspecialchars($ticket['category_name']); ?></td>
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
                                        <?php if ($ticket['resolution_hours'] !== null): ?>
                                            <?php echo $ticket['resolution_hours']; ?>h
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" style="text-align: center;">No tickets found matching the selected filters</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
</body>
</html>

<?php
if (isset($stmt)) {
    mysqli_stmt_close($stmt);
}
mysqli_close($conn);
?>