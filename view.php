<?php
session_start();

// Check if user is admin or has approved access
$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1;
$user_id = $_SESSION['username'] ?? null;

// DB Connection
$conn = new mysqli("localhost", "root", "", "au_database");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch capstone project by ID
$project = null;
if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $stmt = $conn->prepare("SELECT * FROM capstone_projects WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $project = $result->fetch_assoc();
    $stmt->close();
}

if (!$project) {
    echo "Project not found.";
    exit;
}

// Add columns if they don't exist
$alter_table1 = "ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS user_reason TEXT DEFAULT NULL";
$conn->query($alter_table1);
$alter_table2 = "ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS admin_message TEXT DEFAULT NULL";
$conn->query($alter_table2);

// Check if user has access to view the main document
$has_access = false;
$access_status = 'none';
$request_id = null;
$user_reason = null;
$admin_message = null;

if ($is_admin) {
    $has_access = true;
    $access_status = 'admin';
} else if ($user_id) {
    $access_check = $conn->prepare("SELECT id, status, user_reason, admin_message FROM access_requests WHERE student_id = ? AND project_id = ? ORDER BY request_date DESC LIMIT 1");
    $access_check->bind_param("si", $user_id, $id);
    $access_check->execute();
    $access_result = $access_check->get_result();
    
    if ($access_row = $access_result->fetch_assoc()) {
        $request_id = $access_row['id'];
        $access_status = $access_row['status'];
        $user_reason = $access_row['user_reason'];
        $admin_message = $access_row['admin_message'];
        if ($access_status === 'approved') {
            $has_access = true;
        }
    }
    $access_check->close();
}

// Handle access request submission with reason
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_access']) && $user_id && !$is_admin) {
    $reason = trim($_POST['user_reason'] ?? '');
    
    if (empty($reason)) {
        $error_message = "Please provide a reason for your access request.";
    } else {
        $existing_check = $conn->prepare("SELECT status FROM access_requests WHERE student_id = ? AND project_id = ? AND status IN ('pending', 'approved')");
        $existing_check->bind_param("si", $user_id, $id);
        $existing_check->execute();
        $existing_result = $existing_check->get_result();
        
        if ($existing_result->num_rows == 0) {
            $request_stmt = $conn->prepare("INSERT INTO access_requests (student_id, project_id, request_date, status, user_reason) VALUES (?, ?, NOW(), 'pending', ?)");
            $request_stmt->bind_param("sis", $user_id, $id, $reason);
            
            if ($request_stmt->execute()) {
                $success_message = "Access request submitted successfully. Please wait for admin approval.";
                $access_status = 'pending';
                $request_id = $conn->insert_id;
                $user_reason = $reason;
            } else {
                $error_message = "Failed to submit access request. Please try again.";
            }
            $request_stmt->close();
        } else {
            $existing_row = $existing_result->fetch_assoc();
            if ($existing_row['status'] === 'pending') {
                $info_message = "You already have a pending access request for this document.";
            } else {
                $info_message = "You already have access to this document.";
            }
        }
        $existing_check->close();
    }
}

// Handle re-request with reason
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['re_request_access']) && $user_id && !$is_admin) {
    $reason = trim($_POST['user_reason'] ?? '');
    
    if (empty($reason)) {
        $error_message = "Please provide a reason for your access request.";
    } else {
        $update_stmt = $conn->prepare("UPDATE access_requests SET status = 'pending', request_date = NOW(), processed_date = NULL, user_reason = ?, admin_message = NULL WHERE student_id = ? AND project_id = ? AND status = 'declined'");
        $update_stmt->bind_param("ssi", $reason, $user_id, $id);
        
        if ($update_stmt->execute() && $update_stmt->affected_rows > 0) {
            $success_message = "Your access request has been resubmitted successfully.";
            $access_status = 'pending';
            $user_reason = $reason;
            $admin_message = null;
        } else {
            $error_message = "Failed to resubmit request. Please try again.";
        }
        $update_stmt->close();
    }
}

function processFilePath($filePath, $label = '', $has_access = false, $is_abstract = false) {
    if (empty($filePath)) {
        return ['extension' => '', 'url' => '', 'absolute_url' => '', 'exists' => false, 'filename' => '', 'accessible' => false];
    }
    
    $file_extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $filename = basename($filePath);
    
    $possible_dirs = ['secure_uploads/', 'uploads/', ''];
    $file_url = '';
    $file_exists = false;
    
    foreach ($possible_dirs as $dir) {
        $test_path = $dir . $filename;
        if (file_exists($test_path)) {
            $file_url = $test_path;
            $file_exists = true;
            break;
        }
    }
    
    if (!$file_exists && file_exists($filePath)) {
        $file_url = $filePath;
        $file_exists = true;
    }
    
    if (!$file_exists) {
        $file_url = 'secure_uploads/' . $filename;
    }
    
    $file_url = str_replace('\\', '/', $file_url);
    
    $absolute_file_url = '';
    if (($has_access || $is_abstract) && $file_exists) {
        $server_name = isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'localhost';
        $server_protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
        $absolute_file_url = $server_protocol . $server_name . dirname($_SERVER['REQUEST_URI']) . '/' . $file_url;
    }
    
    $is_accessible = $is_abstract ? $file_exists : ($has_access && $file_exists);
    
    return [
        'extension' => $file_extension,
        'url' => $is_accessible ? $file_url : '',
        'absolute_url' => $absolute_file_url,
        'exists' => $file_exists,
        'filename' => $filename,
        'accessible' => $is_accessible
    ];
}

$main_doc = processFilePath($project['file_path'], 'main', $has_access, false);
$abstract_path = $project['abstract_file_path'] ?? $project['abstract_file'] ?? $project['abstract_path'] ?? '';
$abstract_doc = processFilePath($abstract_path, 'abstract', true, true);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="admin-view.css">
    <title><?= htmlspecialchars($project['title']) ?> - Capstone View</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.min.js"></script>
    <script>
        if (typeof pdfjsLib !== 'undefined') {
            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.worker.min.js';
        }
    </script>
    <style>
        .access-control-notice {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border: 2px solid #007bff;
            border-radius: 10px;
            padding: 25px;
            margin: 20px 0;
            text-align: center;
        }
        
        .access-status {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 15px;
        }
        
        .status-approved {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .status-declined {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .status-none {
            background: #e2e6ea;
            color: #495057;
            border: 1px solid #ced4da;
        }
        
        .request-access-btn {
            background: linear-gradient(135deg, #007bff, #0056b3);
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 25px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(0, 123, 255, 0.3);
        }
        
        .request-access-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 123, 255, 0.4);
        }

        .message-btn {
            background-color: #17a2b8;
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            border: none;
            cursor: pointer;
            font-size: 14px;
            margin-left: 10px;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .message-btn:hover {
            background-color: #138496;
            transform: translateY(-1px);
        }
        
        .access-restricted {
            opacity: 0.5;
            pointer-events: none;
            position: relative;
        }
        
        .access-restricted::after {
            content: "🔒 Access Required";
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: rgba(108, 117, 125, 0.9);
            color: white;
            padding: 10px 15px;
            border-radius: 5px;
            font-weight: bold;
            z-index: 10;
        }
        
        .file-section {
            margin: 20px 0;
            padding: 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            background: #f9f9f9;
            position: relative;
        }
        
        .file-section h3 {
            margin-top: 0;
            color: #333;
        }
        
        .file-section-icon {
            margin-right: 8px;
        }
        
        .file-info {
            margin: 10px 0;
            padding: 8px;
            background: white;
            border-radius: 4px;
            border-left: 4px solid #007bff;
        }
        
        .file-status {
            display: inline-block;
            margin-right: 8px;
            font-weight: bold;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 12px;
        }
        
        .file-exists {
            background-color: #d4edda;
            color: #155724;
        }
        
        .file-missing {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .file-warning {
            color: #856404;
            font-style: italic;
            font-size: 12px;
        }
        
        .no-file-message {
            color: #6c757d;
            font-style: italic;
            padding: 10px;
            text-align: center;
            background: #f8f9fa;
            border-radius: 4px;
        }
        
        .document-controls {
            margin: 10px 0;
        }
        
        .view-btn {
            background-color: #007bff;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            margin-right: 10px;
        }
        
        .view-btn:hover {
            background-color: #0056b3;
        }
        
        .view-btn:disabled {
            background-color: #6c757d;
            cursor: not-allowed;
            opacity: 0.6;
        }
        
        .abstract-btn {
            background-color: #6f42c1;
        }
        
        .abstract-btn:hover {
            background-color: #5a32a3;
        }
        
        .alert {
            padding: 15px;
            margin: 20px 0;
            border-radius: 5px;
            font-weight: bold;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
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
            z-index: 2000;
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
            max-height: 90vh;
            overflow-y: auto;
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
            min-height: 120px;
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
            background-color: #007bff;
            color: white;
        }

        .modal-btn-submit:hover {
            background-color: #0056b3;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0, 123, 255, 0.3);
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

        /* Document viewer styles */
        .document-viewer {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.9);
            z-index: 1000;
            display: none;
            flex-direction: column;
        }
        
        .viewer-header {
            background: #333;
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .close-btn {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
        }
        
        .loading-indicator {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            flex: 1;
            color: white;
        }
        
        .loading-spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #3498db;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 2s linear infinite;
            margin-bottom: 20px;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        #pdfViewer {
            flex: 1;
            display: none;
            flex-direction: column;
            background: #525659;
        }
        
        .pdf-controls {
            background: #333;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            color: white;
        }
        
        .pdf-controls button {
            background: #007bff;
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 3px;
            cursor: pointer;
        }
        
        .pdf-controls button:hover {
            background: #0056b3;
        }
        
        .pdf-controls button:disabled {
            background: #6c757d;
            cursor: not-allowed;
        }
        
        #pdfCanvasContainer {
            flex: 1;
            overflow: auto;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 20px;
        }
        
        canvas {
            max-width: 100%;
            height: auto;
            box-shadow: 0 4px 8px rgba(0,0,0,0.3);
        }
        
        #officeViewer, #imageViewer, #textViewer, #htmlViewer, #videoViewer, #fallbackViewer {
            flex: 1;
            display: none;
        }

        #officeFrame, #htmlFrame {
            width: 100%;
            height: 100%;
            border: none;
        }

        #imageViewer {
            justify-content: center;
            align-items: center;
            background: #f0f0f0;
            overflow: auto;
            padding: 20px;
        }

        #imageDisplay {
            max-width: 100%;
            max-height: 80vh;
            object-fit: contain;
            transition: transform 0.3s ease;
        }

        .image-controls {
            background: #333;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            color: white;
        }

        .image-controls button {
            background: #007bff;
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 3px;
            cursor: pointer;
        }

        #textViewer {
            background: white;
            padding: 20px;
            overflow: auto;
            font-family: monospace;
            white-space: pre-wrap;
        }

        #videoViewer {
            background: black;
            justify-content: center;
            align-items: center;
        }

        #videoPlayer {
            max-width: 100%;
            max-height: 100%;
        }

        #fallbackViewer {
            flex-direction: column;
            justify-content: center;
            align-items: center;
            background: white;
            color: #333;
            padding: 40px;
            text-align: center;
        }
        
        .viewer-type-badge {
            background: #007bff;
            color: white;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 12px;
            margin-left: 10px;
        }
        
        .viewer-type-badge.abstract {
            background: #6f42c1;
        }
    </style>
</head>
<body>

<div class="main-header">
    <div class="logo-title">
        <a href="dashboard.php"><img src="PEN-White.png" style="height: 78px; width: 224px;" alt="CATAS Logo"></a>
    </div>
</div>

<div class="sub-header">
    <div class="sub-header-content">
        <nav class="nav-links">
            <a href="home.php">Home</a>
                <a href="dashboard.php">Projects</a>                             
                <a href="user-request.php">Request</a>
                <a href="user-list.php">Advisers</a>
                <a href="about.php">About</a>
                <a href="contacts.php">Contacts</a>
        </nav>
    </div>
</div>

<div class="container">

    <h1><?= htmlspecialchars($project['title']) ?></h1>

    <?php if (isset($success_message)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success_message) ?></div>
    <?php endif; ?>
    
    <?php if (isset($error_message)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error_message) ?></div>
    <?php endif; ?>
    
    <?php if (isset($info_message)): ?>
        <div class="alert alert-info"><?= htmlspecialchars($info_message) ?></div>
    <?php endif; ?>

    <div class="submit-box">
        <img src="admin-icon.png" alt="Admin Icon">
        <div>
            <p><strong>Submitted by:</strong> <span class="admin"><?= htmlspecialchars($project['submitted_by'] ?? 'N/A') ?></span></p>
            <p><strong>Date Submitted:</strong>
                <?= $project['date_submitted'] ? date("F d, Y h:i A", strtotime($project['date_submitted'])) : 'Not available' ?>
            </p>
        </div>
    </div>

    <?php if (!$is_admin): ?>
    <div class="access-control-notice">
        <h3>Document Access Control</h3>
        
        <?php if ($access_status === 'approved'): ?>
            <div class="access-status status-approved">✓ Access Approved</div>
            <p>You have been granted access to view the full project documents.</p>
            <?php if ($user_reason || $admin_message): ?>
                <button class="message-btn" onclick="viewMessages()">
                    💬 View Messages
                </button>
            <?php endif; ?>
        <?php elseif ($access_status === 'pending'): ?>
            <div class="access-status status-pending">⏳ Request Pending</div>
            <p>Your access request is being reviewed by an administrator.</p>
            <?php if ($user_reason || $admin_message): ?>
                <button class="message-btn" onclick="viewMessages()">
                    💬 View Messages
                </button>
            <?php endif; ?>
        <?php elseif ($access_status === 'declined'): ?>
            <div class="access-status status-declined">✗ Access Declined</div>
            <p>Your access request has been declined.</p>
            <?php if ($user_reason || $admin_message): ?>
                <button class="message-btn" onclick="viewMessages()">
                    💬 View Messages
                </button>
            <?php endif; ?>
            <button type="button" class="request-access-btn" onclick="openReRequestModal()">Request Access Again</button>
        <?php else: ?>
            <div class="access-status status-none">🔒 Document Access Required</div>
            <p>To view and download the project documents, you need to request access.</p>
            <button type="button" class="request-access-btn" onclick="openRequestModal()">Request Document Access</button>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="project-info">
        <h2>Title:</h2>
        <p><?= htmlspecialchars($project['title']) ?></p>

        <h2>Specialization:</h2>
        <p><?= htmlspecialchars($project['specialization']) ?></p>

        <h2>Date Published:</h2>
        <p><?= $project['date_published'] ? date("F d, Y", strtotime($project['date_published'])) : 'Not specified' ?></p>

     

        <h2>Author/s:</h2>
        <ul>
            <?php foreach (explode(',', $project['authors']) as $author): ?>
                <li><?= htmlspecialchars(trim($author)) ?></li>
            <?php endforeach; ?>
        </ul>

        <?php if (!empty($abstract_path)): ?>
        <div class="file-section">
            <h3>
                <span class="file-section-icon">📋</span>
                Abstract File
            </h3>
            <div class="file-info">
                <span class="file-status <?= $abstract_doc['exists'] ? 'file-exists' : 'file-missing' ?>">
                    <?= $abstract_doc['exists'] ? '✓' : '✗' ?>
                </span>
                File: <?= htmlspecialchars($abstract_doc['filename']) ?>
                <?php if (!empty($abstract_doc['extension'])): ?>
                    (<?= strtoupper($abstract_doc['extension']) ?>)
                <?php endif; ?>
                <?php if (!$abstract_doc['exists']): ?>
                    <span class="file-warning"> - File not found on server</span>
                <?php endif; ?>
            </div>
            <div class="document-controls">
                <button class="view-btn abstract-btn" onclick="toggleViewer('abstract')" 
                        <?= !$abstract_doc['accessible'] ? 'disabled title="File not found"' : '' ?>>
                    📋 View Abstract
                </button>
            </div>
        </div>
        <?php endif; ?>

        <div class="file-section <?= !$has_access ? 'access-restricted' : '' ?>">
            <h3>
                <span class="file-section-icon">📄</span>
                Project Document
            </h3>
            <?php if (!empty($project['file_path'])): ?>
                <div class="file-info">
                    <span class="file-status <?= $main_doc['exists'] ? 'file-exists' : 'file-missing' ?>">
                        <?= $main_doc['exists'] ? '✓' : '✗' ?>
                    </span>
                    File: <?= htmlspecialchars($main_doc['filename']) ?>
                    <?php if (!empty($main_doc['extension'])): ?>
                        (<?= strtoupper($main_doc['extension']) ?>)
                    <?php endif; ?>
                    <?php if (!$main_doc['exists']): ?>
                        <span class="file-warning"> - File not found on server</span>
                    <?php endif; ?>
                </div>
                <div class="document-controls">
                    <button class="view-btn" onclick="toggleViewer('main')" 
                            <?= !$main_doc['accessible'] ? 'disabled title="Access required or file not found"' : '' ?>>
                        📄 View Document
                    </button>
                </div>
            <?php else: ?>
                <div class="no-file-message">
                    No project file was uploaded.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Document Viewer -->
    <div id="documentViewer" class="document-viewer">
        <div id="loadingIndicator" class="loading-indicator">
            <div class="loading-spinner"></div>
            <p>Loading document, please wait...</p>
        </div>
        
        <div class="viewer-header">
            <h3 id="viewerTitle">Document Viewer</h3>
            <button onclick="closeViewer()" class="close-btn">×</button>
        </div>
        
        <div id="pdfViewer">
            <div class="pdf-controls">
                <button id="prevPage">Previous</button>
                <span>Page: <span id="pageNum">1</span> / <span id="pageCount">0</span></span>
                <button id="nextPage">Next</button>
                <button id="zoomOut">Zoom Out</button>
                <button id="zoomIn">Zoom In</button>
                <span>Zoom: <span id="zoomLevel">100%</span></span>
            </div>
            <div id="pdfCanvasContainer">
                <canvas id="pdfCanvas"></canvas>
            </div>
        </div>
        
        <div id="officeViewer">
            <iframe id="officeFrame" src="about:blank"></iframe>
        </div>
        
        <div id="imageViewer">
            <div class="image-controls">
                <button id="rotateLeft">Rotate Left</button>
                <button id="rotateRight">Rotate Right</button>
                <button id="zoomOutImg">Zoom Out</button>
                <button id="zoomInImg">Zoom In</button>
                <button id="resetImage">Reset</button>
            </div>
            <div id="imageContainer">
                <img id="imageDisplay" src="" alt="Document Image">
            </div>
        </div>
        
        <div id="textViewer"></div>
        
        <div id="htmlViewer">
            <iframe id="htmlFrame" src="about:blank"></iframe>
        </div>
        
        <div id="videoViewer">
            <video id="videoPlayer" controls>
                Your browser does not support the video tag.
            </video>
        </div>
        
        <div id="fallbackViewer">
            <h3>Document Preview Not Available</h3>
            <p>This file type cannot be previewed in the browser.</p>
        </div>
    </div>

    <?php if ($is_admin): ?>
    <div class="admin-controls">
        <h2>Admin Controls</h2>
        <div class="admin-buttons">
            <a href="edit_capstone.php?id=<?= $project['id'] ?>" class="admin-btn edit">Edit Project</a>
            <a href="delete_capstone.php?id=<?= $project['id'] ?>" class="admin-btn delete" onclick="return confirm('Are you sure you want to delete this project?')">Delete Project</a>
            <?php if ($project['status'] == 'pending'): ?>
            <a href="approve_capstone.php?id=<?= $project['id'] ?>" class="admin-btn approve">Approve</a>
            <a href="reject_capstone.php?id=<?= $project['id'] ?>" class="admin-btn reject">Reject</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

</div>

<!-- Request Access Modal -->
<div id="requestModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Request Document Access</h3>
            <button class="close-modal" onclick="closeRequestModal()">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <div class="form-group">
                    <label for="user_reason">Reason for Request <span style="color: red;">*</span></label>
                    <textarea id="user_reason" name="user_reason" required 
                              placeholder="Please explain why you need access to this document...&#10;&#10;Example: I need this document for my research on similar topics in System Development."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="modal-btn modal-btn-cancel" onclick="closeRequestModal()">Cancel</button>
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
        <form method="POST">
            <div class="modal-body">
                <div class="form-group">
                    <label for="rerequest_user_reason">Reason for Request <span style="color: red;">*</span></label>
                    <textarea id="rerequest_user_reason" name="user_reason" required 
                              placeholder="Please provide an updated reason for your access request..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="modal-btn modal-btn-cancel" onclick="closeReRequestModal()">Cancel</button>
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
            <?php if (!empty($user_reason)): ?>
            <div class="message-display user-message">
                <span class="message-label">Your Reason:</span>
                <p><?= htmlspecialchars($user_reason) ?></p>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($admin_message)): ?>
            <div class="message-display admin-message">
                <span class="message-label">Admin's Response:</span>
                <p><?= htmlspecialchars($admin_message) ?></p>
            </div>
            <?php endif; ?>
            
            <?php if (empty($user_reason) && empty($admin_message)): ?>
            <p style="text-align: center; color: #6c757d;">No messages available.</p>
            <?php endif; ?>
        </div>
        <div class="modal-footer">
            <button type="button" class="modal-btn modal-btn-cancel" onclick="closeViewMessagesModal()">Close</button>
        </div>
    </div>
</div>

<script>
const fileData = {
    <?php if (!empty($abstract_path) && $abstract_doc['accessible']): ?>
    abstract: {
        url: '<?= $abstract_doc['url'] ?>',
        absoluteUrl: '<?= $abstract_doc['absolute_url'] ?>',
        extension: '<?= $abstract_doc['extension'] ?>',
        filename: '<?= htmlspecialchars($abstract_doc['filename']) ?>',
        exists: true
    },
    <?php endif; ?>
    <?php if (!empty($project['file_path']) && $main_doc['accessible']): ?>
    main: {
        url: '<?= $main_doc['url'] ?>',
        absoluteUrl: '<?= $main_doc['absolute_url'] ?>',
        extension: '<?= $main_doc['extension'] ?>',
        filename: '<?= htmlspecialchars($main_doc['filename']) ?>',
        exists: true
    }
    <?php endif; ?>
};

let currentDocType = '';
let currentFileInfo = null;
let pdfDoc = null, pageNum = 1, pageRendering = false, pageNumPending = null, scale = 1;
let canvas = null, ctx = null;
let imageRotation = 0, imageScale = 1;

// Modal functions
function openRequestModal() {
    document.getElementById('requestModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeRequestModal() {
    document.getElementById('requestModal').style.display = 'none';
    document.getElementById('user_reason').value = '';
    document.body.style.overflow = 'auto';
}

function openReRequestModal() {
    document.getElementById('reRequestModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeReRequestModal() {
    document.getElementById('reRequestModal').style.display = 'none';
    document.getElementById('rerequest_user_reason').value = '';
    document.body.style.overflow = 'auto';
}

function viewMessages() {
    document.getElementById('viewMessagesModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeViewMessagesModal() {
    document.getElementById('viewMessagesModal').style.display = 'none';
    document.body.style.overflow = 'auto';
}

// Document viewer functions
function toggleViewer(docType) {
    if (!fileData[docType]) {
        alert('File not available for viewing.');
        return;
    }

    const viewer = document.getElementById('documentViewer');
    
    if (viewer.style.display === 'none' || !viewer.style.display) {
        currentDocType = docType;
        currentFileInfo = fileData[docType];
        
        viewer.style.display = 'flex';
        document.getElementById('loadingIndicator').style.display = 'flex';
        
        const badge = docType === 'abstract' ? 
            '<span class="viewer-type-badge abstract">ABSTRACT</span>' : 
            '<span class="viewer-type-badge">DOCUMENT</span>';
        document.getElementById('viewerTitle').innerHTML = 
            `Document Viewer: ${currentFileInfo.filename} ${badge}`;
        
        hideAllViewers();
        initializeViewer(currentFileInfo);
        document.body.style.overflow = 'hidden';
    } else {
        closeViewer();
    }
}

function closeViewer() {
    const viewer = document.getElementById('documentViewer');
    if (viewer) {
        viewer.style.display = 'none';
        document.body.style.overflow = 'auto';
    }
    
    if (pdfDoc) {
        pageNum = 1;
        scale = 1;
    }
    imageRotation = 0;
    imageScale = 1;
}

function hideAllViewers() {
    const viewers = [
        'pdfViewer', 'officeViewer', 'imageViewer', 
        'textViewer', 'htmlViewer', 'videoViewer', 'fallbackViewer'
    ];
    
    viewers.forEach(viewerId => {
        const viewer = document.getElementById(viewerId);
        if (viewer) viewer.style.display = 'none';
    });
}

function initializeViewer(fileInfo) {
    const ext = fileInfo.extension.toLowerCase();
    
    document.getElementById('loadingIndicator').style.display = 'flex';
    
    setTimeout(() => {
        document.getElementById('loadingIndicator').style.display = 'none';
        
        if (ext === 'pdf') {
            initializePDFViewer(fileInfo);
        } else if (['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'].includes(ext)) {
            initializeOfficeViewer(fileInfo);
        } else if (['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'].includes(ext)) {
            initializeImageViewer(fileInfo);
        } else if (['txt', 'csv', 'log', 'md'].includes(ext)) {
            initializeTextViewer(fileInfo);
        } else if (ext === 'html' || ext === 'htm') {
            initializeHTMLViewer(fileInfo);
        } else if (['mp4', 'webm', 'ogg', 'mov', 'avi'].includes(ext)) {
            initializeVideoViewer(fileInfo);
        } else {
            initializeFallbackViewer(fileInfo);
        }
    }, 500);
}

function initializePDFViewer(fileInfo) {
    const pdfViewer = document.getElementById('pdfViewer');
    pdfViewer.style.display = 'flex';
    
    canvas = document.getElementById('pdfCanvas');
    ctx = canvas.getContext('2d');
    
    pdfjsLib.getDocument(fileInfo.url).promise.then(pdf => {
        pdfDoc = pdf;
        document.getElementById('pageCount').textContent = pdf.numPages;
        renderPage(pageNum);
        
        document.getElementById('prevPage').onclick = () => {
            if (pageNum <= 1) return;
            pageNum--;
            queueRenderPage(pageNum);
        };
        
        document.getElementById('nextPage').onclick = () => {
            if (pageNum >= pdfDoc.numPages) return;
            pageNum++;
            queueRenderPage(pageNum);
        };
        
        document.getElementById('zoomIn').onclick = () => {
            scale += 0.25;
            queueRenderPage(pageNum);
            updateZoomDisplay();
        };
        
        document.getElementById('zoomOut').onclick = () => {
            if (scale <= 0.5) return;
            scale -= 0.25;
            queueRenderPage(pageNum);
            updateZoomDisplay();
        };
    }).catch(error => {
        console.error('Error loading PDF:', error);
        initializeFallbackViewer(fileInfo);
    });
}

function renderPage(num) {
    pageRendering = true;
    
    pdfDoc.getPage(num).then(page => {
        const viewport = page.getViewport({ scale: scale });
        canvas.height = viewport.height;
        canvas.width = viewport.width;
        
        const renderContext = {
            canvasContext: ctx,
            viewport: viewport
        };
        
        const renderTask = page.render(renderContext);
        
        renderTask.promise.then(() => {
            pageRendering = false;
            document.getElementById('pageNum').textContent = num;
            
            if (pageNumPending !== null) {
                renderPage(pageNumPending);
                pageNumPending = null;
            }
        });
    });
}

function queueRenderPage(num) {
    if (pageRendering) {
        pageNumPending = num;
    } else {
        renderPage(num);
    }
}

function updateZoomDisplay() {
    document.getElementById('zoomLevel').textContent = Math.round(scale * 100) + '%';
}

function initializeOfficeViewer(fileInfo) {
    const officeViewer = document.getElementById('officeViewer');
    officeViewer.style.display = 'block';
    
    const officeFrame = document.getElementById('officeFrame');
    officeFrame.src = `https://view.officeapps.live.com/op/embed.aspx?src=${encodeURIComponent(fileInfo.absoluteUrl)}`;
}

function initializeImageViewer(fileInfo) {
    const imageViewer = document.getElementById('imageViewer');
    imageViewer.style.display = 'flex';
    
    const imageDisplay = document.getElementById('imageDisplay');
    imageDisplay.src = fileInfo.url;
    
    imageRotation = 0;
    imageScale = 1;
    updateImageTransform();
    
    document.getElementById('rotateLeft').onclick = () => {
        imageRotation -= 90;
        updateImageTransform();
    };
    
    document.getElementById('rotateRight').onclick = () => {
        imageRotation += 90;
        updateImageTransform();
    };
    
    document.getElementById('zoomInImg').onclick = () => {
        imageScale *= 1.25;
        updateImageTransform();
    };
    
    document.getElementById('zoomOutImg').onclick = () => {
        imageScale /= 1.25;
        updateImageTransform();
    };
    
    document.getElementById('resetImage').onclick = () => {
        imageRotation = 0;
        imageScale = 1;
        updateImageTransform();
    };
}

function updateImageTransform() {
    const imageDisplay = document.getElementById('imageDisplay');
    imageDisplay.style.transform = `rotate(${imageRotation}deg) scale(${imageScale})`;
}

function initializeTextViewer(fileInfo) {
    const textViewer = document.getElementById('textViewer');
    textViewer.style.display = 'block';
    
    fetch(fileInfo.url)
        .then(response => response.text())
        .then(text => {
            textViewer.textContent = text;
        })
        .catch(error => {
            console.error('Error loading text file:', error);
            textViewer.textContent = 'Error loading file content.';
        });
}

function initializeHTMLViewer(fileInfo) {
    const htmlViewer = document.getElementById('htmlViewer');
    htmlViewer.style.display = 'block';
    
    const htmlFrame = document.getElementById('htmlFrame');
    htmlFrame.src = fileInfo.url;
}

function initializeVideoViewer(fileInfo) {
    const videoViewer = document.getElementById('videoViewer');
    videoViewer.style.display = 'flex';
    
    const videoPlayer = document.getElementById('videoPlayer');
    videoPlayer.src = fileInfo.url;
    videoPlayer.load();
}

function initializeFallbackViewer(fileInfo) {
    const fallbackViewer = document.getElementById('fallbackViewer');
    fallbackViewer.style.display = 'flex';
    
    const message = fallbackViewer.querySelector('p');
    message.textContent = `This file type (${fileInfo.extension.toUpperCase()}) cannot be previewed in the browser.`;
}

// Close modals when clicking outside
window.onclick = function(event) {
    const requestModal = document.getElementById('requestModal');
    const reRequestModal = document.getElementById('reRequestModal');
    const viewModal = document.getElementById('viewMessagesModal');
    const docViewer = document.getElementById('documentViewer');
    
    if (event.target === requestModal) {
        closeRequestModal();
    }
    if (event.target === reRequestModal) {
        closeReRequestModal();
    }
    if (event.target === viewModal) {
        closeViewMessagesModal();
    }
    if (event.target === docViewer) {
        closeViewer();
    }
}

// Close with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeRequestModal();
        closeReRequestModal();
        closeViewMessagesModal();
        closeViewer();
    }
});
</script>

</body>
</html>

<?php 
$conn->close(); 
?>