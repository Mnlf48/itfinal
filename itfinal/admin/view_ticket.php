<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 1) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$ticket_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Get ticket details with full information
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
    COALESCE(tech.full_name, 'Unassigned') as assigned_to_name,
    tech.user_id as technician_id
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
    header("Location: tickets.php?error=ticket_not_found");
    exit();
}

$ticket = mysqli_fetch_assoc($ticket_result);

// Get comments (including internal)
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

// Get ticket history
$history_query = "SELECT 
    th.*,
    u.full_name,
    r.role_name
FROM ticket_history th
LEFT JOIN users u ON th.user_id = u.user_id
LEFT JOIN roles r ON u.role_id = r.role_id
WHERE th.ticket_id = ?
ORDER BY th.created_at DESC";

$history_stmt = mysqli_prepare($conn, $history_query);
mysqli_stmt_bind_param($history_stmt, "i", $ticket_id);
mysqli_stmt_execute($history_stmt);
$history_result = mysqli_stmt_get_result($history_stmt);

// Set page title
$page_title = "Ticket Details";
$page_subtitle = $ticket['ticket_number'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Ticket - E-Corporation</title>
    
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
        
        .comment-section, .history-section {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: var(--shadow);
            margin-bottom: 20px;
        }
        
        .comment-item, .history-item {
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
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <div class="page-header">
                <div>
                    <h2 class="section-title">Ticket Details</h2>
                </div>
                <a href="tickets.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i>
                    Back to Tickets
                </a>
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
                                <span style="background: #FEE2E2; color: #991B1B; padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 600;">
                                    <i class="fas fa-redo"></i> Reopened (<?php echo $ticket['reopen_count']; ?>x)
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="ticket-meta">
                    <div class="meta-item">
                        <span class="meta-label">Ticket Number</span>
                        <span class="meta-value"><?php echo htmlspecialchars($ticket['ticket_number']); ?></span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Created By</span>
                        <span class="meta-value"><?php echo htmlspecialchars($ticket['created_by_name']); ?></span>
                        <small style="color: var(--text-secondary);"><?php echo htmlspecialchars($ticket['created_by_email']); ?></small>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Department</span>
                        <span class="meta-value"><?php echo htmlspecialchars($ticket['department_name']); ?></span>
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
                                <div class="attachment-icon">
                                    <?php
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
                                    <div style="font-size: 11px; color: var(--text-secondary);">
                                        By: <?php echo htmlspecialchars($attachment['uploaded_by']); ?>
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
                        <div class="comment-item <?php echo $comment['is_internal'] ? 'internal' : ''; ?>">
                            <div class="comment-header">
                                <div class="comment-author">
                                    <i class="fas fa-user-circle" style="font-size: 20px;"></i>
                                    <?php echo htmlspecialchars($comment['full_name']); ?>
                                    <span class="comment-role"><?php echo htmlspecialchars($comment['role_name']); ?></span>
                                    <?php if ($comment['is_internal']): ?>
                                        <span style="font-size: 11px; background: var(--warning-color); color: white; padding: 2px 8px; border-radius: 4px;">
                                            <i class="fas fa-lock"></i> Internal
                                        </span>
                                    <?php endif; ?>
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
                        No comments yet
                    </p>
                <?php endif; ?>
            </div>
            
            <!-- Ticket History -->
            <div class="history-section">
                <h3 style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-history" style="color: var(--primary-color);"></i>
                    Ticket History
                </h3>
                
                <?php if (mysqli_num_rows($history_result) > 0): ?>
                    <?php while ($history = mysqli_fetch_assoc($history_result)): ?>
                        <div class="history-item">
                            <div class="comment-header">
                                <div class="comment-author">
                                    <i class="fas fa-user-circle" style="font-size: 20px;"></i>
                                    <?php echo htmlspecialchars($history['full_name']); ?>
                                    <span class="comment-role"><?php echo htmlspecialchars($history['role_name']); ?></span>
                                    <span style="font-size: 11px; background: var(--info-color); color: white; padding: 2px 8px; border-radius: 4px;">
                                        <?php echo htmlspecialchars($history['action_type']); ?>
                                    </span>
                                </div>
                                <div class="comment-date">
                                    <?php echo date('M d, Y h:i A', strtotime($history['created_at'])); ?>
                                </div>
                            </div>
                            <div class="comment-body">
                                <?php if ($history['field_changed']): ?>
                                    <strong>Changed:</strong> <?php echo htmlspecialchars($history['field_changed']); ?>
                                    <?php if ($history['old_value']): ?>
                                        <br><strong>From:</strong> <?php echo htmlspecialchars($history['old_value']); ?>
                                    <?php endif; ?>
                                    <?php if ($history['new_value']): ?>
                                        <br><strong>To:</strong> <?php echo htmlspecialchars($history['new_value']); ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($history['comment']): ?>
                                    <br><?php echo nl2br(htmlspecialchars($history['comment'])); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p style="color: var(--text-secondary); text-align: center; padding: 20px;">
                        No history available
                    </p>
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
                    <img src="../employee/preview_file.php?id=${attachmentId}" 
                         class="preview-image" 
                         alt="${fileName}">
                `;
            } else if (pdfExtensions.includes(fileExt.toLowerCase())) {
                previewBody.innerHTML = `
                    <iframe src="../employee/preview_file.php?id=${attachmentId}" 
                            class="preview-iframe">
                    </iframe>
                `;
            } else if (textExtensions.includes(fileExt.toLowerCase())) {
                fetch(`../employee/preview_file.php?id=${attachmentId}`)
                    .then(response => response.text())
                    .then(text => {
                        previewBody.innerHTML = `<div class="preview-text">${text}</div>`;
                    });
            } else {
                previewBody.innerHTML = `
                    <div style="text-align: center; padding: 40px; background: white; border-radius: 12px; margin: 20px;">
                        <i class="fas fa-file" style="font-size: 64px; color: var(--primary-color); margin-bottom: 20px;"></i>
                        <p style="font-size: 18px; margin-bottom: 20px; color: var(--text-primary);">Preview not available</p>
                        <a href="../employee/preview_file.php?id=${attachmentId}" download class="btn btn-primary">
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
mysqli_stmt_close($history_stmt);
mysqli_close($conn);
?>