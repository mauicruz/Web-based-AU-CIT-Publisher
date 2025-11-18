<?php 
session_start();  

// ✅ Prevent back-button access after logout
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// ✅ Redirect to login if not logged in
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

// ✅ Fetch user data from database
$firstname = "User";
$lastname = "";

if (file_exists('config.php')) {
    require_once 'config.php';
    
    try {
        $stmt = $pdo->prepare("SELECT firstname, lastname FROM user_account WHERE school_id = ?");
        $stmt->execute([$_SESSION['school_id']]);
        $user = $stmt->fetch();
        
        if ($user) {
            $firstname = $user['firstname'];
            $lastname = $user['lastname'];
        }
        
    } catch (PDOException $e) {
        // Handle database error
        error_log("Database error: " . $e->getMessage());
        // Keep default values
    }
} else {
    // If config.php doesn't exist, use session data if available
    if (isset($_SESSION['firstname'])) {
        $firstname = $_SESSION['firstname'];
    }
    if (isset($_SESSION['lastname'])) {
        $lastname = $_SESSION['lastname'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-store" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />
    <title>Araullo University - PHINMA Education</title>
    <link rel="stylesheet" href="home.css">
</head>
<body>
<header>
    <div class="top-header">
        <a href="home.php">
            <img src="au-logo.png" alt="Araullo University Logo" style="height: 48px;">
        </a>             
    </div>
    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="home.php" class="active">Home</a></li>
                <li><a href="dashboard.php">Projects</a></li>                             
                <li><a href="user-request.php">Request</a></li>
                <li><a href="user-list.php">Advisers</a></li>
                <li><a href="about.php">About</a></li>
                <li><a href="contacts.php">Contacts</a></li>
            </ul>
            <div class="auth-links">
                <div class="user-profile">
                    <div class="user-icon" onclick="toggleDropdown()">
                        <span class="user-initials"><?php echo strtoupper(substr($firstname, 0, 1) . substr($lastname, 0, 1)); ?></span>
                        <span class="dropdown-arrow">▼</span>
                    </div>
                    <div class="dropdown-menu" id="dropdownMenu" style="display: none;">
                        <div class="dropdown-header">
                            <strong><?php echo htmlspecialchars($firstname . ' ' . $lastname); ?></strong>
                        </div>
                        <a href="logout.php" class="dropdown-item logout-link">
                            <span class="logout-icon">⚡</span>
                            Log out
                        </a>
                    </div>
                </div>
            </div>
        </nav>
    </div>
</header>

<main>
    <div class="overlay">
        <h1>WELCOME TO</h1>
        <h2>PHINMA - Araullo University</h2>
    </div>
</main>

<script>
function toggleDropdown() {
    const dropdown = document.getElementById('dropdownMenu');
    const arrow = document.querySelector('.dropdown-arrow');
    
    if (dropdown.style.display === 'block') {
        dropdown.style.display = 'none';
        arrow.style.transform = 'rotate(0deg)';
    } else {
        dropdown.style.display = 'block';
        arrow.style.transform = 'rotate(180deg)';
    }
}

// Close dropdown when clicking outside
document.addEventListener('click', function(event) {
    const userProfile = document.querySelector('.user-profile');
    const dropdown = document.getElementById('dropdownMenu');
    const arrow = document.querySelector('.dropdown-arrow');
    
    if (!userProfile.contains(event.target)) {
        dropdown.style.display = 'none';
        arrow.style.transform = 'rotate(0deg)';
    }
});

// Prevent dropdown from closing when clicking inside it
document.getElementById('dropdownMenu').addEventListener('click', function(event) {
    event.stopPropagation();
});
</script>

</body>
</html>