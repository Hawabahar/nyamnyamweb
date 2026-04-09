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
   GET STALL OWNER NAME
========================= */
$ownerName = 'Owner';
$ownerDoc = firestoreGetByField('stall_owners', 'email', $email);
if ($ownerDoc) {
    $ownerFields = $ownerDoc['fields'];
    $ownerName = $ownerFields['ownerName']['stringValue'] ?? 'Owner';
}

/* =========================
   GET STALL
========================= */
$stallDoc = firestoreGetByField('stall', 'ownerId', $uid);

if (!$stallDoc) {
    die('Stall not found. Please complete stall setup first.');
}

$stallDocId = basename($stallDoc['name']);

/* =========================
   GET ALL MENUS FOR THIS STALL
========================= */
function getMenusByStall($stallId) {
    $projectId = 'nyam-nyam-77a54';
    $token = getAccessToken();
    
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/menus";
    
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
    
    $menus = [];
    
    if (isset($response['documents'])) {
        foreach ($response['documents'] as $doc) {
            $fields = $doc['fields'];
            $docStallId = $fields['stallId']['stringValue'] ?? '';
            
            if ($docStallId === $stallId) {
                $menus[] = [
                    'id' => basename($doc['name']),
                    'menuName' => $fields['menuName']['stringValue'] ?? '',
                    'description' => $fields['description']['stringValue'] ?? '',
                    'price' => $fields['price']['doubleValue'] ?? $fields['price']['integerValue'] ?? 0,
                    'image' => $fields['image']['stringValue'] ?? '',
                    'available' => $fields['available']['stringValue'] ?? 'Yes',
                    'categoryId' => $fields['categoryId']['stringValue'] ?? '',
                    'createdAt' => $fields['createdAt']['stringValue'] ?? ''
                ];
            }
        }
    }
    
    return $menus;
}

$menus = getMenusByStall($stallDocId);

/* =========================
   GET MENU CATEGORIES FOR THIS STALL
========================= */
function getCategoriesByStall($stallId) {
    $projectId = 'nyam-nyam-77a54';
    $token = getAccessToken();
    
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/menu_categories";
    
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
    
    $categories = [];
    
    if (isset($response['documents'])) {
        foreach ($response['documents'] as $doc) {
            $fields = $doc['fields'];
            $docStallId = $fields['stallId']['stringValue'] ?? '';
            
            if ($docStallId === $stallId) {
                $categories[] = [
                    'id' => basename($doc['name']),
                    'categoryName' => $fields['categoryName']['stringValue'] ?? '',
                    'stallId' => $docStallId
                ];
            }
        }
    }
    
    return $categories;
}

$categories = getCategoriesByStall($stallDocId);

/* =========================
   CALCULATE SUMMARY
========================= */
$totalItems = count($menus);
$availableItems = count(array_filter($menus, function($m) { return $m['available'] === 'Yes'; }));
$unavailableItems = $totalItems - $availableItems;

/* =========================
   HANDLE TOGGLE AVAILABILITY
========================= */
if (isset($_GET['toggle'])) {
    $menuId = $_GET['toggle'];
    
    // Get current menu
    $menuDoc = firestoreGetDocument('menus', $menuId);
    if ($menuDoc) {
        $fields = $menuDoc['fields'];
        $currentAvailability = $fields['available']['stringValue'] ?? 'Yes';
        $newAvailability = ($currentAvailability === 'Yes') ? 'No' : 'Yes';
        
        // Update availability
        firestoreUpdate('menus', $menuId, ['available' => $newAvailability]);
    }
    
    header("Location: stallownermanagemenu.php");
    exit();
}

/* =========================
   HANDLE DELETE MENU
========================= */
if (isset($_GET['delete'])) {
    $menuId = $_GET['delete'];
    
    // Get menu to delete image file
    $menuDoc = firestoreGetDocument('menus', $menuId);
    if ($menuDoc) {
        $fields = $menuDoc['fields'];
        $imagePath = $fields['image']['stringValue'] ?? '';
        
        if (!empty($imagePath) && file_exists($imagePath)) {
            unlink($imagePath);
        }
        
        firestoreDelete('menus', $menuId);
    }
    
    header("Location: stallownermanagemenu.php");
    exit();
}

/* =========================
   HANDLE ADD/EDIT MENU
========================= */
$editMenu = null;

if (isset($_GET['edit'])) {
    $menuId = $_GET['edit'];
    $menuDoc = firestoreGetDocument('menus', $menuId);
    
    if ($menuDoc) {
        $fields = $menuDoc['fields'];
        $editMenu = [
            'id' => $menuId,
            'menuName' => $fields['menuName']['stringValue'] ?? '',
            'description' => $fields['description']['stringValue'] ?? '',
            'price' => $fields['price']['doubleValue'] ?? $fields['price']['integerValue'] ?? 0,
            'image' => $fields['image']['stringValue'] ?? '',
            'categoryId' => $fields['categoryId']['stringValue'] ?? ''
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_menu'])) {
    $menuName = $_POST['menu_name'];
    $categoryId = $_POST['category_id'];
    $description = $_POST['description'];
    $price = (float)$_POST['price'];
    
    // Handle image upload
    $imagePath = '';
    if (isset($_FILES['menu_image']) && $_FILES['menu_image']['error'] === UPLOAD_ERR_OK) {
     $tmp = $_FILES['menu_image']['tmp_name'];
$originalName = $_FILES['menu_image']['name'];

$fileName = $stallDocId . '_' . time() . '_' . $originalName;

// Firebase config
$bucket = "nyam-nyam-77a54.firebasestorage.app";
$firebasePath = "uploads/menu/" . $fileName;

// Upload URL
$url = "https://firebasestorage.googleapis.com/v0/b/$bucket/o?uploadType=media&name=" . urlencode($firebasePath);

// Read file
$fileData = file_get_contents($tmp);

// CURL upload
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $fileData);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

curl_exec($ch);
curl_close($ch);

// FINAL URL
$imagePath = "https://firebasestorage.googleapis.com/v0/b/$bucket/o/" 
    . urlencode($firebasePath) . "?alt=media";  
    } elseif (isset($_POST['existing_image'])) {
        $imagePath = $_POST['existing_image'];
    }
    
    $menuData = [
        'stallId' => $stallDocId,
        'menuName' => $menuName,
        'description' => $description,
        'price' => $price,
        'image' => $imagePath,
        'categoryId' => $categoryId,
        'available' => 'Yes',
        'createdAt' => date('c')
    ];
    
    if (isset($_POST['menu_id']) && !empty($_POST['menu_id'])) {
        // Update existing
        firestoreUpdate('menus', $_POST['menu_id'], $menuData);
    } else {
        // Insert new
        firestoreInsert('menus', uniqid('menu_'), $menuData);
    }
    
    header("Location: stallownermanagemenu.php");
    exit();
}

/* =========================
   HANDLE ADD CATEGORY
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_category'])) {
    $categoryName = trim($_POST['category_name']);
    
    if (!empty($categoryName)) {
        firestoreInsert('menu_categories', uniqid('cat_'), [
            'stallId' => $stallDocId,
            'categoryName' => $categoryName
        ]);
    }
    
    header("Location: stallownermanagemenu.php");
    exit();
}

/* =========================
   HANDLE DELETE CATEGORY
========================= */
if (isset($_GET['delete_category'])) {
    $categoryId = $_GET['delete_category'];
    
    // Check if category has menus
    $hasMenus = false;
    foreach ($menus as $menu) {
        if ($menu['categoryId'] === $categoryId) {
            $hasMenus = true;
            break;
        }
    }
    
    if (!$hasMenus) {
        firestoreDelete('menu_categories', $categoryId);
    }
    
    header("Location: stallownermanagemenu.php");
    exit();
}

// Apply filters
$filteredMenus = $menus;

if (!empty($_GET['search'])) {
    $search = strtolower($_GET['search']);
    $filteredMenus = array_filter($filteredMenus, function($m) use ($search) {
        return strpos(strtolower($m['menuName']), $search) !== false;
    });
}

if (isset($_GET['status']) && $_GET['status'] !== '') {
    $status = $_GET['status'] === '1' ? 'Yes' : 'No';
    $filteredMenus = array_filter($filteredMenus, function($m) use ($status) {
        return $m['available'] === $status;
    });
}

if (!empty($_GET['category'])) {
    $catId = $_GET['category'];
    $filteredMenus = array_filter($filteredMenus, function($m) use ($catId) {
        return $m['categoryId'] === $catId;
    });
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>NYAM-NYAM! | Manage Menu</title>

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

/* ===== SUMMARY CARDS ROW ===== */
.summary-cards-row {
    display: flex;
    gap: 20px;
    margin-bottom: 20px;
}

.summary-card {
    background: #1a1a1a;
    padding: 20px 25px;
    border-radius: 12px;
    border: 1px solid #333;
    flex: 1;
    min-width: 150px;
}

.summary-card h3 {
    font-size: 13px;
    color: #999;
    margin-bottom: 10px;
    text-transform: capitalize;
}

.summary-card .number {
    font-size: 36px;
    font-weight: 600;
    color: #fff;
}

.summary-card.available .number {
    color: #1f8f4a;
}

.summary-card.unavailable .number {
    color: #e00000;
}

/* ===== ACTION BUTTONS ROW ===== */
.action-buttons-row {
    display: flex;
    justify-content: flex-end;
    gap: 15px;
    margin-bottom: 25px;
}

.btn-manage,
.btn-add {
    padding: 12px 24px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    border: none;
    white-space: nowrap;
}

.btn-manage {
    background: #2a2a2a;
    color: white;
    border: 1px solid #3a3a3a;
}

.btn-manage:hover {
    background: #333;
}

.btn-add {
    background: #e00000;
    color: white;
}

.btn-add:hover {
    background: #ff0000;
}

/* ===== FILTER SECTION ===== */
.filter-section {
    background: #1a1a1a;
    padding: 20px;
    border-radius: 12px;
    margin-bottom: 25px;
}

.filter-row {
    display: flex;
    gap: 15px;
    align-items: center;
    flex-wrap: wrap;
}

.filter-row input {
    flex: 1;
    min-width: 250px;
    padding: 12px 20px;
    background: #0f0f0f;
    border: 1px solid #333;
    border-radius: 10px;
    color: white;
    font-size: 14px;
}

.filter-row input::placeholder {
    color: #666;
}

.filter-row select {
    min-width: 180px;
    padding: 12px 20px;
    background: #0f0f0f;
    border: 1px solid #333;
    border-radius: 10px;
    color: white;
    font-size: 14px;
    cursor: pointer;
}

.filter-row select option {
    background: #1a1a1a;
    color: white;
}

.btn-filter,
.btn-reset {
    padding: 12px 24px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    border: none;
    text-decoration: none;
    display: inline-block;
}

.btn-filter {
    background: #2a2a2a;
    color: white;
    border: 1px solid #3a3a3a;
}

.btn-filter:hover {
    background: #333;
}

.btn-reset {
    background: #2a2a2a;
    color: white;
    border: 1px solid #3a3a3a;
}

.btn-reset:hover {
    background: #333;
}

.btn {
    padding: 10px 20px;
    border-radius: 8px;
    border: none;
    font-size: 14px;
    cursor: pointer;
    font-weight: 500;
    text-decoration: none;
    display: inline-block;
}

.btn-primary {
    background: #e00000;
    color: white;
}

.btn-primary:hover {
    background: #ff0000;
}

.btn-secondary {
    background: #333;
    color: white;
}

.btn-secondary:hover {
    background: #444;
}

/* ===== MENU GRID ===== */
.menu-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 25px;
}

.menu-card {
    background: #1a1a1a;
    border-radius: 16px;
    overflow: hidden;
    border: 1px solid #2a2a2a;
    transition: transform 0.2s, box-shadow 0.2s;
    position: relative;
}

.menu-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.5);
}

.menu-image-wrapper {
    position: relative;
    width: 100%;
    height: 220px;
    overflow: hidden;
    background: #0f0f0f;
}

.menu-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.menu-status-badge {
    position: absolute;
    top: 12px;
    right: 12px;
    padding: 6px 16px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-transform: capitalize;
}

.menu-status-badge.available {
    background: #1f8f4a;
    color: white;
}

.menu-status-badge.unavailable {
    background: #666;
    color: white;
}

.menu-body {
    padding: 20px;
}

.menu-body h3 {
    font-size: 20px;
    margin-bottom: 8px;
    color: #fff;
    font-weight: 600;
}

.menu-price {
    font-size: 20px;
    font-weight: 600;
    color: #e00000;
    margin-bottom: 10px;
}

.menu-body p {
    font-size: 13px;
    color: #999;
    margin-bottom: 15px;
    line-height: 1.5;
}

.menu-actions {
    display: flex;
    gap: 10px;
    flex-direction: column;
}

.menu-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 12px 20px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    text-decoration: none;
    border: none;
    width: 100%;
}

.menu-btn-toggle {
    background: #2a2a2a;
    color: white;
    border: 1px solid #3a3a3a;
}

.menu-btn-toggle:hover {
    background: #333;
}

.menu-btn-row {
    display: flex;
    gap: 10px;
}

.menu-btn-edit {
    background: transparent;
    color: white;
    border: 1px solid #3a3a3a;
    flex: 1;
}

.menu-btn-edit:hover {
    background: #2a2a2a;
}

.menu-btn-delete {
    background: transparent;
    color: #ff6b6b;
    border: 1px solid #3a3a3a;
    flex: 1;
}

.menu-btn-delete:hover {
    background: #2a1515;
}

/* ===== MODAL ===== */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.8);
    z-index: 200;
    align-items: center;
    justify-content: center;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: #1a1a1a;
    border-radius: 12px;
    padding: 30px;
    max-width: 600px;
    width: 90%;
    max-height: 80vh;
    overflow-y: auto;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.modal-header h2 {
    font-size: 20px;
}

.modal-close {
    background: none;
    border: none;
    color: #999;
    font-size: 24px;
    cursor: pointer;
}

.modal-close:hover {
    color: #fff;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-size: 14px;
    margin-bottom: 8px;
    color: #ddd;
}

.form-group input,
.form-group select,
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
    min-height: 80px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #666;
}

.empty-state h3 {
    font-size: 18px;
    margin-bottom: 10px;
}

@media (max-width: 768px) {
    .summary-cards-row {
        flex-direction: column;
    }
    
    .action-buttons-row {
        flex-direction: column;
    }
    
    .btn-manage,
    .btn-add {
        width: 100%;
    }
    
    .menu-grid {
        grid-template-columns: 1fr;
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
        <a href="dashboardstallowner.php">Dashboard</a>
        <a href="stallownermanagestall.php">Manage Stall Information</a>
        <a href="stallownermanagemenu.php" class="active">Manage Menu</a>
        <a href="#">Rate and Review</a>
        <a href="#">Message</a>
        <a href="stallownercontactadmin.php">Contact Admin</a>
        <a href="#">Settings</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</aside>

<!-- CONTENT -->
<main class="content">

    <!-- Summary Cards -->
    <div class="summary-cards-row">
        <div class="summary-card">
            <h3>Total Items</h3>
            <div class="number"><?php echo $totalItems; ?></div>
        </div>
        <div class="summary-card available">
            <h3>Available</h3>
            <div class="number"><?php echo $availableItems; ?></div>
        </div>
        <div class="summary-card unavailable">
            <h3>unavailable</h3>
            <div class="number"><?php echo $unavailableItems; ?></div>
        </div>
    </div>
    
    <!-- Action Buttons Row -->
    <div class="action-buttons-row">
        <button type="button" class="btn btn-secondary btn-manage" onclick="openCategoryModal()">
            Manage Categories
        </button>
        <button type="button" class="btn btn-primary btn-add" onclick="openMenuModal()">
            + Add New Item
        </button>
    </div>

    <!-- Search and Filter Section -->
    <div class="filter-section">
        <form method="GET" class="filter-row">
            <input type="text" name="search" placeholder="Search menu..." value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
            
            <select name="category">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo $cat['id']; ?>" <?php echo (isset($_GET['category']) && $_GET['category'] === $cat['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($cat['categoryName']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select name="status">
                <option value="">All Status</option>
                <option value="1" <?php echo (isset($_GET['status']) && $_GET['status'] === '1') ? 'selected' : ''; ?>>Available</option>
                <option value="0" <?php echo (isset($_GET['status']) && $_GET['status'] === '0') ? 'selected' : ''; ?>>Unavailable</option>
            </select>
            
            <button type="submit" class="btn btn-filter">Filter</button>
            <a href="stallownermanagemenu.php" class="btn btn-reset">Reset</a>
        </form>
    </div>

    <!-- Menu Grid -->
    <?php if (count($filteredMenus) > 0): ?>
    <div class="menu-grid">
        <?php foreach ($filteredMenus as $menu): ?>
        <div class="menu-card">
            <div class="menu-image-wrapper">
                <?php if (!empty($menu['image'])): ?>
                    <img src="<?php echo htmlspecialchars($menu['image']); ?>" class="menu-image" alt="<?php echo htmlspecialchars($menu['menuName']); ?>">
                <?php else: ?>
                    <div class="menu-image" style="display: flex; align-items: center; justify-content: center; color: #666; font-size: 14px;">
                        📷 No Image
                    </div>
                <?php endif; ?>
                
                <span class="menu-status-badge <?php echo $menu['available'] === 'Yes' ? 'available' : 'unavailable'; ?>">
                    <?php echo $menu['available'] === 'Yes' ? 'Available' : 'Unavailable'; ?>
                </span>
            </div>
            
            <div class="menu-body">
                <h3><?php echo htmlspecialchars($menu['menuName']); ?></h3>
                <div class="menu-price">RM <?php echo number_format($menu['price'], 2); ?></div>
                <p><?php echo htmlspecialchars($menu['description']); ?></p>
                
                <div class="menu-actions">
                    <a href="?toggle=<?php echo $menu['id']; ?>" class="menu-btn menu-btn-toggle">
                        <?php if ($menu['available'] === 'Yes'): ?>
                            <span>✕</span>
                            Mark Unavailable
                        <?php else: ?>
                            <span>✓</span>
                            Mark Available
                        <?php endif; ?>
                    </a>
                    
                    <div class="menu-btn-row">
                        <a href="?edit=<?php echo $menu['id']; ?>" class="menu-btn menu-btn-edit">
                            <span>✎</span>
                            Edit
                        </a>
                        <a href="?delete=<?php echo $menu['id']; ?>" class="menu-btn menu-btn-delete" onclick="return confirm('Delete this menu item?')">
                            <span>🗑</span>
                            Delete
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <h3>No menu items found</h3>
        <p>Start by adding your first menu item!</p>
        <button type="button" class="btn btn-primary" onclick="openMenuModal()">+ Add Menu Item</button>
    </div>
    <?php endif; ?>

</main>

</div>

<!-- Add/Edit Menu Modal -->
<div class="modal" id="menuModal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><?php echo $editMenu ? 'Edit Menu Item' : 'Add Menu Item'; ?></h2>
            <button class="modal-close" onclick="closeMenuModal()">×</button>
        </div>
        
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="menu_id" value="<?php echo $editMenu['id'] ?? ''; ?>">
            <input type="hidden" name="existing_image" value="<?php echo $editMenu['image'] ?? ''; ?>">
            
            <div class="form-group">
                <label>Menu Name *</label>
                <input type="text" name="menu_name" value="<?php echo htmlspecialchars($editMenu['menuName'] ?? ''); ?>" required>
            </div>
            
            <div class="form-group">
                <label>Category *</label>
                <select name="category_id" required>
                    <option value="">Select Category</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo $cat['id']; ?>" <?php echo (isset($editMenu['categoryId']) && $editMenu['categoryId'] === $cat['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat['categoryName']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Description</label>
                <textarea name="description"><?php echo htmlspecialchars($editMenu['description'] ?? ''); ?></textarea>
            </div>
            
            <div class="form-group">
                <label>Price (RM) *</label>
                <input type="number" step="0.01" name="price" value="<?php echo $editMenu['price'] ?? ''; ?>" required>
            </div>
            
            <div class="form-group">
                <label>Image <?php echo $editMenu ? '(leave empty to keep current)' : '*'; ?></label>
                <input type="file" name="menu_image" accept="image/*" <?php echo $editMenu ? '' : 'required'; ?>>
                <?php if (isset($editMenu['image']) && !empty($editMenu['image'])): ?>
                    <small style="color: #999;">Current: <?php echo basename($editMenu['image']); ?></small>
                <?php endif; ?>
            </div>
            
            <button type="submit" name="save_menu" class="btn btn-primary" style="width: 100%;">
                <?php echo $editMenu ? 'Update Menu' : 'Add Menu'; ?>
            </button>
        </form>
    </div>
</div>

<!-- Add Category Modal -->
<div class="modal" id="categoryModal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Add Category</h2>
            <button class="modal-close" onclick="closeCategoryModal()">×</button>
        </div>
        
        <form method="POST">
            <div class="form-group">
                <label>Category Name *</label>
                <input type="text" name="category_name" required>
            </div>
            
            <button type="submit" name="add_category" class="btn btn-primary" style="width: 100%;">Add Category</button>
        </form>
        
        <hr style="margin: 20px 0; border-color: #333;">
        
        <h3 style="font-size: 16px; margin-bottom: 15px;">Existing Categories</h3>
        <?php if (count($categories) > 0): ?>
            <?php foreach ($categories as $cat): ?>
                <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px; background: #0f0f0f; border-radius: 8px; margin-bottom: 10px;">
                    <span><?php echo htmlspecialchars($cat['categoryName']); ?></span>
                    <a href="?delete_category=<?php echo $cat['id']; ?>" class="btn btn-secondary btn-small" onclick="return confirm('Delete this category? (only if no menu items)')">Delete</a>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="color: #666; text-align: center;">No categories yet</p>
        <?php endif; ?>
    </div>
</div>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById("sidebar");
    const overlay = document.getElementById("sidebarOverlay");
    sidebar.classList.toggle("show");
    overlay.classList.toggle("show");
}

function openMenuModal() {
    document.getElementById("menuModal").classList.add("show");
}

function closeMenuModal() {
    document.getElementById("menuModal").classList.remove("show");
}

function openCategoryModal() {
    document.getElementById("categoryModal").classList.add("show");
}

function closeCategoryModal() {
    document.getElementById("categoryModal").classList.remove("show");
}

<?php if ($editMenu): ?>
// Auto-open menu modal if editing
document.getElementById("menuModal").classList.add("show");
<?php endif; ?>
</script>

</body>
</html>