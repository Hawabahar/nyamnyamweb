<?php
session_start();
require __DIR__ . '/firestore_rest.php';

if (!isset($_SESSION['stallOwnerEmail'])) {
    header("Location: login.php");
    exit();
}

$email = $_SESSION['stallOwnerEmail'];
$projectId = 'nyam-nyam-77a54';
$conversations = [];

// 1. Fetch Stall Info
$ownerDoc = firestoreGetByField('stall_owners', 'email', $email);
if (!$ownerDoc) { die('Stall owner record not found.'); }

$stallId = $ownerDoc['fields']['stallId']['stringValue'] ?? '';
$stallName = $ownerDoc['fields']['stallName']['stringValue'] ?? 'My Stall';

// 2. Fetch Active Chats
$token = getAccessToken();
$queryUrl = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents:runQuery";
$query = [
    'structuredQuery' => [
        'from' => [['collectionId' => 'chats']],
        'where' => [
            'fieldFilter' => [
                'field' => ['fieldPath' => 'stallId'],
                'op' => 'EQUAL',
                'value' => ['stringValue' => $stallId]
            ]
        ],
        'orderBy' => [['field' => ['fieldPath' => 'lastUpdatedAt'], 'direction' => 'DESCENDING']]
    ]
];

$ch = curl_init($queryUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $token", "Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($query));
$response = json_decode(curl_exec($ch), true);
curl_close($ch);

if (!empty($response)) {
    foreach ($response as $item) {
        if (isset($item['document'])) {
            $doc = $item['document'];
            $f = $doc['fields'];
            $parts = explode('/', $doc['name']);
            $conversations[] = [
                'id' => end($parts),
                'userId' => $f['userId']['stringValue'] ?? 'Unknown',
                'lastMsg' => $f['lastMessage']['stringValue'] ?? 'No messages',
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Stall Inbox</title>
    <style>
        body { background: #0e0e0e; color: white; font-family: 'Poppins', sans-serif; padding: 40px; }
        .card { background: #1a1a1a; padding: 20px; border: 1px solid #333; margin-bottom: 15px; border-radius: 12px; text-decoration: none; display: block; color: white; transition: 0.2s; }
        .card:hover { border-color: #e00000; transform: translateX(5px); }
        .user { font-weight: bold; color: #e00000; margin-bottom: 5px; }
        .preview { color: #888; font-size: 14px; }
    </style>
</head>
<body>
    <h1>💬 Customer Messages</h1>
    <p>Managing: <strong><?= htmlspecialchars($stallName) ?></strong></p>
    <hr style="border: 0; border-top: 1px solid #222; margin-bottom: 30px;">

    <?php if (empty($conversations)): ?>
        <p style="color: #444;">No customer messages yet.</p>
    <?php else: ?>
        <?php foreach ($conversations as $chat): ?>
            <a href="stallowner_chat_room.php?chatRoomId=<?= urlencode($chat['id']) ?>&userId=<?= urlencode($chat['userId']) ?>" class="card">
                <div class="user">Customer ID: <?= htmlspecialchars($chat['userId']) ?></div>
                <div class="preview"><?= htmlspecialchars($chat['lastMsg']) ?></div>
            </a>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>