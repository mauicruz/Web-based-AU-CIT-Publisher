<?php
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Prevent page caching after logout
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

// Handle request approval/decline with reason
if (isset($_POST['action']) && isset($_POST['request_id'])) {
    $request_id = intval($_POST['request_id']);
    $action = $_POST['action'];
    $admin_message = isset($_POST['admin_message']) ? trim($_POST['admin_message']) : '';
    
    if ($action === 'approve' || $action === 'decline') {
        // For decline action, require a message
        if ($action === 'decline' && empty($admin_message)) {
            $error_message = "Please provide a reason for declining the request.";
        } else {
            $update_sql = "UPDATE access_requests SET status = ?, processed_date = NOW(), admin_message = ? WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $status = ($action === 'approve') ? 'approved' : 'declined';
            $update_stmt->bind_param("ssi", $status, $admin_message, $request_id);
            
            if ($update_stmt->execute()) {
                if ($update_stmt->affected_rows > 0) {
                    $success_message = "Request has been " . $status . " successfully!";
                    
                    // Optional: Log the admin action
                    $log_sql = "INSERT INTO admin_action_logs (admin_username, action_type, target_id, action_details, timestamp) 
                               VALUES (?, 'access_request', ?, ?, NOW())";
                    $log_stmt = $conn->prepare($log_sql);
                    if ($log_stmt) {
                        $action_details = ucfirst($status) . " access request ID: " . $request_id;
                        $log_stmt->bind_param("sis", $_SESSION['username'], $request_id, $action_details);
                        $log_stmt->execute();
                        $log_stmt->close();
                    }
                } else {
                    $error_message = "No request found with the given ID or request already processed.";
                }
            } else {
                $error_message = "Error updating request: " . $conn->error;
            }
            $update_stmt->close();
        }
    } else {
        $error_message = "Invalid action specified.";
    }
}

// Add admin_message column if it doesn't exist
$alter_table = "ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS admin_message TEXT DEFAULT NULL";
$conn->query($alter_table);

// Add user_reason column if it doesn't exist
$alter_table2 = "ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS user_reason TEXT DEFAULT NULL";
$conn->query($alter_table2);

// Create admin action logs table if it doesn't exist
$create_admin_logs = "
CREATE TABLE IF NOT EXISTS `admin_action_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_username` varchar(100) NOT NULL,
  `action_type` varchar(50) NOT NULL,
  `target_id` int(11) DEFAULT NULL,
  `action_details` text DEFAULT NULL,
  `timestamp` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `admin_username` (`admin_username`),
  KEY `timestamp` (`timestamp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";
$conn->query($create_admin_logs);

// Filter for requests
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'pending';

// Validate filter value
if (!in_array($filter, ['pending', 'approved', 'declined'])) {
    $filter = 'pending';
}

// Get access requests based on filter with user details
$sql = "SELECT ar.id as request_id, ar.student_id, ar.request_date, ar.status, ar.processed_date, ar.user_reason, ar.admin_message,
               cp.id as project_id, cp.title, cp.authors, cp.specialization,
               ua.school_id, ua.school_number, ua.email as username, ua.firstname, ua.lastname, ua.email,
               adv.firstname as adviser_firstname, adv.lastname as adviser_lastname
        FROM access_requests ar
        JOIN capstone_projects cp ON ar.project_id = cp.id
        LEFT JOIN user_account ua ON ar.student_id = ua.email
        LEFT JOIN adviser adv ON cp.school_id = adv.school_id
        WHERE ar.status = ?
        ORDER BY ar.request_date DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $filter);
$stmt->execute();
$result = $stmt->get_result();

if (!$result) {
    die("Error fetching data: " . $conn->error);
}

// Get request statistics
$stats_sql = "SELECT 
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
                SUM(CASE WHEN status = 'declined' THEN 1 ELSE 0 END) as declined_count,
                COUNT(*) as total_count
              FROM access_requests";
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
<title>Admin - Access Requests</title>
<link rel="stylesheet" href="dashboard.css">
<style>
    .main-container {
        flex-direction: column;
        max-width: 1200px;
        margin: 0 auto;
        padding: 20px;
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
    
    .request-date {
        color: #666;
        font-size: 14px;
    }
    
    .status-badge {
        display: inline-block;
        padding: 4px 12px;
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
    
    .request-details {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 15px;
        margin-bottom: 20px;
        padding: 15px;
        background-color: #f8f9fa;
        border-radius: 5px;
    }
    
    .detail-item {
        display: flex;
        flex-direction: column;
    }
    
    .detail-label {
        font-weight: bold;
        color: #495057;
        font-size: 14px;
        margin-bottom: 3px;
    }
    
    .detail-value {
        color: #212529;
        font-size: 15px;
    }
    
    .request-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        align-items: center;
    }
    
    .btn {
        padding: 8px 16px;
        border-radius: 5px;
        border: none;
        font-weight: bold;
        cursor: pointer;
        text-decoration: none;
        font-size: 14px;
        transition: background-color 0.2s;
    }
    
    .approve-btn {
        background-color: #28a745;
        color: white;
    }
    
    .approve-btn:hover {
        background-color: #218838;
    }
    
    .decline-btn {
        background-color: #dc3545;
        color: white;
    }
    
    .decline-btn:hover {
        background-color: #c82333;
    }
    
    .view-btn {
        background-color: #007bff;
        color: white;
    }
    
    .view-btn:hover {
        background-color: #0056b3;
    }

    .message-btn {
        background-color: #17a2b8;
        color: white;
        padding: 8px 16px;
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
        background-color: #138496;
        transform: translateY(-1px);
        box-shadow: 0 2px 5px rgba(23, 162, 184, 0.3);
    }

    .message-btn.has-message {
        background-color: #17a2b8;
    }

    .message-btn.has-message:hover {
        background-color: #138496;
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
    
    .alert {
        padding: 12px 16px;
        margin-bottom: 20px;
        border-radius: 5px;
        border: 1px solid transparent;
    }
    
    .alert-success {
        background-color: #d4edda;
        color: #155724;
        border-color: #c3e6cb;
    }
    
    .alert-danger {
        background-color: #f8d7da;
        color: #721c24;
        border-color: #f5c6cb;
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
        color: #007bff;
    }
    
    .stat-label {
        color: #6c757d;
        font-size: 14px;
        margin-top: 5px;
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

    .form-group {
        margin-bottom: 20px;
    }

    .form-group label {
        display: block;
        margin-bottom: 8px;
        font-weight: 600;
        color: #495057;
    }

    .form-group textarea {
        width: 100%;
        padding: 12px;
        border: 2px solid #ced4da;
        border-radius: 6px;
        font-size: 14px;
        font-family: inherit;
        resize: vertical;
        min-height: 100px;
        transition: border-color 0.3s;
    }

    .form-group textarea:focus {
        outline: none;
        border-color: #007bff;
        box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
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

    .modal-btn-submit {
        background-color: #dc3545;
        color: white;
    }

    .modal-btn-submit:hover {
        background-color: #c82333;
        transform: translateY(-1px);
        box-shadow: 0 4px 8px rgba(220, 53, 69, 0.3);
    }

    .message-display {
        background-color: #f8f9fa;
        padding: 15px;
        border-radius: 6px;
        border-left: 4px solid #17a2b8;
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
        <a href="admin-dashboard.php">
            <img src="au-logo.png" alt="Logo" style="height: 48px;">
        </a>
    </div>

    <div class="secondary-header">
        <nav class="navbar">
            <ul class="nav-links">
                <li><a href="admin_home.php">Projects</a></li>
                <li><a href="admin-dashboard.php">Dashboard</a></li>
                <li><a href="admin-request.php" class="active">Permissions</a></li>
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

<!-- Main Content -->
<div class="main-container">
    <h1>Access Requests Management</h1>
    
    <?php if (isset($success_message)): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success_message); ?></div>
    <?php endif; ?>
    
    <?php if (isset($error_message)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
    <?php endif; ?>
    
    <div class="stats-summary">
        <div class="stat-card">
            <div class="stat-number"><?php echo $stats['pending_count'] ?? 0; ?></div>
            <div class="stat-label">Pending Requests</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo $stats['approved_count'] ?? 0; ?></div>
            <div class="stat-label">Approved Requests</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo $stats['declined_count'] ?? 0; ?></div>
            <div class="stat-label">Declined Requests</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo $stats['total_count'] ?? 0; ?></div>
            <div class="stat-label">Total Requests</div>
        </div>
    </div>
    
    <div class="filter-tabs">
        <a href="admin-request.php?filter=pending" class="<?php echo $filter === 'pending' ? 'active' : ''; ?>">
            Pending Requests (<?php echo $stats['pending_count'] ?? 0; ?>)
        </a>
        <a href="admin-request.php?filter=approved" class="<?php echo $filter === 'approved' ? 'active' : ''; ?>">
            Approved Requests (<?php echo $stats['approved_count'] ?? 0; ?>)
        </a>
        <a href="admin-request.php?filter=declined" class="<?php echo $filter === 'declined' ? 'active' : ''; ?>">
            Declined Requests (<?php echo $stats['declined_count'] ?? 0; ?>)
        </a>
    </div>
    
    <section class="requests-list">
        <h2><?= ucfirst($filter) ?> Access Requests</h2>
        
        <?php if ($result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="request-card <?php echo $row['status']; ?>">
                    <div class="request-header">
                        <div class="request-title"><?= htmlspecialchars($row['title']) ?></div>
                        <div class="request-meta">
                            <span class="status-badge badge-<?= $row['status'] ?>">
                                <?= ucfirst($row['status']) ?>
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
                        <div class="detail-item">
                            <div class="detail-label">Student ID</div>
                            <div class="detail-value"><?= htmlspecialchars($row['school_number'] ?? 'N/A') ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Student Name</div>
                            <div class="detail-value">
                                <?php 
                                $student_name = trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? ''));
                                echo htmlspecialchars($student_name ?: 'N/A');
                                ?>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Username</div>
                            <div class="detail-value"><?= htmlspecialchars($row['username'] ?? $row['student_id']) ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Project Authors</div>
                            <div class="detail-value"><?= htmlspecialchars($row['authors']) ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Adviser</div>
                            <div class="detail-value">
                                <?php 
                                $adviser_name = trim(($row['adviser_firstname'] ?? '') . ' ' . ($row['adviser_lastname'] ?? ''));
                                echo htmlspecialchars($adviser_name ?: 'N/A');
                                ?>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Project Specialization</div>
                            <div class="detail-value"><?= htmlspecialchars($row['specialization']) ?></div>
                        </div>
                    </div>
                    
                    <div class="request-actions">
                        <a href="admin-view.php?id=<?= $row['project_id'] ?>&request_id=<?= $row['request_id'] ?>" 
                           class="btn view-btn">View Document</a>
                        
                        <?php if (!empty($row['user_reason']) || !empty($row['admin_message'])): ?>
                            <button class="message-btn has-message" 
                                    onclick="viewMessages(<?= htmlspecialchars(json_encode($row['user_reason'] ?? '')) ?>, <?= htmlspecialchars(json_encode($row['admin_message'] ?? '')) ?>)"
                                    title="View messages">
                                Messages
                            </button>
                        <?php endif; ?>
                        
                        <?php if ($filter === 'pending'): ?>
                            <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?filter=' . $filter; ?>" 
                                  style="display: inline;">
                                <input type="hidden" name="request_id" value="<?= $row['request_id'] ?>">
                                <button type="submit" name="action" value="approve" class="btn approve-btn">
                                    Approve Access
                                </button>
                            </form>

                            <button type="button" class="btn decline-btn" 
                                    onclick="openDeclineModal(<?= $row['request_id'] ?>)">
                                Decline Access
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p class="no-requests">
                No <?= $filter ?> access requests found.
                <?php if ($filter === 'pending'): ?>
                    <br>New requests will appear here when students request access to documents.
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </section>
</div>

<!-- Decline Modal -->
<div id="declineModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Decline Access Request</h3>
            <button class="close-modal" onclick="closeDeclineModal()">&times;</button>
        </div>
        <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?filter=' . $filter; ?>">
            <div class="modal-body">
                <div class="form-group">
                    <label for="admin_message">Reason for Declining <span style="color: red;">*</span></label>
                    <textarea id="admin_message" name="admin_message" required 
                              placeholder="Please provide a clear reason for declining this request..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="modal-btn modal-btn-cancel" onclick="closeDeclineModal()">Cancel</button>
                <input type="hidden" name="request_id" id="decline_request_id">
                <button type="submit" name="action" value="decline" class="modal-btn modal-btn-submit">
                    Decline Request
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
            <div id="userMessageDisplay" style="display: none;">
                <div class="message-display user-message">
                    <span class="message-label">Student's Reason:</span>
                    <p id="userMessageText"></p>
                </div>
            </div>
            <div id="adminMessageDisplay" style="display: none;">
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
function openDeclineModal(requestId) {
    document.getElementById('decline_request_id').value = requestId;
    document.getElementById('declineModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeDeclineModal() {
    document.getElementById('declineModal').style.display = 'none';
    document.getElementById('admin_message').value = '';
    document.body.style.overflow = 'auto';
}

function viewMessages(userReason, adminMessage) {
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
window.onclick = function(event) {
    const declineModal = document.getElementById('declineModal');
    const viewModal = document.getElementById('viewMessagesModal');
    
    if (event.target === declineModal) {
        closeDeclineModal();
    }
    if (event.target === viewModal) {
        closeViewMessagesModal();
    }
}

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeDeclineModal();
        closeViewMessagesModal();
    }
});
</script>

</body>
</html>

<?php 
$stmt->close();
$conn->close(); 
?>