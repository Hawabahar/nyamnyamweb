<?php
session_start();

require __DIR__ . '/firestore_rest.php';

/* =========================
   AUTH CHECK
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

// You can add more dashboard data here
// For example: count pending stalls, total stall owners, etc.
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>NYAM-NYAM! | Admin Dashboard</title>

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

/* ===== DASHBOARD CARDS ===== */
.dashboard-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 25px;
    margin-bottom: 40px;
}

.stat-card {
    background: #1a1a1a;
    border-radius: 12px;
    padding: 25px;
    border: 1px solid #333;
    transition: all 0.3s;
}

.stat-card:hover {
    transform: translateY(-5px);
    border-color: #e00000;
}

.stat-card h3 {
    font-size: 14px;
    color: #999;
    margin-bottom: 10px;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.stat-card .number {
    font-size: 42px;
    font-weight: 600;
    color: white;
    margin-bottom: 5px;
}

.stat-card .label {
    font-size: 13px;
    color: #666;
}

.stat-card.pending .number {
    color: #ffa500;
}

.stat-card.approved .number {
    color: #1f8f4a;
}

.stat-card.total .number {
    color: #3498db;
}

/* ===== QUICK ACTIONS ===== */
.quick-actions {
    background: #1a1a1a;
    border-radius: 12px;
    padding: 30px;
    border: 1px solid #333;
}

.quick-actions h3 {
    font-size: 20px;
    margin-bottom: 20px;
}

.action-buttons {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
}

.action-btn {
    padding: 15px 20px;
    background: #252525;
    border: 1px solid #333;
    border-radius: 10px;
    color: white;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 10px;
    transition: all 0.3s;
}

.action-btn:hover {
    background: #e00000;
    border-color: #e00000;
    transform: translateX(5px);
}

.action-btn .icon {
    font-size: 24px;
}

/* ===== PAGE HEADER ===== */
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
        <a href="admindashboard.php" class="active" >Dashboard</a>
        <a href="adminmanagestall.php">Manage Stall</a>
        <a href="">Manage Users</a>
        <a href="">Manage Review</a>
        <a href="adminmanagecontactadmin.php">Manage Contact Admin</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</aside>

<!-- CONTENT -->
<main class="content">
        
        <div class="page-header">
            <h2>Admin Dashboard</h2>
            <p>Welcome back! Here's what's happening today.</p>
        </div>

        <!-- STATISTICS CARDS -->
        <div class="dashboard-grid">
            <div class="stat-card pending">
                <h3>Pending Approvals</h3>
                <div class="number">5</div>
                <div class="label">Stalls awaiting review</div>
            </div>

            <div class="stat-card approved">
                <h3>Active Stalls</h3>
                <div class="number">24</div>
                <div class="label">Currently approved</div>
            </div>

            <div class="stat-card total">
                <h3>Total Stall Owners</h3>
                <div class="number">28</div>
                <div class="label">Registered owners</div>
            </div>

            <div class="stat-card total">
                <h3>Total Students</h3>
                <div class="number">156</div>
                <div class="label">Active users</div>
            </div>
        </div>

        <!-- QUICK ACTIONS -->
        <div class="quick-actions">
            <h3>Quick Actions</h3>
            <div class="action-buttons">
                <a href="adminmanagestalls.php" class="action-btn">
                    <span class="icon">🏪</span>
                    <span>Review Stalls</span>
                </a>
                <a href="adminmanageowners.php" class="action-btn">
                    <span class="icon">👥</span>
                    <span>Manage Owners</span>
                </a>
                <a href="adminmanagemenus.php" class="action-btn">
                    <span class="icon">📋</span>
                    <span>View Menus</span>
                </a>
                <a href="adminreports.php" class="action-btn">
                    <span class="icon">📊</span>
                    <span>View Reports</span>
                </a>
            </div>
        </div>

    </main>

</div>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById("sidebar");
    const overlay = document.getElementById("sidebarOverlay");
    sidebar.classList.toggle("show");
    overlay.classList.toggle("show");
}
</script>

</body>
</html>