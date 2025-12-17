<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Check if user is logged in and is a technician
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 2) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid ticket ID']);
    exit();
}

$ticket_id = intval($_GET['id']);

// Get ticket details
$query = "SELECT 
    t.ticket_id,
    t.ticket_number,
    t.title,
    t.description,
    t.created_at,
    s.status_name,
    c.category_name,
    p.priority_name,
    u.full_name as created_by,
    u.email as user_email,
    d.department_name
FROM tickets t
LEFT JOIN statuses s ON t.status_id = s.status_id
LEFT JOIN categories c ON t.category_id = c.category_id
LEFT JOIN priorities p ON t.priority_id = p.priority_id
LEFT JOIN users u ON t.user_id = u.user_id
LEFT JOIN departments d ON u.department_id = d.department_id
WHERE t.ticket_id = ?";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $ticket_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if ($ticket = mysqli_fetch_assoc($result)) {
    echo json_encode([
        'success' => true,
        'ticket' => $ticket
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Ticket not found'
    ]);
}

mysqli_stmt_close($stmt);
mysqli_close($conn);
?>