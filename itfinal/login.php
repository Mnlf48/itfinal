<?php
// =====================================================
// E-CORPORATION IT TICKETING SYSTEM - LOGIN HANDLER
// =====================================================

session_start();
require_once 'db_connect.php';

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Get form data
    $username = sanitize_input($_POST['username']);
    $password = $_POST['password'];
    $remember_me = isset($_POST['remember_me']) ? true : false;
    
    // Validate input
    if (empty($username) || empty($password)) {
        header("Location: index.php?error=empty");
        exit();
    }
    
    // Query to check user credentials
    $query = "SELECT u.user_id, u.username, u.email, u.password_hash, u.full_name, 
                     u.phone, u.role_id, u.department_id, u.is_active,
                     r.role_name, d.department_name
              FROM users u
              LEFT JOIN roles r ON u.role_id = r.role_id
              LEFT JOIN departments d ON u.department_id = d.department_id
              WHERE u.username = ? OR u.email = ?
              LIMIT 1";
    
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "ss", $username, $username);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($result) == 1) {
        $user = mysqli_fetch_assoc($result);
        
        // Verify password
        if (password_verify($password, $user['password_hash'])) {
            // Check if account is active
            if ($user['is_active'] == 0) {
                header("Location: index.php?error=inactive");
                exit();
            }
            
            // Set session variables
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['phone'] = $user['phone'];
            $_SESSION['role_id'] = $user['role_id'];
            $_SESSION['role_name'] = $user['role_name'];
            $_SESSION['department_id'] = $user['department_id'];
            $_SESSION['department_name'] = $user['department_name'];
            $_SESSION['logged_in'] = true;
            
            // Update last login
            $update_query = "UPDATE users SET last_login = NOW() WHERE user_id = ?";
            $update_stmt = mysqli_prepare($conn, $update_query);
            mysqli_stmt_bind_param($update_stmt, "i", $user['user_id']);
            mysqli_stmt_execute($update_stmt);
            
            // Insert login record
            $ip_address = $_SERVER['REMOTE_ADDR'];
            $user_agent = $_SERVER['HTTP_USER_AGENT'];
            $login_query = "INSERT INTO user_logins (user_id, ip_address, user_agent) 
                           VALUES (?, ?, ?)";
            $login_stmt = mysqli_prepare($conn, $login_query);
            mysqli_stmt_bind_param($login_stmt, "iss", $user['user_id'], $ip_address, $user_agent);
            mysqli_stmt_execute($login_stmt);
            
            // Set remember me cookie if checked
            if ($remember_me) {
                setcookie('remember_user', $user['username'], time() + (86400 * 30), "/");
            }
            
            // Redirect based on role
            switch($user['role_id']) {
                case 1: // Admin
                    header("Location: admin/dashboard.php");
                    exit();
                case 2: // Technician
                    header("Location: technician/dashboard.php");
                    exit();
                case 3: // Employee
                    header("Location: employee/dashboard.php");
                    exit();
                default:
                    header("Location: index.php?error=invalid");
                    exit();
            }
        } else {
            // Invalid password
            header("Location: index.php?error=invalid");
            exit();
        }
    } else {
        // User not found
        header("Location: index.php?error=invalid");
        exit();
    }
    
    mysqli_stmt_close($stmt);
} else {
    // If accessed directly without POST
    header("Location: index.php");
    exit();
}

mysqli_close($conn);
?>