<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an employee
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 3) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = sanitize_input($_POST['title']);
    $description = sanitize_input($_POST['description']);
    $category_id = intval($_POST['category_id']);
    $priority_id = intval($_POST['priority_id']);
    
    // Validate inputs
    if (empty($title) || empty($description) || empty($category_id) || empty($priority_id)) {
        $error_message = "All fields are required!";
    } else {
        // Call stored procedure to create ticket
        $ticket_number = '';
        $ticket_id = 0;
        $error_msg = '';
        
        $create_query = "CALL sp_create_ticket(?, ?, ?, ?, ?, @ticket_id, @ticket_number, @error_message)";
        $create_stmt = mysqli_prepare($conn, $create_query);
        mysqli_stmt_bind_param($create_stmt, "ssiii", $title, $description, $user_id, $category_id, $priority_id);
        
        if (mysqli_stmt_execute($create_stmt)) {
            // Get output parameters
            $output_query = "SELECT @ticket_id as ticket_id, @ticket_number as ticket_number, @error_message as error_message";
            $output_result = mysqli_query($conn, $output_query);
            $output = mysqli_fetch_assoc($output_result);
            
            if ($output['ticket_id']) {
                $ticket_id = $output['ticket_id'];
                $ticket_number = $output['ticket_number'];
                
                // Handle file uploads
                if (isset($_FILES['attachments']) && $_FILES['attachments']['error'][0] != UPLOAD_ERR_NO_FILE) {
                    $upload_dir = '../assets/uploads/';
                    
                    // Create directory if not exists
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    $files = $_FILES['attachments'];
                    $file_count = count($files['name']);
                    
                    for ($i = 0; $i < $file_count; $i++) {
                        if ($files['error'][$i] == UPLOAD_ERR_OK) {
                            $file_name = basename($files['name'][$i]);
                            $file_tmp = $files['tmp_name'][$i];
                            $file_size = $files['size'][$i];
                            $file_type = $files['type'][$i];
                            
                            // Generate unique filename
                            $unique_name = time() . '_' . uniqid() . '_' . $file_name;
                            $file_path = $upload_dir . $unique_name;
                            
                            // Validate file size (5MB max)
                            if ($file_size <= 5242880) {
                                if (move_uploaded_file($file_tmp, $file_path)) {
                                    // Insert attachment record
                                    $attach_query = "INSERT INTO ticket_attachments (ticket_id, user_id, file_name, file_path, file_type, file_size) VALUES (?, ?, ?, ?, ?, ?)";
                                    $attach_stmt = mysqli_prepare($conn, $attach_query);
                                    mysqli_stmt_bind_param($attach_stmt, "iisssi", $ticket_id, $user_id, $file_name, $file_path, $file_type, $file_size);
                                    mysqli_stmt_execute($attach_stmt);
                                    mysqli_stmt_close($attach_stmt);
                                }
                            }
                        }
                    }
                }
                
                // Get employee name and priority name for notification
                $employee_query = "SELECT u.full_name, p.priority_name 
                                  FROM users u, tickets t, priorities p 
                                  WHERE u.user_id = t.user_id 
                                  AND t.priority_id = p.priority_id 
                                  AND t.ticket_id = ?";
                $employee_stmt = mysqli_prepare($conn, $employee_query);
                mysqli_stmt_bind_param($employee_stmt, "i", $ticket_id);
                mysqli_stmt_execute($employee_stmt);
                $employee_result = mysqli_stmt_get_result($employee_stmt);
                $employee_data = mysqli_fetch_assoc($employee_result);
                $employee_name = $employee_data['full_name'];
                $priority_name = $employee_data['priority_name'];
                mysqli_stmt_close($employee_stmt);
                
                // NOTIFY ALL ADMINS about new ticket
                $admin_query = "SELECT user_id FROM users WHERE role_id = 1 AND is_active = 1";
                $admin_result = mysqli_query($conn, $admin_query);
                
                while ($admin = mysqli_fetch_assoc($admin_result)) {
                    $notif_title = "New Ticket Created";
                    $notif_message = "New ticket #{$ticket_number} created by {$employee_name} - Priority: {$priority_name}";
                    
                    $notif_query = "INSERT INTO notifications (user_id, ticket_id, title, message, notification_type, is_read) 
                                   VALUES (?, ?, ?, ?, 'NEW_TICKET', 0)";
                    $notif_stmt = mysqli_prepare($conn, $notif_query);
                    mysqli_stmt_bind_param($notif_stmt, "iiss", $admin['user_id'], $ticket_id, $notif_title, $notif_message);
                    mysqli_stmt_execute($notif_stmt);
                    mysqli_stmt_close($notif_stmt);
                }
                
                // NOTIFY ALL ACTIVE TECHNICIANS about new ticket
                $tech_query = "SELECT user_id FROM users WHERE role_id = 2 AND is_active = 1";
                $tech_result = mysqli_query($conn, $tech_query);
                
                while ($tech = mysqli_fetch_assoc($tech_result)) {
                    $notif_title = "New Ticket Available";
                    $notif_message = "New unassigned ticket #{$ticket_number} - {$title} (Priority: {$priority_name})";
                    
                    $notif_query = "INSERT INTO notifications (user_id, ticket_id, title, message, notification_type, is_read) 
                                   VALUES (?, ?, ?, ?, 'NEW_TICKET', 0)";
                    $notif_stmt = mysqli_prepare($conn, $notif_query);
                    mysqli_stmt_bind_param($notif_stmt, "iiss", $tech['user_id'], $ticket_id, $notif_title, $notif_message);
                    mysqli_stmt_execute($notif_stmt);
                    mysqli_stmt_close($notif_stmt);
                }
                
                header("Location: my_tickets.php?success=ticket_created");
                exit();
            } else {
                $error_message = $output['error_message'];
            }
        } else {
            $error_message = "Failed to create ticket. Please try again.";
        }
        
        mysqli_stmt_close($create_stmt);
    }
}

// Get categories
$categories_query = "SELECT category_id, category_name FROM categories WHERE is_active = 1 ORDER BY category_name";
$categories_result = mysqli_query($conn, $categories_query);

// Get priorities
$priorities_query = "SELECT priority_id, priority_name FROM priorities ORDER BY priority_level";
$priorities_result = mysqli_query($conn, $priorities_query);

// Set page title
$page_title = "Create Ticket";
$page_subtitle = "Submit a new IT support request";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Ticket - E-Corporation</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/forms.css">
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <?php if (isset($error_message)): ?>
                <div class="alert alert-error" style="padding: 16px; background: #FEE2E2; color: #991B1B; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #EF4444;">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" enctype="multipart/form-data" id="ticketForm">
                <div class="form-card">
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-info-circle"></i>
                            Ticket Information
                        </h3>
                        
                        <div class="form-group">
                            <label for="title">
                                <i class="fas fa-heading"></i>
                                Ticket Title <span class="required">*</span>
                            </label>
                            <input 
                                type="text" 
                                id="title" 
                                name="title" 
                                class="form-control" 
                                placeholder="Enter a brief description of your issue"
                                maxlength="255"
                                required
                            >
                            <div class="form-footer-text">
                                <small class="form-text">Provide a clear and concise title</small>
                                <span id="titleCount" class="char-count">0 / 255</span>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="description">
                                <i class="fas fa-align-left"></i>
                                Description <span class="required">*</span>
                            </label>
                            <textarea 
                                id="description" 
                                name="description" 
                                class="form-control" 
                                placeholder="Provide detailed information about your issue..."
                                maxlength="2000"
                                required
                            ></textarea>
                            <div class="form-footer-text">
                                <small class="form-text">Include all relevant details to help us resolve your issue faster</small>
                                <span id="descCount" class="char-count">0 / 2000</span>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="category_id">
                                    <i class="fas fa-tag"></i>
                                    Category <span class="required">*</span>
                                </label>
                                <select id="category_id" name="category_id" class="form-control" required>
                                    <option value="">Select Category</option>
                                    <?php while ($category = mysqli_fetch_assoc($categories_result)): ?>
                                        <option value="<?php echo $category['category_id']; ?>">
                                            <?php echo htmlspecialchars($category['category_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <small class="form-text">Select the category that best describes your issue</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="priority_id">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    Priority <span class="required">*</span>
                                </label>
                                <select id="priority_id" name="priority_id" class="form-control" required>
                                    <option value="">Select Priority</option>
                                    <?php while ($priority = mysqli_fetch_assoc($priorities_result)): ?>
                                        <option value="<?php echo $priority['priority_id']; ?>">
                                            <?php echo htmlspecialchars($priority['priority_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <small class="form-text">How urgent is this issue?</small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-paperclip"></i>
                            Attachments (Optional)
                        </h3>
                        
                        <div class="file-upload-wrapper">
                            <input 
                                type="file" 
                                id="attachments" 
                                name="attachments[]" 
                                class="file-input" 
                                multiple
                                accept="image/*,.pdf,.doc,.docx,.txt,.log"
                            >
                            <label for="attachments" class="file-upload-label">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <span>Click to upload files</span>
                                <small>Supports images, PDF, documents (Max 5MB per file)</small>
                            </label>
                            
                            <div id="fileList" class="file-list"></div>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" id="submitBtn">
                            <i class="fas fa-paper-plane"></i>
                            Submit Ticket
                        </button>
                        <button type="reset" class="btn btn-secondary" onclick="clearFileList()">
                            <i class="fas fa-undo"></i>
                            Reset Form
                        </button>
                        <a href="dashboard.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i>
                            Cancel
                        </a>
                    </div>
                </div>
                
                <div class="info-card">
                    <h3>
                        <i class="fas fa-lightbulb"></i>
                        Tips for Effective Tickets
                    </h3>
                    <ul class="info-list">
                        <li>
                            <i class="fas fa-check"></i>
                            Be specific and descriptive in your title
                        </li>
                        <li>
                            <i class="fas fa-check"></i>
                            Include error messages or screenshots if applicable
                        </li>
                        <li>
                            <i class="fas fa-check"></i>
                            Mention steps to reproduce the issue
                        </li>
                        <li>
                            <i class="fas fa-check"></i>
                            Select the appropriate priority level
                        </li>
                    </ul>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Custom JavaScript -->
    <script src="../assets/js/dashboard.js"></script>
    <script>
        // Character counters
        updateCharCount('title', 'titleCount', 255);
        updateCharCount('description', 'descCount', 2000);
        
        // File upload handler
        handleFileUpload('attachments', 'fileList');
        
        // Form submission handler
        handleFormSubmit('ticketForm', 'submitBtn');
        
        // Clear file list on reset
        function clearFileList() {
            document.getElementById('fileList').innerHTML = '';
        }
    </script>
</body>
</html>

<?php
mysqli_close($conn);
?>