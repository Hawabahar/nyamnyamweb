<?php
session_start();

require __DIR__ . '/firestore_rest.php';

/* =======================
   AUTH
======================= */
if (!isset($_SESSION['stallOwnerId'])) {
    header("Location: login.php");
    exit();
}

$uid   = $_SESSION['stallOwnerId'];
$email = $_SESSION['stallOwnerEmail'] ?? '';
$step1 = $_SESSION['stall_step1'] ?? null;

/* =======================
   GET STALL OWNER NAME
======================= */
$ownerName = 'Owner';
if (!empty($email)) {
    $ownerDoc = firestoreGetByField('stall_owners', 'email', $email);
    if ($ownerDoc) {
        $ownerFields = $ownerDoc['fields'];
        $ownerName = $ownerFields['ownerName']['stringValue'] ?? 'Owner';
    }
}

/* =======================
   GET STALL
======================= */
$stallDoc = firestoreGetByField('stall', 'ownerId', $uid);

if (!$stallDoc) {
    die("Stall not found");
}

// Extract document ID (needed for update)
$stallDocId = basename($stallDoc['name']);

$f = $stallDoc['fields'];
$status = $f['updateStatus']['stringValue'] ?? 'Draft';
$isPending = ($status === 'Pending');

// If Pending, we can view existing data without session
// If not Pending and no session data, redirect back to step 1
if (!$isPending && !$step1) {
    header("Location: stallownermanagestall.php");
    exit();
}

// Get existing data for form repopulation
$existingCuisineId = $f['cuisineId']['stringValue'] ?? '';
$existingBusinessPhone = $f['businessPhone']['stringValue'] ?? '';
$existingOperatingHours = $f['operatingHours']['stringValue'] ?? '';
$existingDaysOpen = $f['daysOpen']['stringValue'] ?? '';
$existingHalalStatus = $f['halalStatus']['stringValue'] ?? 'No';
$existingVegetarianOption = $f['vegetarianOption']['stringValue'] ?? 'No';

// Parse operating hours
$openTime = '';
$closeTime = '';
if ($existingOperatingHours) {
    $times = explode(' - ', $existingOperatingHours);
    $openTime = $times[0] ?? '';
    $closeTime = $times[1] ?? '';
}

// Parse days open
$daysSelected = $existingDaysOpen ? explode(',', $existingDaysOpen) : [];

/* =======================
   GET CUISINE LIST
======================= */
function firestoreListCollection($collection) {
    $projectId = 'nyam-nyam-77a54';
    $token = getAccessToken();
    
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/$collection";
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer $token",
            "Content-Type: application/json"
        ]
    ]);
    
    $response = json_decode(curl_exec($ch), true);
    curl_close($ch);
    
    return $response['documents'] ?? [];
}

$cuisines = firestoreListCollection('cuisine');

/* =======================
   GET EXISTING STALL PHOTOS
   Note: stall_photos uses stallId (not stallOwnerId) as FK
======================= */
function getStallPhotos($stallDocId) {
    $projectId = 'nyam-nyam-77a54';
    $token = getAccessToken();
    
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/stall_photos";
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer $token",
            "Content-Type: application/json"
        ]
    ]);
    
    $response = json_decode(curl_exec($ch), true);
    curl_close($ch);
    
    $photos = [null, null, null]; // 3 slots
    
    if (isset($response['documents'])) {
        foreach ($response['documents'] as $doc) {
            $fields = $doc['fields'];
            
            // Extract stallId (handle both string and reference types)
            $stallId = '';
            if (isset($fields['stallId']['stringValue'])) {
                $stallId = $fields['stallId']['stringValue'];
            } elseif (isset($fields['stallId']['referenceValue'])) {
                $stallId = basename($fields['stallId']['referenceValue']);
            }
            
            if ($stallId === $stallDocId) {
                // Extract slot number
                $slot = 0;
                if (isset($fields['slot']['integerValue'])) {
                    $slot = (int)$fields['slot']['integerValue'];
                } elseif (isset($fields['slot']['doubleValue'])) {
                    $slot = (int)$fields['slot']['doubleValue'];
                }
                
                // Extract photo path (check both photoPath and photoUrl)
                $photoPath = '';
                if (isset($fields['photoPath']['stringValue'])) {
                    $photoPath = $fields['photoPath']['stringValue'];
                } elseif (isset($fields['photoUrl']['stringValue'])) {
                    $photoPath = $fields['photoUrl']['stringValue'];
                }
                
                if ($slot >= 1 && $slot <= 3 && !empty($photoPath)) {
                    $photos[$slot - 1] = $photoPath;
                }
            }
        }
    }
    
    return $photos;
}

// Use stallDocId instead of uid
$existingPhotos = getStallPhotos($stallDocId);

// Debug: Check if photos were found
// Uncomment to debug:
// echo "<pre>DEBUG: Stall Doc ID: " . $stallDocId . "</pre>";
// echo "<pre>DEBUG: Existing Photos: "; print_r($existingPhotos); echo "</pre>";

/* =======================
   SUBMIT
   Note: Form submission only allowed when NOT Pending
   When Pending: User can only VIEW data, cannot submit
======================= */
$errors = [];
$fieldErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isPending) {

    // Validate fields
    $cuisineId = $_POST['cuisine_id'] ?? '';
    $businessPhone = trim($_POST['business_phone'] ?? '');
    $openTime = $_POST['open_time'] ?? '';
    $closeTime = $_POST['close_time'] ?? '';
    $halalStatus = $_POST['halal_status'] ?? '';
    $vegetarianOption = $_POST['vegetarian_option'] ?? '';
    $daysOpen = $_POST['days_open'] ?? [];
    
    // Validation with field tracking
    if (empty($cuisineId)) {
        $errors[] = "Cuisine type is required";
        $fieldErrors['cuisine_id'] = "Cuisine type is required";
    }
    
    if (empty($businessPhone)) {
        $errors[] = "Business phone is required";
        $fieldErrors['business_phone'] = "Business phone is required";
    }
    
    if (empty($openTime) || empty($closeTime)) {
        $errors[] = "Operating hours are required";
        $fieldErrors['operating_hours'] = "Both opening and closing time are required";
    }
    
    if (empty($halalStatus)) {
        $errors[] = "Halal status is required";
        $fieldErrors['halal_status'] = "Please select halal status";
    }
    
    if (empty($vegetarianOption)) {
        $errors[] = "Vegetarian option is required";
        $fieldErrors['vegetarian_option'] = "Please select vegetarian option";
    }
    
    if (empty($daysOpen) || !is_array($daysOpen) || count($daysOpen) === 0) {
        $errors[] = "Please select at least one operating day";
        $fieldErrors['days_open'] = "Please select at least one operating day";
    }

    // Check photos - must have exactly 3
    $photoCount = 0;
    $hasExistingPhotos = 0;
    $removedPhotos = $_POST['removed_photos'] ?? [];
    
    for ($i = 0; $i < 3; $i++) {
        // Check if new photo uploaded
        if (isset($_FILES['stall_photos']['error'][$i]) && $_FILES['stall_photos']['error'][$i] === UPLOAD_ERR_OK) {
            $photoCount++;
        }
        // Check if photo already exists AND not marked as removed
        elseif (!empty($existingPhotos[$i]) && empty($removedPhotos[$i])) {
            $hasExistingPhotos++;
        }
    }

    $totalPhotos = $photoCount + $hasExistingPhotos;
    
    if ($totalPhotos < 3) {
        $errors[] = "You must upload exactly 3 photos. Currently you have " . $totalPhotos . " photo(s)";
        $fieldErrors['photos'] = "You must upload exactly 3 photos. Currently you have " . $totalPhotos . " photo(s)";
    }

    // If no errors, proceed with save
    if (empty($errors)) {

            /* =======================
               PHOTO UPLOAD (3 SLOTS)
               Keep existing photos if not replaced
            ======================= */
            // Create uploads directory if not exists
      
            $photoPaths = [];
            $photoInsertSuccess = 0;
            $photoInsertFailed = 0;

            for ($i = 0; $i < 3; $i++) {
                // Check if new photo uploaded for this slot
                if (isset($_FILES['stall_photos']['tmp_name'][$i]) && 
                    isset($_FILES['stall_photos']['error'][$i]) && 
                    $_FILES['stall_photos']['error'][$i] === UPLOAD_ERR_OK) {
                    
                    // New photo uploaded - save it
                    $tmp  = $_FILES['stall_photos']['tmp_name'][$i];
                    $originalName = $_FILES['stall_photos']['name'][$i];
                    

                    $fileName = $uid . '_' . ($i + 1) . '_' . time() . '_' . $originalName;

                    // Firebase config
$bucket = "nyam-nyam-77a54.firebasestorage.app";
$firebasePath = "uploads/stalls/" . $fileName;

// Upload URL
$url = "https://firebasestorage.googleapis.com/v0/b/$bucket/o?uploadType=media&name=" . urlencode($firebasePath);

// Read file
$fileData = file_get_contents($tmp);

// Upload using CURL
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $fileData);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

curl_exec($ch);
curl_close($ch);

// FINAL URL (THIS IS IMPORTANT)
$path = "https://firebasestorage.googleapis.com/v0/b/$bucket/o/" 
    . urlencode($firebasePath) . "?alt=media";
        
                        // Insert new photo record to Firestore
                        // Use stallId (not stallOwnerId) as FK
                        $photoData = [
                            'stallId'   => $stallDocId,  // Stall document ID (FK)
                            'slot'      => $i + 1,
                            'photoUrl'  => $path,        // Use photoUrl field name
                            'createdAt' => date('c')     // Timestamp
                        ];
                        
                        $photoDocId = uniqid('photo_' . $stallDocId . '_');
                        $result = firestoreInsert('stall_photos', $photoDocId, $photoData);
                        
                        if ($result) {
                            $photoInsertSuccess++;
                            $photoPaths[] = $path;
                            error_log("Photo uploaded successfully: Slot " . ($i + 1) . " - " . $path);
                        } else {
                            $photoInsertFailed++;
                            error_log("ERROR: Failed to insert photo to Firestore: Slot " . ($i + 1));
                        }
                   
                } else {
                    // No new photo uploaded - keep existing
                    if (!empty($existingPhotos[$i])) {
                        $photoPaths[] = $existingPhotos[$i];
                    }
                }
            }
            
            // Log upload summary
            error_log("Photo upload summary: Success=$photoInsertSuccess, Failed=$photoInsertFailed");

            /* =======================
               UPDATE STALL DOCUMENT
            ======================= */
            $updateData = [
                'ownerId'           => $uid,
                'stallName'         => $step1['stall_name'],
                'stallAddress'      => $step1['stall_address'],
                'latitude'          => (float) $step1['latitude'],
                'longitude'         => (float) $step1['longitude'],
                'distanceKm'        => (float) $step1['distance_km'],
                'cuisineId'         => $_POST['cuisine_id'],
                'businessPhone'     => $_POST['business_phone'],
                'operatingHours'    => $_POST['open_time'] . " - " . $_POST['close_time'],
                'daysOpen'          => implode(",", $_POST['days_open']),
                'halalStatus'       => $_POST['halal_status'],
                'vegetarianOption'  => $_POST['vegetarian_option'],
                'updateStatus'      => 'Pending'
            ];

            // Update stall document
            $stallUpdateResult = firestoreInsert('stall', $stallDocId, $updateData);

            // Clear session data
            unset($_SESSION['stall_step1']);

            // Show detailed success message
            $message = "Update submitted for admin approval!\\n\\n";
            $message .= "Photos uploaded: " . $photoInsertSuccess . " of 3\\n";
            
            if ($photoInsertFailed > 0) {
                $message .= "Warning: " . $photoInsertFailed . " photo(s) failed to save!";
            }

            echo "<script>
                alert('" . $message . "');
                window.location.href = 'stallownermanagestall.php';
            </script>";
            exit();
        }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>NYAM-NYAM! | Additional Stall Information</title>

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
    max-width: 1200px;
    margin: 0 auto;
    position: relative;
    z-index: 1; /* Behind sidebar */
}

.card {
    background: #1a1a1a;
    border-radius: 16px;
    padding: 30px;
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

.checkbox-group.error {
    border: 1px solid #e00000;
    border-radius: 8px;
    padding: 10px;
    background: rgba(224, 0, 0, 0.05);
}

.radio-group.error {
    border: 1px solid #e00000;
    border-radius: 8px;
    padding: 10px;
    background: rgba(224, 0, 0, 0.05);
}

.photo-section.error .photo-row {
    border: 2px solid #e00000;
    border-radius: 14px;
    padding: 10px;
    background: rgba(224, 0, 0, 0.05);
}

.form-group {
    margin-top: 20px;
}

.form-group label {
    font-size: 14px;
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 12px;
    border-radius: 10px;
    background: #0f0f0f;
    border: 1px solid #333;
    color: white;
    font-size: 14px;
}

.form-group input:focus,
.form-group select:focus {
    outline: none;
    border-color: #e00000;
}

.inline {
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
}

.badge {
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.badge.Approved { background: #1f8f4a; }
.badge.Draft { background: #555; }
.badge.Pending { background: #ff9800; }
.badge.Rejected { background: #e00000; }

input[readonly], select[disabled] {
    opacity: 0.6;
    cursor: not-allowed;
}

.btn-row {
    display: flex;
    justify-content: space-between;
    margin-top: 30px;
    gap: 15px;
}

.btn-back {
    padding: 12px 30px;
    background: #333;
    border: none;
    border-radius: 10px;
    color: white;
    font-size: 14px;
    cursor: pointer;
    font-weight: 600;
}

.btn-back:hover {
    background: #444;
}

.btn-next {
    padding: 12px 30px;
    background: #e00000;
    border: none;
    border-radius: 10px;
    color: white;
    font-size: 14px;
    cursor: pointer;
    font-weight: 600;
}

.btn-next:hover {
    background: #ff0000;
}

.photo-section {
    margin-top: 30px;
}

.photo-row {
    display: flex;
    gap: 20px;
    margin-top: 15px;
    flex-wrap: nowrap; /* Keep in single row */
    overflow-x: auto; /* Allow horizontal scroll if needed */
}

.photo-box {
    width: 200px;
    height: 200px;
    border: 2px dashed #e00000;
    border-radius: 14px;
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background: rgba(20, 20, 20, 0.6);
    cursor: pointer;
    transition: all 0.3s;
}

.photo-box:hover {
    background: rgba(30, 30, 30, 0.8);
    border-color: #ff0000;
}

/* Black border when photo is uploaded */
.photo-box.has-image {
    background: transparent;
    border: 2px solid #333;
    border-style: solid;
}

.photo-box.has-image:hover {
    border-color: #444;
}

.photo-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 12px;
}

.photo-label {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    color: #e00000;
    font-size: 13px;
    font-weight: 500;
    pointer-events: none;
}

.photo-label::before {
    content: "↑";
    font-size: 50px;
    font-weight: bold;
    color: #e00000;
    line-height: 1;
}

.photo-box input[type="file"] {
    position: absolute;
    inset: 0;
    opacity: 0;
    cursor: pointer;
}

.remove-btn {
    position: absolute;
    top: 8px;
    right: 8px;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    border: none;
    background: rgba(224, 0, 0, 0.9);
    color: white;
    font-size: 16px;
    cursor: pointer;
    display: none;
}

.photo-box:hover .remove-btn {
    display: flex;
    align-items: center;
    justify-content: center;
}

.checkbox-group {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-top: 10px;
}

.checkbox-group label {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    cursor: pointer;
}

.checkbox-group input[type="checkbox"] {
    width: auto;
    cursor: pointer;
}

.radio-group {
    display: flex;
    gap: 20px;
    margin-top: 10px;
}

.radio-group label {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    cursor: pointer;
}

.radio-group input[type="radio"] {
    width: auto;
    cursor: pointer;
}

h3 {
    font-size: 20px;
    margin-bottom: 10px;
}

.status-row {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 20px;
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
        <a href="stallownermanagestall.php" class="active">Manage Stall Information</a>
        <a href="stallownermanagemenu.php">Manage Menu</a>
        <a href="#">Rate and Review</a>
        <a href="#">Message</a>
        <a href="stallownercontactadmin.php">Contact Admin</a>
        <a href="#">Settings</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</aside>

<main class="content">

<form method="POST" enctype="multipart/form-data" novalidate>

<section class="card">

    <h3>Additional Stall Information</h3>
    
    <div class="status-row">
        <span>Status:</span>
        <span class="badge <?php echo $status; ?>">
            <?php echo $status; ?>
        </span>
    </div>

 

    <!-- STALL PHOTOS -->
    <div class="photo-section <?php echo isset($fieldErrors['photos']) ? 'error' : ''; ?>">
        <h3>Stall Photos</h3>
        <p style="color:#aaa;font-size:13px; margin-top: 5px;">Upload exactly 3 photos of your stall</p>
        <?php if (isset($fieldErrors['photos'])): ?>
            <span class="field-error"><?php echo $fieldErrors['photos']; ?></span>
        <?php endif; ?>

        <div class="photo-row">

            <!-- SLOT 1 -->
            <div class="photo-box <?php echo !empty($existingPhotos[0]) ? 'has-image' : ''; ?>">
                <?php if (!empty($existingPhotos[0])): ?>
                    <img id="preview1" src="<?= htmlspecialchars($existingPhotos[0]) ?>" class="photo-img">
                <?php else: ?>
                    <img id="preview1" class="photo-img" style="display:none;">
                    <span id="label1" class="photo-label">Required</span>
                <?php endif; ?>

                <?php if (!$isPending): ?>
                    <input type="hidden" id="removed1" name="removed_photos[]" value="">
                    <input type="file" id="file1" name="stall_photos[]" accept="image/*"
                           onchange="previewImage(this, 1)">
                    <?php if (!empty($existingPhotos[0])): ?>
                        <button type="button" class="remove-btn" onclick="removeImage(1)">×</button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- SLOT 2 -->
            <div class="photo-box <?php echo !empty($existingPhotos[1]) ? 'has-image' : ''; ?>">
                <?php if (!empty($existingPhotos[1])): ?>
                    <img id="preview2" src="<?= htmlspecialchars($existingPhotos[1]) ?>" class="photo-img">
                <?php else: ?>
                    <img id="preview2" class="photo-img" style="display:none;">
                    <span id="label2" class="photo-label">Required</span>
                <?php endif; ?>

                <?php if (!$isPending): ?>
                    <input type="hidden" id="removed2" name="removed_photos[]" value="">
                    <input type="file" id="file2" name="stall_photos[]" accept="image/*"
                           onchange="previewImage(this, 2)">
                    <?php if (!empty($existingPhotos[1])): ?>
                        <button type="button" class="remove-btn" onclick="removeImage(2)">×</button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- SLOT 3 -->
            <div class="photo-box <?php echo !empty($existingPhotos[2]) ? 'has-image' : ''; ?>">
                <?php if (!empty($existingPhotos[2])): ?>
                    <img id="preview3" src="<?= htmlspecialchars($existingPhotos[2]) ?>" class="photo-img">
                <?php else: ?>
                    <img id="preview3" class="photo-img" style="display:none;">
                    <span id="label3" class="photo-label">Required</span>
                <?php endif; ?>

                <?php if (!$isPending): ?>
                    <input type="hidden" id="removed3" name="removed_photos[]" value="">
                    <input type="file" id="file3" name="stall_photos[]" accept="image/*"
                           onchange="previewImage(this, 3)">
                    <?php if (!empty($existingPhotos[2])): ?>
                        <button type="button" class="remove-btn" onclick="removeImage(3)">×</button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <!-- CUISINE TYPE -->
    <div class="form-group">
        <label>Cuisine Type *</label>
        <select name="cuisine_id"
                class="<?php echo isset($fieldErrors['cuisine_id']) ? 'error' : ''; ?>"
                <?php echo $isPending ? 'disabled' : ''; ?>
               >
            <option value="">-- Select Cuisine Type --</option>
            <?php foreach ($cuisines as $cuisine): 
                $cuisineFields = $cuisine['fields'];
                $cuisineId = basename($cuisine['name']);
                $cuisineName = $cuisineFields['name']['stringValue'] ?? 'Unknown';
            ?>
                <option value="<?php echo htmlspecialchars($cuisineId); ?>"
                        <?php echo ($existingCuisineId === $cuisineId) ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($cuisineName); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if (isset($fieldErrors['cuisine_id'])): ?>
            <span class="field-error"><?php echo $fieldErrors['cuisine_id']; ?></span>
        <?php endif; ?>
    </div>

    <!-- BUSINESS PHONE -->
    <div class="form-group">
        <label>Business Phone *</label>
        <input type="text"
               name="business_phone"
               class="<?php echo isset($fieldErrors['business_phone']) ? 'error' : ''; ?>"
               placeholder="e.g., 0123456789"
               value="<?php echo htmlspecialchars($existingBusinessPhone); ?>"
               <?php echo $isPending ? 'readonly' : ''; ?>
               maxlength="11"
              >
        <?php if (isset($fieldErrors['business_phone'])): ?>
            <span class="field-error"><?php echo $fieldErrors['business_phone']; ?></span>
        <?php endif; ?>
    </div>

    <!-- OPERATING HOURS -->
    <div class="form-group">
        <label>Operating Hours *</label>
        <div class="inline">
            <input type="time" 
                   name="open_time"
                   class="<?php echo isset($fieldErrors['operating_hours']) ? 'error' : ''; ?>"
                   value="<?php echo $openTime; ?>" 
                   <?php echo $isPending ? 'readonly' : ''; ?>
                  
                   style="flex: 1;">
            <span style="display: flex; align-items: center; color: #999;">to</span>
            <input type="time" 
                   name="close_time"
                   class="<?php echo isset($fieldErrors['operating_hours']) ? 'error' : ''; ?>"
                   value="<?php echo $closeTime; ?>" 
                   <?php echo $isPending ? 'readonly' : ''; ?>
                  
                   style="flex: 1;">
        </div>
        <?php if (isset($fieldErrors['operating_hours'])): ?>
            <span class="field-error"><?php echo $fieldErrors['operating_hours']; ?></span>
        <?php endif; ?>
    </div>

    <!-- DAYS OPEN -->
    <div class="form-group">
        <label>Days Open *</label>
        <div class="checkbox-group <?php echo isset($fieldErrors['days_open']) ? 'error' : ''; ?>">
            <?php
            $days = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"];
            foreach ($days as $d):
            ?>
            <label>
                <input type="checkbox"
                       name="days_open[]"
                       value="<?php echo $d; ?>"
                       <?php echo in_array($d, $daysSelected) ? 'checked' : ''; ?>
                       <?php echo $isPending ? 'disabled' : ''; ?>>
                <?php echo $d; ?>
            </label>
            <?php endforeach; ?>
        </div>
        <?php if (isset($fieldErrors['days_open'])): ?>
            <span class="field-error"><?php echo $fieldErrors['days_open']; ?></span>
        <?php endif; ?>
    </div>

    <!-- HALAL STATUS -->
    <div class="form-group">
        <label>Halal Status *</label>
        <div class="radio-group <?php echo isset($fieldErrors['halal_status']) ? 'error' : ''; ?>">
            <label>
                <input type="radio" name="halal_status" value="Yes"
                    <?php echo ($existingHalalStatus === 'Yes') ? 'checked' : ''; ?>
                    <?php echo $isPending ? 'disabled' : ''; ?>
                   > Yes
            </label>
            <label>
                <input type="radio" name="halal_status" value="No"
                    <?php echo ($existingHalalStatus === 'No') ? 'checked' : ''; ?>
                    <?php echo $isPending ? 'disabled' : ''; ?>
                   > No
            </label>
        </div>
        <?php if (isset($fieldErrors['halal_status'])): ?>
            <span class="field-error"><?php echo $fieldErrors['halal_status']; ?></span>
        <?php endif; ?>
    </div>

    <!-- VEGETARIAN OPTION -->
    <div class="form-group">
        <label>Vegetarian Option *</label>
        <div class="radio-group <?php echo isset($fieldErrors['vegetarian_option']) ? 'error' : ''; ?>">
            <label>
                <input type="radio" name="vegetarian_option" value="Yes"
                    <?php echo ($existingVegetarianOption === 'Yes') ? 'checked' : ''; ?>
                    <?php echo $isPending ? 'disabled' : ''; ?>
                   > Yes
            </label>
            <label>
                <input type="radio" name="vegetarian_option" value="No"
                    <?php echo ($existingVegetarianOption === 'No') ? 'checked' : ''; ?>
                    <?php echo $isPending ? 'disabled' : ''; ?>
                   > No
            </label>
        </div>
        <?php if (isset($fieldErrors['vegetarian_option'])): ?>
            <span class="field-error"><?php echo $fieldErrors['vegetarian_option']; ?></span>
        <?php endif; ?>
    </div>

    <div class="btn-row">
        <!-- Back button (always shown) -->
        <button type="button" class="btn-back" onclick="goBack()">
            ← Back
        </button>

        <!-- Submit button (hidden when Pending) -->
        <?php if (!$isPending): ?>
        <button type="submit" class="btn-next">
            Submit Update for Approval
        </button>
        <?php endif; ?>
    </div>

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

function goBack() {
    window.location.href = "stallownermanagestall.php";
}

function previewImage(input, index) {
    const img   = document.getElementById('preview' + index);
    const label = document.getElementById('label' + index);
    const box   = img.closest('.photo-box');

    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            img.src = e.target.result;
            img.style.display = 'block';
            if (label) label.style.display = 'none';
            if (box) box.classList.add('has-image');
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function removeImage(index) {
    const img = document.getElementById('preview' + index);
    const label = document.getElementById('label' + index);
    const fileInput = document.getElementById('file' + index);
    const removedInput = document.getElementById('removed' + index);
    const box = img.closest('.photo-box');

    img.src = '';
    img.style.display = 'none';
    if (label) label.style.display = 'block';
    if (box) box.classList.remove('has-image');

    fileInput.value = '';
    
    // Mark this photo as removed
    if (removedInput) {
        removedInput.value = '1';
    }
}
</script>

</body>
</html>