<?php
session_start();

// Redirect if not logged in as adviser
if (!isset($_SESSION['adviser_logged_in']) || $_SESSION['user_type'] !== 'adviser') {
    header("Location: login.php");
    exit();
}

// Get adviser information
$adviser_name = $_SESSION['firstname'] ?? 'Adviser';
$adviser_lastname = $_SESSION['lastname'] ?? '';
$adviser_fullname = $adviser_name . ' ' . $adviser_lastname;
$adviser_id = $_SESSION['school_number'] ?? '';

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

// File processing function (from view.php)
function processFilePath($filePath, $label = '', $has_access = true, $is_abstract = false) {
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
        $file_url = 'uploads/' . $filename;
    }
    
    $file_url = str_replace('\\', '/', $file_url);
    
    $absolute_file_url = '';
    if ($file_exists) {
        $server_name = isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'localhost';
        $server_protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
        $absolute_file_url = $server_protocol . $server_name . dirname($_SERVER['REQUEST_URI']) . '/' . $file_url;
    }
    
    $is_accessible = $file_exists;
    
    return [
        'extension' => $file_extension,
        'url' => $is_accessible ? $file_url : '',
        'absolute_url' => $absolute_file_url,
        'exists' => $file_exists,
        'filename' => $filename,
        'accessible' => $is_accessible
    ];
}

// Process main document and abstract
$main_doc = processFilePath($project['file_path'], 'main', true, false);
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
    <!-- Add PDF.js library for PDF viewing -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.min.js"></script>
    <script>
        // PDF.js setup
        if (typeof pdfjsLib !== 'undefined') {
            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.worker.min.js';
        }
    </script>
    
</head>
<body>

<!-- Adviser Header -->
<div class="main-header">
    <div class="logo-title">
        <a href="adviser-dashboard.php"><img src="PEN-White.png" style="height: 78px; width: 224px;" alt="AU logo"></a>
    </div>
</div>

<!-- Sub Header with Navigation -->
<div class="sub-header">
    <div class="sub-header-content">
        <nav class="nav-links">
            <a href="adviser-home.php" class="active">Home</a>
            <a href="adviser-dashboard.php">Projects</a>
            <a href="capstone-publication.php">Publish</a>
            <a href="adviser-list.php">Advisers</a>
            <a href="about.php">About</a>
        </nav>
        <div class="auth-links">
            <span style="margin-right: 15px; color: #fff;">Welcome, <?= htmlspecialchars($adviser_fullname) ?></span>
            <a href="logout.php">Log out</a>
        </div>
    </div>
</div>

<!-- Content -->
<div class="container">
    <h1><?= htmlspecialchars($project['title']) ?></h1>

    <div class="submit-box">
        <img src="student-icon.png" alt="Student Icon">
        <div>
            
            <p><strong>Adviser:</strong> <span class="student"><?= htmlspecialchars($adviser_fullname) ?></span></p>
            <p><strong>Date Submitted:</strong>
                <?= $project['date_submitted'] ? date("F d, Y h:i A", strtotime($project['date_submitted'])) : 'Not available' ?>
            </p>
        </div>
    </div>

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

        <!-- Abstract File Section -->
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

        <!-- Main Project File Section -->
        <div class="file-section">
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
                            <?= !$main_doc['accessible'] ? 'disabled title="File not found"' : '' ?>>
                        📄 View Full Document
                    </button>
                </div>
            <?php else: ?>
                <div class="no-file-message">
                    No project file was uploaded.
                </div>
            <?php endif; ?>
        </div>
            
        <!-- Display existing comments if any -->
        <?php if (!empty($project['adviser_comments'])): ?>
            <div class="adviser-comments">
                <h3>Your Comments:</h3>
                <p><?= nl2br(htmlspecialchars($project['adviser_comments'])) ?></p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Document Viewer -->
<div id="documentViewer" class="document-viewer" style="display: none;">
    <!-- Loading indicator -->
    <div id="loadingIndicator" class="loading-indicator">
        <div class="loading-spinner"></div>
        <p>Loading document, please wait...</p>
    </div>
    
    <div class="viewer-header">
        <h3 id="viewerTitle">Document Viewer</h3>
        <button onclick="closeViewer()" class="close-btn">×</button>
    </div>
    
    <!-- PDF Viewer -->
    <div id="pdfViewer" style="display: none;">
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
    
    <!-- Office Viewer -->
    <div id="officeViewer" style="display: none;">
        <iframe id="officeFrame" src="about:blank"></iframe>
    </div>
    
    <!-- Image Viewer -->
    <div id="imageViewer" style="display: none;">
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
    
    <!-- Text Viewer -->
    <div id="textViewer" style="display: none;"></div>
    
    <!-- HTML Viewer -->
    <div id="htmlViewer" style="display: none;">
        <iframe id="htmlFrame" src="about:blank"></iframe>
    </div>
    
    <!-- Video Viewer -->
    <div id="videoViewer" style="display: none;">
        <video id="videoPlayer" controls>
            Your browser does not support the video tag.
        </video>
    </div>
    
    <!-- Fallback Viewer -->
    <div id="fallbackViewer" style="display: none;">
        <h3>Document Preview Not Available</h3>
        <p>This file type cannot be previewed in the browser.</p>
    </div>
</div>

<script>
// File data object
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

// Close viewer with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeViewer();
    }
});

// Close viewer when clicking outside
window.onclick = function(event) {
    const docViewer = document.getElementById('documentViewer');
    if (event.target === docViewer) {
        closeViewer();
    }
}
</script>

<!-- Footer -->
<div class="footer">
    <p>Capstone Adviser Portal &copy; <?= date('Y') ?></p>
</div>

</body>
</html>