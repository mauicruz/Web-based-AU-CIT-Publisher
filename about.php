<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['school_id'])) {
    header("Location: login.php");
    exit();
}

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$database = "au_database";
$conn = new mysqli($servername, $username, $password, $database);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch user details from database or use fallback
$firstname = "User";
$lastname = "";

// Check if users table exists and has data
$table_check = $conn->query("SHOW TABLES LIKE 'users'");
if ($table_check && $table_check->num_rows > 0) {
    $user_sql = "SELECT firstname, lastname FROM users WHERE username = ?";
    $user_stmt = $conn->prepare($user_sql);
    if ($user_stmt) {
        $user_stmt->bind_param("s", $_SESSION['username']);
        $user_stmt->execute();
        $user_result = $user_stmt->get_result();
        
        if ($user_result->num_rows > 0) {
            $user_data = $user_result->fetch_assoc();
            $firstname = $user_data['firstname'] ?? "User";
            $lastname = $user_data['lastname'] ?? "";
        }
        $user_stmt->close();
    }
}

// Alternative: Use session data if available
if (isset($_SESSION['firstname']) && isset($_SESSION['lastname'])) {
    $firstname = $_SESSION['firstname'];
    $lastname = $_SESSION['lastname'];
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
    <title>About CIT Capstone & Thesis Publication</title>
    <link rel="stylesheet" href="about.css">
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
                <li><a href="home.php">Home</a></li>
                <li><a href="dashboard.php">Projects</a></li>
                <li><a href="user-request.php">Request</a></li>
                <li><a href="user-list.php">Advisers</a></li>
                <li><a href="about.php" class="active">About</a></li>
                <li><a href="#">Contacts</a></li>
            </ul>
            <div class="auth-links">
                <div class="user-profile">
                    <div class="user-icon" onclick="toggleDropdown()">
                        <span class="user-initials">
                            <?php 
                            $first_initial = !empty($firstname) ? strtoupper(substr($firstname, 0, 1)) : 'U';
                            $last_initial = !empty($lastname) ? strtoupper(substr($lastname, 0, 1)) : '';
                            echo $first_initial . $last_initial;
                            ?>
                        </span>
                        <span class="dropdown-arrow">▼</span>
                    </div>
                    <div class="dropdown-menu" id="dropdownMenu" style="display: none;">
                        <div class="dropdown-header">
                            <strong><?php echo htmlspecialchars(trim($firstname . ' ' . $lastname)); ?></strong>
                        </div>
                        <a href="logout.php" class="dropdown-item logout-link">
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
            <div class="dropdown-header" onclick="toggleDropdown(this)">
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
            <div class="dropdown-header" onclick="toggleDropdown(this)">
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
            <div class="dropdown-header" onclick="toggleDropdown(this)">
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
        function toggleDropdown(header) {
            // Handle dropdown for user profile
            if (header === undefined) {
                var dropdown = document.getElementById("dropdownMenu");
                if (dropdown.style.display === "none") {
                    dropdown.style.display = "block";
                } else {
                    dropdown.style.display = "none";
                }
                return;
            }
            
            // Handle dropdown for content sections
            const content = header.nextElementSibling;
            const arrow = header.querySelector('.dropdown-arrow');
            
            // Toggle the content
            content.classList.toggle('open');
            arrow.classList.toggle('open');
        }

        // Close user dropdown when clicking outside
        document.addEventListener('click', function(event) {
            var dropdown = document.getElementById("dropdownMenu");
            var userIcon = document.querySelector('.user-icon');
            
            if (userIcon && !userIcon.contains(event.target)) {
                dropdown.style.display = "none";
            }
        });
    </script>
</body>
</html>

<?php $conn->close(); ?>