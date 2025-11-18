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

// Fetch counts for dashboard
$total_projects = $conn->query("SELECT COUNT(*) as count FROM capstone_projects WHERE status = 'approved'")->fetch_assoc()['count'];
$total_users = $conn->query("SELECT COUNT(*) as count FROM user_account")->fetch_assoc()['count'];
$pending_projects = $conn->query("SELECT COUNT(*) as count FROM capstone_projects WHERE status = 'pending'")->fetch_assoc()['count'];
$archived_projects = $conn->query("SELECT COUNT(*) as count FROM capstone_projects WHERE archived = 1")->fetch_assoc()['count'];
$total_advisers = $conn->query("SELECT COUNT(*) as count FROM adviser")->fetch_assoc()['count'];
$pending_requests = $conn->query("SELECT COUNT(*) as count FROM access_requests WHERE status = 'pending'")->fetch_assoc()['count'];
$approved_requests = $conn->query("SELECT COUNT(*) as count FROM access_requests WHERE status = 'approved'")->fetch_assoc()['count'];
$declined_requests = $conn->query("SELECT COUNT(*) as count FROM access_requests WHERE status = 'declined'")->fetch_assoc()['count'];

// Fetch capstone project counts by specialization
$cs_projects = $conn->query("SELECT COUNT(*) as count FROM capstone_projects WHERE specialization = 'Computer Security'")->fetch_assoc()['count'];
$other_specializations = $conn->query("SELECT COUNT(*) as count FROM capstone_projects WHERE specialization != 'Computer Security'")->fetch_assoc()['count'];
$total_capstone_projects = $conn->query("SELECT COUNT(*) as count FROM capstone_projects")->fetch_assoc()['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta http-equiv="Cache-Control" content="no-store" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="Pragma" content="no-cache" />
  <meta http-equiv="Expires" content="0" />
  <title>Dashboard Overview</title>
  <link rel="stylesheet" href="new-home.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>

  <style>
    /* 🔧 Chart size fix */
    .chart-container {
        display: flex;
        justify-content: center;
        align-items: center;
        padding: 20px;
    }

    .chart-wrapper {
        width: 400px;  /* adjust width */
        height: 400px; /* adjust height */
        position: relative;
    }

    @media (max-width: 768px) {
        .chart-wrapper {
            width: 300px;
            height: 300px;
        }
    }

    .chart-title {
        text-align: center;
        margin-bottom: 10px;
        font-weight: bold;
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
                <li><a href="admin-dashboard.php" class="active">Dashboard</a></li>
                <li><a href="admin-request.php">Permissions</a></li>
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

<main class="content-wrapper">
    <!-- Dashboard Summary -->
    <section id="dashboard" class="dashboard-summary">
      <h2 class="section-title">Dashboard Overview</h2>
      <div class="summary-cards">
        <a href="admin_home.php" style="text-decoration: none;">
          <div class="summary-card blue">
            <i class="fas fa-folder-open"></i>
            <div class="summary-info">
              <span>Total Projects</span>
              <h3><?= $total_projects ?></h3>
            </div>
          </div>
        </a>
        <a href="accounts.php" style="text-decoration: none;">
          <div class="summary-card green">
            <i class="fas fa-users"></i>
            <div class="summary-info">
              <span>Users</span>
              <h3><?= $total_users ?></h3>
            </div>
          </div>
        </a>
        <a href="capstone-archive.php" style="text-decoration: none;">
          <div class="summary-card yellow">
            <i class="fas fa-archive"></i>
            <div class="summary-info">
              <span>Archived Projects</span>
              <h3><?= $archived_projects ?></h3>
            </div>
          </div>
        </a>
        <a href="accounts.php" style="text-decoration: none;">
          <div class="summary-card purple">
            <i class="fas fa-chalkboard-teacher"></i>
            <div class="summary-info">
              <span>Advisers</span>
              <h3><?= $total_advisers ?></h3>
            </div>
          </div>
        </a>
      </div>
    </section>

    <!-- Charts Section -->
    <section class="chart-section">
      <h2 class="section-title">Analytics Overview</h2>
      <div class="chart-container">
        <div class="chart-wrapper">
          <div class="chart-title">Program Capstones by Specialization</div>
          <canvas id="requestChart"></canvas>
        </div>
      </div>
    </section>
</main>

<script>
// Program Capstones Status Pie Chart
const requestCtx = document.getElementById('requestChart').getContext('2d');
const requestChart = new Chart(requestCtx, {
  type: 'pie',
  data: {
    labels: ['Computer Security', 'Other Specializations'],
    datasets: [{
      label: 'Capstone Projects',
      data: [<?= $cs_projects ?>, <?= $other_specializations ?>],
      backgroundColor: [
        '#00bcd4',
        '#009688'
      ],
      borderColor: [
        '#008ba3',
        '#00695c'
      ],
      borderWidth: 2
    }]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: {
        position: 'bottom',
        labels: {
          padding: 20,
          font: {
            size: 12
          }
        }
      },
      tooltip: {
        callbacks: {
          label: function(context) {
            const label = context.label || '';
            const value = context.parsed;
            const total = context.dataset.data.reduce((a, b) => a + b, 0);
            const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
            return `${label}: ${value} (${percentage}%)`;
          }
        }
      }
    }
  }
});
</script>

</body>
</html>
