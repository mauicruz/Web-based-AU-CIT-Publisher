<?php
session_start();

// ✅ Prevent back-button access after logout
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// ✅ Redirect to login if not logged in as adviser
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'adviser') {
    header("Location: login.php");
    exit();
}

// If needed, you can now access adviser-specific information:
$firstname = $_SESSION['firstname'];
$lastname = $_SESSION['lastname'];
$school_number = $_SESSION['school_number'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="Cache-Control" content="no-store" />
<meta http-equiv="Pragma" content="no-cache" />
<meta http-equiv="Expires" content="0" />
<title>Araullo University - PHINMA Education (Adviser Portal)</title>
<link rel="stylesheet" href="home.css"> <!-- You can also rename this to adviser-home.css if you want separate CSS -->
</head>
<body>
<header>
    <div class="top-header">
        <a href="adviser-home.php">
            <img src="au-logo.png" alt="Araullo University Logo" style="height: 48px;">
        </a>
    </div>
    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="adviser-home.php" class="active">Home</a></li>
                <li><a href="adviser-projects.php">Student Projects</a></li>
                <li><a href="adviser-capstone-publication.php">Submit Capstone</a></li> <!-- ✅ Added your capstone-publication.php link -->
                <li><a href="adviser-approvals.php">Approvals</a></li>
                <li><a href="adviser-calendar.php">Calendar</a></li>
                <li><a href="about.php">About</a></li>
            </ul>
            <div class="auth-links">
                <a href="logout.php">Log out</a>
            </div>
        </nav>
    </div>
</header>

<main>
    <div class="overlay">
        <h1>WELCOME ADVISER</h1>
        <h2>PHINMA - Araullo University</h2>
    </div>
</main>
</body>
</html>
