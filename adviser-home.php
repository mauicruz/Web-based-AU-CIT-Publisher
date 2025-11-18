<?php
session_start();

// Redirect if not logged in as adviser
if (!isset($_SESSION['adviser_logged_in']) || $_SESSION['user_type'] !== 'adviser') {
    header("Location: login.php");
    exit();
}

// Get adviser information
$adviser_name = $_SESSION['firstname'] ?? 'Adviser';
$adviser_lastname = $_SESSION['lastname'] ?? '';
$adviser_fullname = $adviser_name . ' ' . $adviser_lastname;
$adviser_id = $_SESSION['school_number'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-store" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />
    <title>Adviser Dashboard - Araullo University</title>
    <link rel="stylesheet" href="home.css">
    <script>
        function toggleDropdown() {
            const dropdown = document.getElementById('dropdownMenu');
            dropdown.style.display = dropdown.style.display === 'none' ? 'block' : 'none';
        }

        // Close dropdown when clicking outside
        window.onclick = function(event) {
            if (!event.target.matches('.user-icon') && !event.target.matches('.user-initials') && !event.target.matches('.dropdown-arrow')) {
                const dropdown = document.getElementById('dropdownMenu');
                if (dropdown.style.display === 'block') {
                    dropdown.style.display = 'none';
                }
            }
        }
    </script>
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
                    <li><a href="adviser-dashboard.php">Projects</a></li>
                    <li><a href="capstone-publication.php">Publish</a></li>
                    <li><a href="adviser-list.php">Advisers</a></li>
                    <li><a href="#">About</a></li>
                </ul>
                <div class="auth-links">
                    <div class="user-profile">
                        <div class="user-icon" onclick="toggleDropdown()">
                            <span class="user-initials"><?php echo strtoupper(substr($adviser_name, 0, 1) . substr($adviser_lastname, 0, 1)); ?></span>
                            <span class="dropdown-arrow">▼</span>
                        </div>
                        <div class="dropdown-menu" id="dropdownMenu" style="display: none;">
                            <div class="dropdown-header">
                                <strong><?php echo htmlspecialchars($adviser_fullname); ?></strong>
                            </div>
                            <a href="logout.php" class="dropdown-item logout-link">
                                <svg class="logout-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                    <polyline points="16 17 21 12 16 7"></polyline>
                                    <line x1="21" y1="12" x2="9" y2="12"></line>
                                </svg>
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
</body>
</html>