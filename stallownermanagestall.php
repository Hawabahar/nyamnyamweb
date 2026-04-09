<?php
session_start();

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

$ownerFields    = $ownerDoc['fields'];
$ownerName      = $ownerFields['ownerName']['stringValue'] ?? 'Owner';
$approvalStatus = $ownerFields['approvalStatus']['stringValue'] ?? 'Pending';

/* =========================
   GET / CREATE STALL
========================= */
$stallDoc = firestoreGetByField('stall', 'ownerId', $uid);

if (!$stallDoc) {
    firestoreInsert('stall', uniqid(), [
        'ownerId'      => $uid,
        'stallName'    => '',
        'stallAddress' => '',
        'latitude'     => 0.0,
        'longitude'    => 0.0,
        'distanceKm'   => 0.0,
        'updateStatus' => 'Draft'
    ]);

    $stallDoc = firestoreGetByField('stall', 'ownerId', $uid);
}

$f = $stallDoc['fields'];

/* =========================
   SAFE FIELD EXTRACTION
========================= */
// Use session data if available (when coming back from page 2)
// Otherwise use database values
if (isset($_SESSION['stall_step1'])) {
    $stallName = $_SESSION['stall_step1']['stall_name'];
    $stallAddress = $_SESSION['stall_step1']['stall_address'];
    $latitude = $_SESSION['stall_step1']['latitude'];
    $longitude = $_SESSION['stall_step1']['longitude'];
    $distanceKm = $_SESSION['stall_step1']['distance_km'];
} else {
    $stallName    = $f['stallName']['stringValue'] ?? '';
    $stallAddress = $f['stallAddress']['stringValue'] ?? '';
    
    $latitude = $f['latitude']['doubleValue']
             ?? $f['latitude']['integerValue']
             ?? 0.0;
    
    $longitude = $f['longitude']['doubleValue']
              ?? $f['longitude']['integerValue']
              ?? 0.0;
    
    $distanceKm = $f['distanceKm']['doubleValue']
               ?? $f['distanceKm']['integerValue']
               ?? 0.0;
}

$status = $f['updateStatus']['stringValue'] ?? 'Draft';

/* =========================
   READONLY CONTROL
========================= */
$isReadonly = ($status === 'Pending');

/* =========================
   HANDLE FORM SUBMIT
========================= */
$errors = [];
$fieldErrors = []; // Track which fields have errors

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // If Pending, just navigate to step 2 for viewing (read-only)
    if ($isReadonly) {
        header("Location: stallownermanagestall2.php");
        exit();
    }

    // Validate all fields
    $stallName = trim($_POST['stall_name'] ?? '');
    $stallAddress = trim($_POST['stall_address'] ?? '');
    $latitude = $_POST['latitude'] ?? '';
    $longitude = $_POST['longitude'] ?? '';
    $distanceKm = $_POST['distance_km'] ?? '';

    // Validation with field tracking
    if (empty($stallName)) {
        $errors[] = "Stall name is required";
        $fieldErrors['stall_name'] = "Stall name is required";
    }
    
    if (empty($stallAddress)) {
        $errors[] = "Stall address is required";
        $fieldErrors['stall_address'] = "Stall address is required";
    }
    
    if (empty($latitude) || $latitude == 0) {
        $errors[] = "Please select your stall location on the map";
        $fieldErrors['location'] = "Please pin your stall location on the map";
    }
    
    if (empty($longitude) || $longitude == 0) {
        if (!isset($fieldErrors['location'])) {
            $errors[] = "Please select your stall location on the map";
            $fieldErrors['location'] = "Please pin your stall location on the map";
        }
    }
    
    if (empty($distanceKm)) {
        $errors[] = "Distance is required";
        $fieldErrors['distance_km'] = "Distance is required";
    }

    // If no errors, save to session and proceed
    if (empty($errors)) {
        $_SESSION['stall_step1'] = [
            'stall_name'    => $stallName,
            'stall_address' => $stallAddress,
            'latitude'      => (float) $latitude,
            'longitude'     => (float) $longitude,
            'distance_km'   => (float) $distanceKm
        ];

        header("Location: stallownermanagestall2.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>NYAM-NYAM! | Manage Stall</title>

<!-- FONTS -->
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Alfa+Slab+One&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Abhaya+Libre:wght@600&display=swap" rel="stylesheet">

<!-- LEAFLET -->
<link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>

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
    z-index: 50; /* Below sidebar */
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
    left: -280px; /* Hidden by default */
    top: 0; /* Start from very top */
    bottom: 0;
    transition: left 0.3s ease;
    z-index: 100;
    overflow-y: auto;
    box-shadow: 2px 0 10px rgba(0,0,0,0.5);
}

.sidebar.show {
    left: 0; /* Show when active */
}

/* Sidebar overlay - only shows when sidebar is open */
.sidebar-overlay {
    display: none;
    position: fixed;
    top: 0; /* Cover from top */
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 99;
}

.sidebar-overlay.show {
    display: block;
}

/* Close button */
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

/* Divider line */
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
    z-index: 1; /* Behind sidebar */
}

/* ===== CARD ===== */
.card {
    background: #1a1a1a;
    border-radius: 16px;
    padding: 25px;
    position: relative;
    z-index: 1; /* Behind sidebar */
}

/* ===== ERROR MESSAGES ===== */
.error-container {
    background: rgba(224, 0, 0, 0.1);
    border: 1px solid #e00000;
    border-radius: 10px;
    padding: 15px 20px;
    margin-bottom: 25px;
}

.error-list {
    list-style: none;
    margin: 0;
    padding: 0;
}

.error-list li {
    color: #ff6b6b;
    font-size: 14px;
    padding: 5px 0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.error-list li::before {
    content: "⚠️";
    font-size: 16px;
}

/* ===== INLINE FIELD ERRORS ===== */
.field-error {
    color: #e00000;
    font-size: 12px;
    margin-top: 5px;
    display: block;
}

.form-group input.error,
.form-group select.error,
.form-group textarea.error {
    border-color: #e00000 !important;
    background: rgba(224, 0, 0, 0.05);
}

/* ===== FORM ===== */
.form-group {
    margin-top: 15px;
}

.form-group label {
    font-size: 13px;
    display: block;
    margin-bottom: 6px;
}

.form-group input {
    width: 100%;
    padding: 12px;
    border-radius: 10px;
    background: #0f0f0f;
    border: 1px solid #333;
    color: white;
}

/* ===== STATUS ===== */
.badge {
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 11px;
}

.badge.Approved { background: #1f8f4a; }
.badge.Draft    { background: #555; }
.badge.Pending  { background: #ff9800; }
.badge.Rejected { background: #e00000; }

/* ===== MAP ===== */
#map {
    height: 400px;
    border-radius: 10px;
    margin-top: 10px;
    position: relative;
    z-index: 1; /* Behind sidebar */
}

/* ===== BUTTON ===== */
.btn-next {
    margin-top: 25px;
    padding: 12px 20px;
    background: #e00000;
    border: none;
    border-radius: 10px;
    color: white;
    font-size: 14px;
    cursor: pointer;
}

input[readonly] {
    opacity: 0.6;
    cursor: not-allowed;
}
</style>
</head>

<body>

<!-- HEADER -->
<header class="navbar">
    <div class="navbar-left">
        <div class="hamburger" onclick="toggleSidebar()">☰</div>
        <div class="logo">
            <img src="assets/images/logo-icon.png">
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
        <a href="dashboardstallowner.php">Dashboard</a>
        <a href="stallownermanagestall.php "class="active">Manage Stall Information</a>
        <a href="stallownermanagemenu.php">Manage Menu</a>
        <a href="#">Rate and Review</a>
         <a href="Stallownerchat.php">Messages</a>
        <a href="stallownercontactadmin.php">Contact Admin</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</aside>

<!-- CONTENT -->
<main class="content">
<form method="POST" novalidate>
<section class="card">

<h3>Stall Details</h3>
<p>Status:
    <span class="badge <?php echo $status; ?>">
        <?php echo $status; ?>
    </span>
</p>

<div class="form-group">
    <label>Stall Name *</label>
    <input type="text" name="stall_name"
           class="<?php echo isset($fieldErrors['stall_name']) ? 'error' : ''; ?>"
           value="<?php echo htmlspecialchars($stallName); ?>"
           placeholder="Enter your stall name"
           autocomplete="off"
           <?php echo $isReadonly ? 'readonly' : ''; ?>>
    <?php if (isset($fieldErrors['stall_name'])): ?>
        <span class="field-error"><?php echo $fieldErrors['stall_name']; ?></span>
    <?php endif; ?>
</div>

<div class="form-group">
    <label>Stall Address *</label>
    <input type="text" name="stall_address"
           class="<?php echo isset($fieldErrors['stall_address']) ? 'error' : ''; ?>"
           value="<?php echo htmlspecialchars($stallAddress); ?>"
           placeholder="Enter your stall address"
           autocomplete="off"
           <?php echo $isReadonly ? 'readonly' : ''; ?>>
    <?php if (isset($fieldErrors['stall_address'])): ?>
        <span class="field-error"><?php echo $fieldErrors['stall_address']; ?></span>
    <?php endif; ?>
</div>

<div class="form-group">
    <label>Stall Location (≤ 5 km from UniKL MIIT) *</label>
    <div id="map" style="<?php echo isset($fieldErrors['location']) ? 'border: 2px solid #e00000;' : ''; ?>"></div>
    <?php if (isset($fieldErrors['location'])): ?>
        <span class="field-error"><?php echo $fieldErrors['location']; ?></span>
    <?php endif; ?>
</div>

<input type="hidden" name="latitude" id="latitude" value="<?php echo $latitude; ?>">
<input type="hidden" name="longitude" id="longitude" value="<?php echo $longitude; ?>">
<input type="hidden" name="distance_km" id="distance_km" value="<?php echo $distanceKm; ?>">

<button type="submit" class="btn-next">Next →</button>

</section>
</form>
</main>

</div>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById("sidebar");
    const overlay = document.getElementById("sidebarOverlay");
    sidebar.classList.toggle("show");
    overlay.classList.toggle("show");
}

document.addEventListener("DOMContentLoaded", function () {

    const unikl = [3.1593343, 101.7013095];
    const existingLat = <?php echo $latitude ?: 'null'; ?>;
    const existingLng = <?php echo $longitude ?: 'null'; ?>;

    const map = L.map('map').setView(
        (existingLat && existingLng) ? [existingLat, existingLng] : unikl,
        14
    );

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png')
        .addTo(map);

    L.marker(unikl).addTo(map).bindPopup("UniKL MIIT");

    L.circle(unikl, {
        radius: 5000,
        color: 'red',
        fillOpacity: 0.15
    }).addTo(map);

    let marker;

    if (existingLat && existingLng) {
        marker = L.marker([existingLat, existingLng]).addTo(map);
    }

    <?php if (!$isReadonly): ?>
    map.on('click', function(e) {
        const distance = map.distance(unikl, e.latlng) / 1000;

        if (distance <= 5) {
            if (marker) map.removeLayer(marker);
            marker = L.marker(e.latlng).addTo(map);

            document.getElementById('latitude').value = e.latlng.lat;
            document.getElementById('longitude').value = e.latlng.lng;
            document.getElementById('distance_km').value = distance.toFixed(2);
        } else {
            alert("Location must be within 5 km of UniKL MIIT.");
        }
    });
    <?php endif; ?>

});
</script>

</body>
</html>