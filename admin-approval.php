<?php
session_start();

if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$servername = "localhost";
$username = "root";
$password = "";
$database = "au_database";
$conn = new mysqli($servername, $username, $password, $database);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Accept logic
if (isset($_GET['accept_id'])) {
    $id = intval($_GET['accept_id']);
    $stmt = $conn->prepare("UPDATE capstone_projects SET status = 'approved', archived = 0, date_published = CURDATE() WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $_SESSION['message'] = "Project approved successfully!";
        $stmt->close();
    }
    header("Location: admin-approval.php");
    exit();
}

// Archive logic
if (isset($_GET['archive_id'])) {
    $id = intval($_GET['archive_id']);
    $stmt = $conn->prepare("UPDATE capstone_projects SET status = 'archived', archived = 1, archived_at = NOW() WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $_SESSION['message'] = "Project archived successfully!";
        $stmt->close();
    }
    header("Location: admin-approval.php");
    exit();
}

// Filtering logic
$filter_sql = "SELECT cp.*, a.firstname as adviser_firstname, a.lastname as adviser_lastname 
               FROM capstone_projects cp 
               LEFT JOIN adviser a ON cp.submitted_by = a.school_id 
               WHERE cp.status = 'pending'";
$params = [];
$bind_types = "";
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';

$program = $_GET['program'] ?? '';
$fromYear = $_GET['fromYear'] ?? '';
$toYear = $_GET['toYear'] ?? '';
$sort = $_GET['sort'] ?? '';

if (!empty($program) && $program !== 'All Programs') {
    $filter_sql .= " AND cp.specialization = ?";
    $params[] = $program;
    $bind_types .= "s";
}

if (!empty($search)) {
    $filter_sql .= " AND cp.title LIKE ?";
    $params[] = "%$search%";
    $bind_types .= "s";
}

if (!empty($fromYear) && is_numeric($fromYear)) {
    $filter_sql .= " AND YEAR(cp.date_published) >= ?";
    $params[] = $fromYear;
    $bind_types .= "s";
}

if (!empty($toYear) && is_numeric($toYear)) {
    $filter_sql .= " AND YEAR(cp.date_published) <= ?";
    $params[] = $toYear;
    $bind_types .= "s";
}

$filter_sql .= ($sort == 'Oldest') ? " ORDER BY cp.id ASC" : " ORDER BY cp.id DESC";

$stmt = $conn->prepare($filter_sql);

if ($stmt && !empty($params)) {
    $stmt->bind_param($bind_types, ...$params);
}

$capstone_projects = [];

if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    $capstone_projects = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-store" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />
    <title>Admin Approval - Capstone Archive</title>
    <link rel="stylesheet" href="admin-approval.css">
    <style>
        .document-btn {
            display: inline-block;
            padding: 6px 12px;
            margin-right: 10px;
            border-radius: 4px;
            text-decoration: none;
            font-weight: 500;
            font-size: 14px;
        }
        
        .abstract-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .abstract-btn:hover {
            background-color: #138496;
        }
        
        .document-btn.disabled {
            background-color: #6c757d;
            color: white;
            cursor: not-allowed;
            opacity: 0.7;
        }
        
        .full-doc-btn {
            background-color: #28a745;
            color: white;
        }
        
        .full-doc-btn:hover {
            background-color: #218838;
        }
    </style>
</head>
<body>

<header>
    <div class="top-header">
        <a href="admin_dashboard.php">
            <img src="au-logo.png" alt="Logo" style="height: 48px;">
        </a>
    </div>
    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="admin_home.php">Projects</a></li>
                <li><a href="admin-dashboard.php">Dashboard</a></li>
            
                <li><a href="capstone-archive.php">Archived</a></li>
                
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

<div class="main-container" style="display:flex; padding: 20px; gap: 30px;">

    <!-- Filters Sidebar -->
    <aside class="sidebar filter-sidebar">
        <!-- 🔍 Search bar (moved above filters and content) -->
        <div class="search-bar" style="padding: 20px 30px 10px; display: flex; justify-content: center;">
            <form method="GET" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" class="search-form">
                <input type="text" name="search" placeholder="Search by title..." value="<?php echo htmlspecialchars($search); ?>" class="search-input">
                <button type="submit" class="filter-btn">Search</button>
            </form>
        </div>
        <h3>Filters</h3>
        <form method="get" action="admin-approval.php">
            <div class="filter-group">
                <label for="program">Program</label>
                <select id="program" name="program">
                    <option <?= $program == "All Programs" ? "selected" : "" ?>>All Programs</option>
                    <option <?= $program == "Business Informatics" ? "selected" : "" ?>>Business Informatics</option>
                    <option <?= $program == "System Development" ? "selected" : "" ?>>System Development</option>
                    <option <?= $program == "Digital Arts Animation" ? "selected" : "" ?>>Digital Arts Animation</option>
                    <option <?= $program == "Computer Security" ? "selected" : "" ?>>Computer Security</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="fromYear">Custom Year Range</label>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <input type="number" name="fromYear" placeholder="From" min="2000" max="2099" value="<?= htmlspecialchars($fromYear) ?>" style="width: 70px;">
                    <span>—</span>
                    <input type="number" name="toYear" placeholder="To" min="2000" max="2099" value="<?= htmlspecialchars($toYear) ?>" style="width: 70px;">
                </div>
            </div>

            <div class="filter-group">
                <label for="sort">Sort by</label>
                <select id="sort" name="sort">
                    <option <?= $sort == "Recent" ? "selected" : "" ?>>Recent</option>
                    <option <?= $sort == "Oldest" ? "selected" : "" ?>>Oldest</option>
                </select>
            </div>

            <button type="submit" class="filter-btn">Apply Filters</button>
        </form>
    </aside>

    <!-- Projects List & Search -->
    <section class="archive-list" style="flex:1;">
        <h2>Capstone Pending</h2>

        <?php if (count($capstone_projects) > 0): ?>
            <?php foreach ($capstone_projects as $project): ?>
                <div class="project-card">
                    <div class="project-thumbnail" style="width: 100px; height: 100px; margin-right: 15px; overflow: hidden;">
                        <?php if (!empty($project['cover_image']) && file_exists($project['cover_image'])): ?>
                            <img src="<?= str_replace(__DIR__, '', $project['cover_image']) ?>" alt="Project thumbnail" style="width: 100%; height: 100%; object-fit: cover;">
                        <?php else: ?>
                            <div style="width: 100%; height: 100%; background: #ccc; display: flex; align-items: center; justify-content: center;">
                                <span>No image</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="project-details">
                        <h3><a href="admin-view.php?id=<?= $project['id'] ?>"><?= htmlspecialchars($project['title']) ?></a></h3>
                        
                        <!-- Fixed: Display adviser name from proper variable -->
                        <?php if (!empty($project['firstname']) && !empty($project['lastname'])): ?>
                            <p class="adviser">
                                <strong>Submitted by:</strong> <?= htmlspecialchars($project['firstname'] . ' ' . $project['lastname']) ?>
                            </p>
                        <?php else: ?>
                            <p class="adviser">
                                <strong>Submitted by:</strong>  <?= htmlspecialchars($project['submitted_by']) ?>
                            </p>
                        <?php endif; ?>
                        
                        <!-- Show specialization -->
                        <p><strong>Specialization:</strong> <?= htmlspecialchars($project['specialization']) ?></p>
                        
                        <!-- Date Published -->
                        <p><strong>Date Published:</strong>
                            <?= !empty($project['date_published']) ? date("F j, Y", strtotime($project['date_published'])) : 'Not specified' ?>
                        </p>

                        <div class="action-buttons">
                            <form method="get" action="admin-approval.php" style="display: inline;">
                                <input type="hidden" name="accept_id" value="<?= $project['id'] ?>">
                                <button type="submit" class="approve-btn">Accept</button>
                            </form>

                            <form method="get" action="admin-approval.php" style="display: inline;">
                                <input type="hidden" name="archive_id" value="<?= $project['id'] ?>">
                                <button type="submit" class="archive-btn">Archive</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="no-projects">No pending capstone projects to approve.</p>
        <?php endif; ?>
    </section>
</div>

</body>
</html>