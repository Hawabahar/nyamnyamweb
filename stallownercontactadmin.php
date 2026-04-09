<?php
session_start();

// Set timezone to match Malaysia
date_default_timezone_set('Asia/Kuala_Lumpur');

require __DIR__ . '/firestore_rest.php';

/* =========================
   AUTH CHECK
========================= */
if (!isset($_SESSION['stallOwnerId'], $_SESSION['stallOwnerEmail'])) {
    header("Location: login.php");
    exit();
}

$uid   = $_SESSION['stallOwnerId'];
$email = $_SESSION['stallOwnerEmail'];

/* =========================
   GET STALL OWNER
========================= */
$ownerDoc = firestoreGetByField('stall_owners', 'email', $email);

if (!$ownerDoc) {
    die('Stall owner record not found');
}

$ownerFields = $ownerDoc['fields'];
$ownerName   = $ownerFields['ownerName']['stringValue'] ?? 'Owner';

/* =========================
   HANDLE FORM SUBMISSION
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subject'])) {
    
    $subject = trim($_POST['subject'] ?? '');
    $description = trim($_POST['description'] ?? '');
    
    // Validate
    if (!empty($subject) && !empty($description)) {
        
        $attachmentPath = '';

if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {

    $fileTmp = $_FILES['attachment']['tmp_name'];
    $fileName = $uid . '_' . time() . '_' . $_FILES['attachment']['name'];

    $bucket = "nyam-nyam-77a54.firebasestorage.app";
    $path = "uploads/contactform/" . $fileName;

    // Upload to Firebase
    $url = "https://firebasestorage.googleapis.com/v0/b/$bucket/o?uploadType=media&name=" . urlencode($path);

    $fileData = file_get_contents($fileTmp);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $fileData);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    curl_exec($ch);
    curl_close($ch);

    // Generate URL
    $attachmentPath = "https://firebasestorage.googleapis.com/v0/b/$bucket/o/" 
        . urlencode($path) . "?alt=media";
}// Handle file upload (if any)
       
        
        
        // Create contact request in Firestore
        $requestData = [
            'senderId'     => $uid,
            'role'         => 'stallowner',
            'subject'      => $subject,
            'description'  => $description,
            'attachment'   => $attachmentPath,
            'status'       => 'In Progress',
            'createdAt'    => date('c'),
            'updatedAt'    => date('c')
        ];
        
        $requestId = uniqid('contact_');
        $result = firestoreInsert('contact_form', $requestId, $requestData);
        
        if ($result) {
            header("Location: stallownercontactadmin.php?success=1");
            exit();
        }
    }
}


/* =========================
   GET CONTACT REQUESTS
========================= */
// Get all contact_form documents and filter in PHP
/* =========================
   GET CONTACT REQUESTS
========================= */
// Get all contact_form documents and filter in PHP
$allDocs = firestoreListDocuments('contact_form');

$inProgressRequests = [];
$resolvedRequests = [];

if ($allDocs && isset($allDocs['documents'])) {
    foreach ($allDocs['documents'] as $doc) {
        $fields = $doc['fields'];
        
        // Check if this document belongs to current user and is stallowner
        $docSenderId = $fields['senderId']['stringValue'] ?? '';
        $docRole = $fields['role']['stringValue'] ?? '';
        
        if ($docSenderId === $uid && $docRole === 'stallowner') {
            $request = [
                'id' => basename($doc['name']),
                'subject' => $fields['subject']['stringValue'] ?? 'No Subject',
                'description' => $fields['description']['stringValue'] ?? '',
                'status' => $fields['status']['stringValue'] ?? 'In Progress',
                'createdAt' => $fields['createdAt']['timestampValue'] ?? $fields['createdAt']['stringValue'] ?? '',
                'attachment' => $fields['attachment']['stringValue'] ?? '',
                'role' => $docRole
            ];
            
            if ($request['status'] === 'In Progress') {
                $inProgressRequests[] = $request;
            } elseif ($request['status'] === 'Resolved') {
                $resolvedRequests[] = $request;
            }
        }
    }
}

$inProgressCount = count($inProgressRequests);
$resolvedCount = count($resolvedRequests);
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>NYAM-NYAM! | Contact Admin</title>

<!-- FONTS -->
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Alfa+Slab+One&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Abhaya+Libre:wght@600&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Poppins', sans-serif;
}

body {
    background: #0e0e0e;
    color: white;
}

/* ===== HEADER ===== */
.navbar {
    display: flex;
    align-items: center;
    padding: 20px 60px;
    background: #161616;
    position: relative;
    z-index: 50;
}

.navbar-left {
    display: flex;
    align-items: center;
    gap: 20px;
}

.hamburger {
    font-size: 24px;
    cursor: pointer;
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
}

.logo img {
    width: 42px;
    height: 42px;
    border-radius: 8px;
}

.logo-text {
    display: flex;
    flex-direction: column;
}

.brand-name {
    font-family: 'Alfa Slab One', serif;
    font-size: 22px;
}

.brand-sub {
    font-family: 'Abhaya Libre', serif;
    font-size: 12px;
    color: #bbb;
}

/* ===== LAYOUT ===== */
.layout {
    min-height: calc(100vh - 82px);
    position: relative;
}

/* ===== SIDEBAR ===== */
.sidebar {
    width: 280px;
    background: #1a1a1a;
    padding: 20px 0;
    position: fixed;
    left: -280px;
    top: 0;
    bottom: 0;
    transition: left 0.3s ease;
    z-index: 100;
    overflow-y: auto;
    box-shadow: 2px 0 10px rgba(0,0,0,0.5);
}

.sidebar.show {
    left: 0;
}

.sidebar-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 99;
}

.sidebar-overlay.show {
    display: block;
}

.sidebar-close {
    position: absolute;
    top: 15px;
    right: 15px;
    font-size: 24px;
    color: #999;
    cursor: pointer;
    background: none;
    border: none;
    padding: 5px 10px;
    line-height: 1;
}

.sidebar-close:hover {
    color: #fff;
}

.profile {
    text-align: center;
    margin-bottom: 30px;
    margin-top: 40px;
    padding: 0 20px;
}

.avatar {
    width: 70px;
    height: 70px;
    border-radius: 50%;
    background: linear-gradient(135deg, #ff6b6b 0%, #ff5252 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    margin: auto;
    font-size: 28px;
    box-shadow: 0 4px 15px rgba(255, 107, 107, 0.4);
}

.profile p {
    margin-top: 12px;
    font-size: 14px;
    color: #e0e0e0;
    font-weight: 500;
}

.sidebar hr {
    border: none;
    border-top: 1px solid #333;
    margin: 20px 0;
}

nav {
    padding: 0 10px;
}

nav a {
    display: block;
    padding: 14px 20px;
    color: #b0b0b0;
    text-decoration: none;
    font-size: 14px;
    border-radius: 8px;
    margin: 5px 0;
    transition: all 0.2s ease;
}

nav a:hover {
    background: #252525;
    color: #fff;
    padding-left: 25px;
}

nav a.active {
    background: #2a2a2a;
    color: #fff;
    font-weight: 600;
    border-left: 3px solid #e00000;
}

nav a.logout {
    color: #ff6b6b;
    margin-top: 20px;
}

nav a.logout:hover {
    background: #2a1515;
    color: #ff5252;
}

/* ===== CONTENT ===== */
.content {
    width: 100%;
    padding: 40px;
    position: relative;
    z-index: 1;
}

/* ===== PAGE CONTENT ===== */
.page-header {
    margin-bottom: 30px;
}

.page-header h2 {
    font-size: 32px;
    margin-bottom: 10px;
}

.page-header p {
    color: #999;
    font-size: 14px;
}

/* ===== TABS ===== */
.tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 30px;
    border-bottom: 2px solid #333;
}

.tab-btn {
    padding: 12px 24px;
    background: transparent;
    border: none;
    border-bottom: 3px solid transparent;
    color: #999;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    gap: 8px;
}

.tab-btn:hover {
    color: white;
    background: rgba(255, 255, 255, 0.05);
}

.tab-btn.active {
    color: white;
    border-bottom-color: #e00000;
    background: rgba(224, 0, 0, 0.1);
}

.badge-count {
    background: #e00000;
    color: white;
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 600;
}

/* ===== TAB CONTENT ===== */
.tab-content {
    min-height: 400px;
}

.tab-pane {
    display: none;
}

.tab-pane.active {
    display: block;
}

/* ===== SUMMARY GRID ===== */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 25px;
}

.summary-card {
    background: #1a1a1a;
    border: 2px solid #333;
    border-radius: 16px;
    padding: 40px 30px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s;
}

.summary-card:hover {
    border-color: #555;
    transform: translateY(-5px);
}

.summary-card.create-card {
    border-style: dashed;
}

.card-icon {
    width: 80px;
    height: 80px;
    background: rgba(224, 0, 0, 0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 40px;
    margin: 0 auto 20px;
}

.create-card .card-icon {
    font-size: 50px;
    color: #e00000;
    font-weight: 300;
}

.card-number {
    font-size: 48px;
    font-weight: 600;
    color: white;
    margin: 10px 0;
}

.summary-card p {
    font-size: 16px;
    color: #ccc;
}

/* ===== REQUESTS LIST ===== */
.requests-list {
    display: grid;
    gap: 20px;
}

.request-card {
    background: #1a1a1a;
    border: 1px solid #333;
    border-radius: 12px;
    padding: 25px;
    transition: all 0.3s;
}

.request-card:hover {
    border-color: #555;
    transform: translateX(5px);
}

.request-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}

.request-header h3 {
    font-size: 18px;
    color: white;
}

.status-badge {
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 500;
}

.status-badge.in-progress {
    background: rgba(255, 165, 0, 0.2);
    color: #ffa500;
    border: 1px solid #ffa500;
}

.status-badge.resolved {
    background: rgba(31, 143, 74, 0.2);
    color: #1f8f4a;
    border: 1px solid #1f8f4a;
}

.request-description {
    color: #999;
    font-size: 14px;
    margin-bottom: 15px;
    line-height: 1.6;
}

.request-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 15px;
}

.meta-item {
    color: #666;
    font-size: 13px;
}

.btn-view {
    padding: 8px 20px;
    background: #252525;
    border: 1px solid #333;
    border-radius: 8px;
    color: white;
    font-size: 13px;
    cursor: pointer;
    transition: all 0.3s;
}

.btn-view:hover {
    background: #e00000;
    border-color: #e00000;
}

/* ===== MODAL ===== */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.8);
    z-index: 1000;
    align-items: center;
    justify-content: center;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: #1a1a1a;
    border-radius: 16px;
    width: 90%;
    max-width: 600px;
    max-height: 90vh;
    overflow-y: auto;
    border: 1px solid #333;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 25px;
    border-bottom: 1px solid #333;
}

.modal-header h2 {
    font-size: 22px;
}

.modal-close {
    background: none;
    border: none;
    color: #999;
    font-size: 32px;
    cursor: pointer;
    line-height: 1;
}

.modal-close:hover {
    color: white;
}

.modal-content form {
    padding: 25px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-size: 14px;
    color: #ccc;
}

.form-group input,
.form-group textarea {
    width: 100%;
    padding: 12px;
    background: #0f0f0f;
    border: 1px solid #333;
    border-radius: 8px;
    color: white;
    font-size: 14px;
}

.form-group textarea {
    resize: vertical;
}

.form-group small {
    display: block;
    margin-top: 5px;
    color: #666;
    font-size: 12px;
}

.modal-actions {
    display: flex;
    gap: 15px;
    justify-content: flex-end;
    margin-top: 25px;
}

.btn-cancel,
.btn-submit {
    padding: 12px 24px;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.3s;
}

.btn-cancel {
    background: #252525;
    color: white;
    border: 1px solid #333;
}

.btn-cancel:hover {
    background: #333;
}

.btn-submit {
    background: #e00000;
    color: white;
}

.btn-submit:hover {
    background: #ff0000;
}

/* ===== FILE UPLOAD BOX ===== */
.file-upload-box {
    border: 1px solid #333;
    border-radius: 8px;
    padding: 30px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s;
    background: #0f0f0f;
}

.file-upload-box:hover {
    border-color: #e00000;
    background: rgba(224, 0, 0, 0.05);
}

.upload-icon {
    font-size: 32px;
    display: block;
    margin-bottom: 10px;
}

.upload-text {
    color: #999;
    font-size: 14px;
}

/* ===== EMPTY STATE ===== */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #666;
}

.empty-state p {
    font-size: 16px;
}

/* ===== RESPONSIVE ===== */
@media (max-width: 768px) {
    .summary-grid {
        grid-template-columns: 1fr;
    }
    
    .tabs {
        flex-direction: column;
    }
}
</style>
</head>
<body>

<!-- HEADER -->
<header class="navbar">
    <div class="navbar-left">
        <div class="hamburger" onclick="toggleSidebar()">☰</div>
        <div class="logo">
            <img src="assets/images/logo-icon.png" alt="Logo">
            <div class="logo-text">
                <span class="brand-name">NYAM-NYAM!</span>
                <span class="brand-sub">Stall Owner Portal</span>
            </div>
        </div>
    </div>
</header>

<div class="layout">

<!-- Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">
    <button class="sidebar-close" onclick="toggleSidebar()">×</button>
    
    <div class="profile">
        <div class="avatar">👤</div>
        <p>Hello, <?php echo htmlspecialchars($ownerName); ?>!</p>
    </div>

    <hr>

    <nav>
        <a href="stallownerdashboard.php">Dashboard</a>
        <a href="stallownermanagestall.php">Manage Stall Information</a>
        <a href="stallownermanagemenu.php">Manage Menu</a>
        <a href="#">Rate and Review</a>
        <a href="#">Message</a>
        <a href="stallownercontactadmin.php" class="active">Contact Admin</a>
        <a href="#">Settings</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</aside>

<!-- CONTENT -->
<main class="content">
    
    <?php if (isset($_GET['success'])): ?>
        <div style="background: rgba(31, 143, 74, 0.2); border: 1px solid #1f8f4a; border-radius: 10px; padding: 15px 20px; margin-bottom: 25px; color: #1f8f4a;">
            ✅ Request submitted successfully!
        </div>
    <?php endif; ?>
    
    <div class="page-header">
        <h2>Contact Admin</h2>
        <p>Submit and track your requests to the administrator</p>
    </div>

    <!-- TABS -->
    <div class="tabs">
        <button class="tab-btn active" onclick="switchTab('summary')">📋 Summary</button>
        <button class="tab-btn" onclick="switchTab('inprogress')">🕐 In Progress <?php if($inProgressCount > 0): ?><span class="badge-count"><?php echo $inProgressCount; ?></span><?php endif; ?></button>
        <button class="tab-btn" onclick="switchTab('resolved')">✅ Resolved <?php if($resolvedCount > 0): ?><span class="badge-count"><?php echo $resolvedCount; ?></span><?php endif; ?></button>
    </div>

    <!-- TAB CONTENT -->
    <div class="tab-content">
        
        <!-- SUMMARY TAB -->
        <div id="summary-tab" class="tab-pane active">
            <div class="summary-grid">
                <!-- Create New Request Card -->
                <div class="summary-card create-card" onclick="openRequestModal()">
                    <div class="card-icon">+</div>
                    <p>Create New Request</p>
                </div>

                <!-- In Progress Card -->
                <div class="summary-card" onclick="switchTab('inprogress')">
                    <div class="card-icon">🕐</div>
                    <div class="card-number"><?php echo $inProgressCount; ?></div>
                    <p>In Progress</p>
                </div>

                <!-- Resolved Card -->
                <div class="summary-card" onclick="switchTab('resolved')">
                    <div class="card-icon">✅</div>
                    <div class="card-number"><?php echo $resolvedCount; ?></div>
                    <p>Resolved</p>
                </div>
            </div>
        </div>

        <!-- IN PROGRESS TAB -->
        <div id="inprogress-tab" class="tab-pane">
            <div class="requests-list">
                <?php if (empty($inProgressRequests)): ?>
                    <div class="empty-state">
                        <p>No requests in progress</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($inProgressRequests as $request): ?>
                        <div class="request-card">
                            <div class="request-header">
                                <h3><?php echo htmlspecialchars($request['subject']); ?></h3>
                                <span class="status-badge in-progress">In Progress</span>
                            </div>
                            <p class="request-description"><?php echo htmlspecialchars($request['description']); ?></p>
                            <div class="request-meta">
                                <span class="meta-item">📅 <?php echo date('d F Y \a\t H:i:s', strtotime($request['createdAt'])); ?></span>
                                <?php if (!empty($request['attachment'])): ?>
                                    <span class="meta-item">📎 Has attachment</span>
                                <?php endif; ?>
                            </div>
                            <button class="btn-view" onclick="viewRequest('<?php echo $request['id']; ?>')">View Details</button>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- RESOLVED TAB -->
        <div id="resolved-tab" class="tab-pane">
            <div class="requests-list">
                <?php if (empty($resolvedRequests)): ?>
                    <div class="empty-state">
                        <p>No resolved requests</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($resolvedRequests as $request): ?>
                        <div class="request-card resolved">
                            <div class="request-header">
                                <h3><?php echo htmlspecialchars($request['subject']); ?></h3>
                                <span class="status-badge resolved">Resolved</span>
                            </div>
                            <p class="request-description"><?php echo htmlspecialchars($request['description']); ?></p>
                            <div class="request-meta">
                                <span class="meta-item">📅 <?php echo date('d F Y \a\t H:i:s', strtotime($request['createdAt'])); ?></span>
                                <?php if (!empty($request['attachment'])): ?>
                                    <span class="meta-item">📎 Has attachment</span>
                                <?php endif; ?>
                            </div>
                            <button class="btn-view" onclick="viewRequest('<?php echo $request['id']; ?>')">View Details</button>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

    </div>

</main>

<!-- CREATE REQUEST MODAL -->
<div id="requestModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Create New Request</h2>
            <button class="modal-close" onclick="closeRequestModal()">&times;</button>
        </div>
        <form id="requestForm" method="POST" action="stallownercontactadmin.php" enctype="multipart/form-data">
            <div class="form-group">
                <label>Subject *</label>
                <input type="text" name="subject" required placeholder="Enter description of your request">
            </div>

            <div class="form-group">
                <label>Description *</label>
                <textarea name="description" rows="5" required placeholder="Provide more about your request"></textarea>
            </div>

            <div class="form-group">
                <label>Attach Photos (Optional)</label>
                <div class="file-upload-box" onclick="document.getElementById('fileInput').click()">
                    <span class="upload-icon">📤</span>
                    <span class="upload-text">Upload Images</span>
                </div>
                <input type="file" id="fileInput" name="attachment" accept="image/*" style="display: none;" onchange="updateFileName(this)">
                <small id="fileName" style="display: none; color: #999; margin-top: 5px;"></small>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeRequestModal()">Cancel</button>
                <button type="submit" class="btn-submit">Submit</button>
            </div>
        </form>
    </div>
</div>

</div>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById("sidebar");
    const overlay = document.getElementById("sidebarOverlay");
    sidebar.classList.toggle("show");
    overlay.classList.toggle("show");
}

function switchTab(tabName) {
    // Hide all tabs
    document.querySelectorAll('.tab-pane').forEach(pane => {
        pane.classList.remove('active');
    });
    
    // Remove active from all buttons
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Show selected tab
    document.getElementById(tabName + '-tab').classList.add('active');
    
    // Activate button (find by onclick attribute containing tabName)
    document.querySelectorAll('.tab-btn').forEach(btn => {
        if (btn.onclick && btn.onclick.toString().includes(tabName)) {
            btn.classList.add('active');
        }
    });
}

function openRequestModal() {
    document.getElementById('requestModal').classList.add('show');
}

function closeRequestModal() {
    document.getElementById('requestModal').classList.remove('show');
    document.getElementById('requestForm').reset();
    document.getElementById('fileName').style.display = 'none';
}

function updateFileName(input) {
    const fileNameDisplay = document.getElementById('fileName');
    if (input.files && input.files[0]) {
        fileNameDisplay.textContent = '📎 ' + input.files[0].name;
        fileNameDisplay.style.display = 'block';
    } else {
        fileNameDisplay.style.display = 'none';
    }
}

function viewRequest(requestId) {
    // You can implement view details functionality here
    alert('View details for request: ' + requestId);
}

// Close modal when clicking outside
document.getElementById('requestModal')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeRequestModal();
    }
});
</script>

</body>
</html>