<?php
session_start();

// Check if user is logged in as admin
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Connect to database
$servername = "localhost";
$username = "root";
$password = "";
$database = "au_database";

$conn = new mysqli($servername, $username, $password, $database);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get parameters
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$type = isset($_GET['type']) ? $_GET['type'] : '';
$action = isset($_GET['action']) ? $_GET['action'] : '';

if ($id > 0 && in_array($type, ['student', 'adviser']) && in_array($action, ['activate', 'deactivate'])) {
    $table = ($type === 'student') ? 'user_account' : 'adviser';
    $new_status = ($action === 'activate') ? 'active' : 'inactive';
    
    $stmt = $conn->prepare("UPDATE $table SET status = ? WHERE school_id = ?");
    $stmt->bind_param("si", $new_status, $id);
    
    if ($stmt->execute()) {
        $_SESSION['message'] = ucfirst($type) . " has been " . $action . "d successfully.";
    } else {
        $_SESSION['error'] = "Failed to " . $action . " " . $type . ".";
    }
    
    $stmt->close();
}

$conn->close();
header('Location: accounts.php');
exit();
?>