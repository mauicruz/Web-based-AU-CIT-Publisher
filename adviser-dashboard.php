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

// Get adviser information
$adviser_id = $_SESSION['school_number'] ?? '';
$adviser_name = $_SESSION['firstname'] ?? 'Adviser';
$adviser_lastname = $_SESSION['lastname'] ?? '';
$adviser_fullname = $adviser_name . ' ' . $adviser_lastname;

// Handle AJAX requests
$is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// Handle approval/rejection actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && isset($_POST['project_id'])) {
        $project_id = intval($_POST['project_id']);
        $action = $_POST['action'];
        $comments = $conn->real_escape_string($_POST['comments'] ?? '');
        
        if ($action === 'approve') {
            $sql = "UPDATE capstone_projects SET 
                    status = 'approved', 
                    approved_by = ?, 
                    approval_date = NOW(), 
                    adviser_comments = ? 
                    WHERE id = ?";
            $message = "Project approved successfully!";
        } else if ($action === 'reject') {
            $sql = "UPDATE capstone_projects SET 
                    status = 'rejected', 
                    approved_by = ?, 
                    approval_date = NOW(), 
                    adviser_comments = ? 
                    WHERE id = ?";
            $message = "Project rejected.";
        }
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $adviser_id, $comments, $project_id);
        
        $response = [];
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = $message;
        } else {
            $response['success'] = false;
            $response['message'] = "Error processing request: " . $conn->error;
        }
        $stmt->close();

        // If it's an AJAX request, return JSON response
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode($response);
            exit();
        }
    }
}

// Initialize filter variables - DEFAULT TO 'approved'
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'approved';
$program = isset($_GET['program']) ? $_GET['program'] : '';
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest';

// Only set year values if they're actually provided and not empty/zero
$from_year = (isset($_GET['fromYear']) && $_GET['fromYear'] !== '' && $_GET['fromYear'] > 0) ? intval($_GET['fromYear']) : null;
$to_year = (isset($_GET['toYear']) && $_GET['toYear'] !== '' && $_GET['toYear'] > 0) ? intval($_GET['toYear']) : null;

// Start building SQL query - JOIN with adviser table to get submitter details
$sql = "SELECT cp.*, 
               a.firstname AS adviser_firstname, 
               a.lastname AS adviser_lastname,
               a.school_number AS adviser_school_number,
               a.school_id AS adviser_school_id
        FROM capstone_projects cp
        LEFT JOIN adviser a ON cp.school_id = a.school_id
        WHERE 1=1";

// Add status filter
if ($status_filter !== 'all') {
    $sql .= " AND cp.status = '" . $conn->real_escape_string($status_filter) . "'";
}

// Add program filter if selected
if (!empty($program)) {
    $sql .= " AND cp.specialization = '" . $conn->real_escape_string($program) . "'";
}

// Add search filter
if (!empty($search)) {
    $sql .= " AND (cp.title LIKE '%$search%' OR a.firstname LIKE '%$search%' OR a.lastname LIKE '%$search%' OR a.school_number LIKE '%$search%')";
}

// Only add year range filter if BOTH values are provided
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

// If this is an AJAX request, return the filtered results as JSON
if ($is_ajax) {
    $projects = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $projects[] = $row;
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode([
        'projects' => $projects,
        'count' => $result->num_rows
    ]);
    exit();
}

if (!$result) {
    die("Error fetching data: " . $conn->error);
}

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-store" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />
    <title>Adviser Approvals - Araullo University</title>
    <link rel="stylesheet" href="dashboard.css">
</head>
<body>

<!-- Header -->
<header>
    <div class="top-header">
        <a href="adviser-home.php">
            <img src="au-logo.png" alt="Araullo University Logo" class="logo-img">
        </a>
    </div>

    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="adviser-home.php">Home</a></li>
                <li><a href="adviser-dashboard.php" class="active">Projects</a></li>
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
                    <div class="dropdown-menu" id="dropdownMenu">
                        <div class="dropdown-header">
                            <strong><?php echo htmlspecialchars($adviser_fullname); ?></strong>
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
<div class="main-container">
    <aside class="sidebar filter-sidebar">
        <!-- Search bar -->
        <div class="search-bar">
            <form method="GET" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" class="search-form">
                <input type="text" name="search" placeholder="Search by title, adviser name, or ID..." value="<?php echo htmlspecialchars($search); ?>" class="search-input">
                <button type="submit" class="filter-btn">Search</button>
            </form>
        </div>
        
        <h3>Filters</h3>
        
        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="GET" id="filterForm">
            <!-- Add hidden status field to maintain approved filter -->
            <input type="hidden" name="status" value="approved">
            
            <div class="filter-group">
                <label for="program">Specialization</label>
                <select id="program" name="program">
                    <option value="">All specialization</option>
                    <option value="Business Informatics" <?php echo ($program == 'Business Informatics') ? 'selected' : ''; ?>>Business Informatics</option>
                    <option value="System Development" <?php echo ($program == 'System Development') ? 'selected' : ''; ?>>System Development</option>
                    <option value="Digital Arts Animation" <?php echo ($program == 'Digital Arts Animation') ? 'selected' : ''; ?>>Digital Arts Animation</option>
                    <option value="Computer Security" <?php echo ($program == 'Computer Security') ? 'selected' : ''; ?>>Computer Security</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="fromYear">Custom Year Range</label>
                <div class="year-range-inputs">
                    <input type="number" id="fromYear" name="fromYear" placeholder="From" min="2000" max="2099" value="<?php echo $from_year ? $from_year : ''; ?>" class="year-input">
                    <span>—</span>
                    <input type="number" id="toYear" name="toYear" placeholder="To" min="2000" max="2099" value="<?php echo $to_year ? $to_year : ''; ?>" class="year-input">
                </div>
            </div>

            <div class="filter-group">
                <label for="sort">Sort by</label>
                <select id="sort" name="sort">
                    <option value="newest" <?php echo ($sort == 'newest') ? 'selected' : ''; ?>>Recent</option>
                    <option value="oldest" <?php echo ($sort == 'oldest') ? 'selected' : ''; ?>>Oldest</option>
                </select>
            </div>

            <button type="submit" class="filter-btn">Apply Filters</button>
        </form>
    </aside>

    <!-- Projects List -->
    <section class="archive-list">
        <h2>Capstone Project Approvals</h2>
        
      
        
        <?php if (isset($success_message)): ?>
            <div class="alert alert-success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger"><?php echo $error_message; ?></div>
        <?php endif; ?>
        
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
                            <div class="project-header-with-status">
                                <a href="adviser-view.php?id=<?= $row['id'] ?>" class="project-title-link">
                                    <h3><?= htmlspecialchars($row['title']) ?></h3>
                                </a>
                                <span class="status-badge status-<?= $row['status'] ?>">
                                    <?= ucfirst(htmlspecialchars($row['status'])) ?>
                                </span>
                            </div>
                            
                            <!-- Date Display -->
                            <div class="project-date">
                                Published: <?= formatDate($row['date_submitted']) ?>
                            </div>
                            
                            <!-- Submitter Information -->
                            <?php if (!empty($row['adviser_firstname']) && !empty($row['adviser_lastname']) && !empty($row['adviser_school_id'])): ?>
                                <div class="submitter-info">
                                    <p><strong>Adviser:</strong> 
                                        <a href="adviser-profile.php?id=<?= urlencode($row['adviser_school_id']) ?>" class="adviser-link-styled">
                                            <?= htmlspecialchars($row['adviser_firstname'] . ' ' . $row['adviser_lastname']) ?>
                                        </a>
                                    </p>
                                </div>
                            <?php endif; ?>
                            
                            <p><strong>Specialization:</strong> <?= htmlspecialchars($row['specialization']) ?></p>
                            
                            <?php if (!empty($row['description'])): ?>
                                <p class="project-description"><?= htmlspecialchars($row['description']) ?></p>
                            <?php endif; ?>

                            <div class="project-actions">
                                <a href="adviser-view.php?id=<?= $row['id'] ?>" class="view-btn">View Full Project</a>
                                
                                <?php if (!empty($row['adviser_comments'])): ?>
                                    <small class="adviser-comments">
                                        <strong>Comments:</strong> <?= htmlspecialchars($row['adviser_comments']) ?>
                                    </small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="no-projects">No <?= $status_filter !== 'all' ? $status_filter : '' ?> capstone projects found.</p>
            <?php endif; ?>
        </div>
    </section>
</div>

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

// Prevent submitting empty year fields
document.getElementById('filterForm').addEventListener('submit', function(e) {
    const fromYear = document.getElementById('fromYear');
    const toYear = document.getElementById('toYear');
    
    // Remove empty or zero values before submitting
    if (!fromYear.value || fromYear.value == '0') {
        fromYear.removeAttribute('name');
    }
    if (!toYear.value || toYear.value == '0') {
        toYear.removeAttribute('name');
    }
});
</script>

</body>
</html>

<?php $conn->close(); ?>