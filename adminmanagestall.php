<?php
session_start();

date_default_timezone_set('Asia/Kuala_Lumpur');

require __DIR__ . '/firestore_rest.php';

/* =========================
   AUTH CHECK (ADMIN)
========================= */
if (!isset($_SESSION['adminId'], $_SESSION['adminEmail'])) {
    header("Location: login.php");
    exit();
}

$adminId    = $_SESSION['adminId'];
$adminEmail = $_SESSION['adminEmail'];

/* =========================
   GET ADMIN INFO
========================= */
$adminDoc = firestoreGetByField('admin', 'email', $adminEmail);
if (!$adminDoc) die('Admin record not found');

$adminFields = $adminDoc['fields'];
$adminName   = $adminFields['name']['stringValue'] ?? 'Admin';

/* =========================
   HANDLE APPROVE/REJECT NEW REGISTRATION
========================= */
if (isset($_GET['approve'])) {
    $ownerId = $_GET['approve'];
    firestoreUpdate('stall_owners', $ownerId, [
        'approvalStatus' => 'Approved',
        'approvedAt'     => date('c'),
        'approvedBy'     => $adminId,
        'updatedAt'      => date('c')
    ]);
    header("Location: adminmanagestall.php?success=approved");
    exit();
}

if (isset($_GET['reject'])) {
    $ownerId = $_GET['reject'];
    firestoreUpdate('stall_owners', $ownerId, [
        'approvalStatus' => 'Rejected',
        'updatedAt'      => date('c')
    ]);
    header("Location: adminmanagestall.php?success=rejected");
    exit();
}

/* =========================
   HANDLE APPROVE/REJECT UPDATE REQUEST
========================= */
if (isset($_GET['approve_update'])) {
    $stallId = $_GET['approve_update'];
    firestoreUpdate('stall', $stallId, [
        'updateStatus'      => 'Approved',
        'updateApprovedAt'  => date('c'),
        'updateApprovedBy'  => $adminId,
        'updatedAt'         => date('c')
    ]);
    header("Location: adminmanagestall.php?success=update_approved");
    exit();
}

if (isset($_GET['reject_update'])) {
    $stallId = $_GET['reject_update'];
    firestoreUpdate('stall', $stallId, [
        'updateStatus' => 'Rejected',
        'updatedAt'    => date('c')
    ]);
    header("Location: adminmanagestall.php?success=update_rejected");
    exit();
}

/* =========================
   GET NEW REGISTRATIONS (Pending stall_owners)
========================= */
$ownerDocs        = firestoreListDocuments('stall_owners');
$newRegistrations = [];

if ($ownerDocs && isset($ownerDocs['documents'])) {
    foreach ($ownerDocs['documents'] as $doc) {
        $fields = $doc['fields'];
        $owner  = [
            'ownerId'        => basename($doc['name']),
            'ownerName'      => $fields['ownerName']['stringValue']      ?? 'Unknown',
            'ownerEmail'     => $fields['email']['stringValue']          ?? '',
            'companyName'    => $fields['companyName']['stringValue']    ?? '-',
            'approvalStatus' => $fields['approvalStatus']['stringValue'] ?? 'Pending',
        ];

        if ($owner['approvalStatus'] === 'Pending') {
            $stallDoc = firestoreGetByField('stall', 'ownerId', $owner['ownerId']);
            if ($stallDoc && isset($stallDoc['fields'])) {
                $sf = $stallDoc['fields'];
                $owner['stallId']      = basename($stallDoc['name']);
                $owner['stallName']    = $sf['stallName']['stringValue']    ?? '-';
                $owner['stallAddress'] = $sf['stallAddress']['stringValue'] ?? '-';
            } else {
                $owner['stallId']      = '-';
                $owner['stallName']    = '-';
                $owner['stallAddress'] = '-';
            }
            $newRegistrations[] = $owner;
        }
    }
}

/* =========================
   GET UPDATE REQUESTS (Pending stall)
========================= */
$allDocs        = firestoreListDocuments('stall');
$updateRequests = [];
$allStalls      = [];

if ($allDocs && isset($allDocs['documents'])) {
    foreach ($allDocs['documents'] as $doc) {
        $fields = $doc['fields'];
        $stall  = [
            'stallId'      => basename($doc['name']),
            'ownerId'      => $fields['ownerId']['stringValue']      ?? '',
            'stallName'    => $fields['stallName']['stringValue']    ?? '',
            'stallAddress' => $fields['stallAddress']['stringValue'] ?? '',
            'updateStatus' => $fields['updateStatus']['stringValue'] ?? '',
            'companyName'  => '-',
            'ownerName'    => 'Unknown',
            'ownerEmail'   => ''
        ];

        if (!empty($stall['ownerId'])) {
            $ownerDoc = firestoreGetDocument('stall_owners', $stall['ownerId']);
            if ($ownerDoc && isset($ownerDoc['fields'])) {
                $of = $ownerDoc['fields'];
                $stall['ownerName']   = $of['ownerName']['stringValue']   ?? 'Unknown';
                $stall['ownerEmail']  = $of['email']['stringValue']       ?? '';
                $stall['companyName'] = $of['companyName']['stringValue'] ?? '-';
            }
        }

        $allStalls[] = $stall;
        if ($stall['updateStatus'] === 'Pending') {
            $updateRequests[] = $stall;
        }
    }
}

$newRegistrationsCount = count($newRegistrations);
$updateRequestsCount   = count($updateRequests);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>NYAM-NYAM! | Manage Stall Registrations</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Alfa+Slab+One&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Abhaya+Libre:wght@600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<style>
* { margin:0; padding:0; box-sizing:border-box; font-family:'Poppins',sans-serif; }
body { background:#0e0e0e; color:white; }

/* NAVBAR */
.navbar { display:flex; align-items:center; padding:20px 60px; background:#161616; position:relative; z-index:50; }
.navbar-left { display:flex; align-items:center; gap:20px; }
.hamburger { font-size:24px; cursor:pointer; }
.logo { display:flex; align-items:center; gap:12px; }
.logo img { width:42px; height:42px; border-radius:8px; }
.logo-text { display:flex; flex-direction:column; }
.brand-name { font-family:'Alfa Slab One',serif; font-size:22px; }
.brand-sub  { font-family:'Abhaya Libre',serif; font-size:12px; color:#bbb; }

/* SIDEBAR */
.sidebar { width:280px; background:#1a1a1a; padding:20px 0; position:fixed; left:-280px; top:0; bottom:0; transition:left 0.3s ease; z-index:100; overflow-y:auto; box-shadow:2px 0 10px rgba(0,0,0,0.5); }
.sidebar.show { left:0; }
.sidebar-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:99; }
.sidebar-overlay.show { display:block; }
.sidebar-close { position:absolute; top:15px; right:15px; font-size:24px; color:#999; cursor:pointer; background:none; border:none; padding:5px 10px; }
.sidebar-close:hover { color:#fff; }
.profile { text-align:center; margin:40px 0 30px; padding:0 20px; }
.avatar { width:70px; height:70px; border-radius:50%; background:linear-gradient(135deg,#ff6b6b,#ff5252); display:flex; align-items:center; justify-content:center; margin:auto; font-size:28px; }
.profile p { margin-top:12px; font-size:14px; color:#e0e0e0; }
.sidebar hr { border:none; border-top:1px solid #333; margin:20px 0; }
nav { padding:0 10px; }
nav a { display:block; padding:14px 20px; color:#b0b0b0; text-decoration:none; font-size:14px; border-radius:8px; margin:5px 0; transition:all 0.2s; }
nav a:hover { background:#252525; color:#fff; padding-left:25px; }
nav a.active { background:#2a2a2a; color:#fff; font-weight:600; border-left:3px solid #e00000; }
nav a.logout { color:#ff6b6b; margin-top:20px; }
nav a.logout:hover { background:#2a1515; color:#ff5252; }

/* CONTENT */
.content { width:100%; padding:40px; position:relative; z-index:1; }

/* TABS */
.tabs-section { display:flex; justify-content:space-between; align-items:center; margin-bottom:30px; }
.tabs { display:flex; gap:15px; }
.tab-btn { padding:12px 24px; background:#1a1a1a; border:1px solid #333; border-radius:10px; color:#999; font-size:14px; cursor:pointer; transition:all 0.3s; }
.tab-btn.active { background:#e00000; color:white; border-color:#e00000; }
.tab-btn:hover:not(.active) { background:#252525; color:white; }

/* SEARCH */
.search-bar { margin-bottom:30px; }
.search-input { width:100%; padding:14px 20px 14px 45px; background:#1a1a1a; border:1px solid #333; border-radius:10px; color:white; font-size:14px; background-image:url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="%23666" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>'); background-repeat:no-repeat; background-position:15px center; }
.search-input::placeholder { color:#666; }

/* TAB PANES */
.tab-pane { display:none; }
.tab-pane.active { display:block; }

/* TABLE */
.stall-table { width:100%; background:#1a1a1a; border-radius:12px; overflow:hidden; border:1px solid #333; }
.stall-table table { width:100%; border-collapse:collapse; }
.stall-table th { background:#0f0f0f; padding:15px 20px; text-align:left; font-size:13px; font-weight:600; color:#999; text-transform:uppercase; letter-spacing:0.5px; }
.stall-table td { padding:20px; border-top:1px solid #252525; font-size:14px; color:#ddd; }
.owner-cell { display:flex; align-items:center; gap:12px; }
.owner-avatar { width:40px; height:40px; border-radius:50%; background:linear-gradient(135deg,#ff6b6b,#ff5252); display:flex; align-items:center; justify-content:center; font-size:16px; flex-shrink:0; }
.owner-info h4 { font-size:14px; font-weight:500; color:white; margin-bottom:3px; }
.owner-info p  { font-size:12px; color:#666; }

.status-badge { padding:6px 16px; border-radius:20px; font-size:12px; font-weight:500; display:inline-block; }
.status-badge.pending  { background:rgba(255,165,0,0.2);  color:#ffa500; border:1px solid #ffa500; }
.status-badge.approved { background:rgba(31,143,74,0.2);  color:#1f8f4a; border:1px solid #1f8f4a; }
.status-badge.rejected { background:rgba(255,107,107,0.2);color:#ff6b6b; border:1px solid #ff6b6b; }

.action-buttons { display:flex; gap:8px; }
.btn-icon { width:36px; height:36px; border-radius:8px; border:1px solid #333; background:#252525; color:white; display:flex; align-items:center; justify-content:center; cursor:pointer; transition:all 0.3s; font-size:16px; }
.btn-icon:hover { background:#333; }
.btn-icon.view    { color:#3498db; border-color:#3498db; }
.btn-icon.view:hover    { background:rgba(52,152,219,0.1); }
.btn-icon.approve { color:#1f8f4a; border-color:#1f8f4a; }
.btn-icon.approve:hover { background:rgba(31,143,74,0.1); }
.btn-icon.reject  { color:#ff6b6b; border-color:#ff6b6b; }
.btn-icon.reject:hover  { background:rgba(255,107,107,0.1); }

.empty-state { text-align:center; padding:80px 20px; color:#666; }

/* MODAL */
.modal { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.88); z-index:200; align-items:flex-start; justify-content:center; overflow-y:auto; padding:30px 20px; }
.modal.show { display:flex; }
.modal-box { background:#1a1a1a; border-radius:16px; padding:40px; width:100%; max-width:900px; position:relative; border:1px solid #2a2a2a; }
.modal-close { position:absolute; top:18px; right:22px; background:none; border:none; color:#aaa; font-size:28px; cursor:pointer; line-height:1; }
.modal-close:hover { color:white; }
.modal-title { font-size:20px; font-weight:600; margin-bottom:28px; padding-bottom:18px; border-bottom:1px solid #2a2a2a; color:white; }
.modal-grid { display:grid; grid-template-columns:1fr 1fr; gap:24px; }
.modal-section { background:#111; border-radius:12px; padding:22px; border:1px solid #2a2a2a; }
.modal-section-title { font-size:13px; font-weight:600; color:#e00000; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:18px; }
.modal-field { margin-bottom:16px; }
.modal-field label { display:block; font-size:11px; color:#777; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:6px; }
.modal-field .val { font-size:14px; color:#ddd; background:#1a1a1a; padding:10px 14px; border-radius:8px; border:1px solid #2a2a2a; word-break:break-word; }

/* Business proof */
.proof-container { background:#1a1a1a; border-radius:8px; border:1px solid #2a2a2a; overflow:hidden; margin-top:4px; }
.proof-container img { width:100%; max-height:320px; object-fit:contain; display:block; cursor:pointer; transition:opacity 0.2s; }
.proof-container img:hover { opacity:0.85; }
.proof-link { display:block; padding:10px 14px; font-size:13px; color:#3498db; text-decoration:none; text-align:center; border-top:1px solid #2a2a2a; }
.proof-link:hover { color:#5dade2; text-decoration:underline; }
.proof-placeholder { padding:40px; text-align:center; color:#555; font-size:13px; }

/* Maps */
#ownerMap { width:100%; height:240px; border-radius:8px; border:1px solid #2a2a2a; margin-top:6px; }

/* Modal footer */
.modal-footer { display:flex; justify-content:flex-end; gap:12px; margin-top:28px; padding-top:20px; border-top:1px solid #2a2a2a; }
.modal-footer button { padding:11px 28px; border-radius:8px; font-size:14px; cursor:pointer; font-weight:500; border:none; }
.btn-back    { background:#2a2a2a; color:#ccc; }
.btn-back:hover { background:#333; color:white; }
.btn-approve { background:#1f8f4a; color:white; }
.btn-approve:hover { background:#25a85a; }
.btn-reject  { background:#c0392b; color:white; }
.btn-reject:hover { background:#e74c3c; }

/* Lightbox */
#lightbox { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.95); z-index:500; align-items:center; justify-content:center; }
#lightbox.show { display:flex; }
#lightbox img { max-width:90vw; max-height:90vh; border-radius:8px; }
#lightbox-close { position:absolute; top:20px; right:30px; color:white; font-size:36px; cursor:pointer; background:none; border:none; }

@media (max-width:768px) {
    .modal-grid { grid-template-columns:1fr; }
    .modal-box  { padding:24px; }
}
</style>
</head>
<body>

<!-- NAVBAR -->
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
        <a href="adminmanagestall.php" class="active">Manage Stall</a>
        <a href="adminmanageowners.php">Manage Users</a>
        <a href="adminmanagemenus.php">Manage Review</a>
        <a href="adminmanagecontactadmin.php">Manage Contact Admin</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</aside>

<!-- MAIN CONTENT -->
<main class="content">

    <div class="tabs-section">
        <div class="tabs">
            <button class="tab-btn active" onclick="switchTab('registrations')">
                New Registrations
                <?php if($newRegistrationsCount > 0): ?>
                    <span style="background:#e00000;color:white;padding:2px 8px;border-radius:10px;font-size:11px;margin-left:5px;"><?php echo $newRegistrationsCount; ?></span>
                <?php endif; ?>
            </button>
            <button class="tab-btn" onclick="switchTab('updates')">
                Update Requests
                <?php if($updateRequestsCount > 0): ?>
                    <span style="background:#e00000;color:white;padding:2px 8px;border-radius:10px;font-size:11px;margin-left:5px;"><?php echo $updateRequestsCount; ?></span>
                <?php endif; ?>
            </button>
        </div>
    </div>

    <div class="search-bar">
        <input type="text" class="search-input" id="searchInput"
               placeholder="Search owner name, stall name or ID..."
               onkeyup="filterStalls()">
    </div>

    <div class="tab-content">

        <!-- NEW REGISTRATIONS -->
        <div id="registrations-tab" class="tab-pane active">
            <?php if (count($newRegistrations) > 0): ?>
                <div class="stall-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Stall ID</th><th>Owner Name</th><th>Email</th>
                                <th>Company</th><th>Stall Name</th><th>Location</th>
                                <th>Status</th><th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="registrationsTableBody">
                            <?php foreach ($newRegistrations as $owner): ?>
                            <tr data-owner="<?php echo strtolower($owner['ownerName']); ?>"
                                data-stall="<?php echo strtolower($owner['stallName']); ?>"
                                data-id="<?php echo strtolower($owner['ownerId']); ?>">
                                <td>#<?php echo substr($owner['ownerId'], 0, 7); ?></td>
                                <td>
                                    <div class="owner-cell">
                                        <div class="owner-avatar"><?php echo strtoupper(substr($owner['ownerName'],0,1)); ?></div>
                                        <div class="owner-info">
                                            <h4><?php echo htmlspecialchars($owner['ownerName']); ?></h4>
                                            <p><?php echo htmlspecialchars($owner['ownerEmail']); ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($owner['ownerEmail']); ?></td>
                                <td><?php echo htmlspecialchars($owner['companyName']); ?></td>
                                <td><?php echo htmlspecialchars($owner['stallName']); ?></td>
                                <td><?php echo htmlspecialchars($owner['stallAddress']); ?></td>
                                <td><span class="status-badge pending">Pending</span></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn-icon view"    onclick="viewOwnerModal('<?php echo $owner['ownerId']; ?>')" title="View Details">👁</button>
                                        <button class="btn-icon approve" onclick="approveOwner('<?php echo $owner['ownerId']; ?>')"   title="Approve">✓</button>
                                        <button class="btn-icon reject"  onclick="rejectOwner('<?php echo $owner['ownerId']; ?>')"    title="Reject">✕</button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state"><p>No new registrations</p></div>
            <?php endif; ?>
        </div>

        <!-- UPDATE REQUESTS -->
        <div id="updates-tab" class="tab-pane">
            <?php if (count($updateRequests) > 0): ?>
                <div class="stall-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Stall ID</th><th>Owner Name</th><th>Email</th>
                                <th>Company</th><th>Stall Name</th><th>Location</th>
                                <th>Status</th><th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="updatesTableBody">
                            <?php foreach ($updateRequests as $stall): ?>
                            <tr data-owner="<?php echo strtolower($stall['ownerName']); ?>"
                                data-stall="<?php echo strtolower($stall['stallName']); ?>"
                                data-id="<?php echo strtolower($stall['stallId']); ?>">
                                <td>#<?php echo substr($stall['stallId'], 0, 7); ?></td>
                                <td>
                                    <div class="owner-cell">
                                        <div class="owner-avatar"><?php echo strtoupper(substr($stall['ownerName'],0,1)); ?></div>
                                        <div class="owner-info">
                                            <h4><?php echo htmlspecialchars($stall['ownerName']); ?></h4>
                                            <p><?php echo htmlspecialchars($stall['ownerEmail']); ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($stall['ownerEmail']); ?></td>
                                <td><?php echo htmlspecialchars($stall['companyName']); ?></td>
                                <td><?php echo htmlspecialchars($stall['stallName']); ?></td>
                                <td><?php echo htmlspecialchars($stall['stallAddress']); ?></td>
                                <td><span class="status-badge pending">Pending</span></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn-icon view"    onclick="viewStall('<?php echo $stall['stallId']; ?>')"     title="View Details">👁</button>
                                        <button class="btn-icon approve" onclick="approveUpdate('<?php echo $stall['stallId']; ?>')" title="Approve">✓</button>
                                        <button class="btn-icon reject"  onclick="rejectUpdate('<?php echo $stall['stallId']; ?>')"  title="Reject">✕</button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state"><p>No update requests</p></div>
            <?php endif; ?>
        </div>

    </div>
</main>
</div>

<!-- ================================================
     OWNER DETAILS MODAL (New Registrations eye btn)
     ================================================ -->
<div id="ownerModal" class="modal">
    <div class="modal-box">
        <button class="modal-close" onclick="closeOwnerModal()">×</button>
        <div class="modal-title">
            Registration Details &nbsp;
            <span class="status-badge pending" id="ownerModalStatus">Pending</span>
        </div>
        <div class="modal-grid">
            <!-- LEFT: Owner Info + Business Proof -->
            <div>
                <div class="modal-section" style="margin-bottom:16px;">
                    <div class="modal-section-title">Owner Information</div>
                    <div class="modal-field"><label>Owner Name</label><div class="val" id="om_ownerName">-</div></div>
                    <div class="modal-field"><label>Email</label><div class="val" id="om_email">-</div></div>
                    <div class="modal-field"><label>Mobile Phone</label><div class="val" id="om_phone">-</div></div>
                    <div class="modal-field"><label>Company Name</label><div class="val" id="om_company">-</div></div>
                </div>
                <div class="modal-section">
                    <div class="modal-section-title">Business Proof (SSM)</div>
                    <div class="proof-container" id="om_proofContainer">
                        <div class="proof-placeholder">Loading...</div>
                    </div>
                </div>
            </div>
            <!-- RIGHT: Stall Info + Map -->
            <div>
                <div class="modal-section">
                    <div class="modal-section-title">Stall Information</div>
                    <div class="modal-field"><label>Stall Name</label><div class="val" id="om_stallName">-</div></div>
                    <div class="modal-field"><label>Stall Address</label><div class="val" id="om_stallAddress">-</div></div>
                    <div class="modal-field">
                        <label>Stall Location on Map</label>
                        <div id="ownerMap"></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn-back"    onclick="closeOwnerModal()">← Back</button>
            <button class="btn-reject"  id="om_btnReject"  onclick="">Reject</button>
            <button class="btn-approve" id="om_btnApprove" onclick="">Approve</button>
        </div>
    </div>
</div>

<!-- ================================================
     STALL UPDATE DETAILS MODAL (Update Requests eye)
     ================================================ -->
<div id="viewStallModal" class="modal">
    <div class="modal-box">
        <button class="modal-close" onclick="closeViewModal()">×</button>
        <div class="modal-title">
            Stall Update Details &nbsp;
            <span class="status-badge pending" id="modalStatus">Pending</span>
        </div>

        <div class="modal-grid">

            <!-- LEFT: Stall Info + Map -->
            <div>
                <div class="modal-section">
                    <div class="modal-section-title">Stall Information</div>
                    <div class="modal-field"><label>Stall Name</label><div class="val" id="modalStallName">-</div></div>
                    <div class="modal-field"><label>Stall Address</label><div class="val" id="modalStallAddress">-</div></div>
                    <div class="modal-field"><label>Distance from UniKL MIIT</label><div class="val" id="modalDistance">-</div></div>
                    <div class="modal-field">
                        <label>Stall Location on Map</label>
                        <div id="map" style="width:100%;height:240px;border-radius:8px;border:1px solid #2a2a2a;margin-top:6px;"></div>
                    </div>
                </div>
            </div>

            <!-- RIGHT: Stall Photos + Additional Details -->
            <div>
                <div class="modal-section" style="margin-bottom:16px;">
                    <div class="modal-section-title">Stall Photos</div>
                    <div id="modalPhotos" style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:4px;">
                        <div style="grid-column:1/-1;padding:30px;text-align:center;color:#555;font-size:13px;">No photos</div>
                    </div>
                </div>
                <div class="modal-section">
                    <div class="modal-section-title">Additional Details</div>
                    <div class="modal-field"><label>Cuisine Type</label><div class="val" id="modalCuisine">-</div></div>
                    <div class="modal-field"><label>Business Phone</label><div class="val" id="modalBusinessPhone">-</div></div>
                    <div class="modal-field"><label>Operating Hours</label><div class="val" id="modalOperatingHours">-</div></div>
                    <div class="modal-field"><label>Days Open</label><div class="val" id="modalDaysOpen">-</div></div>
                    <div class="modal-field"><label>Halal Status</label><div class="val" id="modalHalalStatus">-</div></div>
                    <div class="modal-field"><label>Vegetarian Option</label><div class="val" id="modalVegetarianOption">-</div></div>
                </div>
            </div>

        </div>

        <div class="modal-footer">
            <button class="btn-back" onclick="closeViewModal()">← Back</button>
        </div>
    </div>
</div>

<!-- LIGHTBOX -->
<div id="lightbox">
    <button id="lightbox-close" onclick="closeLightbox()">×</button>
    <img id="lightboxImg" src="" alt="Photo">
</div>

<script>
/* SIDEBAR */
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}

/* TABS */
function switchTab(tabName) {
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.getElementById(tabName + '-tab').classList.add('active');
    event.currentTarget.classList.add('active');
}

/* SEARCH */
function filterStalls() {
    const q = document.getElementById('searchInput').value.toLowerCase();
    const activeTab = document.querySelector('.tab-pane.active');
    const tbody = activeTab?.querySelector('tbody');
    if (!tbody) return;
    tbody.querySelectorAll('tr').forEach(row => {
        const match = (row.dataset.owner + row.dataset.stall + row.dataset.id).includes(q);
        row.style.display = match ? '' : 'none';
    });
}

/* APPROVE / REJECT */
function approveOwner(id)  { if (confirm('Approve this registration?'))    window.location.href = '?approve=' + id; }
function rejectOwner(id)   { if (confirm('Reject this registration?'))     window.location.href = '?reject=' + id; }
function approveUpdate(id) { if (confirm('Approve this update request?'))  window.location.href = '?approve_update=' + id; }
function rejectUpdate(id)  { if (confirm('Reject this update request?'))   window.location.href = '?reject_update=' + id; }

/* LIGHTBOX */
function openLightbox(src) {
    document.getElementById('lightboxImg').src = src;
    document.getElementById('lightbox').classList.add('show');
}
function closeLightbox() { document.getElementById('lightbox').classList.remove('show'); }
document.getElementById('lightbox').addEventListener('click', function(e) { if (e.target === this) closeLightbox(); });

/* ================================================
   OWNER MODAL (New Registrations tab)
   ================================================ */
let ownerMap = null, ownerMarker = null;

function viewOwnerModal(ownerId) {
    ['om_ownerName','om_email','om_phone','om_company','om_stallName','om_stallAddress']
        .forEach(id => document.getElementById(id).textContent = 'Loading...');
    document.getElementById('om_proofContainer').innerHTML =
        '<div class="proof-placeholder">Loading business proof...</div>';
    document.getElementById('ownerModal').classList.add('show');

    fetch('getownerdetail.php?id=' + ownerId)
        .then(r => r.json())
        .then(data => {
            if (!data.success) { alert('Error: ' + data.message); return; }
            const o = data.owner, s = data.stall;

            document.getElementById('om_ownerName').textContent = o.ownerName   || '-';
            document.getElementById('om_email').textContent      = o.email       || '-';
            document.getElementById('om_phone').textContent      = o.mobilePhone || '-';
            document.getElementById('om_company').textContent    = o.companyName || '-';

            const badge = document.getElementById('ownerModalStatus');
            badge.textContent = o.approvalStatus;
            badge.className   = 'status-badge ' + (o.approvalStatus === 'Approved' ? 'approved' :
                                 o.approvalStatus === 'Rejected' ? 'rejected' : 'pending');

            document.getElementById('om_stallName').textContent    = s.stallName    || '-';
            document.getElementById('om_stallAddress').textContent = s.stallAddress || '-';

            const proofBox = document.getElementById('om_proofContainer');
            if (o.businessProof) {
                const ext = o.businessProof.split('?')[0].toLowerCase();
                if (ext.endsWith('.pdf')) {
                    proofBox.innerHTML =
                        `<div class="proof-placeholder">📄 PDF Document</div>
                         <a class="proof-link" href="${o.businessProof}" target="_blank">Open PDF in new tab ↗</a>`;
                } else {
                    proofBox.innerHTML =
                        `<img src="${o.businessProof}" alt="Business Proof"
                              onclick="openLightbox('${o.businessProof}')"
                              title="Click to view full size">
                         <a class="proof-link" href="${o.businessProof}" target="_blank">Open full size ↗</a>`;
                }
            } else {
                proofBox.innerHTML = '<div class="proof-placeholder">No business proof uploaded</div>';
            }

            document.getElementById('om_btnApprove').onclick = () => approveOwner(ownerId);
            document.getElementById('om_btnReject').onclick  = () => rejectOwner(ownerId);
            setTimeout(() => initOwnerMap(s.latitude, s.longitude, s.stallName), 150);
        })
        .catch(err => alert('Failed to load details: ' + err.message));
}

function initOwnerMap(lat, lng, stallName) {
    const unikl    = [3.1593343, 101.7013095];
    const stallLat = parseFloat(lat) || unikl[0];
    const stallLng = parseFloat(lng) || unikl[1];

    if (!ownerMap) {
        ownerMap = L.map('ownerMap').setView(unikl, 14);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(ownerMap);
        L.marker(unikl).addTo(ownerMap).bindPopup('<b>UniKL MIIT</b>');
        L.circle(unikl, {radius:5000,color:'#e00000',fillColor:'#e00000',fillOpacity:0.08}).addTo(ownerMap);
        const redIcon = L.icon({
            iconUrl:'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-red.png',
            shadowUrl:'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-shadow.png',
            iconSize:[25,41],iconAnchor:[12,41],popupAnchor:[1,-34],shadowSize:[41,41]
        });
        ownerMarker = L.marker([stallLat,stallLng],{icon:redIcon})
            .addTo(ownerMap).bindPopup('<b>'+(stallName||'Stall Location')+'</b>');
        ownerMap.fitBounds([[stallLat,stallLng],unikl],{padding:[40,40]});
    } else {
        ownerMarker.setLatLng([stallLat,stallLng]);
        ownerMarker.setPopupContent('<b>'+(stallName||'Stall Location')+'</b>');
        ownerMap.fitBounds([[stallLat,stallLng],unikl],{padding:[40,40]});
        setTimeout(() => ownerMap.invalidateSize(), 100);
    }
}

function closeOwnerModal() {
    document.getElementById('ownerModal').classList.remove('show');
    if (ownerMap) setTimeout(() => ownerMap.invalidateSize(), 100);
}

/* ================================================
   STALL UPDATE MODAL (Update Requests tab)
   ================================================ */
let stallMap = null, stallMarker = null, uniklMarker = null, polyline = null;

function viewStall(stallId) {
    fetch('Getstalldetail.php?id=' + stallId)
        .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(data => {
            if (!data.success) { alert('Failed to load: ' + (data.message || '')); return; }
            showStallModal(data.stall);
        })
        .catch(err => alert('Error: ' + err.message));
}

function showStallModal(stall) {
    // Status badge
    document.getElementById('modalStatus').textContent = stall.updateStatus || 'Pending';
    document.getElementById('modalStatus').className   = 'status-badge ' +
        (stall.updateStatus === 'Approved' ? 'approved' :
         stall.updateStatus === 'Rejected' ? 'rejected' : 'pending');

    // Stall info
    document.getElementById('modalStallName').textContent    = stall.stallName    || '-';
    document.getElementById('modalStallAddress').textContent = stall.stallAddress || '-';
    document.getElementById('modalDistance').textContent     =
        (stall.distanceKm && stall.distanceKm !== '-' && stall.distanceKm != 0)
            ? stall.distanceKm + ' km from UniKL MIIT' : '-';

    // Additional details
    document.getElementById('modalCuisine').textContent          = stall.cuisineName      || '-';
    document.getElementById('modalBusinessPhone').textContent    = stall.businessPhone    || '-';
    document.getElementById('modalOperatingHours').textContent   = stall.operatingHours   || '-';
    document.getElementById('modalDaysOpen').textContent         = stall.daysOpen         || '-';
    document.getElementById('modalHalalStatus').textContent      = stall.halalStatus      || '-';
    document.getElementById('modalVegetarianOption').textContent = stall.vegetarianOption || '-';

    // Stall photos
    const photosContainer = document.getElementById('modalPhotos');
    if (stall.photos && stall.photos.length > 0) {
        photosContainer.innerHTML = stall.photos.map(url =>
            `<img src="${url}" alt="Stall Photo"
                  onclick="openLightbox('${url}')"
                  style="width:100%;height:100px;object-fit:cover;border-radius:8px;
                         border:1px solid #2a2a2a;cursor:pointer;"
                  title="Click to view full size">`
        ).join('');
    } else {
        photosContainer.innerHTML =
            '<div style="grid-column:1/-1;padding:30px;text-align:center;color:#555;font-size:13px;">No photos uploaded</div>';
    }

    document.getElementById('viewStallModal').classList.add('show');
    setTimeout(() => initStallMap(stall.latitude, stall.longitude,
                                  stall.uniklLatitude, stall.uniklLongitude, stall.stallName), 150);
}

function initStallMap(sLat, sLng, uLat, uLng, name) {
    const unikl    = [parseFloat(uLat)||3.1593343, parseFloat(uLng)||101.7013095];
    const stallPos = [parseFloat(sLat)||unikl[0],  parseFloat(sLng)||unikl[1]];

    if (!stallMap) {
        stallMap = L.map('map').setView(unikl, 14);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(stallMap);
        const redIcon = L.icon({
            iconUrl:'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-red.png',
            shadowUrl:'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-shadow.png',
            iconSize:[25,41],iconAnchor:[12,41],popupAnchor:[1,-34],shadowSize:[41,41]
        });
        uniklMarker = L.marker(unikl).addTo(stallMap).bindPopup('<b>UniKL MIIT</b>');
        stallMarker = L.marker(stallPos,{icon:redIcon}).addTo(stallMap).bindPopup('<b>'+(name||'Stall')+'</b>');
        polyline    = L.polyline([stallPos,unikl],{color:'#e00000',weight:2,dashArray:'5,10'}).addTo(stallMap);
        stallMap.fitBounds([stallPos,unikl],{padding:[40,40]});
    } else {
        stallMarker.setLatLng(stallPos).setPopupContent('<b>'+(name||'Stall')+'</b>');
        uniklMarker.setLatLng(unikl);
        polyline.setLatLngs([stallPos,unikl]);
        stallMap.fitBounds([stallPos,unikl],{padding:[40,40]});
        setTimeout(() => stallMap.invalidateSize(), 100);
    }
}

function closeViewModal() {
    document.getElementById('viewStallModal').classList.remove('show');
}

// Close modals on backdrop click
document.getElementById('ownerModal').addEventListener('click', function(e) { if (e.target === this) closeOwnerModal(); });
document.getElementById('viewStallModal').addEventListener('click', function(e) { if (e.target === this) closeViewModal(); });
</script>
</body>
</html>