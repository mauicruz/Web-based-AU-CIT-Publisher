<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['username'])) {
    http_response_code(403);
    exit('Access denied');
}

// Get the requested file
$file = isset($_GET['file']) ? $_GET['file'] : '';

if (empty($file)) {
    http_response_code(400);
    exit('No file specified');
}

// Security: prevent directory traversal attacks
$file = basename($file);

// Define the secure upload directory
$baseDir = 'C:/xampp/htdocs/au-php';
$uploadDir = $baseDir . '/secure_uploads/';
$filePath = $uploadDir . $file;

// Check if file exists
if (!file_exists($filePath)) {
    http_response_code(404);
    exit('File not found');
}

// Check if it's an image file
$allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];
$fileExtension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

if (!in_array($fileExtension, $allowedExtensions)) {
    http_response_code(403);
    exit('Invalid file type');
}

// Set appropriate headers
$mimeTypes = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif'
];

header('Content-Type: ' . $mimeTypes[$fileExtension]);
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: public, max-age=86400'); // Cache for 1 day
header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 86400) . ' GMT');

// Output the file
readfile($filePath);
exit;
?>