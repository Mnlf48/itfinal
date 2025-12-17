<?php
// =====================================================
// DATABASE CONNECTION FILE
// E-Corporation IT Ticketing System
// =====================================================

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'itfinal');

// Create connection
$conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

// Set charset to UTF-8
mysqli_set_charset($conn, "utf8mb4");

// Function to sanitize input
function sanitize_input($data) {
    global $conn;
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    $data = mysqli_real_escape_string($conn, $data);
    return $data;
}

// Function to generate error response
function error_response($message) {
    return array('success' => false, 'message' => $message);
}

// Function to generate success response
function success_response($message, $data = null) {
    $response = array('success' => true, 'message' => $message);
    if ($data !== null) {
        $response['data'] = $data;
    }
    return $response;
}
?>