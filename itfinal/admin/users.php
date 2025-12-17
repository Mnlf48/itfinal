<?php
session_start();
require_once '../db_connect.php';
require_once '../email_config.php';
require_once '../email_templates.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 1) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle create user
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_user'])) {
    $username = sanitize_input($_POST['username']);
    $email = sanitize_input($_POST['email']);
    $password = $_POST['password'];
    $full_name = sanitize_input($_POST['full_name']);
    $phone = sanitize_input($_POST['phone']);
    $role_id = intval($_POST['role_id']);
    $department_id = !empty($_POST['department_id']) ? intval($_POST['department_id']) : null;
    
    // Validate inputs
    if (empty($username) || empty($email) || empty($password) || empty($full_name) || empty($role_id)) {
        $error_message = "All required fields must be filled!";
    } elseif (strlen($password) < 6) {
        $error_message = "Password must be at least 6 characters!";
    } elseif (!isValidEmail($email)) {
        $error_message = "Invalid email address!";
    } else {
        // Check if username or email already exists
        $check_query = "SELECT user_id FROM users WHERE username = ? OR email = ?";
        $check_stmt = mysqli_prepare($conn, $check_query);
        mysqli_stmt_bind_param($check_stmt, "ss", $username, $email);
        mysqli_stmt_execute($check_stmt);
        $check_result = mysqli_stmt_get_result($check_stmt);
        
        if (mysqli_num_rows($check_result) > 0) {
            $error_message = "Username or email already exists!";
        } else {
            // Hash password
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            
            // Insert user
            $insert_query = "INSERT INTO users (username, email, password_hash, full_name, phone, role_id, department_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $insert_stmt = mysqli_prepare($conn, $insert_query);
            mysqli_stmt_bind_param($insert_stmt, "sssssiii", $username, $email, $password_hash, $full_name, $phone, $role_id, $department_id, $user_id);
            
            if (mysqli_stmt_execute($insert_stmt)) {
                $new_user_id = mysqli_insert_id($conn);
                
                // Get role name for email
                $role_query = "SELECT role_name FROM roles WHERE role_id = ?";
                $role_stmt = mysqli_prepare($conn, $role_query);
                mysqli_stmt_bind_param($role_stmt, "i", $role_id);
                mysqli_stmt_execute($role_stmt);
                $role_result = mysqli_stmt_get_result($role_stmt);
                $role_data = mysqli_fetch_assoc($role_result);
                $role_name = $role_data['role_name'];
                mysqli_stmt_close($role_stmt);
                
                // ===== SEND WELCOME EMAIL =====
                $login_url = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF'], 2) . "/index.php";
                $htmlBody = getNewAccountEmail(
                    $full_name,
                    $username,
                    $password,
                    $role_name,
                    $login_url
                );
                
                // Send email (non-blocking - don't stop execution if email fails)
                $email_sent = sendEmail(
                    $email,
                    $full_name,
                    'Welcome to E-Corporation IT Support',
                    $htmlBody
                );
                
                // Log email status
                if ($email_sent) {
                    error_log("Welcome email sent successfully to: $email");
                } else {
                    error_log("Failed to send welcome email to: $email");
                }
                // ===== END EMAIL SENDING =====
                
                // Redirect with success message (include email status)
                $success_param = $email_sent ? 'user_created_email_sent' : 'user_created';
                header("Location: users.php?success=$success_param");
                exit();
            } else {
                $error_message = "Failed to create user!";
            }
            mysqli_stmt_close($insert_stmt);
        }
        mysqli_stmt_close($check_stmt);
    }
}

// Handle edit user
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_user'])) {
    $edit_user_id = intval($_POST['user_id']);
    $email = sanitize_input($_POST['email']);
    $full_name = sanitize_input($_POST['full_name']);
    $phone = sanitize_input($_POST['phone']);
    $role_id = intval($_POST['role_id']);
    $department_id = !empty($_POST['department_id']) ? intval($_POST['department_id']) : null;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    // Check if email already exists for another user
    $check_query = "SELECT user_id FROM users WHERE email = ? AND user_id != ?";
    $check_stmt = mysqli_prepare($conn, $check_query);
    mysqli_stmt_bind_param($check_stmt, "si", $email, $edit_user_id);
    mysqli_stmt_execute($check_stmt);
    $check_result = mysqli_stmt_get_result($check_stmt);
    
    if (mysqli_num_rows($check_result) > 0) {
        $error_message = "Email already exists!";
    } else {
        $update_query = "UPDATE users SET email = ?, full_name = ?, phone = ?, role_id = ?, department_id = ?, is_active = ? WHERE user_id = ?";
        $update_stmt = mysqli_prepare($conn, $update_query);
        mysqli_stmt_bind_param($update_stmt, "sssiiii", $email, $full_name, $phone, $role_id, $department_id, $is_active, $edit_user_id);
        
        if (mysqli_stmt_execute($update_stmt)) {
            header("Location: users.php?success=user_updated");
            exit();
        } else {
            $error_message = "Failed to update user!";
        }
        mysqli_stmt_close($update_stmt);
    }
    mysqli_stmt_close($check_stmt);
}

// Handle reset password
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reset_password'])) {
    $reset_user_id = intval($_POST['user_id']);
    $new_password = $_POST['new_password'];
    
    if (strlen($new_password) >= 6) {
        $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
        $reset_query = "UPDATE users SET password_hash = ? WHERE user_id = ?";
        $reset_stmt = mysqli_prepare($conn, $reset_query);
        mysqli_stmt_bind_param($reset_stmt, "si", $password_hash, $reset_user_id);
        
        if (mysqli_stmt_execute($reset_stmt)) {
            header("Location: users.php?success=password_reset");
            exit();
        }
        mysqli_stmt_close($reset_stmt);
    }
}

// Get filter parameters
$filter_role = isset($_GET['role']) ? intval($_GET['role']) : 0;
$filter_department = isset($_GET['department']) ? intval($_GET['department']) : 0;
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'all';

// Build query with filters
$query = "SELECT 
    u.user_id,
    u.username,
    u.email,
    u.full_name,
    u.phone,
    u.is_active,
    u.created_at,
    u.last_login,
    r.role_name,
    COALESCE(d.department_name, 'N/A') as department_name
FROM users u
LEFT JOIN roles r ON u.role_id = r.role_id
LEFT JOIN departments d ON u.department_id = d.department_id
WHERE 1=1";

$params = array();
$types = "";

if ($filter_role > 0) {
    $query .= " AND u.role_id = ?";
    $params[] = $filter_role;
    $types .= "i";
}

if ($filter_department > 0) {
    $query .= " AND u.department_id = ?";
    $params[] = $filter_department;
    $types .= "i";
}

if ($filter_status == 'active') {
    $query .= " AND u.is_active = 1";
} elseif ($filter_status == 'inactive') {
    $query .= " AND u.is_active = 0";
}

$query .= " ORDER BY u.created_at DESC";

if (count($params) > 0) {
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $users_result = mysqli_stmt_get_result($stmt);
} else {
    $users_result = mysqli_query($conn, $query);
}

// Get roles
$roles_result = mysqli_query($conn, "SELECT role_id, role_name FROM roles ORDER BY role_id");

// Get departments
$departments_result = mysqli_query($conn, "SELECT department_id, department_name FROM departments WHERE is_active = 1 ORDER BY department_name");

// For filters
$roles_filter = mysqli_query($conn, "SELECT role_id, role_name FROM roles ORDER BY role_id");
$departments_filter = mysqli_query($conn, "SELECT department_id, department_name FROM departments WHERE is_active = 1 ORDER BY department_name");

// Set page title
$page_title = "User Management";
$page_subtitle = "Manage system users";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/forms.css">
    
    <style>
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
            margin: 3% auto;
            width: 90%;
            max-width: 700px;
            background: white;
            border-radius: 12px;
            padding: 30px;
            max-height: 85vh;
            overflow-y: auto;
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
                        case 'user_created':
                            echo 'User created successfully! (Note: Email notification failed to send)';
                            break;
                        case 'user_created_email_sent':
                            echo 'User created successfully! Welcome email sent to their inbox.';
                            break;
                        case 'user_updated':
                            echo 'User updated successfully!';
                            break;
                        case 'password_reset':
                            echo 'Password reset successfully!';
                            break;
                    }
                    ?>
                </div>
            <?php endif; ?>
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">User Management</h2>
                </div>
                <button onclick="document.getElementById('createModal').style.display='block'" class="btn btn-primary">
                    <i class="fas fa-user-plus"></i>
                    Create User
                </button>
            </div>
            
            <!-- Filters -->
            <div class="form-card" style="margin-bottom: 20px;">
                <form method="GET" id="filterForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="role">
                                <i class="fas fa-user-tag"></i>
                                Role
                            </label>
                            <select id="role" name="role" class="form-control" onchange="document.getElementById('filterForm').submit()">
                                <option value="0">All Roles</option>
                                <?php while ($role = mysqli_fetch_assoc($roles_filter)): ?>
                                    <option value="<?php echo $role['role_id']; ?>" <?php echo $filter_role == $role['role_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($role['role_name']); ?>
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
                                <?php while ($dept = mysqli_fetch_assoc($departments_filter)): ?>
                                    <option value="<?php echo $dept['department_id']; ?>" <?php echo $filter_department == $dept['department_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($dept['department_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="status">
                                <i class="fas fa-toggle-on"></i>
                                Status
                            </label>
                            <select id="status" name="status" class="form-control" onchange="document.getElementById('filterForm').submit()">
                                <option value="all" <?php echo $filter_status == 'all' ? 'selected' : ''; ?>>All Status</option>
                                <option value="active" <?php echo $filter_status == 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $filter_status == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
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
                                placeholder="Search users..."
                            >
                        </div>
                    </div>
                    
                    <?php if ($filter_role > 0 || $filter_department > 0 || $filter_status != 'all'): ?>
                        <div style="margin-top: 10px;">
                            <a href="users.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i>
                                Clear Filters
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
            
            <div class="table-container">
                <table class="data-table" id="usersTable">
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Department</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($users_result) > 0): ?>
                            <?php while ($user = mysqli_fetch_assoc($users_result)): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($user['username']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td>
                                        <span class="badge-category">
                                            <?php echo htmlspecialchars($user['role_name']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($user['department_name']); ?></td>
                                    <td>
                                        <?php if ($user['is_active']): ?>
                                            <span class="badge-status status-resolved">Active</span>
                                        <?php else: ?>
                                            <span class="badge-status status-cancelled">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($user['last_login']): ?>
                                            <div style="font-size: 13px;">
                                                <?php echo date('M d, Y', strtotime($user['last_login'])); ?>
                                                <br>
                                                <small style="color: var(--text-secondary);">
                                                    <?php echo date('h:i A', strtotime($user['last_login'])); ?>
                                                </small>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: var(--text-muted);">Never</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="display: flex; gap: 5px;">
                                            <button onclick="editUser(<?php echo $user['user_id']; ?>)" class="btn-action" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button onclick="resetPassword(<?php echo $user['user_id']; ?>, '<?php echo htmlspecialchars($user['username'], ENT_QUOTES); ?>')" class="btn-action" title="Reset Password" style="background: var(--warning-color); color: white;">
                                                <i class="fas fa-key"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8">
                                    <div class="empty-state">
                                        <i class="fas fa-users"></i>
                                        <p>No users found</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Create User Modal -->
    <div id="createModal" class="modal">
        <div class="modal-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3><i class="fas fa-user-plus"></i> Create New User</h3>
                <button onclick="document.getElementById('createModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <!-- Email Notification Info -->
            <div style="background: #DBEAFE; padding: 12px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #3B82F6;">
                <div style="display: flex; align-items: center; gap: 10px; color: #1E40AF; font-size: 13px;">
                    <i class="fas fa-envelope"></i>
                    <span>A welcome email with login credentials will be sent to the user's email address.</span>
                </div>
            </div>
            
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label for="username"><i class="fas fa-user"></i> Username <span class="required">*</span></label>
                        <input type="text" id="username" name="username" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="email"><i class="fas fa-envelope"></i> Email <span class="required">*</span></label>
                        <input type="email" id="email" name="email" class="form-control" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="full_name"><i class="fas fa-id-card"></i> Full Name <span class="required">*</span></label>
                    <input type="text" id="full_name" name="full_name" class="form-control" required>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="password"><i class="fas fa-lock"></i> Password <span class="required">*</span></label>
                        <input type="password" id="password" name="password" class="form-control" minlength="6" required>
                        <small class="form-text">Minimum 6 characters (will be sent to user via email)</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone"><i class="fas fa-phone"></i> Phone</label>
                        <input type="text" id="phone" name="phone" class="form-control">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="role_id"><i class="fas fa-user-tag"></i> Role <span class="required">*</span></label>
                        <select id="role_id" name="role_id" class="form-control" required>
                            <option value="">Select Role</option>
                            <?php 
                            mysqli_data_seek($roles_result, 0);
                            while ($role = mysqli_fetch_assoc($roles_result)): 
                            ?>
                                <option value="<?php echo $role['role_id']; ?>">
                                    <?php echo htmlspecialchars($role['role_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="department_id"><i class="fas fa-building"></i> Department</label>
                        <select id="department_id" name="department_id" class="form-control">
                            <option value="">No Department</option>
                            <?php 
                            mysqli_data_seek($departments_result, 0);
                            while ($dept = mysqli_fetch_assoc($departments_result)): 
                            ?>
                                <option value="<?php echo $dept['department_id']; ?>">
                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
                
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px;">
                    <button type="button" onclick="document.getElementById('createModal').style.display='none'" class="btn btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" name="create_user" class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        Create User & Send Email
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Edit User Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3><i class="fas fa-edit"></i> Edit User</h3>
                <button onclick="document.getElementById('editModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <div id="editFormContent">
                <div style="text-align: center; padding: 40px;">
                    <i class="fas fa-spinner fa-spin" style="font-size: 48px; color: var(--primary-color);"></i>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Reset Password Modal -->
    <div id="resetModal" class="modal">
        <div class="modal-content" style="max-width: 500px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3><i class="fas fa-key"></i> Reset Password</h3>
                <button onclick="document.getElementById('resetModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <form method="POST" id="resetForm">
                <input type="hidden" name="user_id" id="reset_user_id">
                
                <div style="padding: 15px; background: #FEF3C7; border-radius: 8px; margin-bottom: 20px;">
                    <p style="margin: 0; color: #92400E;">
                        <i class="fas fa-exclamation-triangle"></i>
                        Resetting password for: <strong id="reset_username"></strong>
                    </p>
                </div>
                
                <div class="form-group">
                    <label for="new_password"><i class="fas fa-lock"></i> New Password <span class="required">*</span></label>
                    <input type="password" id="new_password" name="new_password" class="form-control" minlength="6" required>
                    <small class="form-text">Minimum 6 characters</small>
                </div>
                
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px;">
                    <button type="button" onclick="document.getElementById('resetModal').style.display='none'" class="btn btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" name="reset_password" class="btn btn-warning">
                        <i class="fas fa-key"></i>
                        Reset Password
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        filterTable('searchInput', 'usersTable');
        
        function editUser(userId) {
            const modal = document.getElementById('editModal');
            const content = document.getElementById('editFormContent');
            
            modal.style.display = 'block';
            content.innerHTML = '<div style="text-align: center; padding: 40px;"><i class="fas fa-spinner fa-spin" style="font-size: 48px;"></i></div>';
            
            fetch(`get_user.php?id=${userId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const user = data.user;
                        content.innerHTML = `
                            <form method="POST">
                                <input type="hidden" name="user_id" value="${user.user_id}">
                                
                                <div class="form-group">
                                    <label>Username</label>
                                    <input type="text" class="form-control" value="${user.username}" disabled>
                                    <small class="form-text">Username cannot be changed</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="edit_full_name">Full Name <span class="required">*</span></label>
                                    <input type="text" id="edit_full_name" name="full_name" class="form-control" value="${user.full_name}" required>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="edit_email">Email <span class="required">*</span></label>
                                        <input type="email" id="edit_email" name="email" class="form-control" value="${user.email}" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="edit_phone">Phone</label>
                                        <input type="text" id="edit_phone" name="phone" class="form-control" value="${user.phone || ''}">
                                    </div>
                                </div>
                                
                                 <div class="form-row">
                                    <div class="form-group">
                                        <label for="edit_role_id">Role <span class="required">*</span></label>
                                        <select id="edit_role_id" name="role_id" class="form-control" required>
                                            ${data.roles.map(role => `<option value="${role.role_id}" ${role.role_id == user.role_id ? 'selected' : ''}>${role.role_name}</option>`).join('')}
                                        </select>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="edit_department_id">Department</label>
                                        <select id="edit_department_id" name="department_id" class="form-control">
                                            <option value="">No Department</option>
                                            ${data.departments.map(dept => `<option value="${dept.department_id}" ${dept.department_id == user.department_id ? 'selected' : ''}>${dept.department_name}</option>`).join('')}
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label class="checkbox-container">
                                        <input type="checkbox" name="is_active" ${user.is_active ? 'checked' : ''}>
                                        <span>Account Active</span>
                                    </label>
                                </div>
                                
                                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px;">
                                    <button type="button" onclick="document.getElementById('editModal').style.display='none'" class="btn btn-secondary">
                                        Cancel
                                    </button>
                                    <button type="submit" name="edit_user" class="btn btn-primary">
                                        <i class="fas fa-save"></i>
                                        Save Changes
                                    </button>
                                </div>
                            </form>
                        `;
                    } else {
                        content.innerHTML = '<div style="text-align: center; padding: 40px;"><i class="fas fa-exclamation-circle" style="font-size: 48px; color: red;"></i><p>Failed to load user</p></div>';
                    }
                })
                .catch(error => {
                    content.innerHTML = '<div style="text-align: center; padding: 40px;"><i class="fas fa-exclamation-circle" style="font-size: 48px; color: red;"></i><p>Error loading user</p></div>';
                });
        }
        
        function resetPassword(userId, username) {
            document.getElementById('reset_user_id').value = userId;
            document.getElementById('reset_username').textContent = username;
            document.getElementById('resetModal').style.display = 'block';
        }
        
        // Close modals on outside click
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.style.display = 'none';
                }
            });
        });
        
        // Close modals on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal').forEach(modal => {
                    modal.style.display = 'none';
                });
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