<?php
session_start();

// Set timezone to match Malaysia
date_default_timezone_set('Asia/Kuala_Lumpur');

require __DIR__ . '/firestore_rest.php';

/* =========================
   AUTH CHECK (ADMIN)
========================= */
if (!isset($_SESSION['adminId'], $_SESSION['adminEmail'])) {
    header("Location: login.php");
    exit();
}

$adminId = $_SESSION['adminId'];
$adminEmail = $_SESSION['adminEmail'];

/* =========================
   GET ADMIN INFO
========================= */
$adminDoc = firestoreGetByField('admin', 'email', $adminEmail);

if (!$adminDoc) {
    die('Admin record not found');
}

$adminFields = $adminDoc['fields'];
$adminName = $adminFields['name']['stringValue'] ?? 'Admin';

/* =========================
   HANDLE RESPOND (RESOLVE)
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['respond_request'])) {
    $requestId = $_POST['request_id'];
    $adminResponse = trim($_POST['admin_response'] ?? '');
    
    // Update request status to Resolved
    $updateData = [
        'status' => 'Resolved',
        'updatedAt' => date('c'),           // ✅ Update timestamp!
        'resolvedAt' => date('c'),          // When it was resolved
        'resolvedBy' => $adminId,           // Who resolved it
        'adminResponse' => $adminResponse   // Admin's response
    ];
    
    firestoreUpdate('contact_form', $requestId, $updateData);
    
    header("Location: adminmanagecontactadmin.php?success=resolved");
    exit();
}

/* =========================
   GET ALL CONTACT REQUESTS
========================= */
$allDocs = firestoreListDocuments('contact_form');

$inProgressRequests = [];
$resolvedRequests = [];

if ($allDocs && isset($allDocs['documents'])) {
    foreach ($allDocs['documents'] as $doc) {
        $fields = $doc['fields'];
        
        $request = [
            'id' => basename($doc['name']),
            'senderId' => $fields['senderId']['stringValue'] ?? '',
            'role' => $fields['role']['stringValue'] ?? '',
            'subject' => $fields['subject']['stringValue'] ?? 'No Subject',
            'description' => $fields['description']['stringValue'] ?? '',
            'status' => $fields['status']['stringValue'] ?? 'In Progress',
            'createdAt' => $fields['createdAt']['timestampValue'] ?? $fields['createdAt']['stringValue'] ?? '',
            'updatedAt' => $fields['updatedAt']['timestampValue'] ?? $fields['updatedAt']['stringValue'] ?? '',
            'attachment' => $fields['attachment']['stringValue'] ?? '',
            'adminResponse' => $fields['adminResponse']['stringValue'] ?? '',
            'resolvedBy' => $fields['resolvedBy']['stringValue'] ?? ''
        ];
        
        if ($request['status'] === 'In Progress') {
            $inProgressRequests[] = $request;
        } else {
            $resolvedRequests[] = $request;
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
<title>NYAM-NYAM! | Manage Contact Admin</title>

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

/* ===== SEARCH BAR ===== */
.search-bar {
    max-width: 600px;
    margin-bottom: 30px;
}

.search-input {
    width: 100%;
    padding: 14px 20px 14px 45px;
    background: #1a1a1a;
    border: 1px solid #333;
    border-radius: 10px;
    color: white;
    font-size: 14px;
    background-image: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="%23666" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>');
    background-repeat: no-repeat;
    background-position: 15px center;
}

.search-input::placeholder {
    color: #666;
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
}

.tab-btn.active {
    color: white;
    border-bottom-color: #e00000;
}

.badge {
    background: #e00000;
    color: white;
    padding: 3px 10px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}

/* ===== TAB CONTENT ===== */
.tab-pane {
    display: none;
}

.tab-pane.active {
    display: block;
}

/* ===== REQUEST CARDS ===== */
.requests-list {
    display: grid;
    gap: 15px;
}

.request-item {
    background: #1a1a1a;
    border: 1px solid #333;
    border-radius: 10px;
    padding: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: all 0.3s;
    cursor: pointer;
}

.request-item:hover {
    background: #202020;
    border-color: #444;
}

.request-left {
    flex: 1;
}


.request-subject {
    font-size: 16px;
    font-weight: 500;
    color: white;
    margin-bottom: 5px;
}

.request-date {
    font-size: 13px;
    color: #666;
}

.request-date svg {
    display: inline-block;
    vertical-align: middle;
    margin-right: 5px;
}

.request-right {
    display: flex;
    align-items: center;
}

.btn-respond {
    padding: 10px 24px;
    background: #e00000;
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s;
}

.btn-respond:hover {
    background: #ff0000;
}

.status-resolved {
    padding: 8px 20px;
    background: rgba(31, 143, 74, 0.2);
    color: #1f8f4a;
    border: 1px solid #1f8f4a;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 500;
}

/* ===== MODAL ===== */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.85);
    z-index: 200;
    align-items: center;
    justify-content: center;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: #1a1a1a;
    border-radius: 16px;
    padding: 40px;
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    position: relative;
}

.modal-close {
    position: absolute;
    top: 20px;
    right: 20px;
    background: none;
    border: none;
    color: white;
    font-size: 28px;
    cursor: pointer;
    z-index: 10;
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
}

.modal-close:hover {
    color: #999;
}

.modal-header-section {
    margin-bottom: 30px;
}

.section-title {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 16px;
    color: white;
    margin-bottom: 20px;
}

.section-icon {
    color: #e00000;
    font-size: 18px;
}

.info-row {
    display: flex;
    margin-bottom: 15px;
}

.info-label {
    min-width: 120px;
    font-size: 14px;
    color: #999;
}

.info-value {
    font-size: 14px;
    color: white;
    line-height: 1.6;
}

.response-section {
    margin-top: 30px;
}

.response-section h4 {
    font-size: 14px;
    color: #1f8f4a;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.response-textarea {
    width: 100%;
    min-height: 120px;
    padding: 15px;
    background: #0a0a0a;
    border: 1px solid #333;
    border-radius: 8px;
    color: white;
    font-size: 14px;
    resize: vertical;
    font-family: 'Poppins', sans-serif;
}

.response-textarea::placeholder {
    color: #555;
}

.btn-submit {
    width: 100%;
    padding: 15px;
    background: #e00000;
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s;
    margin-top: 25px;
}

.btn-submit:hover {
    background: #ff0000;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #666;
}

.empty-state p {
    font-size: 16px;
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
                <span class="brand-sub">Admin Portal</span>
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
        <p>Hello, <?php echo htmlspecialchars($adminName); ?>!</p>
    </div>

    <hr>

    <nav>
        <a href="admindashboard.php">Dashboard</a>
        <a href="adminmanagestall.php">Manage Stall</a>
        <a href="">Manage Users</a>
        <a href="">Manage Review</a>
        <a href="adminmanagecontactadmin.php" class="active">Manage Contact Admin</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</aside>

<!-- CONTENT -->
<main class="content">

    <!-- Search Bar -->
    <div class="search-bar">
        <input type="text" class="search-input" placeholder="Search by ID or subject..." id="searchInput" onkeyup="filterRequests()">
    </div>

    <!-- Tabs -->
    <div class="tabs">
        <button class="tab-btn active" onclick="switchTab('inprogress')">
            In Progress <?php if($inProgressCount > 0): ?><span class="badge"><?php echo $inProgressCount; ?></span><?php endif; ?>
        </button>
        <button class="tab-btn" onclick="switchTab('resolved')">
            Resolved <?php if($resolvedCount > 0): ?><span class="badge"><?php echo $resolvedCount; ?></span><?php endif; ?>
        </button>
    </div>

    <!-- Tab Content -->
    <div class="tab-content">
        
        <!-- IN PROGRESS TAB -->
        <div id="inprogress-tab" class="tab-pane active">
            <?php if (count($inProgressRequests) > 0): ?>
                <div class="requests-list" id="inprogressList">
                    <?php foreach ($inProgressRequests as $request): ?>
                        <div class="request-item" data-subject="<?php echo htmlspecialchars($request['subject']); ?>" data-id="<?php echo $request['id']; ?>">
                            <div class="request-left">
                                <div class="request-subject"><?php echo htmlspecialchars($request['subject']); ?></div>
                                <div class="request-date">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                        <line x1="16" y1="2" x2="16" y2="6"></line>
                                        <line x1="8" y1="2" x2="8" y2="6"></line>
                                        <line x1="3" y1="10" x2="21" y2="10"></line>
                                    </svg>
                                    <?php echo date('d M Y, h:i a', strtotime($request['createdAt'])); ?>
                                    <?php if (!empty($request['attachment'])): ?>
                                        <span style="margin-left: 15px; color: #e00000;">📎</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="request-right">
                                <button class="btn-respond" onclick='openModal(<?php echo json_encode($request); ?>)'>
                                    Respond
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <p>No requests in progress</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- RESOLVED TAB -->
        <div id="resolved-tab" class="tab-pane">
            <?php if (count($resolvedRequests) > 0): ?>
                <div class="requests-list" id="resolvedList">
                    <?php foreach ($resolvedRequests as $request): ?>
                        <div class="request-item" data-subject="<?php echo htmlspecialchars($request['subject']); ?>" data-id="<?php echo $request['id']; ?>">
                            <div class="request-left">
                                <div class="request-subject"><?php echo htmlspecialchars($request['subject']); ?></div>
                                <div class="request-date">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                        <line x1="16" y1="2" x2="16" y2="6"></line>
                                        <line x1="8" y1="2" x2="8" y2="6"></line>
                                        <line x1="3" y1="10" x2="21" y2="10"></line>
                                    </svg>
                                    <?php echo date('d M Y, h:i a', strtotime($request['createdAt'])); ?>
                                    <?php if (!empty($request['attachment'])): ?>
                                        <span style="margin-left: 15px; color: #1f8f4a;">📎</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="request-right">
                                <span class="status-resolved">✓ Resolved</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <p>No resolved requests</p>
                </div>
            <?php endif; ?>
        </div>

    </div>

</main>

</div>

<!-- RESPOND MODAL -->
<div id="respondModal" class="modal">
    <div class="modal-content">
        <button class="modal-close" onclick="closeModal()">×</button>
        
        <form method="POST">
            <input type="hidden" name="request_id" id="formRequestId">
            
            <div class="modal-header-section">
                <h3 class="section-title">
                    <span class="section-icon">📄</span>
                    Request Information
                </h3>
                
                <div class="info-row">
                    <div class="info-label">Role:</div>
                    <div class="info-value" id="modalRole">Stallowner</div>
                </div>
                
                <div class="info-row">
                    <div class="info-label">Subject:</div>
                    <div class="info-value" id="modalSubject">Pricing Issues</div>
                </div>
                
                <div class="info-row">
                    <div class="info-label">Description:</div>
                    <div class="info-value" id="modalDescription">The menu prices shown on the app don't match the actual prices at the stall.</div>
                </div>
                
                <div class="info-row">
                    <div class="info-label">Submitted:</div>
                    <div class="info-value" id="modalSubmitted">21-Oct-25 2:33 pm</div>
                </div>
                
                <div class="info-row" id="attachmentRow" style="display: none;">
                    <div class="info-label">Attachment:</div>
                    <div class="info-value">
                        <a href="#" id="modalAttachment" target="_blank" style="color: #e00000; text-decoration: none;">
                            📎 View Attachment
                        </a>
                    </div>
                </div>
            </div>

            <div class="response-section">
                <h4>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M9 11l3 3L22 4"></path>
                        <path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"></path>
                    </svg>
                    Admin Response
                </h4>
                <textarea class="response-textarea" name="admin_response" id="adminResponse" placeholder="Enter Your Response" required></textarea>
            </div>

            <button type="submit" name="respond_request" class="btn-submit">Submit</button>
        </form>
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
    document.querySelectorAll('.tab-pane').forEach(pane => {
        pane.classList.remove('active');
    });
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    
    document.getElementById(tabName + '-tab').classList.add('active');
    document.querySelectorAll('.tab-btn').forEach(btn => {
        if (btn.onclick && btn.onclick.toString().includes(tabName)) {
            btn.classList.add('active');
        }
    });
}

function openModal(request) {
    document.getElementById('modalRole').textContent = request.role === 'stallowner' ? 'Stallowner' : 'User/Student';
    document.getElementById('modalSubject').textContent = request.subject;
    document.getElementById('modalDescription').textContent = request.description;
    document.getElementById('modalSubmitted').textContent = new Date(request.createdAt).toLocaleString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true
    });
    document.getElementById('formRequestId').value = request.id;
    
    // Show/hide attachment row
    const attachmentRow = document.getElementById('attachmentRow');
    const attachmentLink = document.getElementById('modalAttachment');
    
    if (request.attachment && request.attachment.trim() !== '') {
        attachmentLink.href = request.attachment;
        attachmentRow.style.display = 'flex';
    } else {
        attachmentRow.style.display = 'none';
    }
    
    if (request.adminResponse) {
        document.getElementById('adminResponse').value = request.adminResponse;
    } else {
        document.getElementById('adminResponse').value = '';
    }
    
    document.getElementById('respondModal').classList.add('show');
}

function closeModal() {
    document.getElementById('respondModal').classList.remove('show');
    document.getElementById('adminResponse').value = '';
}

function filterRequests() {
    const searchValue = document.getElementById('searchInput').value.toLowerCase();
    const activeTab = document.querySelector('.tab-pane.active');
    const items = activeTab.querySelectorAll('.request-item');
    
    items.forEach(item => {
        const subject = item.dataset.subject.toLowerCase();
        const id = item.dataset.id.toLowerCase();
        
        if (subject.includes(searchValue) || id.includes(searchValue)) {
            item.style.display = '';
        } else {
            item.style.display = 'none';
        }
    });
}

// Close modal on outside click
document.getElementById('respondModal')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeModal();
    }
});
</script>

</body>
</html>