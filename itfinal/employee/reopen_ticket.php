<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an employee
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 3) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$ticket_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Verify ticket belongs to user and is resolved/closed
$verify_query = "SELECT t.ticket_id, t.ticket_number, t.title, s.status_name, s.is_resolved, s.is_closed
                 FROM tickets t
                 LEFT JOIN statuses s ON t.status_id = s.status_id
                 WHERE t.ticket_id = ? AND t.user_id = ? AND (s.is_resolved = 1 OR s.is_closed = 1)";
$verify_stmt = mysqli_prepare($conn, $verify_query);
mysqli_stmt_bind_param($verify_stmt, "ii", $ticket_id, $user_id);
mysqli_stmt_execute($verify_stmt);
$verify_result = mysqli_stmt_get_result($verify_stmt);

if (mysqli_num_rows($verify_result) == 0) {
    header("Location: my_tickets.php?error=cannot_reopen");
    exit();
}

$ticket = mysqli_fetch_assoc($verify_result);
mysqli_stmt_close($verify_stmt);

// Handle reopen form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reopen_ticket'])) {
    $reopen_reason = sanitize_input($_POST['reopen_reason']);
    
    if (empty($reopen_reason)) {
        $error_message = "Please provide a reason for reopening this ticket.";
    } else {
        // Call stored procedure to reopen ticket
        $reopen_query = "CALL sp_reopen_ticket(?, ?, ?)";
        $reopen_stmt = mysqli_prepare($conn, $reopen_query);
        mysqli_stmt_bind_param($reopen_stmt, "iis", $ticket_id, $user_id, $reopen_reason);
        
        if (mysqli_stmt_execute($reopen_stmt)) {
            mysqli_stmt_close($reopen_stmt);
            
            // Get ticket details for notifications
            $ticket_info_query = "SELECT ticket_number, title, assigned_to FROM tickets WHERE ticket_id = ?";
            $ticket_info_stmt = mysqli_prepare($conn, $ticket_info_query);
            mysqli_stmt_bind_param($ticket_info_stmt, "i", $ticket_id);
            mysqli_stmt_execute($ticket_info_stmt);
            $ticket_info_result = mysqli_stmt_get_result($ticket_info_stmt);
            $ticket_info = mysqli_fetch_assoc($ticket_info_result);
            
            // Notify assigned technician if exists
            if ($ticket_info['assigned_to']) {
                $notif_title = "Ticket Reopened";
                $notif_message = "Ticket #{$ticket_info['ticket_number']} - {$ticket_info['title']} has been reopened by the employee";
                $notif_query = "INSERT INTO notifications (user_id, ticket_id, title, message, notification_type) VALUES (?, ?, ?, ?, 'REOPEN')";
                $notif_stmt = mysqli_prepare($conn, $notif_query);
                mysqli_stmt_bind_param($notif_stmt, "iiss", $ticket_info['assigned_to'], $ticket_id, $notif_title, $notif_message);
                mysqli_stmt_execute($notif_stmt);
                mysqli_stmt_close($notif_stmt);
            }
            
            // Notify all admins
            $admin_query = "SELECT user_id FROM users WHERE role_id = 1 AND is_active = 1";
            $admin_result = mysqli_query($conn, $admin_query);
            
            while ($admin = mysqli_fetch_assoc($admin_result)) {
                $notif_title = "Ticket Reopened";
                $notif_message = "Ticket #{$ticket_info['ticket_number']} has been reopened - Priority: Review Required";
                $notif_query = "INSERT INTO notifications (user_id, ticket_id, title, message, notification_type) VALUES (?, ?, ?, ?, 'REOPEN')";
                $notif_stmt = mysqli_prepare($conn, $notif_query);
                mysqli_stmt_bind_param($notif_stmt, "iiss", $admin['user_id'], $ticket_id, $notif_title, $notif_message);
                mysqli_stmt_execute($notif_stmt);
                mysqli_stmt_close($notif_stmt);
            }
            
            mysqli_stmt_close($ticket_info_stmt);
            
            header("Location: view_ticket.php?id=$ticket_id&success=ticket_reopened");
            exit();
        } else {
            $error_message = "Failed to reopen ticket. Please try again.";
            mysqli_stmt_close($reopen_stmt);
        }
    }
}

// Set page title
$page_title = "Reopen Ticket";
$page_subtitle = $ticket['ticket_number'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reopen Ticket - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/forms.css">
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
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">Reopen Ticket</h2>
                </div>
                <a href="view_ticket.php?id=<?php echo $ticket_id; ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i>
                    Back to Ticket
                </a>
            </div>
            
            <!-- Ticket Info Card -->
            <div class="form-card">
                <h3 style="margin-bottom: 15px; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-ticket-alt" style="color: var(--primary-color);"></i>
                    Ticket Information
                </h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; padding: 15px; background: var(--light-color); border-radius: 8px;">
                    <div>
                        <small style="color: var(--text-secondary);">Ticket Number</small>
                        <div style="font-weight: 600;"><?php echo htmlspecialchars($ticket['ticket_number']); ?></div>
                    </div>
                    <div>
                        <small style="color: var(--text-secondary);">Title</small>
                        <div style="font-weight: 600;"><?php echo htmlspecialchars($ticket['title']); ?></div>
                    </div>
                    <div>
                        <small style="color: var(--text-secondary);">Current Status</small>
                        <div style="font-weight: 600;">
                            <span class="badge-status status-<?php echo strtolower(str_replace(' ', '-', $ticket['status_name'])); ?>">
                                <?php echo htmlspecialchars($ticket['status_name']); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Warning Message -->
            <div style="padding: 20px; background: #FEF3C7; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #F59E0B;">
                <div style="display: flex; align-items: start; gap: 15px;">
                    <i class="fas fa-exclamation-triangle" style="color: #92400E; font-size: 24px; margin-top: 2px;"></i>
                    <div>
                        <h4 style="color: #92400E; margin-bottom: 8px; font-size: 16px;">Important Information</h4>
                        <ul style="color: #92400E; margin: 0; padding-left: 20px; line-height: 1.8;">
                            <li>Reopening a ticket will create a new entry in the system</li>
                            <li>The assigned technician (if any) will be notified immediately</li>
                            <li>Please provide a clear reason for reopening to help resolve the issue faster</li>
                            <li>This ticket has been reopened <strong><?php echo isset($ticket['reopen_count']) ? $ticket['reopen_count'] : 0; ?></strong> time(s) before</li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <!-- Reopen Form -->
            <form method="POST">
                <div class="form-card">
                    <h3 style="margin-bottom: 15px; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-redo" style="color: var(--primary-color);"></i>
                        Reason for Reopening
                    </h3>
                    
                    <div class="form-group">
                        <label for="reopen_reason">
                            <i class="fas fa-comment-alt"></i>
                            Please explain why this ticket needs to be reopened <span class="required">*</span>
                        </label>
                        <textarea 
                            id="reopen_reason" 
                            name="reopen_reason" 
                            class="form-control" 
                            placeholder="Example: The issue has occurred again with the same symptoms..."
                            rows="6"
                            maxlength="1000"
                            required
                        ></textarea>
                        <div class="form-footer-text">
                            <small class="form-text">Be specific about what happened and why the previous resolution didn't work</small>
                            <span id="reasonCount" class="char-count">0 / 1000</span>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="reopen_ticket" class="btn btn-primary">
                            <i class="fas fa-redo"></i>
                            Reopen Ticket
                        </button>
                        <a href="view_ticket.php?id=<?php echo $ticket_id; ?>" class="btn btn-secondary">
                            <i class="fas fa-times"></i>
                            Cancel
                        </a>
                    </div>
                </div>
            </form>
            
            <!-- Help Info -->
            <div class="info-card">
                <h3>
                    <i class="fas fa-lightbulb"></i>
                    Tips for Reopening Tickets
                </h3>
                <ul class="info-list">
                    <li>
                        <i class="fas fa-check"></i>
                        Describe what happened after the ticket was resolved
                    </li>
                    <li>
                        <i class="fas fa-check"></i>
                        Include any error messages or new symptoms
                    </li>
                    <li>
                        <i class="fas fa-check"></i>
                        Mention if the issue is exactly the same or different
                    </li>
                    <li>
                        <i class="fas fa-check"></i>
                        Provide steps to reproduce the problem if possible
                    </li>
                </ul>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        // Character counter
        updateCharCount('reopen_reason', 'reasonCount', 1000);
        
        // Confirm before submission
        document.querySelector('form').addEventListener('submit', function(e) {
            if (!confirm('Are you sure you want to reopen this ticket? This will create a new entry and notify the support team.')) {
                e.preventDefault();
                return false;
            }
        });
    </script>
</body>
</html>

<?php
mysqli_close($conn);
?>