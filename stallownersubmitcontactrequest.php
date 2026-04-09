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

$ownerId = $_SESSION['stallOwnerId'];

/* =========================
   HANDLE FORM SUBMISSION
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $subject = trim($_POST['subject'] ?? '');
    $description = trim($_POST['description'] ?? '');
    
    // Validate
    if (empty($subject) || empty($description)) {
        header("Location: stallownercontactadmin.php?error=missing_fields");
        exit();
    }
    
    // Handle file upload (if any)
    $attachmentPath = '';
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
       $fileTmp = $_FILES['attachment']['tmp_name'];
$fileName = $ownerId . '_' . time() . '_' . $_FILES['attachment']['name'];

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

// Save URL
$attachmentPath = "https://firebasestorage.googleapis.com/v0/b/$bucket/o/" 
    . urlencode($path) . "?alt=media"; 
    }
    
    // Create contact request in Firestore
    $requestData = [
        'senderId'     => $ownerId,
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
    } else {
        header("Location: stallownercontactadmin.php?error=submission_failed");
    }
    exit();
}

// If not POST, redirect back
header("Location: stallownercontactadmin.php");
exit();
?>