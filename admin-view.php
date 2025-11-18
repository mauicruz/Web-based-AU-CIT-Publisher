<?php
// =============================================================================
// PART 1: DATABASE SCHEMA FIX
// =============================================================================
// First, ensure your database has the correct column name:
// ALTER TABLE capstone_projects ADD COLUMN abstract_file_path VARCHAR(255) DEFAULT NULL;
// OR if you already have abstract_file:
// ALTER TABLE capstone_projects CHANGE abstract_file abstract_file_path VARCHAR(255);

// =============================================================================
// PART 2: FIXED VIEWING CODE (admin-view.php)
// =============================================================================

session_start();

// Check if user is admin
$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1;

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

// Function to process file paths - FIXED VERSION
function processFilePath($filePath) {
    if (empty($filePath)) return ['extension' => '', 'url' => '', 'absolute_url' => '', 'exists' => false];
    
    $file_extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $base_upload_dir = 'secure_uploads/'; // Updated to match upload directory
    $file_name = basename($filePath);
    
    // Check multiple possible paths
    $possible_paths = [
        $base_upload_dir . $file_name,  // New path
        'uploads/' . $file_name,        // Old path
        $filePath                       // Direct path
    ];
    
    $file_url = '';
    $file_exists = false;
    
    foreach ($possible_paths as $path) {
        if (file_exists($path)) {
            $file_url = $path;
            $file_exists = true;
            break;
        }
    }
    
    // If no file found, use the first option as fallback
    if (!$file_exists) {
        $file_url = $possible_paths[0];
    }
    
    // Ensure URL is web-accessible
    $file_url = str_replace('\\', '/', $file_url);
    
    // Create absolute URL
    $server_name = isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'localhost';
    $server_protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
    $absolute_file_url = $server_protocol . $server_name . dirname($_SERVER['REQUEST_URI']) . '/' . $file_url;
    
    return [
        'extension' => $file_extension,
        'url' => $file_url,
        'absolute_url' => $absolute_file_url,
        'exists' => $file_exists
    ];
}

// Process full document file
$full_doc = processFilePath($project['file_path']);

// Process abstract file - FIXED to handle multiple possible column names
$abstract_file_path = $project['abstract_file_path'] ?? $project['abstract_file'] ?? '';
$abstract_doc = processFilePath($abstract_file_path);

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-store" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />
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

<div class="main-header">
    <div class="logo-title">
        <a href="admin_dashboard.php"><img src="PEN-White.png" style="height: 78px; width: 224px;" alt="CATAS Logo"></a>
    </div>
</div>

<!-- Sub Header with Navigation Only -->
<div class="sub-header">
    <div class="sub-header-content">
        <nav class="nav-links">
            <a href="admin_home.php">Projects</a>
            <a href="admin-dashboard.php">Dashboard</a>
            <a href="capstone-archive.php">Archived</a>
            <a href="Accounts.php">Accounts</a>
            <a href="admin-logs.php">Logs</a>
            <a href="admin-about.php">About Us</a>
        </nav>

        <div class="auth-links">
            <a href="logout.php">Log out</a>
        </div>
    </div>
</div>

<!-- Content -->
<div class="container">

    <h1><?= htmlspecialchars($project['title']) ?></h1>

    <div class="submit-box">
        <img src="admin-icon.png" alt="Admin Icon">
        <div>
            <p><strong>Submitted by:</strong> <span class="admin"><?= htmlspecialchars($project['submitted_by'] ?? 'N/A') ?></span></p>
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

        <!-- Abstract File Section - FIXED -->
        <div class="file-section">
            <h3>
                <span class="file-section-icon">📋</span>
                Abstract File
            </h3>
            <?php if (!empty($abstract_file_path) && !empty($abstract_doc['url'])): ?>
                <div class="file-info">
                    <span class="file-status <?= $abstract_doc['exists'] ? 'file-exists' : 'file-missing' ?>">
                        <?= $abstract_doc['exists'] ? '✓' : '✗' ?>
                    </span>
                    File: <?= htmlspecialchars(basename($abstract_file_path)) ?>
                    (<?= strtoupper($abstract_doc['extension']) ?>)
                    <?php if (!$abstract_doc['exists']): ?>
                        <span class="file-warning"> - File not found on server</span>
                    <?php endif; ?>
                </div>
                <div class="document-controls">
                    <button class="view-btn abstract-btn" onclick="toggleViewer('abstract')" 
                            <?= !$abstract_doc['exists'] ? 'disabled title="File not found"' : '' ?>>
                        📋 View Abstract
                    </button>
                    <?php if ($abstract_doc['exists']): ?>
                       
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="no-file-message">
                    No abstract file uploaded for this project.
                </div>
            <?php endif; ?>
        </div>

        <!-- Full Document File Section - ENHANCED -->
        <div class="file-section">
            <h3>
                <span class="file-section-icon">📄</span>
                Full Document
            </h3>
            <?php if (!empty($full_doc['url'])): ?>
                <div class="file-info">
                    <span class="file-status <?= $full_doc['exists'] ? 'file-exists' : 'file-missing' ?>">
                        <?= $full_doc['exists'] ? '✓' : '✗' ?>
                    </span>
                    File: <?= htmlspecialchars(basename($project['file_path'])) ?>
                    (<?= strtoupper($full_doc['extension']) ?>)
                    <?php if (!$full_doc['exists']): ?>
                        <span class="file-warning"> - File not found on server</span>
                    <?php endif; ?>
                </div>
                <div class="document-controls">
                    <button class="view-btn" onclick="toggleViewer('full')" 
                            <?= !$full_doc['exists'] ? 'disabled title="File not found"' : '' ?>>
                        📄 View Full Document
                    </button>
                    <?php if ($full_doc['exists']): ?>
                        
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="no-file-message">
                    No full document file uploaded for this project.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Enhanced Full Screen Document Viewer -->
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
        <div id="pdfViewer" class="pdf-container" style="display: none;">
            <div id="pdfControls" class="pdf-controls">
                <button id="prev" class="pdf-nav-btn">❮ Previous</button>
                <div>
                    Page: <input type="number" id="current_page" class="page-input" min="1" value="1"> / <span id="page_count">0</span>
                    <button id="go_page" class="pdf-nav-btn">Go</button>
                </div>
                <button id="next" class="pdf-nav-btn">Next ❯</button>
                <select id="zoom" class="pdf-zoom">
                    <option value="0.5">50%</option>
                    <option value="0.75">75%</option>
                    <option value="1" selected>100%</option>
                    <option value="1.25">125%</option>
                    <option value="1.5">150%</option>
                    <option value="2">200%</option>
                </select>
                <button id="fullscreen" class="pdf-fullscreen-btn">Fullscreen</button>
            </div>
            <div id="pdfViewerContainer">
                <canvas id="pdfCanvas"></canvas>
            </div>
        </div>

        <!-- Office Document Viewer -->
        <div id="officeViewer" class="office-viewer-container" style="display: none;">
            <div class="office-controls">
                <button onclick="reloadOfficeViewer()" class="pdf-nav-btn">Refresh Viewer</button>
                <button onclick="openOfficeFullscreen()" class="pdf-fullscreen-btn">Open in Full Window</button>
            </div>
            <iframe 
                id="officeFrame"
                width="100%" 
                height="100%" 
                class="document-iframe"
                onload="hideLoading()">
            </iframe>
            <p class="fallback-message">
                If the document doesn't load properly, try the Microsoft Office Online viewer 
                <a id="officeExternalLink" href="#" target="_blank" style="color: #2196F3;">here</a>.
            </p>
        </div>

        <!-- Image Viewer -->
        <div id="imageViewer" class="image-viewer" style="display: none;">
            <img id="viewerImage" alt="Project Image" onload="hideLoading()">
            <div class="image-controls">
                <button onclick="zoomImage(0.8)" class="pdf-nav-btn">Zoom Out</button>
                <button onclick="resetImage()" class="pdf-nav-btn">Reset</button>
                <button onclick="zoomImage(1.25)" class="pdf-nav-btn">Zoom In</button>
                <button onclick="rotateImage()" class="pdf-nav-btn">Rotate</button>
            </div>
        </div>

        <!-- Text File Viewer -->
        <div id="textViewer" style="display: none; flex: 1; padding: 30px; background: white; overflow: auto; color: black; white-space: pre-wrap; font-family: monospace;">
            Loading text content...
        </div>

        <!-- HTML File Viewer -->
        <iframe 
            id="htmlViewer"
            width="100%" 
            height="100%" 
            class="document-iframe"
            style="display: none;"
            onload="hideLoading();">
        </iframe>

        <!-- Video Viewer for MP4 files -->
        <div id="videoViewer" class="video-viewer" style="display: none;">
            <video id="viewerVideo" controls style="width: 100%; height: 80%;" onloadeddata="hideLoading()">
                Your browser does not support the video tag.
            </video>
            <div class="video-controls">
                <button onclick="toggleFullscreenVideo()" class="pdf-nav-btn">Toggle Fullscreen</button>
            </div>
        </div>

        <!-- Fallback viewer for other file types -->
        <div id="fallbackViewer" class="unsupported-format" style="display: none;">
            <p>Enhanced preview not available for this file type.</p>
            <p>Attempting to use Google Docs Viewer as fallback:</p>
            <iframe 
                id="fallbackFrame"
                width="100%" 
                height="80%" 
                style="border: none;"
                onload="hideLoading()">
            </iframe>
            <p>If the above viewer doesn't work, please use the download option.</p>
        </div>
    </div>
</div>

<script>
// Global variables to track current document type and file info
let currentDocType = '';
let currentFileInfo = null;

// File information for both document types - FIXED
const fileData = {
    <?php if (!empty($abstract_file_path) && !empty($abstract_doc['url'])): ?>
    abstract: {
        url: '<?= $abstract_doc['url'] ?>',
        absoluteUrl: '<?= $abstract_doc['absolute_url'] ?>',
        extension: '<?= $abstract_doc['extension'] ?>',
        filename: '<?= htmlspecialchars(basename($abstract_file_path)) ?>',
        exists: <?= $abstract_doc['exists'] ? 'true' : 'false' ?>
    },
    <?php endif; ?>
    <?php if (!empty($full_doc['url'])): ?>
    full: {
        url: '<?= $full_doc['url'] ?>',
        absoluteUrl: '<?= $full_doc['absolute_url'] ?>',
        extension: '<?= $full_doc['extension'] ?>',
        filename: '<?= htmlspecialchars(basename($project['file_path'])) ?>',
        exists: <?= $full_doc['exists'] ? 'true' : 'false' ?>
    }
    <?php endif; ?>
};

// PDF.js variables
let pdfDoc = null,
    pageNum = 1,
    pageRendering = false,
    pageNumPending = null,
    scale = 1,
    canvas = document.getElementById('pdfCanvas'),
    ctx = canvas ? canvas.getContext('2d') : null;

// Image viewer variables
let imageRotation = 0;
let imageScale = 1;

// Enhanced document viewer functionality - FIXED
function toggleViewer(docType) {
    if (!fileData[docType]) {
        alert('File not available for viewing.');
        return;
    }

    if (!fileData[docType].exists) {
        alert('File not found on server. Please contact the administrator.');
        return;
    }

    const viewer = document.getElementById('documentViewer');
    
    if (viewer.style.display === 'none') {
        currentDocType = docType;
        currentFileInfo = fileData[docType];
        
        // Show viewer and loading indicator
        viewer.style.display = 'flex';
        document.getElementById('loadingIndicator').style.display = 'flex';
        
        // Update viewer title with badge
        const badge = docType === 'abstract' ? 
            '<span class="viewer-type-badge abstract">ABSTRACT</span>' : 
            '<span class="viewer-type-badge">FULL DOCUMENT</span>';
        document.getElementById('viewerTitle').innerHTML = 
            `Document Viewer: ${currentFileInfo.filename} ${badge}`;
        
        // Hide all viewer types first
        hideAllViewers();
        
        // Initialize appropriate viewer based on file type
        initializeViewer(currentFileInfo);
        
        // Prevent scrolling of the body when viewer is open
        document.body.style.overflow = 'hidden';
    } else {
        closeViewer();
    }
}

function closeViewer() {
    const viewer = document.getElementById('documentViewer');
    viewer.style.display = 'none';
    document.body.style.overflow = 'auto';
    
    // Reset PDF viewer state
    if (pdfDoc) {
        pageNum = 1;
        scale = 1;
    }
    
    // Reset image viewer state
    imageRotation = 0;
    imageScale = 1;
}

function hideAllViewers() {
    document.getElementById('pdfViewer').style.display = 'none';
    document.getElementById('officeViewer').style.display = 'none';
    document.getElementById('imageViewer').style.display = 'none';
    document.getElementById('textViewer').style.display = 'none';
    document.getElementById('htmlViewer').style.display = 'none';
    document.getElementById('videoViewer').style.display = 'none';
    document.getElementById('fallbackViewer').style.display = 'none';
}

function initializeViewer(fileInfo) {
    console.log('Initializing viewer for:', fileInfo);
    
    const extension = fileInfo.extension.toLowerCase();
    
    if (extension === 'pdf') {
        initPdfViewer(fileInfo.url);
    } else if (['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'].includes(extension)) {
        initOfficeViewer(fileInfo);
    } else if (['jpg', 'jpeg', 'png', 'gif'].includes(extension)) {
        initImageViewer(fileInfo);
    } else if (extension === 'txt') {
        initTextViewer(fileInfo);
    } else if (['html', 'htm'].includes(extension)) {
        initHtmlViewer(fileInfo);
    } else if (extension === 'mp4') {
        initVideoViewer(fileInfo);
    } else {
        initFallbackViewer(fileInfo);
    }
}

// NEW: Video viewer function
function initVideoViewer(fileInfo) {
    const viewerVideo = document.getElementById('viewerVideo');
    viewerVideo.src = fileInfo.url;
    document.getElementById('videoViewer').style.display = 'flex';
}

function toggleFullscreenVideo() {
    const video = document.getElementById('viewerVideo');
    
    if (document.fullscreenElement) {
        document.exitFullscreen();
    } else {
        video.requestFullscreen();
    }
}

// PDF Viewer Functions (keeping existing code)
function initPdfViewer(pdfUrl) {
    console.log('Initializing PDF viewer for:', pdfUrl);
    
    if (typeof pdfjsLib === 'undefined') {
        console.error('PDF.js not available');
        showError('PDF viewer library not available. Please try downloading instead.');
        return;
    }
    
    // Clear any previous content
    if (ctx) {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
    }
    
    // Try multiple URLs
    let pdfURLs = [
        pdfUrl,
        window.location.origin + '/' + pdfUrl,
        window.location.href.substring(0, window.location.href.lastIndexOf('/') + 1) + pdfUrl
    ];
    
    tryLoadPDF(pdfURLs, 0);
}

function tryLoadPDF(urls, index) {
    if (index >= urls.length) {
        showError('Failed to load PDF. Please try downloading instead.');
        return;
    }
    
    console.log('Trying PDF URL:', urls[index]);
    
    const loadingTask = pdfjsLib.getDocument(urls[index]);
    
    loadingTask.onProgress = function(progressData) {
        if (progressData.total > 0) {
            const percent = Math.round(progressData.loaded / progressData.total * 100);
            document.getElementById('loadingIndicator').innerHTML = 
                `<div class="loading-spinner"></div><p>Loading PDF: ${percent}%</p>`;
        }
    };
    
    loadingTask.promise.then(function(pdf) {
        pdfDoc = pdf;
        document.getElementById('page_count').textContent = pdfDoc.numPages;
        document.getElementById('current_page').max = pdfDoc.numPages;
        
        renderPage(1);
        setupPdfControls();
        hideLoading();
        document.getElementById('pdfViewer').style.display = 'flex';
    }).catch(function(error) {
        console.error('Error loading PDF from URL ' + urls[index] + ':', error);
        tryLoadPDF(urls, index + 1);
    });
}

function setupPdfControls() {
    // Remove existing event listeners to prevent duplicates
    document.getElementById('prev').removeEventListener('click', onPrevPage);
    document.getElementById('next').removeEventListener('click', onNextPage);
    document.getElementById('zoom').removeEventListener('change', onZoomChange);
    document.getElementById('go_page').removeEventListener('click', onGoToPage);
    document.getElementById('current_page').removeEventListener('keypress', onPageInputKeypress);
    document.getElementById('fullscreen').removeEventListener('click', onFullscreen);
    
    // Add new event listeners
    document.getElementById('prev').addEventListener('click', onPrevPage);
    document.getElementById('next').addEventListener('click', onNextPage);
    document.getElementById('zoom').addEventListener('change', onZoomChange);
    document.getElementById('go_page').addEventListener('click', onGoToPage);
    document.getElementById('current_page').addEventListener('keypress', onPageInputKeypress);
    document.getElementById('fullscreen').addEventListener('click', onFullscreen);
}

function renderPage(num) {
    pageRendering = true;
    
    pdfDoc.getPage(num).then(function(page) {
        const viewport = page.getViewport({scale: scale});
        canvas.height = viewport.height;
        canvas.width = viewport.width;
        
        const renderContext = {
            canvasContext: ctx,
            viewport: viewport
        };
        
        const renderTask = page.render(renderContext);
        
        renderTask.promise.then(function() {
            pageRendering = false;
            document.getElementById('current_page').value = num;
            
            if (pageNumPending !== null) {
                renderPage(pageNumPending);
                pageNumPending = null;
            }
        }).catch(function(error) {
            console.error('Error rendering PDF page:', error);
            pageRendering = false;
        });
    }).catch(function(error) {
        console.error('Error getting PDF page:', error);
        pageRendering = false;
    });
}

function queueRenderPage(num) {
    if (pageRendering) {
        pageNumPending = num;
    } else {
        renderPage(num);
    }
}

// PDF Control Functions
function onPrevPage() {
    if (pageNum <= 1) return;
    pageNum--;
    queueRenderPage(pageNum);
}

function onNextPage() {
    if (pageNum >= pdfDoc.numPages) return;
    pageNum++;
    queueRenderPage(pageNum);
}

function onZoomChange(e) {
    scale = parseFloat(e.target.value);
    renderPage(pageNum);
}

function onGoToPage() {
    const input = document.getElementById('current_page');
    const pageNumber = parseInt(input.value);
    
    if (pageNumber >= 1 && pageNumber <= pdfDoc.numPages) {
        pageNum = pageNumber;
        queueRenderPage(pageNum);
    } else {
        alert("Please enter a valid page number");
        input.value = pageNum;
    }
}

function onPageInputKeypress(e) {
    if (e.key === 'Enter') {
        onGoToPage();
    }
}

function onFullscreen() {
    const container = document.getElementById('pdfViewerContainer');
    
    if (document.fullscreenElement) {
        document.exitFullscreen();
    } else {
        container.requestFullscreen();
    }
}

// Office Document Viewer Functions
function initOfficeViewer(fileInfo) {
    const officeFrame = document.getElementById('officeFrame');
    const externalLink = document.getElementById('officeExternalLink');
    
    const officeUrl = `https://view.officeapps.live.com/op/embed.aspx?src=${encodeURIComponent(fileInfo.absoluteUrl)}`;
    const externalUrl = `https://view.officeapps.live.com/op/view.aspx?src=${encodeURIComponent(fileInfo.absoluteUrl)}`;
    
    officeFrame.src = officeUrl;
    externalLink.href = externalUrl;
    
    document.getElementById('officeViewer').style.display = 'flex';
}

function reloadOfficeViewer() {
    const frame = document.getElementById('officeFrame');
    document.getElementById('loadingIndicator').style.display = 'flex';
    frame.src = frame.src;
}

function openOfficeFullscreen() {
    if (currentFileInfo) {
        const externalUrl = `https://view.officeapps.live.com/op/view.aspx?src=${encodeURIComponent(currentFileInfo.absoluteUrl)}`;
        window.open(externalUrl, '_blank');
    }
}

// Image Viewer Functions
function initImageViewer(fileInfo) {
    const viewerImage = document.getElementById('viewerImage');
    viewerImage.src = fileInfo.url;
    document.getElementById('imageViewer').style.display = 'flex';
}

function zoomImage(factor) {
    imageScale *= factor;
    applyImageTransform();
}

function resetImage() {
    imageScale = 1;
    imageRotation = 0;
    applyImageTransform();
}

function rotateImage() {
    imageRotation += 90;
    applyImageTransform();
}

function applyImageTransform() {
    const viewerImage = document.getElementById('viewerImage');
    viewerImage.style.transform = `rotate(${imageRotation}deg) scale(${imageScale})`;
}

// Text Viewer Functions
function initTextViewer(fileInfo) {
    fetch(fileInfo.url)
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok: ' + response.statusText);
            }
            return response.text();
        })
        .then(text => {
            document.getElementById('textViewer').textContent = text;
            hideLoading();
            document.getElementById('textViewer').style.display = 'block';
        })
        .catch(error => {
            console.error('Error loading text file:', error);
            document.getElementById('textViewer').innerHTML = 
                `<p class="error-message">Error loading text file: ${error.message}<br>Please try downloading instead.</p>`;
            hideLoading();
            document.getElementById('textViewer').style.display = 'block';
        });
}

// HTML Viewer Functions
function initHtmlViewer(fileInfo) {
    const htmlViewer = document.getElementById('htmlViewer');
    htmlViewer.src = fileInfo.url;
    htmlViewer.style.display = 'block';
}

// Fallback Viewer Functions
function initFallbackViewer(fileInfo) {
    const fallbackFrame = document.getElementById('fallbackFrame');
    const fallbackUrl = `https://docs.google.com/viewer?url=${encodeURIComponent(fileInfo.absoluteUrl)}&embedded=true`;
    
    fallbackFrame.src = fallbackUrl;
    document.getElementById('fallbackViewer').style.display = 'flex';
}

// Utility Functions
function hideLoading() {
    document.getElementById('loadingIndicator').style.display = 'none';
}

function showError(message) {
    document.getElementById('loadingIndicator').innerHTML = 
        `<p class="error-message">${message}</p>`;
}

// Keyboard navigation
document.addEventListener('keydown', function(e) {
    if (document.getElementById('documentViewer').style.display === 'flex') {
        if (e.key === 'ArrowLeft' && pdfDoc) {
            onPrevPage();
        } else if (e.key === 'ArrowRight' && pdfDoc) {
            onNextPage();
        } else if (e.key === 'Escape') {
            closeViewer();
        }
    }
});
</script>

<!-- Additional CSS for file status indicators -->
<style>
.file-status {
    display