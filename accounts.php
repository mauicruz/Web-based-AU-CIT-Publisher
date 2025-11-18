<?php
session_start();

// Check if user is logged in as admin
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Connect to database
$servername = "localhost";
$username = "root";
$password = "";
$database = "au_database";

$conn = new mysqli($servername, $username, $password, $database);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Function to fetch users based on role (student or adviser)
function fetchUsers($conn, $role, $search = '', $status = 'all') {
    $table = ($role === 'student') ? 'user_account' : 'adviser';
    $query = "SELECT * FROM $table WHERE 1=1";
    
    // Filter by status
    if ($status === 'active') {
        $query .= " AND (status = 'active' OR status IS NULL)";
    } elseif ($status === 'inactive') {
        $query .= " AND status = 'inactive'";
    }
    
    if (!empty($search)) {
        $search = $conn->real_escape_string($search);
        $query .= " AND (firstname LIKE '%$search%' OR lastname LIKE '%$search%' OR school_number LIKE '%$search%')";
    }
    
    return $conn->query($query);
}

$specializations = ['System Development', 'Business Informatics', 'Digital Arts Animation', 'Computer Security'];

// Get filter parameters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta http-equiv="Cache-Control" content="no-store" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="Pragma" content="no-cache" />
  <meta http-equiv="Expires" content="0" />
  <title>User Management</title>
  <link rel="stylesheet" href="new-home.css">
  <style>
    .status-badge {
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 11px;
        font-weight: bold;
        margin-left: 8px;
    }
    .status-active {
        background: #4CAF50;
        color: white;
    }
    .status-inactive {
        background: #f44336;
        color: white;
    }
    .btn-deactivate {
        background-color: #ff9800;
        color: white;
        padding: 6px 12px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        text-decoration: none;
        display: inline-block;
        font-size: 13px;
    }
    .btn-deactivate:hover {
        background-color: #e68900;
    }
    .btn-activate {
        background-color: #4CAF50;
        color: white;
        padding: 6px 12px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        text-decoration: none;
        display: inline-block;
        font-size: 13px;
    }
    .btn-activate:hover {
        background-color: #45a049;
    }
    .status-filter {
        margin-left: 10px;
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
                <li><a href="admin_home.php" >Projects</a></li>
                <li><a href="admin-dashboard.php">Dashboard</a></li>
                <li><a href="admin-request.php">Permissions</a></li>
                <li><a href="capstone-archive.php">Archived</a></li>
                <li><a href="Accounts.php" class="active">Accounts</a></li>
                <li><a href="admin-logs.php">Logs</a></li>
                <li><a href="admin-about.php">About</a></li>
            </ul>
            <div class="auth-links">
                <a href="logout.php">Log out</a>
            </div>
        </nav>
    </div>
</header>

<main class="content-wrapper">
    <section id="users-management">
        <h2 class="section-title">User Management</h2>
        
        <div class="user-filters">
            <form class="search-form" action="" method="GET">
                <input type="text" name="search" placeholder="Search by name or ID..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit"><i class="fas fa-search"></i></button>
            </form>
            
            <div class="filter-options">
                <select class="filter-select" name="specialization">
                    <option value="">All Specializations</option>
                    <?php foreach ($specializations as $spec): ?>
                        <option value="<?= htmlspecialchars($spec) ?>" <?= (isset($_GET['specialization']) && $_GET['specialization'] === $spec) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($spec) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <select class="filter-select status-filter" name="status" onchange="this.form.submit()">
                    <option value="all" <?= ($status_filter === 'all') ? 'selected' : '' ?>>All Status</option>
                    <option value="active" <?= ($status_filter === 'active') ? 'selected' : '' ?>>Active Only</option>
                    <option value="inactive" <?= ($status_filter === 'inactive') ? 'selected' : '' ?>>Inactive Only</option>
                </select>
            </div>
        </div>
        
        <div class="user-tabs">
            <div class="tab active" onclick="showTab('students')">Students</div>
            <div class="tab" onclick="showTab('advisers')">Advisers</div>
        </div>
        
        <!-- Students Section -->
        <div id="students" class="user-section">
            <div class="user-cards">
                <?php 
                $students = fetchUsers($conn, 'student', $search, $status_filter);
                
                if ($students->num_rows > 0): 
                ?>
                    <?php while ($user = $students->fetch_assoc()): 
                        $user_status = isset($user['status']) && $user['status'] === 'inactive' ? 'inactive' : 'active';
                    ?>
                    <div class="card user">
                        <h4>
                            <?= htmlspecialchars($user['firstname']) ?> <?= htmlspecialchars($user['lastname']) ?>
                            <span class="role-badge role-student">Student</span>
                            <span class="status-badge status-<?= $user_status ?>">
                                <?= ucfirst($user_status) ?>
                            </span>
                        </h4>
                        <div class="user-details">
                            <p><strong>School #:</strong> <?= htmlspecialchars($user['school_number']) ?></p>
                            <p><strong>Spec:</strong> <?= htmlspecialchars($user['specialization']) ?></p>
                            <p><strong>Email:</strong> <?= htmlspecialchars($user['email']) ?></p>
                        </div>
                        <div class="card-actions">
                            <?php if ($user_status === 'active'): ?>
                                <a href="toggle_user_status.php?id=<?= $user['school_id'] ?>&type=student&action=deactivate" 
                                   class="btn-deactivate" 
                                   onclick="return confirm('Are you sure you want to deactivate this user?');">
                                    Deactivate
                                </a>
                            <?php else: ?>
                                <a href="toggle_user_status.php?id=<?= $user['school_id'] ?>&type=student&action=activate" 
                                   class="btn-activate" 
                                   onclick="return confirm('Are you sure you want to activate this user?');">
                                    Activate
                                </a>
                            <?php endif; ?>
                            
                            
                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p class="no-results">No students found.</p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Advisers Section -->
        <div id="advisers" class="user-section" style="display: none;">
            <div class="user-cards">
                <?php 
                $advisers = fetchUsers($conn, 'adviser', $search, $status_filter);
                if ($advisers->num_rows > 0): 
                ?>
                    <?php while ($user = $advisers->fetch_assoc()): 
                        $user_status = isset($user['status']) && $user['status'] === 'inactive' ? 'inactive' : 'active';
                    ?>
                    <div class="card user">
                        <h4>
                            <?= htmlspecialchars($user['firstname']) ?> <?= htmlspecialchars($user['lastname']) ?>
                            <span class="role-badge role-adviser">Adviser</span>
                            <span class="status-badge status-<?= $user_status ?>">
                                <?= ucfirst($user_status) ?>
                            </span>
                        </h4>
                        <div class="user-details">
                            <p><strong>ID #:</strong> <?= htmlspecialchars($user['school_number']) ?></p>
                            <p><strong>Specialization:</strong> <?= htmlspecialchars($user['specialization']) ?></p>
                            <p><strong>Email:</strong> <?= htmlspecialchars($user['email']) ?></p>
                        </div>
                        <div class="card-actions">
                            <?php if ($user_status === 'active'): ?>
                                <a href="toggle_user_status.php?id=<?= $user['school_id'] ?>&type=adviser&action=deactivate" 
                                   class="btn-deactivate" 
                                   onclick="return confirm('Are you sure you want to deactivate this adviser?');">
                                    Deactivate
                                </a>
                            <?php else: ?>
                                <a href="toggle_user_status.php?id=<?= $user['school_id'] ?>&type=adviser&action=activate" 
                                   class="btn-activate" 
                                   onclick="return confirm('Are you sure you want to activate this adviser?');">
                                    Activate
                                </a>
                            <?php endif; ?>
                            
                           
                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p class="no-results">No advisers found.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Add User Modal -->
    <div id="addUserModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add New User</h3>
                <span class="close" onclick="closeModal()">&times;</span>
            </div>
            <form action="add_user.php" method="POST">
                <div class="form-group">
                    <label for="role">Role</label>
                    <select id="role" name="role" class="form-control" required onchange="toggleFields()">
                        <option value="student">Student</option>
                        <option value="adviser">Adviser</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="firstname">First Name</label>
                    <input type="text" id="firstname" name="firstname" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="lastname">Last Name</label>
                    <input type="text" id="lastname" name="lastname" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="school_number">School ID/Number</label>
                    <input type="text" id="school_number" name="school_number" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="specialization">Specialization</label>
                    <select id="specialization" name="specialization" class="form-control" required>
                        <?php foreach ($specializations as $spec): ?>
                            <option value="<?= htmlspecialchars($spec) ?>"><?= htmlspecialchars($spec) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control" required>
                </div>
                
                <button type="submit" class="btn-submit">Add User</button>
            </form>
        </div>
    </div>
</main>

<footer class="main-footer">
  <div class="footer-content">
    © 2025 CIT AU PUBLISHER | Developed by Yuto
  </div>
</footer>

<script>
    // Function to show/hide tabs
    function showTab(tabName) {
        // Hide all tab content
        document.querySelectorAll('.user-section').forEach(section => {
            section.style.display = 'none';
        });
        
        // Show the selected tab content
        document.getElementById(tabName).style.display = 'block';
        
        // Update active tab styling
        document.querySelectorAll('.tab').forEach(tab => {
            tab.classList.remove('active');
        });
        event.currentTarget.classList.add('active');
    }
    
    // Modal functions
    function openModal() {
        document.getElementById('addUserModal').style.display = 'block';
    }
    
    function closeModal() {
        document.getElementById('addUserModal').style.display = 'none';
    }
    
    // Close modal when clicking outside
    window.onclick = function(event) {
        if (event.target == document.getElementById('addUserModal')) {
            closeModal();
        }
    }
    
    // Toggle fields based on role selection
    function toggleFields() {
        const role = document.getElementById('role').value;
        
        if (role === 'student') {
            // Show student-specific fields if any
        } else if (role === 'adviser') {
            // Show adviser-specific fields if any
        }
    }
</script>
</body>
</html>