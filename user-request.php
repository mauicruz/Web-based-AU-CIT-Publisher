<?php
session_start();
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

// Optional: Restrict based on role
if ($_SESSION['role'] !== 'student') {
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

// Get user's access requests with approval status
$current_user = $_SESSION['username'];

// Get filter parameter
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
if (!in_array($filter, ['all', 'pending', 'approved', 'declined'])) {
    $filter = 'all';
}

// Build SQL query based on filter - Join with adviser table to get adviser name
// UPDATED: Added user_reason and admin_message to SELECT
$base_sql = "SELECT ar.id as request_id, ar.student_id, ar.request_date, ar.status as request_status, ar.processed_date,
               ar.user_reason, ar.admin_message,
               cp.id as project_id, cp.title, cp.submitted_by, cp.specialization,
               cp.abstract_file, cp.file_path, cp.status as project_status,
               CONCAT(adv.firstname, ' ', adv.lastname) as adviser_name
        FROM access_requests ar
        JOIN capstone_projects cp ON ar.project_id = cp.id
        LEFT JOIN adviser adv ON cp.school_id = adv.school_id
        WHERE ar.student_id = ?";

if ($filter !== 'all') {
    $base_sql .= " AND ar.status = ?";
}

$base_sql .= " ORDER BY ar.request_date DESC";

$stmt = $conn->prepare($base_sql);
if ($filter !== 'all') {
    $stmt->bind_param("ss", $current_user, $filter);
} else {
    $stmt->bind_param("s", $current_user);
}
$stmt->execute();
$result = $stmt->get_result();

// Get statistics for the user
$stats_sql = "SELECT 
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
                SUM(CASE WHEN status = 'declined' THEN 1 ELSE 0 END) as declined_count,
                COUNT(*) as total_count
              FROM access_requests WHERE student_id = ?";
$stats_stmt = $conn->prepare($stats_sql);
$stats_stmt->bind_param("s", $current_user);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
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
<title>My Access Requests</title>
<link rel="stylesheet" href="dashboard.css">
<style>
    .main-container {
        flex-direction: column;
        max-width: 1200px;
        margin: 0 auto;
        padding: 20px;
    }
    
    .stats-summary {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
        margin-bottom: 30px;
    }
    
    .stat-card {
        background: white;
        padding: 20px;
        border-radius: 8px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        text-align: center;
    }
    
    .stat-number {
        font-size: 2em;
        font-weight: bold;
    }
    
    .stat-number.pending { color: #ffc107; }
    .stat-number.approved { color: #28a745; }
    .stat-number.declined { color: #dc3545; }
    .stat-number.total { color: #007bff; }
    
    .stat-label {
        color: #6c757d;
        font-size: 14px;
        margin-top: 5px;
    }
    
    .filter-tabs {
        display: flex;
        margin-bottom: 30px;
        border-bottom: 2px solid #e9ecef;
        gap: 0;
    }
    
    .filter-tabs a {
        padding: 12px 20px;
        text-decoration: none;
        color: #6c757d;
        font-weight: 600;
        border-bottom: 3px solid transparent;
        transition: all 0.2s;
    }
    
    .filter-tabs a:hover {
        color: #495057;
        background-color: #f8f9fa;
    }
    
    .filter-tabs a.active {
        color: #007bff;
        border-bottom-color: #007bff;
        background-color: #f8f9fa;
    }
    
    .request-card {
        background-color: white;
        border-radius: 8px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.1);
        padding: 20px;
        margin-bottom: 15px;
        border-left: 4px solid #007bff;
    }
    
    .request-card.pending {
        border-left-color: #ffc107;
    }
    
    .request-card.approved {
        border-left-color: #28a745;
    }
    
    .request-card.declined {
        border-left-color: #dc3545;
    }
    
    .request-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 15px;
        flex-wrap: wrap;
        gap: 10px;
    }
    
    .request-title {
        font-size: 18px;
        font-weight: bold;
        color: #004085;
        flex: 1;
        min-width: 200px;
    }
    
    .request-meta {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 5px;
    }
    
    .status-badge {
        display: inline-block;
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: bold;
        text-transform: uppercase;
    }
    
    .badge-pending {
        background-color: #fff3cd;
        color: #856404;
    }
    
    .badge-approved {
        background-color: #d4edda;
        color: #155724;
    }
    
    .badge-declined {
        background-color: #f8d7da;
        color: #721c24;
    }
    
    .request-date {
        color: #666;
        font-size: 14px;
    }
    
    .request-details {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 10px;
        margin-bottom: 15px;
        padding: 15px;
        background-color: #f8f9fa;
        border-radius: 5px;
    }
    
    .request-actions {
        display: flex;
        gap: 10px;
        align-items: center;
        flex-wrap: wrap;
    }
    
    .view-action {
        background-color: #28a745;
        color: white;
        padding: 8px 15px;
        border-radius: 5px;
        text-decoration: none;
        font-weight: bold;
        font-size: 14px;
        transition: background-color 0.2s;
    }
    
    .view-action:hover {
        background-color: #218838;
    }
    
    .disabled-action {
        background-color: #6c757d;
        color: white;
        padding: 8px 15px;
        border-radius: 5px;
        font-weight: bold;
        font-size: 14px;
        cursor: not-allowed;
        opacity: 0.7;
    }
    
    .status-message {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px;
        border-radius: 5px;
        font-size: 14px;
    }
    
    .status-message.pending {
        background-color: #fff3cd;
        color: #856404;
    }
    
    .status-message.approved {
        background-color: #d4edda;
        color: #155724;
    }
    
    .status-message.declined {
        background-color: #f8d7da;
        color: #721c24;
    }
    
    .status-icon {
        font-size: 16px;
    }
    
    .no-requests {
        color: #6c757d;
        font-size: 16px;
        text-align: center;
        padding: 40px;
        background-color: #f8f9fa;
        border-radius: 8px;
        margin-top: 20px;
    }
    
    .back-to-dashboard {
        display: inline-block;
        background-color: #007bff;
        color: white;
        padding: 10px 20px;
        border-radius: 5px;
        text-decoration: none;
        font-weight: bold;
        margin-top: 15px;
        transition: background-color 0.2s;
    }
    
    .back-to-dashboard:hover {
        background-color: #0056b3;
    }

    /* Message Button Styles */
    .message-btn {
        background-color: #dc3545;
        color: white;
        padding: 8px 40px;
        border-radius: 5px;
        border: none;
        font-weight: bold;
        cursor: pointer;
        font-size: 14px;
        transition: all 0.3s;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }

    .message-btn:hover {
        background-color: #c82333;
        transform: translateY(-1px);
        box-shadow: 0 2px 5px rgba(220, 53, 69, 0.3);
    }

    /* Modal Overlay Styles */
    .modal-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.6);
        z-index: 1000;
        justify-content: center;
        align-items: center;
        animation: fadeIn 0.3s ease;
    }

    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    .modal-content {
        background: white;
        border-radius: 12px;
        padding: 30px;
        max-width: 500px;
        width: 90%;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
        animation: slideUp 0.3s ease;
        position: relative;
    }

    @keyframes slideUp {
        from {
            transform: translateY(50px);
            opacity: 0;
        }
        to {
            transform: translateY(0);
            opacity: 1;
        }
    }

    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        padding-bottom: 15px;
        border-bottom: 2px solid #e9ecef;
    }

    .modal-header h3 {
        margin: 0;
        color: #212529;
        font-size: 22px;
    }

    .close-modal {
        background: none;
        border: none;
        font-size: 28px;
        color: #6c757d;
        cursor: pointer;
        line-height: 1;
        transition: color 0.2s;
    }

    .close-modal:hover {
        color: #212529;
    }

    .modal-body {
        margin-bottom: 20px;
    }

    .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }

    .modal-btn {
        padding: 10px 20px;
        border-radius: 6px;
        border: none;
        font-weight: 600;
        cursor: pointer;
        font-size: 14px;
        transition: all 0.3s;
    }

    .modal-btn-cancel {
        background-color: #f8f9fa;
        color: #495057;
        border: 1px solid #ced4da;
    }

    .modal-btn-cancel:hover {
        background-color: #e9ecef;
    }

    .message-display {
        background-color: #f8f9fa;
        padding: 15px;
        border-radius: 6px;
        border-left: 4px solid #dc3545;
        margin-bottom: 15px;
    }

    .message-display p {
        margin: 0;
        color: #495057;
        line-height: 1.6;
    }

    .message-display .message-label {
        font-weight: 600;
        color: #212529;
        margin-bottom: 8px;
        display: block;
    }

    .message-display.user-message {
        border-left-color: #007bff;
    }

    .message-display.admin-message {
        border-left-color: #dc3545;
    }
</style>
</head>
<body>

<!-- Header -->
<header>
    <div class="top-header">
        <a href="dashboard.php">
            <img src="au-logo.png" alt="Logo" style="height: 48px;">
        </a>
    </div>

    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="home.php">Home</a></li>
                <li><a href="dashboard.php">Projects</a></li>
                <li><a href="user-request.php" class="active">Request</a></li>
                <li><a href="user-list.php">Advisers</a></li>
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
<div class="main-container">
    <h1>My Access Requests</h1>
    
    <!-- Statistics Summary -->
    <div class="stats-summary">
        <div class="stat-card">
            <div class="stat-number pending"><?php echo $stats['pending_count'] ?? 0; ?></div>
            <div class="stat-label">Pending Requests</div>
        </div>
        <div class="stat-card">
            <div class="stat-number approved"><?php echo $stats['approved_count'] ?? 0; ?></div>
            <div class="stat-label">Approved Requests</div>
        </div>
        <div class="stat-card">
            <div class="stat-number declined"><?php echo $stats['declined_count'] ?? 0; ?></div>
            <div class="stat-label">Declined Requests</div>
        </div>
        <div class="stat-card">
            <div class="stat-number total"><?php echo $stats['total_count'] ?? 0; ?></div>
            <div class="stat-label">Total Requests</div>
        </div>
    </div>
    
    <!-- Filter Tabs -->
    <div class="filter-tabs">
        <a href="user-request.php?filter=all" class="<?php echo $filter === 'all' ? 'active' : ''; ?>">
            All Requests (<?php echo $stats['total_count'] ?? 0; ?>)
        </a>
        <a href="user-request.php?filter=pending" class="<?php echo $filter === 'pending' ? 'active' : ''; ?>">
            Pending (<?php echo $stats['pending_count'] ?? 0; ?>)
        </a>
        <a href="user-request.php?filter=approved" class="<?php echo $filter === 'approved' ? 'active' : ''; ?>">
            Approved (<?php echo $stats['approved_count'] ?? 0; ?>)
        </a>
        <a href="user-request.php?filter=declined" class="<?php echo $filter === 'declined' ? 'active' : ''; ?>">
            Declined (<?php echo $stats['declined_count'] ?? 0; ?>)
        </a>
    </div>

    <section class="requests-list">
        <?php if ($result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="request-card <?php echo $row['request_status']; ?>">
                    <div class="request-header">
                        <div class="request-title"><?= htmlspecialchars($row['title']) ?></div>
                        <div class="request-meta">
                            <span class="status-badge badge-<?= htmlspecialchars($row['request_status']) ?>">
                                <?= ucfirst($row['request_status']) ?>
                            </span>
                            <span class="request-date">
                                Requested: <?= date("M d, Y H:i", strtotime($row['request_date'])) ?>
                            </span>
                            <?php if ($row['processed_date']): ?>
                                <span class="request-date">
                                    Processed: <?= date("M d, Y H:i", strtotime($row['processed_date'])) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="request-details">
                        <div><strong>Adviser:</strong> <?= htmlspecialchars($row['adviser_name'] ?? 'Unknown') ?></div>
                        <div><strong>Specialization:</strong> <?= htmlspecialchars($row['specialization']) ?></div>
                        <div><strong>Request ID:</strong> #<?= htmlspecialchars($row['request_id']) ?></div>
                    </div>
                    
                    <!-- Status Messages -->
                    <?php if ($row['request_status'] === 'pending'): ?>
                        <div class="status-message pending">
                            <span class="status-icon">⏳</span>
                            <span>Your request is being reviewed by the administrator. You will be notified once it's processed.</span>
                        </div>
                    <?php elseif ($row['request_status'] === 'approved'): ?>
                        <div class="status-message approved">
                            <span class="status-icon">✅</span>
                            <span>Your request has been approved! You can now access the full document.</span>
                        </div>
                    <?php elseif ($row['request_status'] === 'declined'): ?>
                        <div class="status-message declined">
                            <span class="status-icon">❌</span>
                            <span>Your request was declined. <?php echo !empty($row['admin_message']) ? 'Click the "View Response" button to see the reason.' : ''; ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <div class="request-actions">
                        <?php if ($row['request_status'] === 'approved'): ?>
                            <?php if (!empty($row['file_path'])): ?>
                                <a href="view.php?id=<?= $row['project_id'] ?>" class="view-action" target="_blank">
                                    View Full Document
                                </a>
                            <?php else: ?>
                                <span class="disabled-action" title="Document file path is missing">
                                    Document Unavailable
                                </span>
                            <?php endif; ?>
                        <?php elseif ($row['request_status'] === 'pending'): ?>
                            <span class="disabled-action" title="Your request is pending approval">
                                Awaiting Approval
                            </span>
                        <?php else: // declined ?>
                            <span class="disabled-action" title="Your request was declined">
                                Access Denied
                            </span>
                        <?php endif; ?>
                        
                        <!-- Always show abstract if available -->
                        <?php if (!empty($row['abstract_file'])): ?>
                            <a href="view.php?id=<?= $row['project_id'] ?>" class="view-action" target="_blank">
                                View Abstract
                            </a>
                        <?php endif; ?>
                        
                        <!-- Show message button for declined requests with admin message -->
                        <?php if ($row['request_status'] === 'declined' && !empty($row['admin_message'])): ?>
                            <button class="message-btn" 
                                    onclick="viewResponse(<?= htmlspecialchars(json_encode($row['user_reason'] ?? '')) ?>, <?= htmlspecialchars(json_encode($row['admin_message'] ?? '')) ?>)"
                                    title="View adviser's response">
                                View Response
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="no-requests">
                <?php if ($filter === 'all'): ?>
                    <h3>No Access Requests Yet</h3>
                    <p>You haven't made any access requests for documents.</p>
                    <p>Browse available projects and request access to view full documents.</p>
                <?php else: ?>
                    <h3>No <?= ucfirst($filter) ?> Requests</h3>
                    <p>You don't have any <?= $filter ?> access requests.</p>
                <?php endif; ?>
                <a href="dashboard.php" class="back-to-dashboard">Browse Projects</a>
            </div>
        <?php endif; ?>
    </section>
</div>

<!-- View Response Modal -->
<div id="viewResponseModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Request Response</h3>
            <button class="close-modal" onclick="closeResponseModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div id="userReasonDisplay" style="display: none;">
                <div class="message-display user-message">
                    <span class="message-label">Your Request Reason:</span>
                    <p id="userReasonText"></p>
                </div>
            </div>
            <div id="adminResponseDisplay" style="display: none;">
                <div class="message-display admin-message">
                    <span class="message-label">Admin's Response:</span>
                    <p id="adminResponseText"></p>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="modal-btn modal-btn-cancel" onclick="closeResponseModal()">Close</button>
        </div>
    </div>
</div>

<script>
// JavaScript for dropdown functionality
function toggleDropdown() {
    var dropdown = document.getElementById("dropdownMenu");
    if (dropdown.style.display === "none") {
        dropdown.style.display = "block";
    } else {
        dropdown.style.display = "none";
    }
}

// Close dropdown when clicking outside
document.addEventListener('click', function(event) {
    var dropdown = document.getElementById("dropdownMenu");
    var userIcon = document.querySelector('.user-icon');
    
    if (!userIcon.contains(event.target)) {
        dropdown.style.display = "none";
    }
});

// View response modal functions
function viewResponse(userReason, adminMessage) {
    const userDisplay = document.getElementById('userReasonDisplay');
    const adminDisplay = document.getElementById('adminResponseDisplay');
    const userText = document.getElementById('userReasonText');
    const adminText = document.getElementById('adminResponseText');
    
    // Show user's reason if exists
    if (userReason) {
        userText.textContent = userReason;
        userDisplay.style.display = 'block';
    } else {
        userDisplay.style.display = 'none';
    }
    
    // Show admin's response if exists
    if (adminMessage) {
        adminText.textContent = adminMessage;
        adminDisplay.style.display = 'block';
    } else {
        adminDisplay.style.display = 'none';
    }
    
    document.getElementById('viewResponseModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeResponseModal() {
    document.getElementById('viewResponseModal').style.display = 'none';
    document.body.style.overflow = 'auto';
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('viewResponseModal');
    if (event.target === modal) {
        closeResponseModal();
    }
}

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeResponseModal();
    }
});

// Auto-refresh page every 30 seconds if there are pending requests
<?php if (($stats['pending_count'] ?? 0) > 0): ?>
setTimeout(function() {
    if (document.visibilityState === 'visible') {
        window.location.reload();
    }
}, 30000); // 30 seconds
<?php endif; ?>
</script>

</body>
</html>

<?php 
$stmt->close();
$stats_stmt->close();
$conn->close(); 
?>