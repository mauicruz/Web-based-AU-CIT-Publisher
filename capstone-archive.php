<?php
session_start();

// Security check - only admins can access
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'admin') {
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

// Get filter values
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$program = isset($_GET['program']) ? $conn->real_escape_string($_GET['program']) : '';
$from_year = isset($_GET['fromYear']) ? intval($_GET['fromYear']) : '';
$to_year = isset($_GET['toYear']) ? intval($_GET['toYear']) : '';
$sort = (isset($_GET['sort']) && $_GET['sort'] === 'Oldest') ? 'ASC' : 'DESC';

// Handle restore request
if (isset($_GET['restore_id'])) {
    $restore_id = intval($_GET['restore_id']);

    $check_query = "SELECT id FROM capstone_projects WHERE id = ? AND (archived = 1 OR status = 'archived')";
    $stmt = $conn->prepare($check_query);
    $stmt->bind_param("i", $restore_id);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $stmt->close();

        // Set project back to pending status for re-approval
        $restore_query = "UPDATE capstone_projects SET archived = 0, archived_at = NULL, status = 'pending' WHERE id = ?";
        $stmt = $conn->prepare($restore_query);
        $stmt->bind_param("i", $restore_id);
        
        if ($stmt->execute()) {
            echo "<script>alert('Capstone restored successfully and set to pending for approval!'); window.location.href='capstone-archive.php';</script>";
        } else {
            echo "Error: " . $stmt->error;
        }
    } else {
        echo "<script>alert('Invalid restore request.'); window.location.href='capstone-archive.php';</script>";
    }
    $stmt->close();
}

// Build query
$sql = "SELECT * FROM capstone_projects WHERE (status = 'archived' OR archived = 1)";

if (!empty($search)) {
    $sql .= " AND title LIKE '%$search%'";
}
if (!empty($program) && $program !== 'All Programs') {
    $sql .= " AND specialization = '$program'";
}
if (!empty($from_year) && !empty($to_year)) {
    $sql .= " AND YEAR(archived_at) BETWEEN $from_year AND $to_year";
}
$sql .= " ORDER BY archived_at $sort";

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
    <title>Capstone Archive</title>
    <link rel="stylesheet" href="admin-approval.css">
</head>
<body>

<!-- Header -->
<header>
    <div class="top-header">
        <a href="admin_dashboard.php">
            <img src="au-logo.png" alt="Logo" style="height: 48px;">
        </a>
    </div>
    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="admin_home.php" >Projects</a></li>
                <li><a href="admin-dashboard.php">Dashboard</a></li>
                <li><a href="admin-request.php">Permissions</a></li>
                <li><a href="capstone-archive.php" class="active">Archived</a></li>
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

<!-- Main Container -->
<div class="main-container" style="display: flex; padding: 20px; gap: 30px;">

    <!-- Filter Sidebar & Search -->
    <aside class="sidebar filter-sidebar">
        <!-- Search bar (moved to top like admin-approval) -->
        <div class="search-bar" style="padding: 0 0 15px 0; display: flex; justify-content: center;">
            <form method="GET" action="capstone-archive.php" class="search-form">
                <input type="text" name="search" placeholder="Search by title..." 
                       value="<?= htmlspecialchars($search) ?>" class="search-input">
                <button type="submit" class="filter-btn">Search</button>
            </form>
        </div>

        <h3>Filters</h3>
        <form method="GET" action="capstone-archive.php">
            <!-- Hidden search parameter to maintain search when filtering -->
            <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
            
            <div class="filter-group">
                <label for="program">Program</label>
                <select name="program" id="program">
                    <option <?= $program == 'All Programs' || empty($program) ? 'selected' : '' ?>>All Programs</option>
                    <option <?= $program == 'Business Informatics' ? 'selected' : '' ?>>Business Informatics</option>
                    <option <?= $program == 'System Development' ? 'selected' : '' ?>>System Development</option>
                    <option <?= $program == 'Digital Arts Animation' ? 'selected' : '' ?>>Digital Arts Animation</option>
                    <option <?= $program == 'Computer Security' ? 'selected' : '' ?>>Computer Security</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="fromYear">Custom Year Range</label>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <input type="number" name="fromYear" placeholder="From" min="2000" max="2099" value="<?= htmlspecialchars($from_year) ?>" style="width: 70px;">
                    <span>—</span>
                    <input type="number" name="toYear" placeholder="To" min="2000" max="2099" value="<?= htmlspecialchars($to_year) ?>" style="width: 70px;">
                </div>
            </div>

            <div class="filter-group">
                <label for="sort">Sort by</label>
                <select name="sort" id="sort">
                    <option <?= $sort === 'DESC' ? 'selected' : '' ?>>Recent</option>
                    <option <?= $sort === 'ASC' ? 'selected' : '' ?>>Oldest</option>
                </select>
            </div>

            <button type="submit" class="filter-btn">Apply Filters</button>
        </form>
    </aside>

    <!-- Archive List -->
    <section class="archive-list" style="flex:1;">
        <h2>Archived Capstone Projects</h2>

        <?php if ($result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="project-card">
                    <div class="project-thumbnail" style="width: 100px; height: 100px; background: #ccc; margin-right: 15px; border-radius: 8px; overflow: hidden;">
                        <?php if (!empty($row['cover_image']) && file_exists($row['cover_image'])): ?>
                            <img src="<?= str_replace(__DIR__, '', $row['cover_image']) ?>" alt="Project thumbnail" style="width: 100%; height: 100%; object-fit: cover;">
                        <?php else: ?>
                            <div style="width: 100%; height: 100%; background: #eee; display: flex; align-items: center; justify-content: center; color: #666;">
                                <span>No image</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="project-details">
                        <h3><?= htmlspecialchars($row['title']) ?></h3>
                        <p class="submitted-by">Submitted by <?= htmlspecialchars($row['submitted_by']) ?></p>
                        <p><strong>Specialization:</strong> <?= htmlspecialchars($row['specialization']) ?></p>
                        <p><?= htmlspecialchars($row['description']) ?></p>
                        <p><strong>Archived At:</strong> <?= !empty($row['archived_at']) ? date("F j, Y", strtotime($row['archived_at'])) : 'Not specified' ?></p>

                        <div class="action-buttons">
                            <form method="get" action="capstone-archive.php" style="display: inline;">
                                <input type="hidden" name="restore_id" value="<?= $row['id'] ?>">
                                <button type="submit" class="approve-btn" onclick="return confirm('Are you sure you want to restore this capstone?');">Restore</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p class="no-projects">No archived capstone projects found.</p>
        <?php endif; ?>
    </section>
</div>

</body>
</html>

<?php $conn->close(); ?>