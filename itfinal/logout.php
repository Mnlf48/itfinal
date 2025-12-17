<?php
// =====================================================
// E-CORPORATION IT TICKETING SYSTEM - LOGOUT HANDLER
// =====================================================

session_start();
require_once 'db_connect.php';

// Update logout time if user is logged in
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    
    // Update the last login record with logout time
    $query = "UPDATE user_logins 
              SET logout_time = NOW() 
              WHERE user_id = ? 
              AND logout_time IS NULL 
              ORDER BY login_time DESC 
              LIMIT 1";
    
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

// Destroy all session data
session_unset();
session_destroy();

// Remove remember me cookie if exists
if (isset($_COOKIE['remember_user'])) {
    setcookie('remember_user', '', time() - 3600, '/');
}

// Close database connection
mysqli_close($conn);

// Redirect to login page with success message
header("Location: index.php?success=logout");
exit();
?>