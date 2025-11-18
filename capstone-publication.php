<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Configure for 500MB uploads (more realistic for most servers)
ini_set('upload_max_filesize', '500M');
ini_set('post_max_size', '500M');
ini_set('max_execution_time', 600); // 10 minutes
ini_set('max_input_time', 600); // 10 minutes
ini_set('memory_limit', '1G');

session_start();

// 🔐 Access Control
if (!isset($_SESSION['school_number']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'adviser') {
    header('Location: capstone-publication.php');
    exit;
}

// Database connection
$baseDir = 'C:/xampp/htdocs/au-php';

$dbConfig = [
    'host' => 'localhost',
    'dbname' => 'au_database',
    'username' => 'root',
    'password' => ''
];

try {
    $conn = new mysqli(
        $dbConfig['host'],
        $dbConfig['username'],
        $dbConfig['password'],
        $dbConfig['dbname']
    );

    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }

    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    die("DB error: " . $e->getMessage());
}

$adviser_fullname = '';
$adviser_name = '';
$adviser_lastname = '';
$school_id = null;
if (isset($_SESSION['school_number'])) {
    $adviser_school_number = $_SESSION['school_number'];
    $stmt = $conn->prepare("SELECT school_id, firstname, lastname FROM adviser WHERE school_number = ?");
    $stmt->bind_param("s", $adviser_school_number);
    $stmt->execute();
    $stmt->bind_result($school_id, $firstname, $lastname);
    if ($stmt->fetch()) {
        $adviser_name = $firstname;
        $adviser_lastname = $lastname;
        $adviser_fullname = trim($firstname . ' ' . $lastname);
    }
    $stmt->close();
}

// Helper function to format bytes
function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

// File upload helper
function secureFileUpload($file, $allowed_extensions, $max_size, $upload_dir) {
    $result = ['success' => false, 'message' => '', 'file_name' => '', 'file_path' => ''];
    
    // Check if file was uploaded
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE => "File exceeds upload_max_filesize directive in php.ini",
            UPLOAD_ERR_FORM_SIZE => "File exceeds MAX_FILE_SIZE directive in HTML form",
            UPLOAD_ERR_PARTIAL => "File was only partially uploaded",
            UPLOAD_ERR_NO_FILE => "No file was uploaded",
            UPLOAD_ERR_NO_TMP_DIR => "Missing temporary folder",
            UPLOAD_ERR_CANT_WRITE => "Failed to write file to disk",
            UPLOAD_ERR_EXTENSION => "File upload stopped by extension"
        ];
        
        $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        $result['message'] = $errorMessages[$errorCode] ?? "Unknown upload error";
        return $result;
    }

    if ($file['size'] > $max_size) {
        $result['message'] = "File too large. Maximum size allowed: " . formatBytes($max_size);
        return $result;
    }

    $file_name = $file['name'];
    $file_tmp = $file['tmp_name'];
    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

    if (!in_array($file_ext, $allowed_extensions)) {
        $result['message'] = "Invalid file type. Allowed types: " . implode(', ', $allowed_extensions);
        return $result;
    }

    // Enhanced MIME type checking with more comprehensive list
    $mime_map = [
        'pdf' => [
            'application/pdf', 
            'application/x-pdf'
        ],
        'doc' => [
            'application/msword', 
            'application/vnd.ms-office',
            'application/octet-stream'  // Sometimes .doc files are detected as octet-stream
        ],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',  // .docx files are essentially zip files
            'application/octet-stream'  // Fallback for problematic uploads
        ],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'mp4' => [
            'video/mp4', 
            'video/mpeg4',
            'application/octet-stream'  // Sometimes video files are detected as octet-stream
        ]
    ];
    
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $file_mime = $finfo->file($file_tmp);
    
    $expected_mimes = $mime_map[$file_ext] ?? [];
    
    // Simple validation for Office documents when MIME type is octet-stream
    if (in_array($file_ext, ['doc', 'docx']) && $file_mime === 'application/octet-stream') {
        // Basic file header validation for Office documents
        $file_handle = fopen($file_tmp, 'rb');
        if ($file_handle) {
            $header = fread($file_handle, 8);
            fclose($file_handle);
            
            // Check for basic Office document signatures
            $valid_office_file = false;
            
            if ($file_ext === 'docx') {
                // DOCX files start with ZIP signature (PK)
                if (substr($header, 0, 2) === 'PK') {
                    $valid_office_file = true;
                }
            } elseif ($file_ext === 'doc') {
                // DOC files have various possible headers, be more lenient
                $valid_office_file = true; // Accept any DOC with octet-stream
            }
            
            if (!$valid_office_file) {
                $result['message'] = "Invalid " . strtoupper($file_ext) . " file. The file appears to be corrupted or not a valid Word document.";
                return $result;
            }
        }
    }
    
    if (empty($expected_mimes) || !in_array($file_mime, $expected_mimes)) {
        $result['message'] = "MIME type mismatch. File has MIME type: $file_mime, but expected: " . 
                            implode(' or ', $expected_mimes) . ". Please ensure your file is a valid " . strtoupper($file_ext) . " document.";
        return $result;
    }

    $new_filename = bin2hex(random_bytes(8)) . '_' . time() . '.' . $file_ext;
    $upload_path = $upload_dir . $new_filename;

    if (!move_uploaded_file($file_tmp, $upload_path)) {
        $result['message'] = "Failed to move uploaded file.";
        return $result;
    }

    chmod($upload_path, 0644);
    return ['success' => true, 'message' => "Uploaded successfully.", 'file_name' => $new_filename, 'file_path' => $upload_path];
}

function validateDate($date, $format = 'Y-m-d') {
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

// Upload handler
$message = '';
$messageType = '';
$success = false;

// Check if POST data exceeds server limits
if (empty($_POST) && empty($_FILES) && isset($_SERVER['CONTENT_LENGTH']) && $_SERVER['CONTENT_LENGTH'] > 0) {
    $displayMaxSize = ini_get('post_max_size');
    $message = "File too large. The uploaded file exceeds the server limit of {$displayMaxSize}. Please check the server configuration.";
    $messageType = "error";
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && empty($message)) {
    $required = ['title', 'authors', 'specialization', 'date_published'];
    $missing = array_filter($required, fn($f) => empty($_POST[$f]));

    if ($missing) {
        $message = "Missing fields: " . implode(', ', $missing);
        $messageType = "error";
    } elseif (!$school_id) {
        $message = "Couldn't retrieve adviser information.";
        $messageType = "error";
    } else {
        $title = trim($_POST['title']);
        $authors = trim($_POST['authors']);
        $specialization = trim($_POST['specialization']);
        $date_submitted = date("Y-m-d H:i:s");
        $date_published = trim($_POST['date_published']);
        $description = trim($_POST['description'] ?? '');

        if (!validateDate($date_published)) {
            $message = "Invalid date.";
            $messageType = "error";
        } elseif (new DateTime($date_published) > new DateTime()) {
            $message = "Future dates not allowed.";
            $messageType = "error";
        } else {
            $upload_dir = $baseDir . '/secure_uploads/';
            if (!file_exists($upload_dir) && !mkdir($upload_dir, 0755, true)) {
                $message = "Upload dir error.";
                $messageType = "error";
            } else {
                // Dynamic file type handling based on specialization
                if ($specialization === 'Digital Arts Animation') {
                    $allowed_docs = ['pdf', 'doc', 'docx', 'mp4'];
                    $max_doc = 500 * 1024 * 1024; // 500MB for videos (more realistic for testing)
                } else {
                    $allowed_docs = ['pdf', 'doc', 'docx'];
                    $max_doc = 5 * 1024 * 1024; // 5MB for documents
                }
                
                $allowed_imgs = ['jpg', 'jpeg', 'png'];
                $max_img = 2 * 1024 * 1024;

                if (empty($_FILES['capstone_file']['name'])) {
                    $message = "Capstone document is required.";
                    $messageType = "error";
                } else {
                    $capstone_doc = secureFileUpload($_FILES['capstone_file'], $allowed_docs, $max_doc, $upload_dir);
                    if (!$capstone_doc['success']) {
                        $message = "Capstone Document: " . $capstone_doc['message'];
                        $messageType = "error";
                    } else {
                        $abstract = null;
                        $abstract_upload = null;

                        if (!empty($_FILES['abstract_file']['name'])) {
                            $abstract_upload = secureFileUpload($_FILES['abstract_file'], $allowed_docs, $max_doc, $upload_dir);
                            if (!$abstract_upload['success']) {
                                @unlink($capstone_doc['file_path']);
                                $message = "Abstract: " . $abstract_upload['message'];
                                $messageType = "error";
                            } else {
                                $abstract = $abstract_upload['file_name'];
                            }
                        }

                        if (empty($message)) {
                            if (empty($_FILES['cover_image']['name'])) {
                                @unlink($capstone_doc['file_path']);
                                if ($abstract) @unlink($abstract_upload['file_path']);
                                $message = "Cover image required.";
                                $messageType = "error";
                            } else {
                                $img = secureFileUpload($_FILES['cover_image'], $allowed_imgs, $max_img, $upload_dir);
                                if (!$img['success']) {
                                    @unlink($capstone_doc['file_path']);
                                    if ($abstract) @unlink($abstract_upload['file_path']);
                                    $message = "Image: " . $img['message'];
                                    $messageType = "error";
                                } else {
                                    $conn->begin_transaction();
                                    try {
                                        // Set status to 'approved'
                                        if ($abstract) {
                                            $stmt = $conn->prepare("INSERT INTO capstone_projects 
                                                (title, description, specialization, authors, file_path, abstract_file, cover_image, 
                                                date_submitted, date_published, school_id, archived, status) 
                                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'approved')");
                                            $stmt->bind_param("sssssssssi",
                                                $title, $description, $specialization, $authors,
                                                $capstone_doc['file_name'], $abstract, $img['file_name'],
                                                $date_submitted, $date_published, $school_id);
                                        } else {
                                            $stmt = $conn->prepare("INSERT INTO capstone_projects 
                                                (title, description, specialization, authors, file_path, cover_image, 
                                                date_submitted, date_published, school_id, archived, status) 
                                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'approved')");
                                            $stmt->bind_param("ssssssssi",
                                                $title, $description, $specialization, $authors,
                                                $capstone_doc['file_name'], $img['file_name'],
                                                $date_submitted, $date_published, $school_id);
                                        }

                                        if (!$stmt->execute()) {
                                            throw new Exception($stmt->error);
                                        }

                                        $conn->commit();
                                        $stmt->close();

                                        // Set success message instead of redirecting
                                        $message = "Capstone project published successfully!";
                                        $messageType = "success";
                                        $success = true;

                                    } catch (Exception $e) {
                                        $conn->rollback();
                                        @unlink($capstone_doc['file_path']);
                                        if ($abstract) @unlink($abstract_upload['file_path']);
                                        @unlink($img['file_path']);
                                        $message = "DB Error: " . $e->getMessage();
                                        $messageType = "error";
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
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
    <title>Submit Student Capstone - Adviser Portal</title>
    <link rel="stylesheet" href="capstone-publication.css">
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
    </script>
</head>
<body>
    <!-- Header -->
    <header>
        <div class="top-header">
            <a href="adviser-home.php">
                <img src="au-logo.png" alt="Logo" style="height: 48px;">
            </a>
        </div>
        <div class="secondary-header">
            <nav class="navbar">
                <ul class="nav-links">
                    <li><a href="adviser-home.php">Home</a></li>
                    <li><a href="adviser-dashboard.php">Projects</a></li>
                    <li><a href="capstone-publication.php" class="active">Publish</a></li>
                    <li><a href="adviser-list.php">Advisers</a></li>
                    <li><a href="#">About</a></li>
                </ul>
                <div class="auth-links">
                    <div class="user-profile">
                        <div class="user-icon" onclick="toggleDropdown()">
                            <span class="user-initials"><?php echo strtoupper(substr($adviser_name, 0, 1) . substr($adviser_lastname, 0, 1)); ?></span>
                            <span class="dropdown-arrow">▼</span>
                        </div>
                        <div class="dropdown-menu" id="dropdownMenu" style="display: none;">
                            <div class="dropdown-header">
                                <strong><?php echo htmlspecialchars($adviser_fullname); ?></strong>
                            </div>
                            <a href="logout.php" class="dropdown-item logout-link">
                                <svg class="logout-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                    <polyline points="16 17 21 12 16 7"></polyline>
                                    <line x1="21" y1="12" x2="9" y2="12"></line>
                                </svg>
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
        <div class="container">
            <h1>Submit Capstone</h1>
            
            <div class="adviser-info">
                <h3>Adviser Information</h3>
                <p><strong>Name:</strong> <?php echo htmlspecialchars($adviser_fullname); ?></p>
            </div>
            
            <?php if (!empty($message)): ?>
                <div class="message <?php echo $messageType === "success" ? 'success' : 'error'; ?>">
                    <?php echo htmlspecialchars($message); ?>
                    <?php if ($messageType === "success"): ?>
                        <div class="notification-actions">
                            <a href="adviser-dashboard.php" class="btn">View Projects</a>
                            <button onclick="resetForm()" class="btn">Submit Another</button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <form action="" method="POST" enctype="multipart/form-data" id="capstone-form">
                
                <div class="form-group">
                    <label for="title">Capstone Title:</label>
                    <input type="text" name="title" required class="title-input" placeholder="Enter the capstone title" value="<?php echo $success ? '' : (isset($_POST['title']) ? htmlspecialchars($_POST['title']) : ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="specialization">Specialization:</label>
                    <select name="specialization" id="specialization" required class="title-input" onchange="updateFileUploadLabels()">
                        <option value="">-- Select a specialization --</option>
                        <option value="Business Informatics" <?php echo (!$success && isset($_POST['specialization']) && $_POST['specialization'] === 'Business Informatics') ? 'selected' : ''; ?>>Business Informatics</option>
                        <option value="Computer Security" <?php echo (!$success && isset($_POST['specialization']) && $_POST['specialization'] === 'Computer Security') ? 'selected' : ''; ?>>Computer Security</option>
                        <option value="Digital Arts Animation" <?php echo (!$success && isset($_POST['specialization']) && $_POST['specialization'] === 'Digital Arts Animation') ? 'selected' : ''; ?>>Digital Arts Animation</option>
                        <option value="System Development" <?php echo (!$success && isset($_POST['specialization']) && $_POST['specialization'] === 'System Development') ? 'selected' : ''; ?>>System Development</option>
                    </select>
                    <div id="specialization-note" class="specialization-note" style="display: none;">
                        <strong>Digital Arts Animation:</strong> You can upload video files (MP4, max 500MB) in addition to documents for your capstone project. Video duration is not limited.
                    </div>
                </div>

                <div class="form-group">
                    <label for="date_published">Date Published:</label>
                    <input type="date" name="date_published" id="date_published" required 
                           value="<?php echo $success ? date('Y-m-d') : (isset($_POST['date_published']) ? htmlspecialchars($_POST['date_published']) : date('Y-m-d')); ?>" 
                           max="<?php echo date('Y-m-d'); ?>">
                    <small class="form-note">Only past or current dates are allowed.</small>
                </div>
                
                <div class="form-group">
                    <label for="authors">Authors:</label>
                    <input type="text" name="authors" id="authors" required placeholder="e.g. John Doe, Jane Smith" class="title-input" value="<?php echo $success ? '' : (isset($_POST['authors']) ? htmlspecialchars($_POST['authors']) : ''); ?>">
                    <small class="form-note">Separate multiple authors with commas.</small>
                </div>

                <!-- Abstract Document Upload -->
                <div class="form-group file-upload">
                    <label for="abstract_file" id="abstract-label" class="upload-label">
                        Abstract Document (PDF, DOC, DOCX, max 5MB)
                    </label>
                    <input type="file" id="abstract_file" name="abstract_file" accept=".pdf,.doc,.docx" onchange="displayFileName('abstract_file', 'abstract-file-name')">
                    <p id="abstract-file-name">No file selected</p>
                    <small class="form-note">Optional. Upload an abstract document if available.</small>
                </div>

                <!-- Capstone Document Upload -->
                <div class="form-group file-upload">
                    <label for="capstone_file" id="capstone-label" class="upload-label">
                        Capstone Document (PDF, DOC, DOCX, max 5MB)
                    </label>
                    <input type="file" id="capstone_file" name="capstone_file" accept=".pdf,.doc,.docx" required onchange="displayFileName('capstone_file', 'capstone-file-name'); previewVideo(this)">
                    <p id="capstone-file-name">No file selected</p>
                    <small class="form-note" id="capstone-note">Upload your main capstone project file.</small>
                    <div id="video-preview" class="video-preview">
                        <video id="video-preview-element" controls>
                            Your browser does not support the video tag.
                        </video>
                    </div>
                </div>
                
                <!-- Cover Image Upload -->
                <div class="form-group file-upload">
                    <label for="cover_image" class="upload-label">
                        Cover Image (JPG, PNG, max 2MB)
                    </label>
                    <input type="file" id="cover_image" name="cover_image" accept="image/jpeg,image/png" required onchange="displayFileName('cover_image', 'img-file-name'); previewImage(this)">
                    <p id="img-file-name">No file selected</p>
                    <div id="image-preview">
                        <img id="preview" src="#" alt="Cover Preview">
                    </div>
                </div>
                
                <div class="disclaimer">
                    <p>As an adviser, you are submitting this capstone on behalf of your student(s). 
                    Your submission will be directly published and made available in the system.</p>
                </div>
                
                <button type="submit" class="submit-btn">
                    Submit and Publish Capstone
                </button>
            </form>
        </div>
    </div>

    <script>
    function updateFileUploadLabels() {
        const specialization = document.getElementById('specialization').value;
        const abstractLabel = document.getElementById('abstract-label');
        const capstoneLabel = document.getElementById('capstone-label');
        const capstoneInput = document.getElementById('capstone_file');
        const abstractInput = document.getElementById('abstract_file');
        const specializationNote = document.getElementById('specialization-note');
        const capstoneNote = document.getElementById('capstone-note');
        
        if (specialization === 'Digital Arts Animation') {
            abstractLabel.textContent = 'Abstract Document (PDF, DOC, DOCX, MP4, max 500MB)';
            capstoneLabel.textContent = 'Capstone Document/Video (PDF, DOC, DOCX, MP4, max 500MB)';
            capstoneInput.setAttribute('accept', '.pdf,.doc,.docx,.mp4');
            abstractInput.setAttribute('accept', '.pdf,.doc,.docx,.mp4');
            capstoneNote.textContent = 'Upload your main capstone project file. Videos can be any length up to 500MB.';
            specializationNote.style.display = 'block';
        } else {
            abstractLabel.textContent = 'Abstract Document (PDF, DOC, DOCX, max 5MB)';
            capstoneLabel.textContent = 'Capstone Document (PDF, DOC, DOCX, max 5MB)';
            capstoneInput.setAttribute('accept', '.pdf,.doc,.docx');
            abstractInput.setAttribute('accept', '.pdf,.doc,.docx');
            capstoneNote.textContent = 'Upload your main capstone project file.';
            specializationNote.style.display = 'none';
            
            // Hide video preview if switching away from Digital Arts Animation
            document.getElementById('video-preview').style.display = 'none';
        }
    }

    function displayFileName(inputId, displayId) {
        const fileInput = document.getElementById(inputId);
        const fileNameDisplay = document.getElementById(displayId);
        if (fileInput.files.length > 0) {
            fileNameDisplay.textContent = "Selected: " + fileInput.files[0].name;
            fileNameDisplay.style.color = "#4CAF50";
        } else {
            fileNameDisplay.textContent = "No file selected";
            fileNameDisplay.style.color = "#666";
        }
    }
    
    function previewImage(input) {
        const preview = document.getElementById('preview');
        const previewContainer = document.getElementById('image-preview');
        
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            
            reader.onload = function(e) {
                preview.src = e.target.result;
                previewContainer.style.display = 'block';
            }
            
            reader.readAsDataURL(input.files[0]);
        } else {
            previewContainer.style.display = 'none';
        }
    }

    function previewVideo(input) {
        const videoPreview = document.getElementById('video-preview-element');
        const videoContainer = document.getElementById('video-preview');
        
        if (input.files && input.files[0]) {
            const file = input.files[0];
            const fileType = file.type;
            
            // Only show video preview for MP4 files
            if (fileType === 'video/mp4') {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    videoPreview.src = e.target.result;
                    videoContainer.style.display = 'block';
                }
                
                reader.readAsDataURL(file);
            } else {
                videoContainer.style.display = 'none';
            }
        } else {
            videoContainer.style.display = 'none';
        }
    }

    function resetForm() {
        document.getElementById('capstone-form').reset();
        document.getElementById('image-preview').style.display = 'none';
        document.getElementById('video-preview').style.display = 'none';
        document.getElementById('abstract-file-name').textContent = 'No file selected';
        document.getElementById('capstone-file-name').textContent = 'No file selected';
        document.getElementById('img-file-name').textContent = 'No file selected';
        
        // Reset file input colors
        document.getElementById('abstract-file-name').style.color = '#666';
        document.getElementById('capstone-file-name').style.color = '#666';
        document.getElementById('img-file-name').style.color = '#666';
        
        // Hide success message
        const messageElement = document.querySelector('.message.success');
        if (messageElement) {
            messageElement.style.display = 'none';
        }
    }

    // Date validation
    document.addEventListener('DOMContentLoaded', function() {
        // Get date input element
        const datePublishedInput = document.getElementById('date_published');
        
        // Set max date to today
        const today = new Date().toISOString().split('T')[0];
        datePublishedInput.setAttribute('max', today);
        
        // Add change event listener for additional validation
        datePublishedInput.addEventListener('change', function() {
            const selectedDate = new Date(this.value);
            const currentDate = new Date();
            
            // Clear time portion for accurate date comparison
            currentDate.setHours(0, 0, 0, 0);
            
            if (selectedDate > currentDate) {
                alert('Future dates are not allowed. Please select today or a past date.');
                this.value = today;
            }
        });
        
        // Initialize file upload labels based on current specialization
        updateFileUploadLabels();
    });
    </script>
</body>
</html>