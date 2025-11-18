<?php
session_start();

// Redirect if not logged in as student
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'student') {
    header("Location: login.php");
    exit();
}

// Prevent back-button access after logout
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$database = "au_database";
$conn = new mysqli($servername, $username, $password, $database);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch user data for header
$firstname = "User";
$lastname = "";

if (isset($_SESSION['school_id'])) {
    $stmt = $conn->prepare("SELECT firstname, lastname FROM user_account WHERE school_id = ?");
    $stmt->bind_param("s", $_SESSION['school_id']);
    $stmt->execute();
    $result_user = $stmt->get_result();
    
    if ($result_user && $user = $result_user->fetch_assoc()) {
        $firstname = $user['firstname'];
        $lastname = $user['lastname'];
    }
    $stmt->close();
}

// Get search parameter
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';

// Build SQL query to get advisers with their capstone counts
$sql = "SELECT 
            a.school_id,
            a.school_number,
            a.firstname,
            a.lastname,
            a.email,
            COUNT(cp.id) as capstone_count,
            COUNT(CASE WHEN cp.status = 'approved' THEN 1 END) as approved_count,
            COUNT(CASE WHEN cp.status = 'pending' THEN 1 END) as pending_count
        FROM adviser a
        LEFT JOIN capstone_projects cp ON a.school_id = cp.school_id
        WHERE 1=1";

// Add search filter
if (!empty($search)) {
    $sql .= " AND (a.firstname LIKE '%$search%' 
              OR a.lastname LIKE '%$search%' 
              OR a.school_number LIKE '%$search%'
              OR a.email LIKE '%$search%')";
}

$sql .= " GROUP BY a.school_id, a.school_number, a.firstname, a.lastname, a.email
          ORDER BY capstone_count DESC, a.lastname ASC";

$result = $conn->query($sql);

if (!$result) {
    die("Error fetching data: " . $conn->error);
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
    <title>Advisers List - Araullo University</title>
    <link rel="stylesheet" href="home.css">
    <style>
        .advisers-container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .page-header {
            margin-bottom: 30px;
        }

        .page-header h1 {
            color: #212C61;
            margin-bottom: 10px;
        }

        .search-section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .search-form {
            display: flex;
            gap: 10px;
            max-width: 600px;
        }

        .search-form input {
            flex: 1;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        .search-form button {
            padding: 12px 30px;
            background-color: #212C61;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
        }

        .search-form button:hover {
            background-color: #1a224aff;
        }

        .advisers-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .adviser-card {
            background: white;
            border-radius: 8px;
            padding: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .adviser-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        .adviser-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
        }

        .adviser-avatar {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #007BFF, #2a8af1ff);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 24px;
            font-weight: bold;
        }

        .adviser-info h3 {
            margin: 0 0 5px 0;
            color: #333;
            font-size: 18px;
        }

        .adviser-id {
            color: #666;
            font-size: 13px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin: 15px 0;
        }

        .stat-box {
            text-align: center;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 6px;
        }

        .stat-number {
            display: block;
            font-size: 24px;
            font-weight: bold;
            color: #800000;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 11px;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .adviser-contact {
            margin: 15px 0;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 6px;
            font-size: 13px;
            color: #555;
        }

        .view-profile-btn {
            display: block;
            width: 100%;
            padding: 12px;
            background-color: #007BFF;
            color: white;
            text-align: center;
            text-decoration: none;
            border-radius: 4px;
            font-weight: 600;
            transition: background-color 0.2s;
        }

        .view-profile-btn:hover {
            background-color: #024a97ff;
        }

        .no-results {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .no-results h3 {
            color: #666;
            margin-bottom: 10px;
        }

        .total-count {
            background: white;
            padding: 15px 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            font-size: 16px;
            color: #333;
        }

        .total-count strong {
            color: #800000;
        }
    </style>
</head>
<body>

<!-- Header -->
<header>
    <div class="top-header">
        <a href="home.php">
            <img src="au-logo.png" alt="Araullo University Logo" style="height: 48px;">
        </a>
    </div>

    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="home.php">Home</a></li>
                <li><a href="dashboard.php">Projects</a></li>
                <li><a href="user-request.php">Request</a></li>
                <li><a href="user-list.php" class="active">Advisers</a></li>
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

<!-- Main Content -->
<div class="advisers-container">
    <div class="page-header">
        <h1>Advisers Directory</h1>
        <p>Browse through all advisers and their capstone projects</p>
    </div>

    <!-- Search Section -->
    <div class="search-section">
        <form method="GET" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" class="search-form">
            <input type="text" 
                   name="search" 
                   placeholder="Search by name, ID, or email..." 
                   value="<?php echo htmlspecialchars($search); ?>">
            <button type="submit">Search</button>
        </form>
    </div>

    <!-- Advisers Grid -->
    <?php if ($result->num_rows > 0): ?>
        <div class="advisers-grid">
            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="adviser-card">
                    <div class="adviser-header">
                        <div class="adviser-avatar">
                            <?php 
                            $initials = strtoupper(substr($row['firstname'], 0, 1) . substr($row['lastname'], 0, 1));
                            echo htmlspecialchars($initials);
                            ?>
                        </div>
                        <div class="adviser-info">
                            <h3><?php echo htmlspecialchars($row['firstname'] . ' ' . $row['lastname']); ?></h3>
                            <span class="adviser-id">ID: <?php echo htmlspecialchars($row['school_number']); ?></span>
                        </div>
                    </div>

                    <div class="stats-grid">
                        <div class="stat-box">
                            <span class="stat-number"><?php echo $row['capstone_count']; ?></span>
                            <span class="stat-label">PROJECTS</span>
                        </div>
                    </div>

                    <div class="adviser-contact">
                        <b>Gmail:</b> <?php echo htmlspecialchars($row['email']); ?>
                    </div>

                    <a href="user-profile.php?id=<?php echo urlencode($row['school_number']); ?>" class="view-profile-btn">
    View Profile
</a>
                </div>
            <?php endwhile; ?>
        </div>
    <?php else: ?>
        <div class="no-results">
            <h3>No advisers found</h3>
            <p>Try adjusting your search criteria</p>
        </div>
    <?php endif; ?>
</div>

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

<?php $conn->close(); ?>