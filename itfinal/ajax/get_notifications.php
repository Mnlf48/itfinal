<?php
// =====================================================
// AJAX HANDLER - GET NOTIFICATIONS
// Returns complete notification data with auto-refresh support
// =====================================================

session_start();
require_once '../db_connect.php';

// Set JSON header
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(array(
        'success' => false, 
        'message' => 'Not logged in'
    ));
    exit();
}

$user_id = $_SESSION['user_id'];
$role_id = $_SESSION['role_id'];

// Get unread notification count
$count_query = "SELECT COUNT(*) as unread_count FROM notifications WHERE user_id = ? AND is_read = 0";
$count_stmt = mysqli_prepare($conn, $count_query);
mysqli_stmt_bind_param($count_stmt, "i", $user_id);
mysqli_stmt_execute($count_stmt);
$count_result = mysqli_stmt_get_result($count_stmt);
$count_data = mysqli_fetch_assoc($count_result);
mysqli_stmt_close($count_stmt);

// Get latest unread notifications (last 5)
$notif_query = "SELECT 
    n.notification_id,
    n.title,
    n.message,
    n.notification_type,
    n.created_at,
    n.ticket_id,
    t.ticket_number,
    TIMESTAMPDIFF(SECOND, n.created_at, NOW()) as seconds_ago
FROM notifications n
LEFT JOIN tickets t ON n.ticket_id = t.ticket_id
WHERE n.user_id = ? AND n.is_read = 0
ORDER BY n.created_at DESC
LIMIT 5";

$notif_stmt = mysqli_prepare($conn, $notif_query);
mysqli_stmt_bind_param($notif_stmt, "i", $user_id);
mysqli_stmt_execute($notif_stmt);
$notif_result = mysqli_stmt_get_result($notif_stmt);

$notifications = array();
while ($notif = mysqli_fetch_assoc($notif_result)) {
    // Calculate time ago
    $seconds = $notif['seconds_ago'];
    if ($seconds < 60) {
        $time_ago = $seconds . ' second' . ($seconds != 1 ? 's' : '') . ' ago';
    } elseif ($seconds < 3600) {
        $minutes = floor($seconds / 60);
        $time_ago = $minutes . ' minute' . ($minutes != 1 ? 's' : '') . ' ago';
    } elseif ($seconds < 86400) {
        $hours = floor($seconds / 3600);
        $time_ago = $hours . ' hour' . ($hours != 1 ? 's' : '') . ' ago';
    } else {
        $days = floor($seconds / 86400);
        $time_ago = $days . ' day' . ($days != 1 ? 's' : '') . ' ago';
    }
    
    $notifications[] = array(
        'id' => $notif['notification_id'],
        'title' => $notif['title'],
        'message' => $notif['message'],
        'type' => $notif['notification_type'],
        'created_at' => $notif['created_at'],
        'ticket_id' => $notif['ticket_id'],
        'ticket_number' => $notif['ticket_number'],
        'time_ago' => $time_ago
    );
}
mysqli_stmt_close($notif_stmt);

// Get role-specific extra data
$extra_data = array();

// For Admin: Get reopened tickets and reassignment requests
if ($role_id == 1) {
    // Reopened tickets count
    $reopened_query = "SELECT COUNT(*) as count FROM tickets WHERE is_reopened = 1 AND status_id NOT IN (6, 7)";
    $reopened_result = mysqli_query($conn, $reopened_query);
    $reopened_data = mysqli_fetch_assoc($reopened_result);
    $extra_data['reopened_tickets'] = $reopened_data['count'];
    
    // Reassignment requests count
    $reassign_query = "SELECT COUNT(*) as count FROM tickets WHERE status_id = 4";
    $reassign_result = mysqli_query($conn, $reassign_query);
    $reassign_data = mysqli_fetch_assoc($reassign_result);
    $extra_data['reassignment_requests'] = $reassign_data['count'];
}

// For Technician: Get unassigned tickets count
if ($role_id == 2) {
    $unassigned_query = "SELECT COUNT(*) as count FROM tickets WHERE assigned_to IS NULL AND status_id = 1";
    $unassigned_result = mysqli_query($conn, $unassigned_query);
    $unassigned_data = mysqli_fetch_assoc($unassigned_result);
    $extra_data['unassigned_tickets'] = $unassigned_data['count'];
}

// Return JSON response
echo json_encode(array(
    'success' => true,
    'unread_count' => $count_data['unread_count'],
    'notifications' => $notifications,
    'extra_data' => $extra_data,
    'timestamp' => time()
));

mysqli_close($conn);
?>