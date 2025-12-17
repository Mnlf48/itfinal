<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an employee
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 3) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $full_name = sanitize_input($_POST['full_name']);
    $email = sanitize_input($_POST['email']);
    $phone = sanitize_input($_POST['phone']);
    
    if (empty($full_name) || empty($email)) {
        $error_message = "Full name and email are required!";
    } else {
        $check_query = "SELECT user_id FROM users WHERE email = ? AND user_id != ?";
        $check_stmt = mysqli_prepare($conn, $check_query);
        mysqli_stmt_bind_param($check_stmt, "si", $email, $user_id);
        mysqli_stmt_execute($check_stmt);
        $check_result = mysqli_stmt_get_result($check_stmt);
        
        if (mysqli_num_rows($check_result) > 0) {
            $error_message = "Email already exists!";
        } else {
            $update_query = "UPDATE users SET full_name = ?, email = ?, phone = ? WHERE user_id = ?";
            $update_stmt = mysqli_prepare($conn, $update_query);
            mysqli_stmt_bind_param($update_stmt, "sssi", $full_name, $email, $phone, $user_id);
            
            if (mysqli_stmt_execute($update_stmt)) {
                $_SESSION['full_name'] = $full_name;
                $_SESSION['email'] = $email;
                $_SESSION['phone'] = $phone;
                
                header("Location: profile.php?success=profile_updated");
                exit();
            } else {
                $error_message = "Failed to update profile!";
            }
            mysqli_stmt_close($update_stmt);
        }
        mysqli_stmt_close($check_stmt);
    }
}

// FIXED: Handle password change with proper verification
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error_message = "All password fields are required!";
    } elseif ($new_password !== $confirm_password) {
        $error_message = "New passwords do not match!";
    } elseif (strlen($new_password) < 6) {
        $error_message = "Password must be at least 6 characters long!";
    } else {
        // FIXED: Get current password hash
        $verify_query = "SELECT password_hash FROM users WHERE user_id = ?";
        $verify_stmt = mysqli_prepare($conn, $verify_query);
        mysqli_stmt_bind_param($verify_stmt, "i", $user_id);
        mysqli_stmt_execute($verify_stmt);
        $verify_result = mysqli_stmt_get_result($verify_stmt);
        
        if (mysqli_num_rows($verify_result) > 0) {
            $user_data = mysqli_fetch_assoc($verify_result);
            
            // FIXED: Properly verify current password
            if (password_verify($current_password, $user_data['password_hash'])) {
                // Hash the new password
                $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                
                // Update the password
                $update_pass_query = "UPDATE users SET password_hash = ? WHERE user_id = ?";
                $update_pass_stmt = mysqli_prepare($conn, $update_pass_query);
                mysqli_stmt_bind_param($update_pass_stmt, "si", $new_password_hash, $user_id);
                
                if (mysqli_stmt_execute($update_pass_stmt)) {
                    mysqli_stmt_close($update_pass_stmt);
                    mysqli_stmt_close($verify_stmt);
                    
                    header("Location: profile.php?success=password_changed");
                    exit();
                } else {
                    $error_message = "Failed to change password. Please try again.";
                }
                
                if (isset($update_pass_stmt)) {
                    mysqli_stmt_close($update_pass_stmt);
                }
            } else {
                $error_message = "Current password is incorrect!";
            }
        } else {
            $error_message = "User not found!";
        }
        
        mysqli_stmt_close($verify_stmt);
    }
}

// Get user details
$user_query = "SELECT 
    u.*,
    d.department_name,
    r.role_name
FROM users u
LEFT JOIN departments d ON u.department_id = d.department_id
LEFT JOIN roles r ON u.role_id = r.role_id
WHERE u.user_id = ?";

$user_stmt = mysqli_prepare($conn, $user_query);
mysqli_stmt_bind_param($user_stmt, "i", $user_id);
mysqli_stmt_execute($user_stmt);
$user_result = mysqli_stmt_get_result($user_stmt);
$user = mysqli_fetch_assoc($user_result);

$page_title = "My Profile";
$page_subtitle = "Manage your account information";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - E-Corporation</title>
    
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
            
            <?php if (isset($_GET['success'])): ?>
                <div style="padding: 16px; background: #D1FAE5; color: #065F46; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #10B981;">
                    <i class="fas fa-check-circle"></i>
                    <?php
                    switch($_GET['success']) {
                        case 'profile_updated':
                            echo 'Profile updated successfully!';
                            break;
                        case 'password_changed':
                            echo 'Password changed successfully! You can now use your new password to login.';
                            break;
                    }
                    ?>
                </div>
            <?php endif; ?>
            
            <!-- Profile Information -->
            <div class="form-card">
                <div class="form-section">
                    <h3 class="form-section-title">
                        <i class="fas fa-user"></i>
                        Profile Information
                    </h3>
                    
                    <form method="POST" id="profileForm">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="username">
                                    <i class="fas fa-user-circle"></i>
                                    Username
                                </label>
                                <input 
                                    type="text" 
                                    id="username" 
                                    class="form-control" 
                                    value="<?php echo htmlspecialchars($user['username']); ?>"
                                    disabled
                                >
                                <small class="form-text">Username cannot be changed</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="role">
                                    <i class="fas fa-briefcase"></i>
                                    Role
                                </label>
                                <input 
                                    type="text" 
                                    id="role" 
                                    class="form-control" 
                                    value="<?php echo htmlspecialchars($user['role_name']); ?>"
                                    disabled
                                >
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="full_name">
                                <i class="fas fa-id-card"></i>
                                Full Name <span class="required">*</span>
                            </label>
                            <input 
                                type="text" 
                                id="full_name" 
                                name="full_name" 
                                class="form-control" 
                                value="<?php echo htmlspecialchars($user['full_name']); ?>"
                                required
                            >
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="email">
                                    <i class="fas fa-envelope"></i>
                                    Email <span class="required">*</span>
                                </label>
                                <input 
                                    type="email" 
                                    id="email" 
                                    name="email" 
                                    class="form-control" 
                                    value="<?php echo htmlspecialchars($user['email']); ?>"
                                    required
                                >
                            </div>
                            
                            <div class="form-group">
                                <label for="phone">
                                    <i class="fas fa-phone"></i>
                                    Phone
                                </label>
                                <input 
                                    type="text" 
                                    id="phone" 
                                    name="phone" 
                                    class="form-control" 
                                    value="<?php echo htmlspecialchars($user['phone']); ?>"
                                >
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="department">
                                <i class="fas fa-building"></i>
                                Department
                            </label>
                            <input 
                                type="text" 
                                id="department" 
                                class="form-control" 
                                value="<?php echo htmlspecialchars($user['department_name']); ?>"
                                disabled
                            >
                            <small class="form-text">Contact administrator to change department</small>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" name="update_profile" class="btn btn-primary" id="updateProfileBtn">
                                <i class="fas fa-save"></i>
                                Update Profile
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Change Password -->
            <div class="form-card">
                <div class="form-section">
                    <h3 class="form-section-title">
                        <i class="fas fa-lock"></i>
                        Change Password
                    </h3>
                    
                    <form method="POST" id="passwordForm">
                        <div class="form-group">
                            <label for="current_password">
                                <i class="fas fa-key"></i>
                                Current Password <span class="required">*</span>
                            </label>
                            <input 
                                type="password" 
                                id="current_password" 
                                name="current_password" 
                                class="form-control" 
                                placeholder="Enter your current password"
                                required
                                autocomplete="current-password"
                            >
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="new_password">
                                    <i class="fas fa-lock"></i>
                                    New Password <span class="required">*</span>
                                </label>
                                <input 
                                    type="password" 
                                    id="new_password" 
                                    name="new_password" 
                                    class="form-control" 
                                    placeholder="Enter new password"
                                    minlength="6"
                                    required
                                    autocomplete="new-password"
                                >
                                <small class="form-text">Password must be at least 6 characters long</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="confirm_password">
                                    <i class="fas fa-lock"></i>
                                    Confirm Password <span class="required">*</span>
                                </label>
                                <input 
                                    type="password" 
                                    id="confirm_password" 
                                    name="confirm_password" 
                                    class="form-control" 
                                    placeholder="Confirm new password"
                                    minlength="6"
                                    required
                                    autocomplete="new-password"
                                >
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" name="change_password" class="btn btn-warning" id="changePasswordBtn">
                                <i class="fas fa-key"></i>
                                Change Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Account Information -->
            <div class="info-card">
                <h3>
                    <i class="fas fa-info-circle"></i>
                    Account Information
                </h3>
                <ul class="info-list">
                    <li>
                        <i class="fas fa-calendar-alt"></i>
                        <span>
                            <strong>Account Created:</strong> 
                            <?php echo date('F d, Y', strtotime($user['created_at'])); ?>
                        </span>
                    </li>
                    <li>
                        <i class="fas fa-clock"></i>
                        <span>
                            <strong>Last Login:</strong> 
                            <?php echo $user['last_login'] ? date('F d, Y h:i A', strtotime($user['last_login'])) : 'Never'; ?>
                        </span>
                    </li>
                    <li>
                        <i class="fas fa-check-circle"></i>
                        <span>
                            <strong>Account Status:</strong> 
                            <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        handleFormSubmit('profileForm', 'updateProfileBtn');
        handleFormSubmit('passwordForm', 'changePasswordBtn');
        
        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                showAlert('error', 'New passwords do not match!');
                return false;
            }
        });
    </script>
</body>
</html>

<?php
mysqli_stmt_close($user_stmt);
mysqli_close($conn);
?>