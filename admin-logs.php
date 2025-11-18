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

// Initialize search parameters
$search = "";
$search_query = "";

// Process search
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = $_GET['search'];
    $search_query = " WHERE school_number LIKE '%$search%'";
}

// Get total records for pagination
$total_query = "SELECT COUNT(*) as total FROM logs" . $search_query;
$total_result = $conn->query($total_query);
$total_records = $total_result->fetch_assoc()['total'];

// Pagination
$records_per_page = 15;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $records_per_page;
$total_pages = ceil($total_records / $records_per_page);

// Fetch logs with pagination
$query = "SELECT * FROM logs" . $search_query . " ORDER BY timestamp DESC LIMIT $offset, $records_per_page";
$logs = $conn->query($query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta http-equiv="Cache-Control" content="no-store" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="Pragma" content="no-cache" />
  <meta http-equiv="Expires" content="0" />
  <title>Login Logs - Admin Dashboard</title>
  <link rel="stylesheet" href="admin-logs.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
  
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
                <li><a href="Accounts.php">Accounts</a></li>
                <li><a href="admin-logs.php" class="active">Logs</a></li>
                <li><a href="admin-about.php" >About</a></li>
            </ul>
            <div class="auth-links">
                <a href="logout.php">Log out</a>
            </div>
        </nav>
    </div>
</header>

<main class="content-wrapper">
    <section id="logs" class="logs-section">
      <h2 class="section-title">Login Logs</h2>
      
      <!-- Search Bar -->
      <div class="search-container">
        <form action="" method="GET" class="search-form">
          <div class="search-input-container">
            <input type="text" name="search" placeholder="Search by School Number..." value="<?= htmlspecialchars($search) ?>">
            <button type="submit" class="search-btn"><i class="fas fa-search"></i></button>
          </div>
          <?php if(!empty($search)): ?>
            <a href="admin-logs.php" class="clear-search">Clear Search</a>
          <?php endif; ?>
        </form>
      </div>
      
      <!-- Logs Table -->
      <div class="table-container">
        <table class="logs-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>School Number</th>
              <th>User Type</th>
              <th>Login Time</th>
              <th>Date</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($logs->num_rows > 0): ?>
              <?php while ($log = $logs->fetch_assoc()): ?>
                <tr class="<?php 
                    if ($log['school_number'] === 'ADMIN') {
                        echo 'admin-row';
                    } elseif ($log['school_number'] === 'ADVISER') {
                        echo 'adviser-row';
                    } else {
                        echo 'student-row';
                    }
                ?>">
                  <td><?= htmlspecialchars($log['id']) ?></td>
                  <td><?= htmlspecialchars($log['school_number']) ?></td>
                  <td><?php 
                      if ($log['school_number'] === 'ADMIN') {
                          echo 'Administrator';
                      } elseif ($log['school_number'] === 'ADVISER') {
                          echo 'Adviser';
                      } else {
                          echo 'Student';
                      }
                  ?></td>
                  <td><?= date('h:i:s A', strtotime($log['timestamp'])) ?></td>
                  <td><?= date('M d, Y', strtotime($log['timestamp'])) ?></td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr>
                <td colspan="5" class="no-results">No logs found</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      
      <!-- Pagination -->
      <?php if($total_pages > 1): ?>
      <div class="pagination">
        <?php if($current_page > 1): ?>
          <a href="?page=<?= $current_page - 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="pagination-arrow">
            <i class="fas fa-chevron-left"></i> Previous
          </a>
        <?php endif; ?>
        
        <div class="page-numbers">
          <?php for($i = max(1, $current_page - 2); $i <= min($current_page + 2, $total_pages); $i++): ?>
            <a href="?page=<?= $i ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" 
              class="page-number <?= $i == $current_page ? 'active' : '' ?>">
              <?= $i ?>
            </a>
          <?php endfor; ?>
        </div>
        
        <?php if($current_page < $total_pages): ?>
          <a href="?page=<?= $current_page + 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="pagination-arrow">
            Next <i class="fas fa-chevron-right"></i>
          </a>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </section>
</main>

<footer class="main-footer">
  <div class="footer-content">
    © 2025 CIT AU PUBLISHER | Developed by Yuto
  </div>
</footer>

</body>
</html>