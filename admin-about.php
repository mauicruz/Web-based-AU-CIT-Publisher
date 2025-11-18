<?php
session_start();

// Check if user is logged in, otherwise redirect to login page
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Set admin display name since admin doesn't have firstname/lastname
$displayName = 'Admin';
$userInitials = 'AD'; // Admin initials
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-store" />
<meta http-equiv="Pragma" content="no-cache" />
<meta http-equiv="Expires" content="0" />

    <title>About CIT Capstone & Thesis Publication</title>
    <link rel="stylesheet" href="admin-about.css">
</head>
<body>
    <!-- Header -->
    <header class="main-header">
        <div class="header-container">
            <div class="logo-section">
                <a href="dashboard.php">
                    <img src="au-logo.png" alt="AU Logo">
                </a>
            </div>
        </div>
        <nav class="navbar">
            <ul class="nav-links">
               <li><a href="admin_home.php" >Projects</a></li>
                <li><a href="admin-dashboard.php">Dashboard</a></li>
                <li><a href="admin-request.php">Permissions</a></li>
                <li><a href="capstone-archive.php">Archived</a></li>
                <li><a href="Accounts.php">Accounts</a></li>
                <li><a href="admin-logs.php">Logs</a></li>
                <li><a href="admin-about.php" class="active">About</a></li>
            </ul>
            <div class="auth-links">
                <div class="user-profile">
                    <div class="user-icon" onclick="toggleUserDropdown()">
                        <span class="user-initials"><?php echo $userInitials; ?></span>
                        <span class="dropdown-arrow">▼</span>
                    </div>
                    <div class="dropdown-menu" id="userDropdownMenu" style="display: none;">
                        <div class="dropdown-header">
                            <strong><?php echo $displayName; ?></strong>
                        </div>
                        <a href="logout.php" class="dropdown-item">
                            <span class="logout-icon">⚡</span>
                            Log out
                        </a>
                    </div>
                </div>
            </div>

        </nav>
    </header>

    <main class="main-content">
        <h1>About CIT Capstone & Thesis Publication</h1>
        
        <!-- Dropdown Section 1 -->
        <div class="dropdown-section">
            <div class="dropdown-header" onclick="toggleContentDropdown(this)">
                <span>Purpose of the Capstone & Thesis Publication</span>
                <span class="dropdown-arrow">▼</span>
            </div>
            <div class="dropdown-content">
                <div>
                    <ul>
                        <li>Provide a centralized repository for student research projects.</li>
                        <li>Encourage knowledge sharing and collaboration.</li>
                        <li>Showcase innovative ideas and solutions developed by CIT students.</li>
                        <li>Support students in building their professional portfolios.</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Dropdown Section 2 -->
        <div class="dropdown-section">
            <div class="dropdown-header" onclick="toggleContentDropdown(this)">
                <span>Who Can Access the Publications?</span>
                <span class="dropdown-arrow">▼</span>
            </div>
            <div class="dropdown-content">
                <div>
                    <p>Faculty members, students, and industry professionals can browse published capstone projects and theses to gain insights, inspiration, and potential collaborations.</p>
                </div>
            </div>
        </div>

        <!-- Dropdown Section 3 -->
        <div class="dropdown-section">
            <div class="dropdown-header" onclick="toggleContentDropdown(this)">
                <span>How does Capstone or Thesis projects are submitted?</span>
                <span class="dropdown-arrow">▼</span>
            </div>
            <div class="dropdown-content">
                <div>
                    <p>Advisers of the group project will submit their capstone projects or thesis through the Capstone Publication page. All submissions go through a review process before being published on the platform.</p>
                </div>
            </div>
        </div>

        <!-- Mission Section -->
        <div class="mission-vision">
            <h2>ARAULLO UNIVERSITY MISSION</h2>
            <p><strong>Through Education, to make the lives of those who need a good education the most, better.</strong></p>
        </div>

        <!-- Vision Section -->
        <div class="mission-vision">
            <h2>ARAULLO UNIVERSITY VISION</h2>
            <p><strong>To be the leading University in Nueva Ecija and Central Luzon in development of globally competitive professionals.</strong></p>
        </div>
    </main>

    <script>
        // Function for user profile dropdown - Enhanced version
        function toggleUserDropdown() {
            const dropdown = document.getElementById('userDropdownMenu');
            const arrow = document.querySelector('.dropdown-arrow');
            
            if (dropdown.style.display === 'block') {
                dropdown.style.display = 'none';
                arrow.style.transform = 'rotate(0deg)';
            } else {
                dropdown.style.display = 'block';
                arrow.style.transform = 'rotate(180deg)';
            }
        }

        // Function for content dropdowns
        function toggleContentDropdown(header) {
            const content = header.nextElementSibling;
            const arrow = header.querySelector('.dropdown-arrow');
            
            // Toggle the content
            content.classList.toggle('open');
            arrow.classList.toggle('open');
        }

        // Close user dropdown when clicking outside
        document.addEventListener('click', function(event) {
            const userProfile = document.querySelector('.user-profile');
            const dropdown = document.getElementById('userDropdownMenu');
            const arrow = document.querySelector('.dropdown-arrow');
            
            if (!userProfile.contains(event.target)) {
                dropdown.style.display = 'none';
                arrow.style.transform = 'rotate(0deg)';
            }
        });

        // Prevent dropdown from closing when clicking inside it
        document.getElementById('userDropdownMenu').addEventListener('click', function(event) {
            event.stopPropagation();
        });
    </script>
</body>
</html>