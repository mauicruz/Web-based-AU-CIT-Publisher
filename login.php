<?php
session_start();

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Prevent caching
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// Redirect if already logged in
if (isset($_SESSION['user_type'])) {
    if ($_SESSION['user_type'] == 'adviser') {
        header("Location: adviser-home.php");
    } elseif ($_SESSION['user_type'] == 'admin') {
        header("Location: admin_dashboard.php");
    } else {
        header("Location: home.php");
    }
    exit();
}

// Initialize variables
$email = "";
$error = "";

// Database configuration
$servername = "localhost";
$username = "root";  
$password = "";      
$database = "au_database";

try {
    $conn = new mysqli($servername, $username, $password, $database);
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $email = strtolower(trim($_POST['email']));
        $password = trim($_POST['password']);

        // Function to record login attempts
        function recordLogin($conn, $identifier, $userType) {
            $stmt = $conn->prepare("INSERT INTO logs (school_number, timestamp) VALUES (?, NOW())");
            $stmt->bind_param("s", $identifier);
            $stmt->execute();
            $stmt->close();
        }

        // Hardcoded Admin Login
        if (strtolower($email) === "admin@au.com" && $password === "admin123") {
            $_SESSION['user_type'] = 'admin';
            $_SESSION['username'] = 'Administrator';
            $_SESSION['is_admin'] = true;
            $_SESSION['firstname'] = 'Admin';
            $_SESSION['lastname'] = 'User';
            $_SESSION['role'] = 'admin';
            recordLogin($conn, 'ADMIN', 'admin');
            header("Location: admin_home.php");
            exit();
        }
        
        // Check adviser table
        $adviser_stmt = $conn->prepare("SELECT school_id, school_number, firstname, lastname, password, status FROM adviser WHERE email = ?");
        if (!$adviser_stmt) throw new Exception("Prepare failed: " . $conn->error);

        $adviser_stmt->bind_param("s", $email);
        if (!$adviser_stmt->execute()) throw new Exception("Execute failed: " . $adviser_stmt->error);

        $adviser_stmt->store_result();
        
        if ($adviser_stmt->num_rows > 0) {
            $adviser_stmt->bind_result($school_id, $school_number, $firstname, $lastname, $hashed_password, $account_status);
            $adviser_stmt->fetch();
            
            if (password_verify($password, $hashed_password)) {
                // Check if account is active
                if ($account_status === 'inactive') {
                    $error = "Your account has been deactivated. Please contact the administrator.";
                } else {
                    $_SESSION['school_id'] = $school_id;
                    $_SESSION['username'] = $email;
                    $_SESSION['user_type'] = 'adviser';
                    $_SESSION['role'] = 'adviser';
                    $_SESSION['school_number'] = $school_number;
                    $_SESSION['firstname'] = $firstname;
                    $_SESSION['lastname'] = $lastname;
                    $_SESSION['adviser_logged_in'] = true;
                    
                    recordLogin($conn, $school_number, 'adviser');
                    $email = "";
                    header("Location: adviser-home.php");
                    exit();
                }
            } else {
                $error = "Invalid email or password.";
            }
        } else {
            // Check student table
            $student_stmt = $conn->prepare("SELECT school_id, school_number, firstname, lastname, password, status FROM user_account WHERE email = ?");
            if (!$student_stmt) throw new Exception("Prepare failed: " . $conn->error);

            $student_stmt->bind_param("s", $email);
            if (!$student_stmt->execute()) throw new Exception("Execute failed: " . $student_stmt->error);

            $student_stmt->store_result();
            
            if ($student_stmt->num_rows > 0) {
                $student_stmt->bind_result($school_id, $school_number, $firstname, $lastname, $hashed_password, $account_status);
                $student_stmt->fetch();
                
                if (password_verify($password, $hashed_password)) {
                    // Check if account is active
                    if ($account_status === 'inactive') {
                        $error = "Your account has been deactivated. Please contact the administrator.";
                    } else {
                        $_SESSION['school_id'] = $school_id;
                        $_SESSION['username'] = $email;
                        $_SESSION['user_type'] = 'student';
                        $_SESSION['role'] = 'student';
                        $_SESSION['school_number'] = $school_number;
                        $_SESSION['firstname'] = $firstname;
                        $_SESSION['lastname'] = $lastname;
                        
                        recordLogin($conn, $school_number, 'student');
                        $email = "";
                        header("Location: home.php");
                        exit();
                    }
                } else {
                    $error = "Invalid email or password.";
                }
            } else {
                $error = "Invalid email or password.";
            }
            
            $student_stmt->close();
        }
        
        $adviser_stmt->close();
    }
} catch (Exception $e) {
    $error = "Database error: " . $e->getMessage();
} finally {
    if (isset($conn)) $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-store" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Araullo University</title>
    <link rel="stylesheet" href="login.css">
    
</head>
<body>
    <div class="container">
        <div class="login-box">
            <h2>Login</h2>
            <?php if (!empty($error)) echo "<p class='error'>$error</p>"; ?>
            <form action="login.php" method="POST" autocomplete="off">
                <div class="email-wrapper">
                    <input type="email" id="email" name="email" placeholder="Email" value="<?= htmlspecialchars($email) ?>" required>
                </div>
                <div class="password-wrapper">
                    <input type="password" id="password" placeholder="Password" name="password" required>
                    <span id="togglePassword" class="toggle-eye">👁️‍🗨️</span>
                </div>

                <button type="submit">Login</button>
            </form>
            <p><a href="forgot-password.php"><b>Forgot Password?</b></a></p>
            <p>Don't have an account? <a href="sign.php"><b>Sign up Here</b></a></p>
        </div>
    </div>

    <script>
        const passwordInput = document.getElementById("password");
        const togglePassword = document.getElementById("togglePassword");

        togglePassword.addEventListener("click", function () {
            const type = passwordInput.getAttribute("type") === "password" ? "text" : "password";
            passwordInput.setAttribute("type", type);
            this.textContent = type === "password" ? "👁️‍🗨️" : "👁️";
        });
    </script>
</body>
</html>