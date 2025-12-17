<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("HTTP/1.0 403 Forbidden");
    exit("Access denied");
}

// Get attachment ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("HTTP/1.0 400 Bad Request");
    exit("Invalid attachment ID");
}

$attachment_id = intval($_GET['id']);
$user_id = $_SESSION['user_id'];
$role_id = $_SESSION['role_id'];

// Get attachment details and verify access
$query = "SELECT 
    ta.*,
    t.user_id as ticket_owner,
    t.assigned_to
FROM ticket_attachments ta
LEFT JOIN tickets t ON ta.ticket_id = t.ticket_id
WHERE ta.attachment_id = ?";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $attachment_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if (mysqli_num_rows($result) == 0) {
    header("HTTP/1.0 404 Not Found");
    exit("Attachment not found");
}

$attachment = mysqli_fetch_assoc($result);

// Verify access based on role
$has_access = false;

switch($role_id) {
    case 1: // Admin
        $has_access = true;
        break;
    case 2: // Technician
        // Technician can view if assigned to ticket or if viewing unassigned tickets
        $has_access = true;
        break;
    case 3: // Employee
        // Employee can only view their own ticket attachments
        if ($attachment['ticket_owner'] == $user_id) {
            $has_access = true;
        }
        break;
}

if (!$has_access) {
    header("HTTP/1.0 403 Forbidden");
    exit("Access denied");
}

// Check if file exists
if (!file_exists($attachment['file_path'])) {
    header("HTTP/1.0 404 Not Found");
    exit("File not found");
}

// Get file extension
$file_ext = strtolower(pathinfo($attachment['file_name'], PATHINFO_EXTENSION));

// Set appropriate content type
$content_types = array(
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'pdf' => 'application/pdf',
    'txt' => 'text/plain',
    'log' => 'text/plain',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
);

$content_type = isset($content_types[$file_ext]) ? $content_types[$file_ext] : 'application/octet-stream';

// Output file
header('Content-Type: ' . $content_type);
header('Content-Length: ' . filesize($attachment['file_path']));
header('Content-Disposition: inline; filename="' . $attachment['file_name'] . '"');
header('Cache-Control: private, max-age=3600');

// Read and output file
readfile($attachment['file_path']);

mysqli_stmt_close($stmt);
mysqli_close($conn);
exit();
?>