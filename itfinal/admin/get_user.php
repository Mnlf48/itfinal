<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 1) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid user ID']);
    exit();
}

$user_id = intval($_GET['id']);

// Get user details
$user_query = "SELECT user_id, username, email, full_name, phone, role_id, department_id, is_active FROM users WHERE user_id = ?";
$user_stmt = mysqli_prepare($conn, $user_query);
mysqli_stmt_bind_param($user_stmt, "i", $user_id);
mysqli_stmt_execute($user_stmt);
$user_result = mysqli_stmt_get_result($user_stmt);

if ($user = mysqli_fetch_assoc($user_result)) {
    // Get roles
    $roles_query = "SELECT role_id, role_name FROM roles ORDER BY role_id";
    $roles_result = mysqli_query($conn, $roles_query);
    $roles = [];
    while ($role = mysqli_fetch_assoc($roles_result)) {
        $roles[] = $role;
    }
    
    // Get departments
    $departments_query = "SELECT department_id, department_name FROM departments WHERE is_active = 1 ORDER BY department_name";
    $departments_result = mysqli_query($conn, $departments_query);
    $departments = [];
    while ($dept = mysqli_fetch_assoc($departments_result)) {
        $departments[] = $dept;
    }
    
    echo json_encode([
        'success' => true,
        'user' => $user,
        'roles' => $roles,
        'departments' => $departments
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'User not found']);
}

mysqli_stmt_close($user_stmt);
mysqli_close($conn);
?>