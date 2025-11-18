<?php
session_start();

// Redirect if not logged in as adviser
if (!isset($_SESSION['adviser_logged_in']) || $_SESSION['user_type'] !== 'adviser') {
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

// Get logged-in adviser information for the dropdown
$logged_adviser_name = $_SESSION['firstname'] ?? 'Adviser';
$logged_adviser_lastname = $_SESSION['lastname'] ?? '';
$logged_adviser_fullname = $logged_adviser_name . ' ' . $logged_adviser_lastname;

// Get adviser ID from URL
$adviser_school_id = isset($_GET['id']) ? $conn->real_escape_string($_GET['id']) : '';

if (empty($adviser_school_id)) {
    header("Location: advisers-list.php");
    exit();
}

// Get adviser information
$adviser_sql = "SELECT * FROM adviser WHERE school_id = '$adviser_school_id'";
$adviser_result = $conn->query($adviser_sql);

if ($adviser_result->num_rows === 0) {
    header("Location: advisers-list.php");
    exit();
}

$adviser = $adviser_result->fetch_assoc();

// Initialize filter variables
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$program = isset($_GET['program']) ? $_GET['program'] : '';
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest';
$from_year = isset($_GET['fromYear']) ? intval($_GET['fromYear']) : null;
$to_year = isset($_GET['toYear']) ? intval($_GET['toYear']) : null;

// Build SQL query for projects
$sql = "SELECT cp.* 
        FROM capstone_projects cp
        WHERE cp.school_id = '$adviser_school_id'";

// Add status filter
if ($status_filter !== 'all') {
    $sql .= " AND cp.status = '" . $conn->real_escape_string($status_filter) . "'";
}

// Add program filter
if (!empty($program)) {
    $sql .= " AND cp.specialization = '" . $conn->real_escape_string($program) . "'";
}

// Add year range filter
if ($from_year && $to_year) {
    $sql .= " AND YEAR(cp.date_submitted) BETWEEN $from_year AND $to_year";
}

// Add sorting
if ($sort == 'oldest') {
    $sql .= " ORDER BY cp.date_submitted ASC";
} else {
    $sql .= " ORDER BY cp.date_submitted DESC";
}

$result = $conn->query($sql);

// Get statistics
$stats_sql = "SELECT 
                COUNT(*) as total_count,
                COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count
              FROM capstone_projects 
              WHERE school_id = '$adviser_school_id'";
$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-store" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />
    <title><?php echo htmlspecialchars($adviser['firstname'] . ' ' . $adviser['lastname']); ?> - Profile</title>
    <link rel="stylesheet" href="dashboard.css">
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
    <style>
        body {
            background: #f5f5f5;
            font-family: 'Segoe UI', Tahoma, sans-serif;
        }

        .profile-container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .profile-header {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.1);
            margin-bottom: 25px;
        }

        .profile-top {
            display: flex;
            align-items: center;
            gap: 25px;
            margin-bottom: 20px;
        }

        .profile-avatar {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, #007BFF, #212C61);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 40px;
            font-weight: bold;
            flex-shrink: 0;
        }

        .profile-info h1 {
            margin: 0 0 8px 0;
            color: #333;
            font-size: 26px;
        }

        .profile-meta {
            display: flex;
            gap: 15px;
            color: #666;
            font-size: 13px;
        }

        .stats-container {
            display: flex;
            gap: 20px;
            border-top: 1px solid #eee;
            padding-top: 15px;
        }

        .stat-card {
            flex: 1;
            text-align: center;
            background: #f9f9f9;
            border-radius: 8px;
            padding: 15px;
        }

        .stat-card .number {
            display: block;
            font-size: 28px;
            font-weight: bold;
            color: #212C61;
        }

        .content-grid {
            display: grid;
            grid-template-columns: 260px 1fr;
            gap: 25px;
        }

        .filter-sidebar {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.1);
            height: fit-content;
        }

        .filter-group {
            margin-bottom: 15px;
        }

        .filter-group label {
            font-weight: 600;
            font-size: 13px;
            display: block;
            margin-bottom: 5px;
        }

        .filter-group select,
        .filter-group input {
            width: 100%;
            padding: 8px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 13px;
        }

        .filter-btn {
            width: 100%;
            padding: 10px;
            background-color: #212C61;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
            font-size: 13px;
        }

        .filter-btn:hover {
            background-color: #171f45ff;
        }

        .projects-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.1);
        }

        .project-card {
            display: flex;
            gap: 15px;
            padding: 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            margin-bottom: 15px;
            transition: 0.2s;
        }

        .project-card:hover {
            border-color: #800000;
            box-shadow: 0 3px 8px rgba(0,0,0,0.1);
        }

        .project-thumbnail {
            width: 120px;
            height: 120px;
            background: #f0f0f0;
            border-radius: 8px;
            overflow: hidden;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .project-thumbnail img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .image-box {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e0e0e0;
        }

        .no-image {
            color: #999;
            font-size: 11px;
            font-weight: bold;
        }

        .project-details h3 {
            margin: 0 0 8px 0;
            color: #333;
            font-size: 18px;
        }

        .project-meta {
            display: flex;
            gap: 10px;
            font-size: 12px;
            color: #666;
            margin-bottom: 6px;
        }

        .project-description {
            font-size: 13px;
            color: #555;
            line-height: 1.4;
            margin: 6px 0;
        }

        .status-badge {
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: bold;
        }

        .status-approved { background: #4CAF50; color: white; }
        .status-pending { background: #FFC107; color: #333; }
        .status-rejected { background: #f44336; color: white; }

        .view-btn {
            display: inline-block;
            padding: 7px 15px;
            background: #007BFF;
            color: white;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }

        .view-btn:hover { background: #014184ff; }

        .no-projects {
            text-align: center;
            color: #666;
            padding: 40px 0;
        }

        .back-link {
            color: #800000;
            text-decoration: none;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 15px;
        }

        .back-link:hover { text-decoration: underline; }
    </style>
</head>
<body>

<header>
    <div class="top-header">
        <a href="adviser-home.php"><img src="au-logo.png" alt="Araullo University Logo" style="height: 48px;"></a>
    </div>

    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="adviser-home.php">Home</a></li>
                <li><a href="adviser-dashboard.php">Projects</a></li>
                <li><a href="capstone-publication.php">Publish</a></li>
                <li><a href="adviser-list.php">Advisers</a></li>
                <li><a href="#">About</a></li>
            </ul>
            <div class="auth-links">
                <div class="user-profile">
                    <div class="user-icon" onclick="toggleDropdown()">
                        <span class="user-initials"><?php echo strtoupper(substr($logged_adviser_name, 0, 1) . substr($logged_adviser_lastname, 0, 1)); ?></span>
                        <span class="dropdown-arrow">▼</span>
                    </div>
                    <div class="dropdown-menu" id="dropdownMenu" style="display: none;">
                        <div class="dropdown-header">
                            <strong><?php echo htmlspecialchars($logged_adviser_fullname); ?></strong>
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

<div class="profile-container">
    <a href="adviser-list.php" class="back-link">← Back to Advisers</a>

    <div class="profile-header">
        <div class="profile-top">
            <div class="profile-avatar">
                <?php echo htmlspecialchars(strtoupper(substr($adviser['firstname'], 0, 1) . substr($adviser['lastname'], 0, 1))); ?>
            </div>
            <div class="profile-info">
                <h1><?php echo htmlspecialchars($adviser['firstname'] . ' ' . $adviser['lastname']); ?></h1>
                <div class="profile-meta">
                    <span><b>ID:</b> <?php echo htmlspecialchars($adviser['school_number']); ?></span>
                    <span><b>Email:</b> <?php echo htmlspecialchars($adviser['email']); ?></span>
                </div>
            </div>
        </div>

        <div class="stats-container">
            <div class="stat-card">
                <span class="number"><?php echo $stats['total_count']; ?></span>
                <span class="label">Total Projects</span>
            </div>
        </div>
    </div>

    <div class="content-grid">
        <aside class="filter-sidebar">
            <h3>Filters</h3>
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="GET">
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($adviser_school_id); ?>">

                <div class="filter-group">
                    <label for="program">Program</label>
                    <select id="program" name="program">
                        <option value="">All Programs</option>
                        <option value="Business Informatics" <?php echo ($program == 'Business Informatics') ? 'selected' : ''; ?>>Business Informatics</option>
                        <option value="System Development" <?php echo ($program == 'System Development') ? 'selected' : ''; ?>>System Development</option>
                        <option value="Digital Arts Animation" <?php echo ($program == 'Digital Arts Animation') ? 'selected' : ''; ?>>Digital Arts Animation</option>
                        <option value="Computer Security" <?php echo ($program == 'Computer Security') ? 'selected' : ''; ?>>Computer Security</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="fromYear">Year Range</label>
                    <div style="display: flex; gap: 5px;">
                        <input type="number" id="fromYear" name="fromYear" placeholder="From" value="<?php echo htmlspecialchars($from_year); ?>" style="width: 70px;">
                        <span>—</span>
                        <input type="number" id="toYear" name="toYear" placeholder="To" value="<?php echo htmlspecialchars($to_year); ?>" style="width: 70px;">
                    </div>
                </div>

                <div class="filter-group">
                    <label for="sort">Sort by</label>
                    <select id="sort" name="sort">
                        <option value="newest" <?php echo ($sort == 'newest') ? 'selected' : ''; ?>>Newest First</option>
                        <option value="oldest" <?php echo ($sort == 'oldest') ? 'selected' : ''; ?>>Oldest First</option>
                    </select>
                </div>

                <button type="submit" class="filter-btn">Apply Filters</button>
            </form>
        </aside>

        <section class="projects-section">
            <?php if ($result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <div class="project-card">
                        <div class="project-thumbnail">
                            <?php if (!empty($row['cover_image']) && file_exists($row['cover_image'])): ?>
                                <img src="<?php echo htmlspecialchars($row['cover_image']); ?>" alt="Cover">
                            <?php else: ?>
                                <div class="image-box">
                                    <span class="no-image">NO IMAGE</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="project-details">
                            <h3><?php echo htmlspecialchars($row['title']); ?></h3>
                            <div class="project-meta">
                                <span class="status-badge status-<?php echo htmlspecialchars($row['status']); ?>">
                                    <?php echo ucfirst(htmlspecialchars($row['status'])); ?>
                                </span>
                                <span><b>Specialization:</b> <?php echo htmlspecialchars($row['specialization']); ?></span>
                                <span><b>Date:</b> <?php echo date('F j, Y', strtotime($row['date_submitted'])); ?></span>
                            </div>
                            <p class="project-description"><?php echo htmlspecialchars($row['description']); ?></p>

                            <?php if (!empty($row['adviser_comments'])): ?>
                                <p style="background:#f8f9fa; padding:8px; border-radius:4px; font-size:13px;">
                                    <strong>Comments:</strong> <?php echo htmlspecialchars($row['adviser_comments']); ?>
                                </p>
                            <?php endif; ?>

                            <a href="adviser-view.php?id=<?php echo $row['id']; ?>" class="view-btn">View Full Project</a>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="no-projects">
                    <h3>No projects found</h3>
                    <p>No capstone projects match the current filters.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

</body>
</html>

<?php $conn->close(); ?>