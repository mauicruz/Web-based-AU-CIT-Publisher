<?php
session_start();

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security check - only admins can access
if (!isset($_SESSION['username']) || $_SESSION['user_type'] !== 'admin') {
    // Log the issue for debugging
    error_log("Access denied - Username: " . ($_SESSION['username'] ?? 'not set') . ", Type: " . ($_SESSION['user_type'] ?? 'not set'));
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

try {
    $conn = new mysqli($servername, $username, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    // Set charset to prevent encoding issues
    $conn->set_charset("utf8mb4");
    
} catch (Exception $e) {
    error_log($e->getMessage());
    die("Database connection failed. Please contact administrator.");
}

// Get search parameter - properly sanitize
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Build SQL query with prepared statements
$sql = "SELECT 
            a.school_id,
            a.school_number,
            a.firstname,
            a.lastname,
            a.email,
            COUNT(cp.id) as capstone_count,
            COUNT(CASE WHEN cp.status = 'approved' THEN 1 END) as approved_count,
            COUNT(CASE WHEN cp.status = 'pending' THEN 1 END) as pending_count,
            COUNT(CASE WHEN cp.status = 'rejected' THEN 1 END) as rejected_count
        FROM adviser a
        LEFT JOIN capstone_projects cp ON a.school_id = cp.school_id";

if (!empty($search)) {
    $sql .= " WHERE (a.firstname LIKE ? OR a.lastname LIKE ? OR a.school_number LIKE ? OR a.email LIKE ?)";
}

$sql .= " GROUP BY a.school_id, a.school_number, a.firstname, a.lastname, a.email
          ORDER BY capstone_count DESC, a.lastname ASC";

// Prepare and execute
$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log("Prepare failed: " . $conn->error);
    die("Error preparing query. Please contact administrator.");
}

if (!empty($search)) {
    $search_param = "%$search%";
    $stmt->bind_param("ssss", $search_param, $search_param, $search_param, $search_param);
}

if (!$stmt->execute()) {
    error_log("Execute failed: " . $stmt->error);
    die("Error executing query. Please contact administrator.");
}

$result = $stmt->get_result();

if (!$result) {
    error_log("Error fetching data: " . $conn->error);
    die("Error fetching data. Please contact administrator.");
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
    <title>Advisers List - Admin Dashboard</title>
    <link rel="stylesheet" href="admin_dashboard.css">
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
            background-color: #1a224a;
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
            background: linear-gradient(135deg, #007BFF, #2a8af1);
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
            grid-template-columns: repeat(4, 1fr);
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
            font-size: 22px;
            font-weight: bold;
            color: #800000;
            margin-bottom: 5px;
        }

        .stat-number.approved { color: #4CAF50; }
        .stat-number.pending { color: #FFC107; }
        .stat-number.rejected { color: #f44336; }

        .stat-label {
            font-size: 10px;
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
            background-color: #024a97;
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
        <a href="admin_home.php">
            <img src="au-logo.png" alt="Araullo University Logo" style="height: 48px;">
        </a>
    </div>

    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="admin_home.php">Projects</a></li>
                <li><a href="admin-dashboard.php">Dashboard</a></li>
                <li><a href="admin-request.php">Permissions</a></li>
                <li><a href="capstone-archive.php">Archived</a></li>
                <li><a href="admin-advisers-list.php" class="active">Advisers</a></li>
                <li><a href="Accounts.php">Accounts</a></li>
                <li><a href="admin-logs.php">Logs</a></li>
                <li><a href="admin-about.php">About</a></li>
            </ul>
            <div class="auth-links">
                <span style="margin-right: 15px; color: #666;">Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?></span>
                <a href="logout.php">Log out</a>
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

    <!-- Total Count -->
    <?php if ($result->num_rows > 0): ?>
        <div class="total-count">
            Showing <strong><?php echo $result->num_rows; ?></strong> adviser<?php echo $result->num_rows != 1 ? 's' : ''; ?>
        </div>
    <?php endif; ?>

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
                            <span class="stat-label">Projects</span>
                        </div>
                       
                    </div>

                    <div class="adviser-contact">
                        <strong>Email:</strong> <?php echo htmlspecialchars($row['email']); ?>
                    </div>

                    <a href="admin-adviser-profile.php?id=<?php echo urlencode($row['school_id']); ?>" class="view-profile-btn">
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

</body>
</html>

<?php 
$stmt->close();
$conn->close(); 
?>