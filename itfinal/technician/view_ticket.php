<?php
session_start();
require_once '../db_connect.php';
require_once '../email_config.php';
require_once '../email_templates.php';

// Check if user is logged in and is a technician
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 2) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$ticket_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// FIXED: Verify ticket belongs to current technician before allowing any operations
$verify_query = "SELECT assigned_to, status_id FROM tickets WHERE ticket_id = ?";
$verify_stmt = mysqli_prepare($conn, $verify_query);
mysqli_stmt_bind_param($verify_stmt, "i", $ticket_id);
mysqli_stmt_execute($verify_stmt);
$verify_result = mysqli_stmt_get_result($verify_stmt);

if (mysqli_num_rows($verify_result) == 0) {
    mysqli_stmt_close($verify_stmt);
    header("Location: assigned_tickets.php?error=ticket_not_found");
    exit();
}

$verify_data = mysqli_fetch_assoc($verify_result);
mysqli_stmt_close($verify_stmt);

// FIXED: Only allow access if ticket is assigned to current technician
if ($verify_data['assigned_to'] != $user_id) {
    header("Location: assigned_tickets.php?error=access_denied");
    exit();
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status'])) {
    $new_status = intval($_POST['status_id']);
    $resolution_comment = isset($_POST['resolution_comment']) ? sanitize_input($_POST['resolution_comment']) : '';
    
    // Validate status transition
    $current_status_query = "SELECT status_id FROM tickets WHERE ticket_id = ?";
    $current_status_stmt = mysqli_prepare($conn, $current_status_query);
    mysqli_stmt_bind_param($current_status_stmt, "i", $ticket_id);
    mysqli_stmt_execute($current_status_stmt);
    $current_status_result = mysqli_stmt_get_result($current_status_stmt);
    $current_status_data = mysqli_fetch_assoc($current_status_result);
    $current_status = $current_status_data['status_id'];
    mysqli_stmt_close($current_status_stmt);
    
    // FIXED: Prevent editing of closed or cancelled tickets
    $valid_transition = true;
    if ($current_status == 5 || $current_status == 6 || $current_status == 7) {
        $valid_transition = false;
        $error_message = "Cannot update resolved, closed, or cancelled tickets!";
    }
    
    if ($valid_transition) {
        // FIXED: When technician marks as resolved (5), automatically close it (6)
        $final_status = ($new_status == 5) ? 6 : $new_status;
        
        $update_query = "UPDATE tickets SET status_id = ?, updated_at = NOW()";
        
        // Set resolved_at and closed_at timestamp if status is resolved
        if ($new_status == 5) {
            $update_query .= ", resolved_at = NOW(), closed_at = NOW()";
        }
        
        $update_query .= " WHERE ticket_id = ?";
        
        $update_stmt = mysqli_prepare($conn, $update_query);
        mysqli_stmt_bind_param($update_stmt, "ii", $final_status, $ticket_id);
        
        if (mysqli_stmt_execute($update_stmt)) {
            // Add to history
            $history_query = "INSERT INTO ticket_history (ticket_id, user_id, action_type, field_changed, new_value, comment) VALUES (?, ?, 'STATUS_CHANGE', 'status_id', ?, ?)";
            $history_stmt = mysqli_prepare($conn, $history_query);
            mysqli_stmt_bind_param($history_stmt, "iiss", $ticket_id, $user_id, $final_status, $resolution_comment);
            mysqli_stmt_execute($history_stmt);
            mysqli_stmt_close($history_stmt);
            
            // If resolved, update performance and send email
            if ($new_status == 5) {
                $perf_query = "UPDATE technician_performance SET resolved_at = NOW(), resolution_time_minutes = TIMESTAMPDIFF(MINUTE, assigned_at, NOW()) WHERE ticket_id = ? AND technician_id = ? AND resolved_at IS NULL ORDER BY assigned_at DESC LIMIT 1";
                $perf_stmt = mysqli_prepare($conn, $perf_query);
                mysqli_stmt_bind_param($perf_stmt, "ii", $ticket_id, $user_id);
                mysqli_stmt_execute($perf_stmt);
                mysqli_stmt_close($perf_stmt);
                
                // ===== SEND RESOLUTION EMAIL =====
                $email_data_query = "SELECT 
                    t.ticket_number,
                    t.title,
                    u.full_name as user_name,
                    u.email as user_email,
                    c.category_name,
                    p.priority_name,
                    tech.full_name as technician_name
                FROM tickets t
                LEFT JOIN users u ON t.user_id = u.user_id
                LEFT JOIN categories c ON t.category_id = c.category_id
                LEFT JOIN priorities p ON t.priority_id = p.priority_id
                LEFT JOIN users tech ON t.assigned_to = tech.user_id
                WHERE t.ticket_id = ?";
                
                $email_data_stmt = mysqli_prepare($conn, $email_data_query);
                mysqli_stmt_bind_param($email_data_stmt, "i", $ticket_id);
                mysqli_stmt_execute($email_data_stmt);
                $email_data_result = mysqli_stmt_get_result($email_data_stmt);
                $email_data = mysqli_fetch_assoc($email_data_result);
                mysqli_stmt_close($email_data_stmt);
                
                $base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
                $script_path = dirname(dirname($_SERVER['PHP_SELF']));
                $ticket_url = $base_url . $script_path . "/employee/view_ticket.php?id=" . $ticket_id;
                
                $final_resolution_comment = !empty($resolution_comment) ? 
                    $resolution_comment : 
                    "Your ticket has been resolved. Please review the solution and let us know if you need further assistance.";
                
                $htmlBody = getTicketResolvedEmail(
                    $email_data['user_name'],
                    $email_data['ticket_number'],
                    $email_data['title'],
                    $email_data['priority_name'],
                    $email_data['category_name'],
                    $email_data['technician_name'],
                    $final_resolution_comment,
                    date('F d, Y h:i A'),
                    $ticket_url
                );
                
                $email_sent = sendEmail(
                    $email_data['user_email'],
                    $email_data['user_name'],
                    'Ticket Resolved - ' . $email_data['ticket_number'],
                    $htmlBody
                );
                
                if ($email_sent) {
                    error_log("Resolution email sent successfully to: " . $email_data['user_email']);
                } else {
                    error_log("Failed to send resolution email to: " . $email_data['user_email']);
                }
            }
            
            // Notify ticket creator about status change
            $ticket_info_query = "SELECT user_id, ticket_number FROM tickets WHERE ticket_id = ?";
            $ticket_info_stmt = mysqli_prepare($conn, $ticket_info_query);
            mysqli_stmt_bind_param($ticket_info_stmt, "i", $ticket_id);
            mysqli_stmt_execute($ticket_info_stmt);
            $ticket_info_result = mysqli_stmt_get_result($ticket_info_stmt);
            $ticket_info = mysqli_fetch_assoc($ticket_info_result);
            
            $status_name_query = "SELECT status_name FROM statuses WHERE status_id = ?";
            $status_name_stmt = mysqli_prepare($conn, $status_name_query);
            mysqli_stmt_bind_param($status_name_stmt, "i", $final_status);
            mysqli_stmt_execute($status_name_stmt);
            $status_name_result = mysqli_stmt_get_result($status_name_stmt);
            $status_name_data = mysqli_fetch_assoc($status_name_result);
            
            $notif_message = "Your ticket #{$ticket_info['ticket_number']} status has been updated to {$status_name_data['status_name']}";
            $notif_query = "INSERT INTO notifications (user_id, ticket_id, title, message, notification_type) VALUES (?, ?, 'Status Updated', ?, 'STATUS')";
            $notif_stmt = mysqli_prepare($conn, $notif_query);
            mysqli_stmt_bind_param($notif_stmt, "iis", $ticket_info['user_id'], $ticket_id, $notif_message);
            mysqli_stmt_execute($notif_stmt);
            mysqli_stmt_close($notif_stmt);
            mysqli_stmt_close($status_name_stmt);
            mysqli_stmt_close($ticket_info_stmt);
            
            $success_param = ($new_status == 5 && $email_sent) ? 'status_updated_email_sent' : 'status_updated';
            header("Location: view_ticket.php?id=$ticket_id&success=$success_param");
            exit();
        }
        mysqli_stmt_close($update_stmt);
    }
}

// Handle time tracking
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['log_time'])) {
    $time_spent = intval($_POST['time_spent']);
    $time_notes = sanitize_input($_POST['time_notes']);
    
    if ($time_spent > 0) {
        $time_query = "UPDATE technician_performance SET resolution_time_minutes = resolution_time_minutes + ? WHERE ticket_id = ? AND technician_id = ? AND resolved_at IS NULL ORDER BY assigned_at DESC LIMIT 1";
        $time_stmt = mysqli_prepare($conn, $time_query);
        mysqli_stmt_bind_param($time_stmt, "iii", $time_spent, $ticket_id, $user_id);
        
        if (mysqli_stmt_execute($time_stmt)) {
            $history_query = "INSERT INTO ticket_history (ticket_id, user_id, action_type, comment) VALUES (?, ?, 'TIME_LOGGED', ?)";
            $history_stmt = mysqli_prepare($conn, $history_query);
            $time_comment = "Logged $time_spent minutes: $time_notes";
            mysqli_stmt_bind_param($history_stmt, "iis", $ticket_id, $user_id, $time_comment);
            mysqli_stmt_execute($history_stmt);
            mysqli_stmt_close($history_stmt);
            
            header("Location: view_ticket.php?id=$ticket_id&success=time_logged");
            exit();
        }
        mysqli_stmt_close($time_stmt);
    }
}

// Handle reassignment request
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['request_reassignment'])) {
    $reassign_reason = sanitize_input($_POST['reassign_reason']);
    
    if (!empty($reassign_reason)) {
        $reassign_query = "UPDATE tickets SET status_id = 4, updated_at = NOW() WHERE ticket_id = ?";
        $reassign_stmt = mysqli_prepare($conn, $reassign_query);
        mysqli_stmt_bind_param($reassign_stmt, "i", $ticket_id);
        
        if (mysqli_stmt_execute($reassign_stmt)) {
            $history_query = "INSERT INTO ticket_history (ticket_id, user_id, action_type, comment) VALUES (?, ?, 'REASSIGNMENT_REQUESTED', ?)";
            $history_stmt = mysqli_prepare($conn, $history_query);
            mysqli_stmt_bind_param($history_stmt, "iis", $ticket_id, $user_id, $reassign_reason);
            mysqli_stmt_execute($history_stmt);
            mysqli_stmt_close($history_stmt);
            
            $admin_query = "SELECT user_id FROM users WHERE role_id = 1 AND is_active = 1";
            $admin_result = mysqli_query($conn, $admin_query);
            
            $ticket_info_query = "SELECT ticket_number FROM tickets WHERE ticket_id = ?";
            $ticket_info_stmt = mysqli_prepare($conn, $ticket_info_query);
            mysqli_stmt_bind_param($ticket_info_stmt, "i", $ticket_id);
            mysqli_stmt_execute($ticket_info_stmt);
            $ticket_info_result = mysqli_stmt_get_result($ticket_info_stmt);
            $ticket_info = mysqli_fetch_assoc($ticket_info_result);
            
            while ($admin = mysqli_fetch_assoc($admin_result)) {
                $notif_message = "Technician {$_SESSION['full_name']} requested reassignment for ticket #{$ticket_info['ticket_number']}";
                $notif_query = "INSERT INTO notifications (user_id, ticket_id, title, message, notification_type) VALUES (?, ?, 'Reassignment Request', ?, 'REASSIGNMENT')";
                $notif_stmt = mysqli_prepare($conn, $notif_query);
                mysqli_stmt_bind_param($notif_stmt, "iis", $admin['user_id'], $ticket_id, $notif_message);
                mysqli_stmt_execute($notif_stmt);
                mysqli_stmt_close($notif_stmt);
            }
            mysqli_stmt_close($ticket_info_stmt);
            
            header("Location: view_ticket.php?id=$ticket_id&success=reassignment_requested");
            exit();
        }
        mysqli_stmt_close($reassign_stmt);
    }
}

// Handle comment submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_comment'])) {
    $comment = sanitize_input($_POST['comment']);
    $is_internal = isset($_POST['is_internal']) ? 1 : 0;
    
    if (!empty($comment)) {
        $comment_query = "INSERT INTO ticket_comments (ticket_id, user_id, comment, is_internal) VALUES (?, ?, ?, ?)";
        $comment_stmt = mysqli_prepare($conn, $comment_query);
        mysqli_stmt_bind_param($comment_stmt, "iisi", $ticket_id, $user_id, $comment, $is_internal);
        
        if (mysqli_stmt_execute($comment_stmt)) {
            $history_query = "INSERT INTO ticket_history (ticket_id, user_id, action_type, comment) VALUES (?, ?, 'COMMENT', ?)";
            $history_stmt = mysqli_prepare($conn, $history_query);
            mysqli_stmt_bind_param($history_stmt, "iis", $ticket_id, $user_id, $comment);
            mysqli_stmt_execute($history_stmt);
            mysqli_stmt_close($history_stmt);
            
            if ($is_internal == 0) {
                $ticket_info_query = "SELECT user_id, ticket_number FROM tickets WHERE ticket_id = ?";
                $ticket_info_stmt = mysqli_prepare($conn, $ticket_info_query);
                mysqli_stmt_bind_param($ticket_info_stmt, "i", $ticket_id);
                mysqli_stmt_execute($ticket_info_stmt);
                $ticket_info_result = mysqli_stmt_get_result($ticket_info_stmt);
                $ticket_info = mysqli_fetch_assoc($ticket_info_result);
                
                $notif_message = "Technician added a comment to your ticket #{$ticket_info['ticket_number']}";
                $notif_query = "INSERT INTO notifications (user_id, ticket_id, title, message, notification_type) VALUES (?, ?, 'New Comment', ?, 'COMMENT')";
                $notif_stmt = mysqli_prepare($conn, $notif_query);
                mysqli_stmt_bind_param($notif_stmt, "iis", $ticket_info['user_id'], $ticket_id, $notif_message);
                mysqli_stmt_execute($notif_stmt);
                mysqli_stmt_close($notif_stmt);
                mysqli_stmt_close($ticket_info_stmt);
            }
            
            header("Location: view_ticket.php?id=$ticket_id&success=comment_added");
            exit();
        }
        mysqli_stmt_close($comment_stmt);
    }
}

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['upload_attachment']) && isset($_FILES['attachment'])) {
    if ($_FILES['attachment']['error'] == UPLOAD_ERR_OK) {
        $upload_dir = '../assets/uploads/';
        
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_name = basename($_FILES['attachment']['name']);
        $file_tmp = $_FILES['attachment']['tmp_name'];
        $file_size = $_FILES['attachment']['size'];
        $file_type = $_FILES['attachment']['type'];
        
        if ($file_size <= 5242880) {
            $allowed_extensions = array('jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'txt', 'log', 'csv', 'xls', 'xlsx');
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            
            if (!in_array($file_ext, $allowed_extensions)) {
                $error_message = "Invalid file type! Allowed types: " . implode(', ', $allowed_extensions);
            } else {
                $unique_name = time() . '_' . uniqid() . '_' . $file_name;
                $file_path = $upload_dir . $unique_name;
                
                if (move_uploaded_file($file_tmp, $file_path)) {
                    $attach_query = "INSERT INTO ticket_attachments (ticket_id, user_id, file_name, file_path, file_type, file_size) VALUES (?, ?, ?, ?, ?, ?)";
                    $attach_stmt = mysqli_prepare($conn, $attach_query);
                    mysqli_stmt_bind_param($attach_stmt, "iisssi", $ticket_id, $user_id, $file_name, $file_path, $file_type, $file_size);
                    
                    if (mysqli_stmt_execute($attach_stmt)) {
                        $history_query = "INSERT INTO ticket_history (ticket_id, user_id, action_type, comment) VALUES (?, ?, 'ATTACHMENT_ADDED', ?)";
                        $history_stmt = mysqli_prepare($conn, $history_query);
                        $attach_comment = "Uploaded file: $file_name";
                        mysqli_stmt_bind_param($history_stmt, "iis", $ticket_id, $user_id, $attach_comment);
                        mysqli_stmt_execute($history_stmt);
                        mysqli_stmt_close($history_stmt);
                        
                        header("Location: view_ticket.php?id=$ticket_id&success=attachment_uploaded");
                        exit();
                    }
                    mysqli_stmt_close($attach_stmt);
                } else {
                    $error_message = "Failed to upload file!";
                }
            }
        } else {
            $error_message = "File size exceeds 5MB limit!";
        }
    } else {
        $error_message = "File upload error: " . $_FILES['attachment']['error'];
    }
}

// Get ticket details
$ticket_query = "SELECT 
    t.*,
    s.status_name,
    s.is_closed,
    c.category_name,
    p.priority_name,
    p.color_code,
    u.full_name as created_by_name,
    u.email as created_by_email,
    u.phone as created_by_phone,
    d.department_name,
    COALESCE(tech.full_name, 'Unassigned') as assigned_to_name
FROM tickets t
LEFT JOIN statuses s ON t.status_id = s.status_id
LEFT JOIN categories c ON t.category_id = c.category_id
LEFT JOIN priorities p ON t.priority_id = p.priority_id
LEFT JOIN users u ON t.user_id = u.user_id
LEFT JOIN departments d ON u.department_id = d.department_id
LEFT JOIN users tech ON t.assigned_to = tech.user_id
WHERE t.ticket_id = ?";

$ticket_stmt = mysqli_prepare($conn, $ticket_query);
mysqli_stmt_bind_param($ticket_stmt, "i", $ticket_id);
mysqli_stmt_execute($ticket_stmt);
$ticket_result = mysqli_stmt_get_result($ticket_stmt);

if (mysqli_num_rows($ticket_result) == 0) {
    header("Location: assigned_tickets.php?error=ticket_not_found");
    exit();
}

$ticket = mysqli_fetch_assoc($ticket_result);

// Get time tracking info
$time_query = "SELECT 
    COALESCE(SUM(resolution_time_minutes), 0) as total_time_spent
FROM technician_performance 
WHERE ticket_id = ? AND technician_id = ?";
$time_stmt = mysqli_prepare($conn, $time_query);
mysqli_stmt_bind_param($time_stmt, "ii", $ticket_id, $user_id);
mysqli_stmt_execute($time_stmt);
$time_result = mysqli_stmt_get_result($time_stmt);
$time_data = mysqli_fetch_assoc($time_result);
$total_time_spent = $time_data['total_time_spent'];
mysqli_stmt_close($time_stmt);

// Get comments
$comments_query = "SELECT 
    tc.*,
    u.full_name,
    r.role_name
FROM ticket_comments tc
LEFT JOIN users u ON tc.user_id = u.user_id
LEFT JOIN roles r ON u.role_id = r.role_id
WHERE tc.ticket_id = ?
ORDER BY tc.created_at ASC";

$comments_stmt = mysqli_prepare($conn, $comments_query);
mysqli_stmt_bind_param($comments_stmt, "i", $ticket_id);
mysqli_stmt_execute($comments_stmt);
$comments_result = mysqli_stmt_get_result($comments_stmt);

// Get attachments
$attachments_query = "SELECT 
    ta.*,
    u.full_name as uploaded_by,
    r.role_name as uploaded_by_role
FROM ticket_attachments ta
LEFT JOIN users u ON ta.user_id = u.user_id
LEFT JOIN roles r ON u.role_id = r.role_id
WHERE ta.ticket_id = ?
ORDER BY ta.created_at DESC";

$attachments_stmt = mysqli_prepare($conn, $attachments_query);
mysqli_stmt_bind_param($attachments_stmt, "i", $ticket_id);
mysqli_stmt_execute($attachments_stmt);
$attachments_result = mysqli_stmt_get_result($attachments_stmt);

// FIXED: Only get statuses that are not closed/resolved for selection
$statuses_query = "SELECT status_id, status_name FROM statuses WHERE status_id NOT IN (5, 6, 7) OR status_id = ?";
$statuses_stmt = mysqli_prepare($conn, $statuses_query);
mysqli_stmt_bind_param($statuses_stmt, "i", $ticket['status_id']);
mysqli_stmt_execute($statuses_stmt);
$statuses_result = mysqli_stmt_get_result($statuses_stmt);

// Set page title
$page_title = "Ticket Details";
$page_subtitle = $ticket['ticket_number'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ticket Details - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/forms.css">
    
    <style>
        .ticket-header {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: var(--shadow);
            margin-bottom: 20px;
        }
        
        .ticket-actions-bar {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .comment-section {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: var(--shadow);
            margin-bottom: 20px;
        }
        
        .comment-item {
            padding: 15px;
            background: var(--light-color);
            border-radius: 8px;
            margin-bottom: 15px;
            border-left: 4px solid var(--primary-color);
        }
        
        .comment-item.internal {
            background: #FEF3C7;
            border-left-color: var(--warning-color);
        }
        
        .comment-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .attachment-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .attachment-item {
            background: var(--light-color);
            padding: 15px;
            border-radius: 8px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        
        .time-tracking-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.9);
            animation: fadeIn 0.3s ease;
        }
        
        .modal-content {
            position: relative;
            margin: 2% auto;
            width: 95%;
            max-width: 1400px;
            height: 90vh;
            background: white;
            border-radius: 12px;
            overflow: hidden;
            animation: slideDown 0.3s ease;
            display: flex;
            flex-direction: column;
        }
        
        .modal-header {
            padding: 20px;
            background: var(--primary-color);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-shrink: 0;
        }
        
        .modal-body {
            flex: 1;
            overflow: auto;
            background: #f5f5f5;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-close {
            background: none;
            border: none;
            color: white;
            font-size: 28px;
            cursor: pointer;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: background 0.3s ease;
        }
        
        .modal-close:hover {
            background: rgba(255, 255, 255, 0.2);
        }
        
        .preview-image {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        
        .preview-iframe {
            width: 100%;
            height: 100%;
            border: none;
        }
        
        .preview-text {
            width: 100%;
            height: 100%;
            padding: 20px;
            background: white;
            overflow: auto;
            font-family: monospace;
            white-space: pre-wrap;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        @keyframes slideDown {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        @media print {
            .sidebar, .topbar, .btn, .form-actions, .ticket-actions-bar {
                display: none !important;
            }
            
            .main-content {
                margin-left: 0 !important;
            }
            
            .dashboard-container {
                padding: 0 !important;
            }
            
            .ticket-header, .form-card, .comment-section {
                box-shadow: none !important;
                border: 1px solid #ddd;
            }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <?php if (isset($error_message)): ?>
                <div style="padding: 16px; background: #FEE2E2; color: #991B1B; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #EF4444;">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['success'])): ?>
                <div style="padding: 16px; background: #D1FAE5; color: #065F46; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #10B981;">
                    <i class="fas fa-check-circle"></i>
                    <?php
                    switch($_GET['success']) {
                        case 'status_updated':
                            echo 'Ticket status updated successfully!';
                            break;
                        case 'status_updated_email_sent':
                            echo 'Ticket resolved and closed successfully! Resolution email sent to the user.';
                            break;
                        case 'comment_added':
                            echo 'Comment added successfully!';
                            break;
                        case 'attachment_uploaded':
                            echo 'Attachment uploaded successfully!';
                            break;
                        case 'time_logged':
                            echo 'Time logged successfully!';
                            break;
                        case 'reassignment_requested':
                            echo 'Reassignment request sent to admin!';
                            break;
                    }
                    ?>
                </div>
            <?php endif; ?>
            
            <!-- FIXED: Show read-only view if ticket is closed/resolved -->
            <?php if ($ticket['status_id'] == 5 || $ticket['status_id'] == 6 || $ticket['status_id'] == 7): ?>
                <div style="padding: 20px; background: #FEF3C7; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #F59E0B;">
                    <div style="display: flex; align-items: center; gap: 15px;">
                        <i class="fas fa-lock" style="font-size: 24px; color: #92400E;"></i>
                        <div>
                            <h4 style="color: #92400E; margin-bottom: 5px; font-size: 16px;">
                                This ticket is <?php echo strtolower($ticket['status_name']); ?>
                            </h4>
                            <p style="color: #92400E; margin: 0; line-height: 1.6;">
                                You cannot edit or modify closed tickets. If the employee reopens this ticket, it will create a new entry that you can work on.
                            </p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">Ticket Details</h2>
                </div>
                <div style="display: flex; gap: 10px;">
                    <a href="assigned_tickets.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i>
                        Back to Tickets
                    </a>
                    <button onclick="printPage()" class="btn btn-secondary">
                        <i class="fas fa-print"></i>
                        Print
                    </button>
                </div>
            </div>
            
            <!-- Time Tracking Card -->
            <div class="time-tracking-card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <div>
                        <h3 style="font-size: 18px; margin-bottom: 5px;">
                            <i class="fas fa-clock"></i> Time Tracking
                        </h3>
                        <p style="font-size: 14px; opacity: 0.9;">Total time spent on this ticket</p>
                    </div>
                    <div style="text-align: right;">
                        <div style="font-size: 32px; font-weight: 700;">
                            <?php echo floor($total_time_spent / 60); ?>h <?php echo $total_time_spent % 60; ?>m
                        </div>
                    </div>
                </div>
                
                <?php if ($ticket['status_id'] != 5 && $ticket['status_id'] != 6 && $ticket['status_id'] != 7): ?>
                    <form method="POST" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end;">
                        <div class="form-group" style="flex: 1; min-width: 150px; margin-bottom: 0;">
                            <label for="time_spent" style="color: white; opacity: 0.9; font-size: 13px;">Minutes Spent</label>
                            <input 
                                type="number" 
                                id="time_spent" 
                                name="time_spent" 
                                class="form-control" 
                                placeholder="30"
                                min="1"
                                required
                            >
                        </div>
                        <div class="form-group" style="flex: 2; min-width: 250px; margin-bottom: 0;">
                            <label for="time_notes" style="color: white; opacity: 0.9; font-size: 13px;">Activity Notes</label>
                            <input 
                                type="text" 
                                id="time_notes" 
                                name="time_notes" 
                                class="form-control" 
                                placeholder="What did you work on?"
                                required
                            >
                        </div>
                        <button type="submit" name="log_time" class="btn" style="background: white; color: #667eea;">
                            <i class="fas fa-plus"></i>
                            Log Time
                        </button>
                    </form>
                <?php endif; ?>
            </div>
            
            <!-- Ticket Header -->
            <div class="ticket-header">
                <div style="display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: 15px;">
                    <div>
                        <h3 style="font-size: 24px; margin-bottom: 10px;"><?php echo htmlspecialchars($ticket['title']); ?></h3>
                        <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 15px;">
                            <span class="badge-status status-<?php echo strtolower(str_replace(' ', '-', $ticket['status_name'])); ?>">
                                <?php echo htmlspecialchars($ticket['status_name']); ?>
                            </span>
                            <span class="badge-priority priority-<?php echo strtolower($ticket['priority_name']); ?>">
                                <?php echo htmlspecialchars($ticket['priority_name']); ?>
                            </span>
                            <span class="badge-category">
                                <?php echo htmlspecialchars($ticket['category_name']); ?>
                            </span>
                        </div>
                        
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-top: 15px;">
                            <div>
                                <small style="color: var(--text-secondary);">Ticket Number</small>
                                <div style="font-weight: 600;"><?php echo htmlspecialchars($ticket['ticket_number']); ?></div>
                            </div>
                            <div>
                                <small style="color: var(--text-secondary);">Created By</small>
                                <div style="font-weight: 600;"><?php echo htmlspecialchars($ticket['created_by_name']); ?></div>
                                <small style="color: var(--text-secondary);"><?php echo htmlspecialchars($ticket['created_by_email']); ?></small>
                            </div>
                            <div>
                                <small style="color: var(--text-secondary);">Department</small>
                                <div style="font-weight: 600;"><?php echo htmlspecialchars($ticket['department_name']); ?></div>
                            </div>
                            <div>
                                <small style="color: var(--text-secondary);">Created Date</small>
                                <div style="font-weight: 600;"><?php echo date('M d, Y h:i A', strtotime($ticket['created_at'])); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <?php if ($ticket['status_id'] != 5 && $ticket['status_id'] != 6 && $ticket['status_id'] != 7): ?>
                    <div class="ticket-actions-bar" style="margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--border-color);">
                        <form method="POST" style="display: flex; gap: 10px; flex: 1; flex-wrap: wrap;">
                            <div class="form-group" style="flex: 1; min-width: 200px; margin-bottom: 0;">
                                <select name="status_id" class="form-control" required>
                                    <option value="">Change Status</option>
                                    <?php while ($status = mysqli_fetch_assoc($statuses_result)): ?>
                                        <option value="<?php echo $status['status_id']; ?>" <?php echo $ticket['status_id'] == $status['status_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($status['status_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                    <option value="5">Resolved (Auto-Close)</option>
                                </select>
                            </div>
                            <div class="form-group" style="flex: 2; min-width: 300px; margin-bottom: 0;">
                                <input type="text" name="resolution_comment" class="form-control" placeholder="Add a note about this status change (required for resolved status)">
                            </div>
                            <button type="submit" name="update_status" class="btn btn-primary">
                                <i class="fas fa-sync-alt"></i>
                                Update Status
                            </button>
                        </form>
                        
                        <button onclick="document.getElementById('reassignModal').style.display='block'" class="btn btn-warning">
                            <i class="fas fa-exchange-alt"></i>
                            Request Reassignment
                        </button>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Description -->
            <div class="form-card">
                <h3 style="margin-bottom: 15px; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-align-left" style="color: var(--primary-color);"></i>
                    Description
                </h3>
                <p style="line-height: 1.8; color: var(--text-primary);">
                    <?php echo nl2br(htmlspecialchars($ticket['description'])); ?>
                </p>
            </div>
            
            <!-- Attachments -->
            <?php if (mysqli_num_rows($attachments_result) > 0): ?>
                <div class="form-card">
                    <h3 style="margin-bottom: 15px; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-paperclip" style="color: var(--primary-color);"></i>
                        Attachments
                    </h3>
                    <div class="attachment-grid">
                        <?php while ($attachment = mysqli_fetch_assoc($attachments_result)): ?>
                            <?php
                            $file_ext = strtolower(pathinfo($attachment['file_name'], PATHINFO_EXTENSION));
                            ?>
                            <div class="attachment-item">
                                <div style="text-align: center; font-size: 32px; color: var(--primary-color);">
                                    <?php
                                    if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'])) {
                                        echo '<i class="fas fa-file-image"></i>';
                                    } elseif ($file_ext == 'pdf') {
                                        echo '<i class="fas fa-file-pdf"></i>';
                                    } elseif (in_array($file_ext, ['doc', 'docx'])) {
                                        echo '<i class="fas fa-file-word"></i>';
                                    } elseif (in_array($file_ext, ['xls', 'xlsx'])) {
                                        echo '<i class="fas fa-file-excel"></i>';
                                    } elseif (in_array($file_ext, ['txt', 'log'])) {
                                        echo '<i class="fas fa-file-alt"></i>';
                                    } else {
                                        echo '<i class="fas fa-file"></i>';
                                    }
                                    ?>
                                </div>
                                <div style="text-align: center;">
                                    <div style="font-size: 13px; font-weight: 500; word-break: break-word;">
                                        <?php echo htmlspecialchars($attachment['file_name']); ?>
                                    </div>
                                    <div style="font-size: 11px; color: var(--text-secondary);">
                                        <?php echo number_format($attachment['file_size'] / 1024, 2); ?> KB
                                    </div>
                                    <div style="font-size: 11px; color: var(--text-secondary);">
                                        By: <?php echo htmlspecialchars($attachment['uploaded_by']); ?> (<?php echo htmlspecialchars($attachment['uploaded_by_role']); ?>)
                                    </div>
                                </div>
                                <div style="display: flex; gap: 5px; justify-content: center;">
                                    <button onclick="previewFile(<?php echo $attachment['attachment_id']; ?>, '<?php echo htmlspecialchars($attachment['file_name'], ENT_QUOTES); ?>', '<?php echo $file_ext; ?>')" 
                                           class="btn btn-primary" 
                                           style="padding: 6px 12px; font-size: 12px;">
                                        <i class="fas fa-eye"></i>
                                        Preview
                                    </button>
                                    <a href="<?php echo htmlspecialchars($attachment['file_path']); ?>" 
                                       download 
                                       class="btn btn-secondary" 
                                       style="padding: 6px 12px; font-size: 12px;">
                                        <i class="fas fa-download"></i>
                                        Download
                                    </a>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Upload Attachment -->
            <?php if ($ticket['status_id'] != 5 && $ticket['status_id'] != 6 && $ticket['status_id'] != 7): ?>
                <div class="form-card">
                    <h3 style="margin-bottom: 15px; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-upload" style="color: var(--primary-color);"></i>
                        Upload Attachment
                    </h3>
                    <form method="POST" enctype="multipart/form-data" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
                        <div class="form-group" style="flex: 1; min-width: 250px; margin-bottom: 0;">
                            <input type="file" name="attachment" class="form-control" accept="image/*,.pdf,.doc,.docx,.txt,.log,.csv,.xls,.xlsx" required>
                            <small class="form-text">Max 5MB. Allowed: Images, PDF, Documents, Text files</small>
                        </div>
                        <button type="submit" name="upload_attachment" class="btn btn-primary">
                            <i class="fas fa-upload"></i>
                            Upload
                        </button>
                    </form>
                </div>
            <?php endif; ?>
            
            <!-- Comments Section -->
            <div class="comment-section">
                <h3 style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-comments" style="color: var(--primary-color);"></i>
                    Comments & Updates
                </h3>
                
                <?php if (mysqli_num_rows($comments_result) > 0): ?>
                    <?php while ($comment = mysqli_fetch_assoc($comments_result)): ?>
                        <div class="comment-item <?php echo $comment['is_internal'] ? 'internal' : ''; ?>">
                            <div class="comment-header">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <i class="fas fa-user-circle" style="font-size: 20px;"></i>
                                    <strong><?php echo htmlspecialchars($comment['full_name']); ?></strong>
                                    <span style="font-size: 11px; background: var(--primary-color); color: white; padding: 2px 8px; border-radius: 4px;">
                                        <?php echo htmlspecialchars($comment['role_name']); ?>
                                    </span>
                                    <?php if ($comment['is_internal']): ?>
                                        <span style="font-size: 11px; background: var(--warning-color); color: white; padding: 2px 8px; border-radius: 4px;">
                                            <i class="fas fa-lock"></i> Internal Note
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size: 12px; color: var(--text-secondary);">
                                    <?php echo date('M d, Y h:i A', strtotime($comment['created_at'])); ?>
                                </div>
                            </div>
                            <div style="color: var(--text-primary); line-height: 1.6;">
                                <?php echo nl2br(htmlspecialchars($comment['comment'])); ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p style="color: var(--text-secondary); text-align: center; padding: 20px;">
                        No comments yet. Add the first comment!
                    </p>
                <?php endif; ?>
                
                <!-- Add Comment Form -->
                <?php if ($ticket['status_id'] != 5 && $ticket['status_id'] != 6 && $ticket['status_id'] != 7): ?>
                    <form method="POST" style="margin-top: 20px;">
                        <div class="form-group">
                            <label for="comment">
                                <i class="fas fa-comment"></i>
                                Add Comment or Note
                            </label>
                            <textarea 
                                id="comment" 
                                name="comment" 
                                class="form-control" 
                                placeholder="Write your comment or troubleshooting note here..."
                                rows="4"
                                required
                            ></textarea>
                        </div>
                        <div class="form-group">
                            <label class="checkbox-container">
                                <input type="checkbox" name="is_internal">
                                <span><i class="fas fa-lock"></i> Mark as internal note (visible only to technicians and admins)</span>
                            </label>
                        </div>
                        <button type="submit" name="add_comment" class="btn btn-primary">
                            <i class="fas fa-paper-plane"></i>
                            Post Comment
                        </button>
                    </form>
                <?php else: ?>
                    <div style="background: #FEF3C7; padding: 15px; border-radius: 8px; margin-top: 20px; text-align: center;">
                        <i class="fas fa-info-circle" style="color: #92400E;"></i>
                        <span style="color: #92400E; margin-left: 8px;">
                            This ticket is closed. You cannot add new comments.
                        </span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- File Preview Modal -->
    <div id="previewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-eye"></i> <span id="previewFileName"></span></h3>
                <button class="modal-close" onclick="closePreview()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="previewBody">
                <!-- Content will be loaded here -->
            </div>
        </div>
    </div>
    
    <!-- Reassignment Modal -->
    <div id="reassignModal" class="modal">
        <div class="modal-content" style="height: auto; max-width: 600px;">
            <div class="modal-header">
                <h3><i class="fas fa-exchange-alt"></i> Request Reassignment</h3>
                <button class="modal-close" onclick="document.getElementById('reassignModal').style.display='none'">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div style="padding: 30px;">
                <form method="POST">
                    <div class="form-group">
                        <label for="reassign_reason">
                            <i class="fas fa-comment-alt"></i>
                            Reason for Reassignment <span class="required">*</span>
                        </label>
                        <textarea 
                            id="reassign_reason" 
                            name="reassign_reason" 
                            class="form-control" 
                            placeholder="Please explain why this ticket needs to be reassigned..."
                            rows="4"
                            required
                        ></textarea>
                        <small class="form-text">This request will be sent to the admin team for review.</small>
                    </div>
                    <div style="display: flex; gap: 10px; justify-content: flex-end;">
                        <button type="button" onclick="document.getElementById('reassignModal').style.display='none'" class="btn btn-secondary">
                            Cancel
                        </button>
                        <button type="submit" name="request_reassignment" class="btn btn-warning">
                            <i class="fas fa-paper-plane"></i>
                            Send Request
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        function previewFile(attachmentId, fileName, fileExt) {
            const modal = document.getElementById('previewModal');
            const previewBody = document.getElementById('previewBody');
            const previewFileName = document.getElementById('previewFileName');
            
            previewFileName.textContent = fileName;
            
            previewBody.innerHTML = `
                <div style="text-align: center; padding: 40px;">
                    <i class="fas fa-spinner fa-spin" style="font-size: 48px; color: var(--primary-color);"></i>
                    <p style="margin-top: 20px; color: var(--text-primary);">Loading preview...</p>
                </div>
            `;
            
            modal.style.display = 'block';
            
            const imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'];
            const pdfExtensions = ['pdf'];
            const textExtensions = ['txt', 'log', 'csv'];
            
            if (imageExtensions.includes(fileExt.toLowerCase())) {
                previewBody.innerHTML = `
                    <img src="preview_file.php?id=${attachmentId}" 
                         class="preview-image" 
                         alt="${fileName}"
                         onerror="this.parentElement.innerHTML='<div style=\\'text-align: center; padding: 40px;\\'><i class=\\'fas fa-exclamation-triangle\\' style=\\'font-size: 48px; color: var(--danger-color);\\'></i><p style=\\'margin-top: 20px; color: var(--text-primary);\\''>Failed to load image</p></div>'">
                `;
            } else if (pdfExtensions.includes(fileExt.toLowerCase())) {
                previewBody.innerHTML = `
                    <iframe src="preview_file.php?id=${attachmentId}" 
                            class="preview-iframe"
                            onerror="this.parentElement.innerHTML='<div style=\\'text-align: center; padding: 40px;\\'><i class=\\'fas fa-exclamation-triangle\\' style=\\'font-size: 48px; color: var(--danger-color);\\'></i><p style=\\'margin-top: 20px; color: var(--text-primary);\\''>Failed to load PDF</p></div>'">
                    </iframe>
                `;
            } else if (textExtensions.includes(fileExt.toLowerCase())) {
                fetch(`preview_file.php?id=${attachmentId}`)
                    .then(response => response.text())
                    .then(text => {
                        previewBody.innerHTML = `<div class="preview-text">${text}</div>`;
                    })
                    .catch(error => {
                        previewBody.innerHTML = `
                            <div style="text-align: center; padding: 40px;">
                                <i class="fas fa-exclamation-triangle" style="font-size: 48px; color: var(--danger-color);"></i>
                                <p style="margin-top: 20px; color: var(--text-primary);">Failed to load file</p>
                            </div>
                        `;
                    });
            } else {
                previewBody.innerHTML = `
                    <div style="text-align: center; padding: 40px; background: white; border-radius: 12px; margin: 20px;">
                        <i class="fas fa-file" style="font-size: 64px; color: var(--primary-color); margin-bottom: 20px;"></i>
                        <p style="font-size: 18px; margin-bottom: 20px; color: var(--text-primary);">Preview not available for this file type</p>
                        <a href="preview_file.php?id=${attachmentId}" download class="btn btn-primary">
                            <i class="fas fa-download"></i> Download File
                        </a>
                    </div>
                `;
            }
        }
        
        function closePreview() {
            const modal = document.getElementById('previewModal');
            modal.style.display = 'none';
        }
        
        document.getElementById('previewModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closePreview();
            }
        });
        
        document.getElementById('reassignModal').addEventListener('click', function(e) {
            if (e.target === this) {
                this.style.display = 'none';
            }
        });
        
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closePreview();
                document.getElementById('reassignModal').style.display = 'none';
            }
        });
    </script>
</body>
</html>

<?php
mysqli_stmt_close($ticket_stmt);
mysqli_stmt_close($comments_stmt);
mysqli_stmt_close($attachments_stmt);
mysqli_stmt_close($statuses_stmt);
mysqli_close($conn);
?>