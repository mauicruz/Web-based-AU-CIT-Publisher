<?php
session_start();
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

$servername = "localhost";
$username = "root";
$password = "";
$database = "au_database";
$conn = new mysqli($servername, $username, $password, $database);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch user details
$firstname = "User";
$lastname = "";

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

if (isset($_SESSION['firstname']) && isset($_SESSION['lastname'])) {
    $firstname = $_SESSION['firstname'];
    $lastname = $_SESSION['lastname'];
}

// Add user_reason column if it doesn't exist
$alter_table = "ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS user_reason TEXT DEFAULT NULL";
$conn->query($alter_table);

// Add admin_message column if it doesn't exist
$alter_table2 = "ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS admin_message TEXT DEFAULT NULL";
$conn->query($alter_table2);

// Initialize filter variables
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$program = isset($_GET['program']) ? $_GET['program'] : '';
$from_year = (isset($_GET['fromYear']) && $_GET['fromYear'] !== '' && $_GET['fromYear'] > 0) ? intval($_GET['fromYear']) : null;
$to_year = (isset($_GET['toYear']) && $_GET['toYear'] !== '' && $_GET['toYear'] > 0) ? intval($_GET['toYear']) : null;
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest';

// Build SQL query
$sql = "SELECT cp.*, 
               a.firstname AS adviser_firstname, 
               a.lastname AS adviser_lastname,
               a.school_number AS adviser_school_number
        FROM capstone_projects cp
        LEFT JOIN adviser a ON cp.school_id = a.school_id
        WHERE cp.status = 'approved' AND cp.archived = 0";

if (!empty($program)) {
    $sql .= " AND cp.specialization = '" . $conn->real_escape_string($program) . "'";
}

if (!empty($search)) {
    $sql .= " AND (cp.title LIKE '%$search%' OR a.firstname LIKE '%$search%' OR a.lastname LIKE '%$search%' OR a.school_number LIKE '%$search%')";
}

if ($from_year && $to_year) {
    $sql .= " AND YEAR(cp.date_published) BETWEEN $from_year AND $to_year";
}

if ($sort == 'oldest') {
    $sql .= " ORDER BY cp.date_published ASC";
} else {
    $sql .= " ORDER BY cp.date_published DESC";
}

$result = $conn->query($sql);

if (!$result) {
    die("Error fetching data: " . $conn->error);
}

// Handle access request submission with reason
if (isset($_POST['request_access']) && isset($_POST['project_id']) && isset($_POST['user_reason'])) {
    $project_id = intval($_POST['project_id']);
    $student_id = $_SESSION['username'];
    $user_reason = trim($_POST['user_reason']);
    
    if (empty($user_reason)) {
        $error_message = "Please provide a reason for your access request.";
    } else {
        $check_sql = "SELECT * FROM access_requests WHERE project_id = ? AND student_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("is", $project_id, $student_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows == 0) {
            $request_sql = "INSERT INTO access_requests (project_id, student_id, request_date, status, user_reason) 
                            VALUES (?, ?, NOW(), 'pending', ?)";
            $request_stmt = $conn->prepare($request_sql);
            $request_stmt->bind_param("iss", $project_id, $student_id, $user_reason);
            
            if ($request_stmt->execute()) {
                $success_message = "Access request submitted successfully!";
            } else {
                $error_message = "Error submitting request: " . $conn->error;
            }
            $request_stmt->close();
        } else {
            $request_data = $check_result->fetch_assoc();
            $status = $request_data['status'];
            if ($status == 'pending') {
                $info_message = "You already have a pending request for this document.";
            } elseif ($status == 'declined') {
                $info_message = "Your previous request was declined. You can request access again.";
            } else {
                $info_message = "Your request was previously " . $status . ".";
            }
        }
        $check_stmt->close();
    }
}

// Handle re-requesting after declined
if (isset($_POST['re_request_access']) && isset($_POST['project_id']) && isset($_POST['user_reason'])) {
    $project_id = intval($_POST['project_id']);
    $student_id = $_SESSION['username'];
    $user_reason = trim($_POST['user_reason']);
    
    if (empty($user_reason)) {
        $error_message = "Please provide a reason for your access request.";
    } else {
        $update_sql = "UPDATE access_requests SET status = 'pending', request_date = NOW(), processed_date = NULL, user_reason = ? 
                       WHERE project_id = ? AND student_id = ? AND status = 'declined'";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("sis", $user_reason, $project_id, $student_id);
        
        if ($update_stmt->execute() && $update_stmt->affected_rows > 0) {
            $success_message = "Your access request has been resubmitted!";
        } else {
            $error_message = "Error resubmitting request or no declined request found.";
        }
        $update_stmt->close();
    }
}

// Get access status with messages
function getAccessStatusWithMessages($conn, $project_id, $student_id) {
    try {
        $status_sql = "SELECT status, user_reason, admin_message FROM access_requests 
                       WHERE project_id = ? AND student_id = ? 
                       ORDER BY request_date DESC LIMIT 1";
        $status_stmt = $conn->prepare($status_sql);
        $status_stmt->bind_param("is", $project_id, $student_id);
        $status_stmt->execute();
        $status_result = $status_stmt->get_result();
        
        if ($status_row = $status_result->fetch_assoc()) {
            $status_stmt->close();
            return $status_row;
        }
        $status_stmt->close();
        return null;
    } catch (Exception $e) {
        return null;
    }
}

function hasAbstractFile($project) {
    return !empty($project['abstract_file']);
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
<title>Capstone Dashboard</title>
<link rel="stylesheet" href="dashboard.css">
</head>
<body>

<!-- Header -->
<header>
    <div class="top-header">
        <a href="dashboard.php">
            <img src="au-logo.png" alt="Logo" class="logo-img">
        </a>
    </div>

    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="home.php">Home</a></li>
                <li><a href="dashboard.php" class="active">Projects</a></li>                             
                <li><a href="user-request.php">Request</a></li>
                <li><a href="user-list.php">Advisers</a></li>
                <li><a href="about.php">About</a></li>
                <li><a href="contacts.php">Contacts</a></li>
            </ul>
            <div class="auth-links">
                <div class="user-profile">
                    <div class="user-icon" onclick="toggleDropdown(event)">
                        <span class="user-initials"><?php echo strtoupper(substr($firstname, 0, 1) . substr($lastname, 0, 1)); ?></span>
                        <span class="dropdown-arrow">▼</span>
                    </div>
                    <div class="dropdown-menu" id="dropdownMenu">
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
<div class="main-container">
    <aside class="sidebar filter-sidebar">
        <div class="search-bar">
            <form method="GET" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" class="search-form">
                <input type="text" name="search" placeholder="Search by title..." value="<?php echo htmlspecialchars($search); ?>" class="search-input">
                <button type="submit" class="filter-btn">Search</button>
            </form>
        </div>
        <h3>Filters</h3>
        
        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="GET" id="filterForm">
            <div class="filter-group">
                <label for="program">Specialization</label>
                <select id="program" name="program">
                    <option value="">All Specialization</option>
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

    <section class="archive-list">
        <h2>Capstone Projects</h2>
        
        <?php if (isset($success_message)): ?>
            <div class="alert alert-success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <?php if (isset($info_message)): ?>
            <div class="alert alert-info"><?php echo $info_message; ?></div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger"><?php echo $error_message; ?></div>
        <?php endif; ?>
        
        <div class="projects-grid">
            <?php if ($result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): 
                    $access_info = getAccessStatusWithMessages($conn, $row['id'], $_SESSION['username']);
                    $access_status = $access_info ? $access_info['status'] : null;
                    $user_reason = $access_info ? $access_info['user_reason'] : null;
                    $admin_message = $access_info ? $access_info['admin_message'] : null;
                    $has_abstract = hasAbstractFile($row);
                ?>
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
                            <a href="view.php?id=<?= $row['id'] ?>" target="_blank" class="project-title-link">
                                <h3><?= htmlspecialchars($row['title']) ?></h3>
                            </a>
                            
                            <!-- Date Display -->
                            <div class="project-date">
                                Published: <?= formatDate($row['date_published']) ?>
                            </div>
                            
                            <?php if (!empty($row['adviser_firstname']) && !empty($row['adviser_lastname'])): ?>
                                <p><strong>Adviser:</strong> 
                                    <a href="user-profile.php?id=<?= htmlspecialchars($row['adviser_school_number']) ?>" 
                                       class="adviser-link">
                                        <?= htmlspecialchars($row['adviser_firstname'] . ' ' . $row['adviser_lastname']) ?>
                                    </a>
                                </p>
                            <?php endif; ?>
                            <p><strong>Specialization:</strong> <?= htmlspecialchars($row['specialization']) ?></p>
                            
                            <div class="project-actions">
                                <?php if ($has_abstract): ?>
                                    <a href="view.php?id=<?= $row['id'] ?>" class="view-abstract-btn">View</a>
                                <?php endif; ?>
                                
                                <?php if ($access_status === null): ?>
                                    <button type="button" class="request-btn" onclick="openRequestModal(<?= $row['id'] ?>)">
                                        Request Full Access
                                    </button>
                                <?php elseif ($access_status === 'pending'): ?>
                                    <button class="pending-btn" disabled>Access Request Pending</button>
                                    <?php if ($user_reason || $admin_message): ?>
                                        <button class="message-btn" 
                                                onclick="viewUserMessages(<?= htmlspecialchars(json_encode($user_reason ?? '')) ?>, <?= htmlspecialchars(json_encode($admin_message ?? '')) ?>)"
                                                title="View messages">
                                            💬
                                        </button>
                                    <?php endif; ?>
                                    <small class="status-text status-pending-text">
                                        The Admin will review your request.
                                    </small>
                                <?php elseif ($access_status === 'declined'): ?>
                                    <button type="button" class="request-btn" onclick="openReRequestModal(<?= $row['id'] ?>)">
                                        Request Access Again
                                    </button>
                                    <?php if ($user_reason || $admin_message): ?>
                                        <button class="message-btn" 
                                                onclick="viewUserMessages(<?= htmlspecialchars(json_encode($user_reason ?? '')) ?>, <?= htmlspecialchars(json_encode($admin_message ?? '')) ?>)"
                                                title="View messages">
                                            💬
                                        </button>
                                    <?php endif; ?>
                                    <small class="status-text status-declined-text">
                                        Your previous request was declined.
                                    </small>
                                <?php elseif ($access_status === 'approved'): ?>
                                    <a href="view.php?id=<?= $row['id'] ?>" class="view-btn" target="_blank">View Full Document</a>
                                    <?php if ($user_reason || $admin_message): ?>
                                        <button class="message-btn" 
                                                onclick="viewUserMessages(<?= htmlspecialchars(json_encode($user_reason ?? '')) ?>, <?= htmlspecialchars(json_encode($admin_message ?? '')) ?>)"
                                                title="View messages">
                                            💬
                                        </button>
                                    <?php endif; ?>
                                    <small class="status-text status-approved-text">
                                        ✓ Access granted
                                    </small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="no-projects">No capstone projects found.</p>
            <?php endif; ?>
        </div>
    </section>
</div>

<!-- Request Access Modal -->
<div id="requestModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Request Document Access</h3>
            <button class="close-modal" onclick="closeRequestModal()">&times;</button>
        </div>
        <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
            <div class="modal-body">
                <div class="form-group">
                    <label for="user_reason">Reason for Request <span class="required-asterisk">*</span></label>
                    <textarea id="user_reason" name="user_reason" required 
                              placeholder="Please explain why you need access to this document...&#10;&#10;Example: I need this document for my research on similar topics in System Development."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="modal-btn modal-btn-cancel" onclick="closeRequestModal()">Cancel</button>
                <input type="hidden" name="project_id" id="request_project_id">
                <button type="submit" name="request_access" class="modal-btn modal-btn-submit">
                    Submit Request
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Re-Request Access Modal -->
<div id="reRequestModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Request Document Access Again</h3>
            <button class="close-modal" onclick="closeReRequestModal()">&times;</button>
        </div>
        <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
            <div class="modal-body">
                <div class="form-group">
                    <label for="rerequest_user_reason">Reason for Request <span class="required-asterisk">*</span></label>
                    <textarea id="rerequest_user_reason" name="user_reason" required 
                              placeholder="Please provide an updated reason for your access request..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="modal-btn modal-btn-cancel" onclick="closeReRequestModal()">Cancel</button>
                <input type="hidden" name="project_id" id="rerequest_project_id">
                <button type="submit" name="re_request_access" class="modal-btn modal-btn-submit">
                    Submit Request
                </button>
            </div>
        </form>
    </div>
</div>

<!-- View Messages Modal -->
<div id="viewMessagesModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Request Messages</h3>
            <button class="close-modal" onclick="closeViewMessagesModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div id="userMessageDisplay" class="message-container">
                <div class="message-display user-message">
                    <span class="message-label">Your Reason:</span>
                    <p id="userMessageText"></p>
                </div>
            </div>
            <div id="adminMessageDisplay" class="message-container">
                <div class="message-display admin-message">
                    <span class="message-label">Admin's Response:</span>
                    <p id="adminMessageText"></p>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="modal-btn modal-btn-cancel" onclick="closeViewMessagesModal()">Close</button>
        </div>
    </div>
</div>

<script>
function toggleDropdown(event) {
    if (event) {
        event.stopPropagation();
    }
    var dropdown = document.getElementById("dropdownMenu");
    if (dropdown.style.display === "none" || dropdown.style.display === "") {
        dropdown.style.display = "block";
    } else {
        dropdown.style.display = "none";
    }
}

// Close dropdown when clicking outside
document.addEventListener('click', function(event) {
    var dropdown = document.getElementById("dropdownMenu");
    var userProfile = document.querySelector('.user-profile');
    
    if (userProfile && !userProfile.contains(event.target)) {
        dropdown.style.display = "none";
    }
});

function openRequestModal(projectId) {
    document.getElementById('request_project_id').value = projectId;
    document.getElementById('requestModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeRequestModal() {
    document.getElementById('requestModal').style.display = 'none';
    document.getElementById('user_reason').value = '';
    document.body.style.overflow = 'auto';
}

function openReRequestModal(projectId) {
    document.getElementById('rerequest_project_id').value = projectId;
    document.getElementById('reRequestModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeReRequestModal() {
    document.getElementById('reRequestModal').style.display = 'none';
    document.getElementById('rerequest_user_reason').value = '';
    document.body.style.overflow = 'auto';
}

function viewUserMessages(userReason, adminMessage) {
    const userDisplay = document.getElementById('userMessageDisplay');
    const adminDisplay = document.getElementById('adminMessageDisplay');
    const userText = document.getElementById('userMessageText');
    const adminText = document.getElementById('adminMessageText');
    
    if (userReason) {
        userText.textContent = userReason;
        userDisplay.style.display = 'block';
    } else {
        userDisplay.style.display = 'none';
    }
    
    if (adminMessage) {
        adminText.textContent = adminMessage;
        adminDisplay.style.display = 'block';
    } else {
        adminDisplay.style.display = 'none';
    }
    
    document.getElementById('viewMessagesModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeViewMessagesModal() {
    document.getElementById('viewMessagesModal').style.display = 'none';
    document.body.style.overflow = 'auto';
}

// Close modals when clicking outside
document.querySelectorAll('.modal-overlay').forEach(modal => {
    modal.addEventListener('click', function(e) {
        if (e.target === this) {
            this.style.display = 'none';
            document.body.style.overflow = 'auto';
        }
    });
});
</script>

</body>
</html>