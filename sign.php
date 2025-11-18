<?php
session_start();
$servername = "localhost";
$username = "root";
$password = "";
$database = "au_database";

$conn = new mysqli($servername, $username, $password, $database);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$notification = "";
$school_number_value = $first_name_value = $last_name_value = $email_value = $specialization_value = "";
$user_type_value = isset($_POST['user_type']) ? $_POST['user_type'] : "student";

// Pre-fill form values if POST is set
$school_number_value = $_POST['school_number'] ?? "";
$first_name_value = $_POST['first_name'] ?? "";
$last_name_value = $_POST['last_name'] ?? "";
$email_value = $_POST['email'] ?? "";
$specialization_value = $_POST['specialization'] ?? "";

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $user_type = $_POST['user_type'];
    $school_number = trim($_POST['school_number']);
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $specialization = trim($_POST['specialization']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $repeat_password = $_POST['repeat-password'];
    $data_agree = isset($_POST['data-agree']);

    // Validation
    if (
        empty($school_number) || empty($first_name) || empty($last_name) ||
        empty($specialization) || empty($email) || empty($password) ||
        empty($repeat_password) || !$data_agree
    ) {
        $notification = "All fields are required and you must accept the data policy.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $notification = "Invalid email format.";
    } elseif ($user_type == "student" && !preg_match('/^\d{4}-\d{3,}$/', $school_number)) {
        $notification = "School number must be in the format YYYY-NNNNN (e.g., 2025-12345).";
    } elseif ($user_type == "adviser" && !preg_match('/^ADVISER-\d{5}$/', $school_number)) {
        $notification = "Adviser ID must be in the format ADVISER-NNNNN (e.g., ADVISER-12345).";
    } elseif (!preg_match('/^[A-Za-z]+$/', $first_name)) {
        $notification = "First name must contain letters only.";
    } elseif (!preg_match('/^[A-Za-z]+$/', $last_name)) {
        $notification = "Last name must contain letters only.";
    } elseif (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $notification = "Password must be at least 8 characters long and contain both letters and numbers.";
    } elseif ($password !== $repeat_password) {
        $notification = "Passwords do not match.";
    } else {
        if ($user_type == "student") {
            // Check if email already exists for student
            $check_email_stmt = $conn->prepare("SELECT email FROM user_account WHERE email = ?");
            $check_email_stmt->bind_param("s", $email);
            $check_email_stmt->execute();
            $check_email_stmt->store_result();

            // Check if school number already exists for student
            $check_school_number_stmt = $conn->prepare("SELECT school_number FROM user_account WHERE school_number = ?");
            $check_school_number_stmt->bind_param("s", $school_number);
            $check_school_number_stmt->execute();
            $check_school_number_stmt->store_result();

            if ($check_email_stmt->num_rows > 0) {
                $notification = "This email is already registered.";
            } elseif ($check_school_number_stmt->num_rows > 0) {
                $notification = "This school number is already registered.";
            } else {
                // Proceed with student registration
                $hashed_password = password_hash($password, PASSWORD_BCRYPT);

                $insert_stmt = $conn->prepare("INSERT INTO user_account (school_number, firstname, lastname, specialization, email, password) VALUES (?, ?, ?, ?, ?, ?)");
                $insert_stmt->bind_param("ssssss", $school_number, $first_name, $last_name, $specialization, $email, $hashed_password);

                if ($insert_stmt->execute()) {
                    $notification = "Registration successful! <a href='login.php'>Login here</a>";
                } else {
                    $notification = "Error during registration: " . $insert_stmt->error;
                }

                $insert_stmt->close();
            }

            $check_email_stmt->close();
            $check_school_number_stmt->close();
        } else {
            // Check if email already exists for adviser
            $check_email_stmt = $conn->prepare("SELECT email FROM adviser WHERE email = ?");
            $check_email_stmt->bind_param("s", $email);
            $check_email_stmt->execute();
            $check_email_stmt->store_result();

            // Check if school number/adviser ID already exists
            $check_school_number_stmt = $conn->prepare("SELECT school_number FROM adviser WHERE school_number = ?");
            $check_school_number_stmt->bind_param("s", $school_number);
            $check_school_number_stmt->execute();
            $check_school_number_stmt->store_result();

            if ($check_email_stmt->num_rows > 0) {
                $notification = "This email is already registered.";
            } elseif ($check_school_number_stmt->num_rows > 0) {
                $notification = "This adviser ID is already registered.";
            } else {
                // Proceed with adviser registration
                $hashed_password = password_hash($password, PASSWORD_BCRYPT);

                $insert_stmt = $conn->prepare("INSERT INTO adviser (school_number, firstname, lastname, specialization, email, password) VALUES (?, ?, ?, ?, ?, ?)");
                $insert_stmt->bind_param("ssssss", $school_number, $first_name, $last_name, $specialization, $email, $hashed_password);

                // Replace the success notification lines in sign.php with redirects

// For student registration success (around line 76):
if ($insert_stmt->execute()) {
    header("Location: successful.php");
    exit();
} else {
    $notification = "Error during registration: " . $insert_stmt->error;
}

// For adviser registration success (around line 108):
if ($insert_stmt->execute()) {
    header("Location: successful.php");
    exit();
} else {
    $notification = "Error during registration: " . $insert_stmt->error;
}

                $insert_stmt->close();
            }

            $check_email_stmt->close();
            $check_school_number_stmt->close();
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register</title>
    <link rel="stylesheet" href="sign.css">

    <script>
        function togglePasswordVisibility() {
            var passwordField = document.getElementById("password");
            var repeatPasswordField = document.getElementById("repeat-password");
            var passwordToggle = document.getElementById("password-toggle");

            if (passwordField.type === "password") {
                passwordField.type = "text";
                repeatPasswordField.type = "text";
                passwordToggle.innerHTML = "Hide Password";
            } else {
                passwordField.type = "password";
                repeatPasswordField.type = "password";
                passwordToggle.innerHTML = "Show Password";
            }
        }

        function updateSchoolNumberFormat() {
            const userType = document.querySelector('input[name="user_type"]:checked').value;
            const schoolNumberField = document.getElementById('school_number');
            const schoolNumberLabel = document.querySelector('label[for="school_number"]');
            
            if (userType === 'adviser') {
                schoolNumberField.placeholder = "ADVISER-12345";
                schoolNumberLabel.textContent = "Adviser ID";
            } else {
                schoolNumberField.placeholder = "2025-12345";
                schoolNumberLabel.textContent = "School Number";
            }
        }
    </script>
</head>
<body>
    <?php if (!empty($notification)) : ?>
    <div class="notification-box <?php echo (strpos($notification, 'successful') !== false) ? 'success' : ''; ?>" id="notification">
        <?php echo $notification; ?>
    </div>
    <script>
        document.getElementById('notification').style.display = 'block';
        setTimeout(() => { document.getElementById('notification').style.display = 'none'; }, 5000);
    </script>
    <?php endif; ?>

    <header>
        <div class="secondary-header">
            <a href="login.php">
                <img src="PEN-White.png" alt="Araullo University Logo" style="height: 78px; width: 248px;">
            </a>
        </div>
    </header>

    <div class="main-container">
        <div class="form-container">
            <h2>Create Account</h2>
            <form action="sign.php" method="POST">
                <div class="user-type-selector">
            
                    <div class="radio-group">
                        <input type="radio" id="student-type" name="user_type" value="student" <?php echo $user_type_value == 'student' ? 'checked' : ''; ?> onchange="updateSchoolNumberFormat()">
                        <label for="student-type">Student</label>
                        
                        <input type="radio" id="adviser-type" name="user_type" value="adviser" <?php echo $user_type_value == 'adviser' ? 'checked' : ''; ?> onchange="updateSchoolNumberFormat()">
                        <label for="adviser-type">Adviser</label>
                    </div>
                </div>

                <div class="form-group">
                    <label for="school_number">School Number</label>
                    <input type="text" id="school_number" name="school_number" required placeholder="2025-12345" value="<?php echo htmlspecialchars($school_number_value); ?>">
                </div>
                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input type="text" id="first_name" name="first_name" required value="<?php echo htmlspecialchars($first_name_value); ?>">
                </div>
                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input type="text" id="last_name" name="last_name" required value="<?php echo htmlspecialchars($last_name_value); ?>">
                </div>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($email_value); ?>">
                </div>
                <div class="form-group">
                    <label for="specialization">Specialization</label>
                    <select id="specialization" name="specialization" required>
                        <option value="" disabled selected>Select your specialization</option>
                        <option value="Business Informatics" <?php echo $specialization_value == 'Business Informatics' ? 'selected' : ''; ?>>Business Informatics</option>
                        <option value="System Development" <?php echo $specialization_value == 'System Development' ? 'selected' : ''; ?>>System Development</option>
                        <option value="Digital Arts Animation" <?php echo $specialization_value == 'Digital Arts Animation' ? 'selected' : ''; ?>>Digital Arts Animation</option>
                        <option value="Computer Security" <?php echo $specialization_value == 'Computer Security' ? 'selected' : ''; ?>>Computer Security</option>
                    </select>
                </div>
                <div class="form-group password-wrapper">
                    <label for="password">Password</label>
                    <div class="password-container">
                        <input type="password" id="password" name="password" required>
                        <span class="toggle-password" onclick="togglePassword('password', this)">👁️‍🗨️</span>
                    </div>
                </div>
                <div class="form-group password-wrapper">
                    <label for="repeat-password">Repeat Password</label>
                    <div class="password-container">
                        <input type="password" id="repeat-password" name="repeat-password" required>
                        <span class="toggle-password" onclick="togglePassword('repeat-password', this)">👁️‍🗨️</span>
                    </div>
                </div>

                <div class="checkbox-group">
                    <input type="checkbox" id="data-agree" name="data-agree" required>
                    <label for="data-agree">I acknowledge and consent to the data collection policy.</label>
                </div>

                <script>
                function togglePassword(fieldId, iconElement) {
                    const input = document.getElementById(fieldId);
                    if (input.type === "password") {
                        input.type = "text";
                        iconElement.textContent = "👁️‍🗨️"; 
                    } else {
                        input.type = "password";
                        iconElement.textContent = "👁️";
                    }
                }

                // Initialize the school number format on page load
                document.addEventListener('DOMContentLoaded', function() {
                    updateSchoolNumberFormat();
                });
                </script>

                <div class="form-actions">
                    <button type="submit" class="register-btn">Register</button>
                    <a href="login.php" class="login-link">Already have an account? Login</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>