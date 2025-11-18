<?php
session_start();

// Security check - only admins can access
if (!isset($_SESSION['username']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// DB connection
$servername = "localhost";
$username = "root";
$password = "";
$database = "au_database";
$conn = new mysqli($servername, $username, $password, $database);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Handle archive request
if (isset($_GET['archive_id'])) {
    $archive_id = intval($_GET['archive_id']);

    // Archive the project: mark as archived and set the archived_at date
    $archive_sql = "UPDATE capstone_projects SET archived = 1, archived_at = NOW(), status = 'archived' WHERE id = ?";
    $stmt = $conn->prepare($archive_sql);
    $stmt->bind_param("i", $archive_id);

    if ($stmt->execute()) {
        echo "<script>alert('Capstone archived successfully!'); window.location.href='admin_home.php';</script>";
        exit();
    } else {
        echo "<script>alert('Failed to archive capstone.');</script>";
    }

    $stmt->close();
}

// Get filter values from GET request
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$specialization_filter = isset($_GET['specialization']) ? $_GET['specialization'] : '';
$from_year = isset($_GET['fromYear']) ? $_GET['fromYear'] : '';
$to_year = isset($_GET['toYear']) ? $_GET['toYear'] : '';
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest';

// Build the SQL query with filters
$where_clauses = ["cp.status = 'approved' AND cp.archived = 0"];

if ($specialization_filter) {
    $where_clauses[] = "cp.specialization = ?";
}
if ($from_year) {
    $where_clauses[] = "YEAR(cp.date_published) >= ?";
}
if ($to_year) {
    $where_clauses[] = "YEAR(cp.date_published) <= ?";
}
if (!empty($search)) {
    $where_clauses[] = "cp.title LIKE ?";
}

$where_sql = implode(' AND ', $where_clauses);

// Sorting logic
switch ($sort) {
    case 'oldest':
        $order_sql = "ORDER BY cp.date_published ASC";
        break;
    case 'newest':
    default:
        $order_sql = "ORDER BY cp.date_published DESC";
        break;
}

// Build full SQL
$sql = "SELECT cp.*, a.firstname AS adviser_firstname, a.lastname AS adviser_lastname, a.school_number AS adviser_school_number 
        FROM capstone_projects cp
        LEFT JOIN adviser a ON cp.school_id = a.school_id
        WHERE $where_sql $order_sql";

// Prepare the query and bind parameters
$stmt = $conn->prepare($sql);

$params = [];
$types = '';

if ($specialization_filter) {
    $params[] = $specialization_filter;
    $types .= 's';
}
if ($from_year) {
    $params[] = $from_year;
    $types .= 's';
}
if ($to_year) {
    $params[] = $to_year;
    $types .= 's';
}
if (!empty($search)) {
    $params[] = "%$search%";
    $types .= 's';
}

if ($params) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Format date function
function formatDate($date) {
    if (empty($date) || $date == '0000-00-00' || $date == '0000-00-00 00:00:00') {
        return 'Date not available';
    }
    return date("F j, Y", strtotime($date));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-store" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />

    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="admin_dashboard.css">
</head>
<body>

<!-- Header -->
<header>
    <div class="top-header">
        <a href="admin_dashboard.php"><img src="au-logo.png" alt="Logo" style="height: 48px;"></a>
    </div>
    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="admin_home.php" class="active">Projects</a></li>
                <li><a href="admin-dashboard.php">Dashboard</a></li>
                <li><a href="admin-request.php">Permissions</a></li>
                <li><a href="capstone-archive.php">Archived</a></li>
                <li><a href="admin-advisers-list.php">Advisers</a></li>
                <li><a href="Accounts.php">Accounts</a></li>
                <li><a href="admin-logs.php">Logs</a></li>
                <li><a href="admin-about.php">About</a></li>
            </ul>
            <div class="auth-links">
                <a href="logout.php">Log out</a>
            </div>
        </nav>
    </div>
</header>

<!-- Main Content -->
<div class="main-container">

    <aside class="sidebar filter-sidebar">
        <div class="search-bar">
            <form method="GET" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" class="search-form">
                <input type="text" name="search" placeholder="Search by title..." value="<?php echo htmlspecialchars($search); ?>" class="search-input">
                <!-- Preserve other filters when searching -->
                <input type="hidden" name="specialization" value="<?php echo htmlspecialchars($specialization_filter); ?>">
                <input type="hidden" name="fromYear" value="<?php echo htmlspecialchars($from_year); ?>">
                <input type="hidden" name="toYear" value="<?php echo htmlspecialchars($to_year); ?>">
                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">
                <button type="submit" class="filter-btn">Search</button>
            </form>
        </div>
        <h3>Filters</h3>

        <form action="admin_home.php" method="GET">
            <!-- Preserve search term when applying filters -->
            <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
            
            <div class="filter-group">
                <label for="specialization">Specialization</label>
                <select id="specialization" name="specialization">
                    <option value="">All Specialization</option>
                    <option value="Business Informatics" <?= $specialization_filter == 'Business Informatics' ? 'selected' : '' ?>>Business Informatics</option>
                    <option value="System Development" <?= $specialization_filter == 'System Development' ? 'selected' : '' ?>>System Development</option>
                    <option value="Digital Arts Animation" <?= $specialization_filter == 'Digital Arts Animation' ? 'selected' : '' ?>>Digital Arts Animation</option>
                    <option value="Computer Security" <?= $specialization_filter == 'Computer Security' ? 'selected' : '' ?>>Computer Security</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="fromYear">Custom Year Range</label>
                <div class="year-range-inputs">
                    <input type="number" name="fromYear" placeholder="From" min="2000" max="2099" value="<?= htmlspecialchars($from_year) ?>" class="year-input">
                    <span>—</span>
                    <input type="number" name="toYear" placeholder="To" min="2000" max="2099" value="<?= htmlspecialchars($to_year) ?>" class="year-input">
                </div>
            </div>

            <div class="filter-group">
                <label for="sort">Sort by</label>
                <select id="sort" name="sort">
                    <option value="newest" <?= $sort == 'newest' ? 'selected' : '' ?>>Recent</option>
                    <option value="oldest" <?= $sort == 'oldest' ? 'selected' : '' ?>>Oldest</option>
                </select>
            </div>

            <button type="submit" class="filter-btn">Apply Filters</button>
        </form>
    </aside>

    <!-- Approved Capstones -->
    <section class="archive-list">
        <h2>Approved Capstone Projects</h2>
        
        <div class="projects-grid">
            <?php if ($result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <div class="project-card">
                        <?php if (!empty($row['cover_image'])): ?>
                            <div class="project-thumbnail">
                                <img src="image_proxy.php?file=<?= urlencode($row['cover_image']) ?>" 
                                     alt="<?= htmlspecialchars($row['title']) ?>"
                                     onerror="this.parentElement.classList.add('no-image'); this.style.display='none';">
                            </div>
                        <?php else: ?>
                            <div class="project-thumbnail no-image"></div>
                        <?php endif; ?>
                        
                        <div class="project-content">
                            <a href="admin-view.php?id=<?= $row['id'] ?>" class="project-title-link">
                                <h3><?= htmlspecialchars($row['title']) ?></h3>
                            </a>
                            
                            <!-- Date Display -->
                            <div class="project-date">
                                Published: <?= formatDate($row['date_published']) ?>
                            </div>
                            
                            <?php if (!empty($row['adviser_firstname']) && !empty($row['adviser_lastname'])): ?>
                                <p><strong>Adviser:</strong> 
                                    <?= htmlspecialchars($row['adviser_firstname'] . ' ' . $row['adviser_lastname']) ?>
                                </p>
                            <?php endif; ?>
                            <p><strong>Specialization:</strong> <?= htmlspecialchars($row['specialization']) ?></p>
                            
                            <div class="project-actions">
                                <a href="admin-view.php?id=<?= $row['id'] ?>" class="admin-view-btn">View</a>
                                <a href="admin_home.php?archive_id=<?= $row['id'] ?>" class="admin-archive-btn" onclick="return confirm('Are you sure you want to archive this project?');">Archive</a>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="no-projects">No approved capstone projects found.</p>
            <?php endif; ?>
        </div>
    </section>
</div>

</body>
</html>

<?php $conn->close(); ?>