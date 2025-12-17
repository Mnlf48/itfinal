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

// Handle comment submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_comment'])) {
    $comment = sanitize_input($_POST['comment']);
    
    if (!empty($comment)) {
        $comment_query = "INSERT INTO ticket_comments (ticket_id, user_id, comment, is_internal) VALUES (?, ?, ?, 0)";
        $comment_stmt = mysqli_prepare($conn, $comment_query);
        mysqli_stmt_bind_param($comment_stmt, "iis", $ticket_id, $user_id, $comment);
        
        if (mysqli_stmt_execute($comment_stmt)) {
            // Add to history
            $history_query = "INSERT INTO ticket_history (ticket_id, user_id, action_type, comment) VALUES (?, ?, 'COMMENT', ?)";
            $history_stmt = mysqli_prepare($conn, $history_query);
            mysqli_stmt_bind_param($history_stmt, "iis", $ticket_id, $user_id, $comment);
            mysqli_stmt_execute($history_stmt);
            mysqli_stmt_close($history_stmt);
            
            // Notify assigned technician if exists
            $tech_query = "SELECT assigned_to FROM tickets WHERE ticket_id = ? AND assigned_to IS NOT NULL";
            $tech_stmt = mysqli_prepare($conn, $tech_query);
            mysqli_stmt_bind_param($tech_stmt, "i", $ticket_id);
            mysqli_stmt_execute($tech_stmt);
            $tech_result = mysqli_stmt_get_result($tech_stmt);
            
            if ($tech_row = mysqli_fetch_assoc($tech_result)) {
                $notif_query = "INSERT INTO notifications (user_id, ticket_id, title, message, notification_type) VALUES (?, ?, 'New Comment', 'Employee added a comment to ticket', 'COMMENT')";
                $notif_stmt = mysqli_prepare($conn, $notif_query);
                mysqli_stmt_bind_param($notif_stmt, "ii", $tech_row['assigned_to'], $ticket_id);
                mysqli_stmt_execute($notif_stmt);
                mysqli_stmt_close($notif_stmt);
            }
            mysqli_stmt_close($tech_stmt);
            
            header("Location: view_ticket.php?id=$ticket_id&success=comment_added");
            exit();
        }
        mysqli_stmt_close($comment_stmt);
    }
}

// Get ticket details
$ticket_query = "SELECT 
    t.*,
    s.status_name,
    s.is_closed,
    s.is_resolved,
    c.category_name,
    p.priority_name,
    p.color_code,
    u.full_name as created_by_name,
    COALESCE(tech.full_name, 'Unassigned') as assigned_to_name
FROM tickets t
LEFT JOIN statuses s ON t.status_id = s.status_id
LEFT JOIN categories c ON t.category_id = c.category_id
LEFT JOIN priorities p ON t.priority_id = p.priority_id
LEFT JOIN users u ON t.user_id = u.user_id
LEFT JOIN users tech ON t.assigned_to = tech.user_id
WHERE t.ticket_id = ? AND t.user_id = ?";

$ticket_stmt = mysqli_prepare($conn, $ticket_query);
mysqli_stmt_bind_param($ticket_stmt, "ii", $ticket_id, $user_id);
mysqli_stmt_execute($ticket_stmt);
$ticket_result = mysqli_stmt_get_result($ticket_stmt);

if (mysqli_num_rows($ticket_result) == 0) {
    header("Location: my_tickets.php?error=ticket_not_found");
    exit();
}

$ticket = mysqli_fetch_assoc($ticket_result);

// Get comments
$comments_query = "SELECT 
    tc.*,
    u.full_name,
    r.role_name
FROM ticket_comments tc
LEFT JOIN users u ON tc.user_id = u.user_id
LEFT JOIN roles r ON u.role_id = r.role_id
WHERE tc.ticket_id = ? AND tc.is_internal = 0
ORDER BY tc.created_at ASC";

$comments_stmt = mysqli_prepare($conn, $comments_query);
mysqli_stmt_bind_param($comments_stmt, "i", $ticket_id);
mysqli_stmt_execute($comments_stmt);
$comments_result = mysqli_stmt_get_result($comments_stmt);

// Get attachments
$attachments_query = "SELECT 
    ta.*,
    u.full_name as uploaded_by
FROM ticket_attachments ta
LEFT JOIN users u ON ta.user_id = u.user_id
WHERE ta.ticket_id = ?
ORDER BY ta.created_at DESC";

$attachments_stmt = mysqli_prepare($conn, $attachments_query);
mysqli_stmt_bind_param($attachments_stmt, "i", $ticket_id);
mysqli_stmt_execute($attachments_stmt);
$attachments_result = mysqli_stmt_get_result($attachments_stmt);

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
        
        .ticket-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .meta-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .meta-label {
            font-size: 12px;
            color: var(--text-secondary);
            text-transform: uppercase;
            font-weight: 600;
            letter-spacing: 0.5px;
        }
        
        .meta-value {
            font-size: 14px;
            color: var(--text-primary);
            font-weight: 500;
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
        
        .comment-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .comment-author {
            font-weight: 600;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .comment-role {
            font-size: 11px;
            background: var(--primary-color);
            color: white;
            padding: 2px 8px;
            border-radius: 4px;
        }
        
        .comment-date {
            font-size: 12px;
            color: var(--text-secondary);
        }
        
        .comment-body {
            color: var(--text-primary);
            line-height: 1.6;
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
        
        .attachment-icon {
            font-size: 32px;
            color: var(--primary-color);
            text-align: center;
        }
        
        .attachment-info {
            text-align: center;
        }
        
        .attachment-name {
            font-size: 13px;
            color: var(--text-primary);
            font-weight: 500;
            word-break: break-word;
        }
        
        .attachment-size {
            font-size: 11px;
            color: var(--text-secondary);
        }
        
        .attachment-actions {
            display: flex;
            gap: 5px;
            justify-content: center;
        }
        
        .reopened-badge {
            background: #FEE2E2;
            color: #991B1B;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        /* File Preview Modal */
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
                        case 'comment_added':
                            echo 'Comment added successfully!';
                            break;
                        case 'ticket_reopened':
                            echo 'Ticket has been reopened successfully! The support team has been notified.';
                            break;
                    }
                    ?>
                </div>
            <?php endif; ?>
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">Ticket Details</h2>
                </div>
                <div style="display: flex; gap: 10px;">
                    <a href="my_tickets.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i>
                        Back to Tickets
                    </a>
                    <button onclick="printPage()" class="btn btn-secondary">
                        <i class="fas fa-print"></i>
                        Print
                    </button>
                </div>
            </div>
            
            <!-- Ticket Header -->
            <div class="ticket-header">
                <div style="display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: 15px;">
                    <div style="flex: 1;">
                        <h3 style="font-size: 24px; margin-bottom: 10px;"><?php echo htmlspecialchars($ticket['title']); ?></h3>
                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <span class="badge-status status-<?php echo strtolower(str_replace(' ', '-', $ticket['status_name'])); ?>">
                                <?php echo htmlspecialchars($ticket['status_name']); ?>
                            </span>
                            <span class="badge-priority priority-<?php echo strtolower($ticket['priority_name']); ?>">
                                <?php echo htmlspecialchars($ticket['priority_name']); ?>
                            </span>
                            <span class="badge-category">
                                <?php echo htmlspecialchars($ticket['category_name']); ?>
                            </span>
                            <?php if ($ticket['is_reopened']): ?>
                                <span class="reopened-badge">
                                    <i class="fas fa-redo"></i> 
                                    Reopened (<?php echo $ticket['reopen_count']; ?>x)
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php if ($ticket['is_resolved'] == 1 || $ticket['is_closed'] == 1): ?>
                        <a href="reopen_ticket.php?id=<?php echo $ticket_id; ?>" class="btn btn-warning">
                            <i class="fas fa-redo"></i>
                            Reopen Ticket
                        </a>
                    <?php endif; ?>
                </div>
                
                <div class="ticket-meta">
                    <div class="meta-item">
                        <span class="meta-label">Ticket Number</span>
                        <span class="meta-value"><?php echo htmlspecialchars($ticket['ticket_number']); ?></span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Assigned To</span>
                        <span class="meta-value"><?php echo htmlspecialchars($ticket['assigned_to_name']); ?></span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Created Date</span>
                        <span class="meta-value"><?php echo date('M d, Y h:i A', strtotime($ticket['created_at'])); ?></span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Last Updated</span>
                        <span class="meta-value"><?php echo date('M d, Y h:i A', strtotime($ticket['updated_at'])); ?></span>
                    </div>
                    <?php if ($ticket['resolved_at']): ?>
                        <div class="meta-item">
                            <span class="meta-label">Resolved Date</span>
                            <span class="meta-value"><?php echo date('M d, Y h:i A', strtotime($ticket['resolved_at'])); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Reopen Information Banner -->
            <?php if ($ticket['is_reopened']): ?>
                <div style="padding: 20px; background: #FEF3C7; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #F59E0B;">
                    <div style="display: flex; align-items: start; gap: 15px;">
                        <i class="fas fa-info-circle" style="color: #92400E; font-size: 24px; margin-top: 2px;"></i>
                        <div>
                            <h4 style="color: #92400E; margin-bottom: 8px; font-size: 16px;">
                                <i class="fas fa-redo"></i> This Ticket Has Been Reopened
                            </h4>
                            <p style="color: #92400E; margin: 0; line-height: 1.6;">
                                This ticket has been reopened <strong><?php echo $ticket['reopen_count']; ?></strong> time(s). 
                                The support team is reviewing the issue again to provide a better resolution.
                            </p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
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
                            <div class="attachment-item">
                                <div class="attachment-icon">
                                    <?php
                                    $file_ext = strtolower(pathinfo($attachment['file_name'], PATHINFO_EXTENSION));
                                    if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif'])) {
                                        echo '<i class="fas fa-file-image"></i>';
                                    } elseif ($file_ext == 'pdf') {
                                        echo '<i class="fas fa-file-pdf"></i>';
                                    } elseif (in_array($file_ext, ['doc', 'docx'])) {
                                        echo '<i class="fas fa-file-word"></i>';
                                    } else {
                                        echo '<i class="fas fa-file"></i>';
                                    }
                                    ?>
                                </div>
                                <div class="attachment-info">
                                    <div class="attachment-name"><?php echo htmlspecialchars($attachment['file_name']); ?></div>
                                    <div class="attachment-size">
                                        <?php echo number_format($attachment['file_size'] / 1024, 2); ?> KB
                                    </div>
                                </div>
                                <div class="attachment-actions">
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
            
            <!-- Comments Section -->
            <div class="comment-section">
                <h3 style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-comments" style="color: var(--primary-color);"></i>
                    Comments & Updates
                </h3>
                
                <?php if (mysqli_num_rows($comments_result) > 0): ?>
                    <?php while ($comment = mysqli_fetch_assoc($comments_result)): ?>
                        <div class="comment-item">
                            <div class="comment-header">
                                <div class="comment-author">
                                    <i class="fas fa-user-circle" style="font-size: 20px;"></i>
                                    <?php echo htmlspecialchars($comment['full_name']); ?>
                                    <span class="comment-role"><?php echo htmlspecialchars($comment['role_name']); ?></span>
                                </div>
                                <div class="comment-date">
                                    <?php echo date('M d, Y h:i A', strtotime($comment['created_at'])); ?>
                                </div>
                            </div>
                            <div class="comment-body">
                                <?php echo nl2br(htmlspecialchars($comment['comment'])); ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p style="color: var(--text-secondary); text-align: center; padding: 20px;">
                        No comments yet. Be the first to comment!
                    </p>
                <?php endif; ?>
                
                <!-- Add Comment Form -->
                <?php if ($ticket['is_closed'] == 0): ?>
                    <form method="POST" style="margin-top: 20px;">
                        <div class="form-group">
                            <label for="comment">
                                <i class="fas fa-comment"></i>
                                Add Comment
                            </label>
                            <textarea 
                                id="comment" 
                                name="comment" 
                                class="form-control" 
                                placeholder="Write your comment here..."
                                rows="4"
                                required
                            ></textarea>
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
                            <?php if ($ticket['is_resolved'] == 1): ?>
                                <a href="reopen_ticket.php?id=<?php echo $ticket_id; ?>" style="color: #92400E; font-weight: 600; text-decoration: underline;">
                                    Click here to reopen the ticket
                                </a>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Preview Modal -->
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
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        // File Preview Modal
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
                         alt="${fileName}">
                `;
            } else if (pdfExtensions.includes(fileExt.toLowerCase())) {
                previewBody.innerHTML = `
                    <iframe src="preview_file.php?id=${attachmentId}" 
                            class="preview-iframe">
                    </iframe>
                `;
            } else if (textExtensions.includes(fileExt.toLowerCase())) {
                fetch(`preview_file.php?id=${attachmentId}`)
                    .then(response => response.text())
                    .then(text => {
                        previewBody.innerHTML = `<div class="preview-text">${text}</div>`;
                    });
            } else {
                previewBody.innerHTML = `
                    <div style="text-align: center; padding: 40px; background: white; border-radius: 12px; margin: 20px;">
                        <i class="fas fa-file" style="font-size: 64px; color: var(--primary-color); margin-bottom: 20px;"></i>
                        <p style="font-size: 18px; margin-bottom: 20px; color: var(--text-primary);">Preview not available</p>
                        <a href="preview_file.php?id=${attachmentId}" download class="btn btn-primary">
                            <i class="fas fa-download"></i> Download File
                        </a>
                    </div>
                `;
            }
        }
        
        function closePreview() {
            document.getElementById('previewModal').style.display = 'none';
        }
        
        document.getElementById('previewModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closePreview();
            }
        });
        
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closePreview();
            }
        });
    </script>
</body>
</html>

<?php
mysqli_stmt_close($ticket_stmt);
mysqli_stmt_close($comments_stmt);
mysqli_stmt_close($attachments_stmt);
mysqli_close($conn);
?>