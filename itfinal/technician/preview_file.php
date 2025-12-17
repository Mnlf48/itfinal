<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is technician
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 2) {
    header("HTTP/1.0 403 Forbidden");
    exit("Access denied");
}

// Get attachment ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("HTTP/1.0 400 Bad Request");
    exit("Invalid attachment ID");
}

$attachment_id = intval($_GET['id']);

// Get attachment details
$query = "SELECT 
    ta.*
FROM ticket_attachments ta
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
    'bmp' => 'image/bmp',
    'webp' => 'image/webp',
    'pdf' => 'application/pdf',
    'txt' => 'text/plain',
    'log' => 'text/plain',
    'csv' => 'text/csv',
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
header('X-Content-Type-Options: nosniff');

// Read and output file
readfile($attachment['file_path']);

mysqli_stmt_close($stmt);
mysqli_close($conn);
exit();
?>