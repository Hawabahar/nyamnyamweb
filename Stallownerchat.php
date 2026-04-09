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
$ownerDoc  = firestoreGetByField('stall_owners', 'email', $email);
if ($ownerDoc) {
    $ownerName = $ownerDoc['fields']['ownerName']['stringValue'] ?? 'Owner';
}

/* =========================
   GET STALL
========================= */
$stallDoc = firestoreGetByField('stall', 'ownerId', $uid);
if (!$stallDoc) {
    die('Stall not found. Please complete stall setup first.');
}
$stallFields = $stallDoc['fields'];
$stallName   = $stallFields['stallName']['stringValue'] ?? 'My Stall';

// This is the Firestore document ID — must match stallId stored by Flutter in chats
$stallDocId = basename($stallDoc['name']);

// ── TEMPORARY DEBUG (uncomment to verify) ──
// die("Your stallDocId = [$stallDocId] — make sure this matches the stallId field in your Firestore chats collection. Check image 2 shows stallId: 8OhaQZPPx9YRAs650Ntj6JeG2q52");

/* =========================
   FETCH ALL CHATS FOR THIS STALL
   Simple query — no orderBy (avoids needing Firestore composite index)
========================= */
function getChatsForStall(string $stallId): array
{
    $projectId = 'nyam-nyam-77a54';
    $token     = getAccessToken();

    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents:runQuery";

    $query = [
        'structuredQuery' => [
            'from'  => [['collectionId' => 'chats']],
            'where' => [
                'fieldFilter' => [
                    'field' => ['fieldPath' => 'stallId'],
                    'op'    => 'EQUAL',
                    'value' => ['stringValue' => $stallId],
                ]
            ]
        ]
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER     => [
            "Authorization: Bearer $token",
            "Content-Type: application/json",
        ],
        CURLOPT_POSTFIELDS => json_encode($query),
    ]);

    $response = json_decode(curl_exec($ch), true);
    curl_close($ch);

    $chats = [];
    if (!is_array($response)) return $chats;

    foreach ($response as $row) {
        if (empty($row['document'])) continue;
        $doc    = $row['document'];
        $f      = $doc['fields'] ?? [];
        $chatId = basename($doc['name']);

        $chats[] = [
            'chatId'      => $chatId,
            'userId'      => $f['userId']['stringValue']      ?? '',
            'stallId'     => $f['stallId']['stringValue']     ?? '',
            'stallName'   => $f['stallName']['stringValue']   ?? '',
            'lastMessage' => $f['lastMessage']['stringValue'] ?? '(no messages yet)',
            'updatedAt'   => $f['lastUpdatedAt']['timestampValue'] ?? ($f['lastUpdatedAt']['stringValue'] ?? ''),
        ];
    }

    // Sort by updatedAt descending (newest first) — done in PHP, no Firestore index needed
    usort($chats, function ($a, $b) {
        return strcmp($b['updatedAt'], $a['updatedAt']);
    });

    return $chats;
}

/* =========================
   FETCH MESSAGES FOR ONE CHAT
========================= */
function getMessages(string $chatId): array
{
    $projectId = 'nyam-nyam-77a54';
    $token     = getAccessToken();

    // Get messages subcollection — no orderBy to avoid index requirement
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/chats/$chatId/messages";

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER     => [
            "Authorization: Bearer $token",
            "Content-Type: application/json",
        ],
    ]);

    $response = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (empty($response['documents'])) return [];

    $messages = [];
    foreach ($response['documents'] as $doc) {
        $f     = $doc['fields'] ?? [];
        $rawTs = $f['createdAt']['timestampValue'] ?? ($f['createdAt']['stringValue'] ?? '');
        $time  = $rawTs ? date('h:i A', strtotime($rawTs)) : '';

        $messages[] = [
            'msgId'   => basename($doc['name']),
            'text'    => $f['text']['stringValue']   ?? ($f['content']['stringValue'] ?? ''),
            'sentBy'  => $f['sentBy']['stringValue'] ?? 'user',
            'userId'  => $f['userId']['stringValue'] ?? '',
            'stallId' => $f['stallId']['stringValue'] ?? '',
            'time'    => $time,
            'rawTs'   => $rawTs,
        ];
    }

    // Sort by createdAt ascending — done in PHP
    usort($messages, function ($a, $b) {
        return strcmp($a['rawTs'], $b['rawTs']);
    });

    return $messages;
}

/* =========================
   SEND MESSAGE (owner reply)
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $chatId  = trim($_POST['chat_id']  ?? '');
    $msgText = trim($_POST['message']  ?? '');
    $userId  = trim($_POST['user_id']  ?? '');

    if ($chatId && $msgText) {
        $projectId = 'nyam-nyam-77a54';
        $token     = getAccessToken();
        $now       = gmdate('Y-m-d\TH:i:s\Z');
        $msgId     = uniqid('msg_');

        // 1. Insert message into subcollection
        $msgUrl = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/chats/$chatId/messages/$msgId";
        $msgPayload = json_encode([
            'fields' => [
                'text'      => ['stringValue' => $msgText],
                'content'   => ['stringValue' => $msgText],
                'sentBy'    => ['stringValue' => 'owner'],
                'userId'    => ['stringValue' => $userId],
                'stallId'   => ['stringValue' => $stallDocId],
                'createdAt' => ['timestampValue' => $now],
            ]
        ]);

        $ch = curl_init($msgUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => 'PATCH',
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => [
                "Authorization: Bearer $token",
                "Content-Type: application/json",
            ],
            CURLOPT_POSTFIELDS => $msgPayload,
        ]);
        curl_exec($ch);
        curl_close($ch);

        // 2. Update parent chat doc (lastMessage + lastUpdatedAt)
        firestoreUpdate('chats', $chatId, [
            'lastMessage'   => $msgText,
            'lastUpdatedAt' => $now,
        ]);
    }

    header("Location: stallownerchat.php?chat=" . urlencode($chatId));
    exit();
}

/* =========================
   LOAD DATA
========================= */
$chats        = getChatsForStall($stallDocId);
$activeChatId = $_GET['chat'] ?? ($chats[0]['chatId'] ?? '');
$activeChat   = null;
$messages     = [];

foreach ($chats as $c) {
    if ($c['chatId'] === $activeChatId) {
        $activeChat = $c;
        break;
    }
}

if ($activeChatId) {
    $messages = getMessages($activeChatId);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NYAM-NYAM! | Messages</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Alfa+Slab+One&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Abhaya+Libre:wght@600&display=swap" rel="stylesheet">

<style>
* { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
body { background: #0e0e0e; color: white; height: 100vh; display: flex; flex-direction: column; overflow: hidden; }

/* ===== NAVBAR ===== */
.navbar {
    display: flex; align-items: center;
    padding: 16px 30px;
    background: #161616;
    border-bottom: 1px solid #2a2a2a;
    flex-shrink: 0; z-index: 50;
}
.navbar-left { display: flex; align-items: center; gap: 16px; }
.hamburger { font-size: 22px; cursor: pointer; color: #ccc; }
.hamburger:hover { color: #fff; }
.logo { display: flex; align-items: center; gap: 10px; }
.logo img { width: 38px; height: 38px; border-radius: 8px; }
.brand-name { font-family: 'Alfa Slab One', serif; font-size: 20px; }
.brand-sub  { font-family: 'Abhaya Libre', serif; font-size: 11px; color: #bbb; }

/* ===== SIDEBAR ===== */
.sidebar {
    width: 260px; background: #1a1a1a; padding: 20px 0;
    position: fixed; left: -260px; top: 0; bottom: 0;
    transition: left 0.3s ease; z-index: 100;
    overflow-y: auto; box-shadow: 2px 0 10px rgba(0,0,0,0.5);
}
.sidebar.show { left: 0; }
.sidebar-overlay {
    display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0,0,0,0.5); z-index: 99;
}
.sidebar-overlay.show { display: block; }
.sidebar-close {
    position: absolute; top: 14px; right: 14px;
    font-size: 22px; color: #999; cursor: pointer;
    background: none; border: none; padding: 4px 8px;
}
.sidebar-close:hover { color: #fff; }
.profile { text-align: center; margin: 40px 0 20px; padding: 0 20px; }
.avatar {
    width: 64px; height: 64px; border-radius: 50%;
    background: linear-gradient(135deg,#ff6b6b,#ff5252);
    display: flex; align-items: center; justify-content: center;
    margin: auto; font-size: 26px; box-shadow: 0 4px 14px rgba(255,107,107,0.4);
}
.profile p { margin-top: 10px; font-size: 13px; color: #e0e0e0; }
.sidebar hr { border: none; border-top: 1px solid #2a2a2a; margin: 16px 0; }
nav { padding: 0 10px; }
nav a {
    display: block; padding: 12px 18px; color: #aaa;
    text-decoration: none; font-size: 13px;
    border-radius: 8px; margin: 3px 0; transition: all 0.2s;
}
nav a:hover { background: #252525; color: #fff; padding-left: 24px; }
nav a.active { background: #2a2a2a; color: #fff; font-weight: 600; border-left: 3px solid #e00000; }
nav a.logout { color: #ff6b6b; margin-top: 16px; }
nav a.logout:hover { background: #2a1515; color: #ff5252; }

/* ===== CHAT LAYOUT ===== */
.chat-container { display: flex; flex: 1; overflow: hidden; height: calc(100vh - 71px); }

/* ===== CHAT LIST ===== */
.chat-list {
    width: 320px; flex-shrink: 0;
    background: #141414; border-right: 1px solid #222;
    display: flex; flex-direction: column; overflow: hidden;
}
.chat-list-header { padding: 20px 20px 16px; border-bottom: 1px solid #222; flex-shrink: 0; }
.chat-list-header h2 { font-size: 18px; font-weight: 600; color: #fff; }
.chat-list-header p  { font-size: 12px; color: #666; margin-top: 4px; }
.chat-list-body { overflow-y: auto; flex: 1; }
.chat-list-body::-webkit-scrollbar { width: 4px; }
.chat-list-body::-webkit-scrollbar-track { background: #141414; }
.chat-list-body::-webkit-scrollbar-thumb { background: #333; border-radius: 2px; }

.chat-item {
    display: flex; align-items: center; gap: 14px;
    padding: 16px 20px; cursor: pointer;
    border-bottom: 1px solid #1e1e1e;
    text-decoration: none; color: inherit;
    transition: background 0.15s;
}
.chat-item:hover { background: #1a1a1a; }
.chat-item.active { background: #1f1f1f; border-left: 3px solid #e00000; }
.chat-avatar {
    width: 46px; height: 46px; border-radius: 50%;
    background: linear-gradient(135deg,#444,#222);
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; flex-shrink: 0;
}
.chat-item-info { flex: 1; min-width: 0; }
.chat-item-name { font-size: 14px; font-weight: 600; color: #fff; margin-bottom: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.chat-item-preview { font-size: 12px; color: #666; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.chat-item-time { font-size: 11px; color: #555; flex-shrink: 0; }

.no-chats {
    display: flex; flex-direction: column;
    align-items: center; justify-content: center;
    height: 100%; padding: 40px 20px; text-align: center; color: #555;
}
.no-chats .icon { font-size: 48px; margin-bottom: 16px; }
.no-chats p { font-size: 14px; line-height: 1.6; }


/* ===== CHAT WINDOW ===== */
.chat-window { flex: 1; display: flex; flex-direction: column; background: #0e0e0e; overflow: hidden; }
.chat-window-header {
    padding: 16px 24px; background: #161616; border-bottom: 1px solid #222;
    display: flex; align-items: center; gap: 14px; flex-shrink: 0;
}
.chat-window-header .user-avatar {
    width: 42px; height: 42px; border-radius: 50%;
    background: linear-gradient(135deg,#444,#222);
    display: flex; align-items: center; justify-content: center; font-size: 18px;
}
.chat-window-header .user-info h3 { font-size: 15px; font-weight: 600; }
.chat-window-header .user-info p  { font-size: 12px; color: #666; }
.chat-refresh {
    margin-left: auto; background: #222; border: 1px solid #333;
    color: #aaa; padding: 8px 14px; border-radius: 8px; font-size: 12px;
    cursor: pointer; text-decoration: none; transition: all 0.2s;
}
.chat-refresh:hover { background: #2a2a2a; color: #fff; }

/* Messages */
.messages-area {
    flex: 1; overflow-y: auto; padding: 24px 20px;
    display: flex; flex-direction: column; gap: 12px;
}
.messages-area::-webkit-scrollbar { width: 4px; }
.messages-area::-webkit-scrollbar-track { background: #0e0e0e; }
.messages-area::-webkit-scrollbar-thumb { background: #2a2a2a; border-radius: 2px; }

.msg-row { display: flex; align-items: flex-end; gap: 10px; }
.msg-row.owner { flex-direction: row-reverse; }
.msg-avatar {
    width: 30px; height: 30px; border-radius: 50%;
    background: linear-gradient(135deg,#333,#1a1a1a);
    display: flex; align-items: center; justify-content: center;
    font-size: 13px; flex-shrink: 0;
}
.msg-row.owner .msg-avatar { background: linear-gradient(135deg,#b30000,#800000); }
.msg-bubble {
    max-width: 65%; padding: 12px 16px; border-radius: 18px;
    font-size: 14px; line-height: 1.5; word-break: break-word;
}
.msg-row.user  .msg-bubble { background: #1e1e1e; color: #e0e0e0; border-bottom-left-radius: 4px; }
.msg-row.owner .msg-bubble { background: #e00000; color: #fff;    border-bottom-right-radius: 4px; }
.msg-time { font-size: 10px; color: #555; margin-top: 4px; padding: 0 4px; }
.msg-row.owner .msg-time { text-align: right; }
.msg-group { display: flex; flex-direction: column; max-width: 65%; }
.msg-row.owner .msg-group { align-items: flex-end; }

.date-separator {
    display: flex; align-items: center; gap: 12px;
    margin: 8px 0; color: #444; font-size: 11px;
}
.date-separator::before, .date-separator::after { content: ''; flex: 1; height: 1px; background: #222; }

.no-chat-selected {
    flex: 1; display: flex; flex-direction: column;
    align-items: center; justify-content: center;
    color: #444; text-align: center; padding: 40px;
}
.no-chat-selected .icon { font-size: 64px; margin-bottom: 20px; opacity: 0.4; }
.no-chat-selected h3 { font-size: 18px; color: #555; margin-bottom: 8px; }
.no-chat-selected p  { font-size: 13px; color: #444; }

/* Input */
.chat-input-area { padding: 16px 20px; background: #141414; border-top: 1px solid #222; flex-shrink: 0; }
.chat-input-form { display: flex; gap: 12px; align-items: center; }
.chat-input-form input[type="text"] {
    flex: 1; padding: 12px 18px; background: #1e1e1e;
    border: 1px solid #2a2a2a; border-radius: 24px;
    color: #fff; font-size: 14px; outline: none; transition: border-color 0.2s;
}
.chat-input-form input[type="text"]:focus { border-color: #e00000; }
.chat-input-form input[type="text"]::placeholder { color: #555; }
.btn-send {
    width: 46px; height: 46px; border-radius: 50%; background: #e00000;
    border: none; cursor: pointer; display: flex; align-items: center;
    justify-content: center; font-size: 18px; flex-shrink: 0;
    transition: background 0.2s, transform 0.1s;
}
.btn-send:hover  { background: #ff1a1a; }
.btn-send:active { transform: scale(0.95); }
#chat-bottom { height: 1px; }
</style>
</head>

<body>

<!-- NAVBAR -->
<header class="navbar">
    <div class="navbar-left">
        <div class="hamburger" onclick="toggleSidebar()">☰</div>
        <div class="logo">
            <img src="assets/images/logo-icon.png" alt="Logo">
            <div>
                <div class="brand-name">NYAM-NYAM!</div>
                <div class="brand-sub">Stall Owner Portal</div>
            </div>
        </div>
    </div>
</header>

<!-- SIDEBAR -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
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
        <a href="stallownermanagemenu.php">Manage Menu</a>
        <a href="#">Rate and Review</a>
        <a href="stallownerchat.php" class="active">Message</a>
        <a href="stallownercontactadmin.php">Contact Admin</a>
        <a href="#">Settings</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</aside>

<!-- MAIN -->
<div class="chat-container">

    <!-- LEFT: Chat List -->
    <div class="chat-list">
        <div class="chat-list-header">
            <h2>💬 Messages</h2>
            <p><?php echo htmlspecialchars($stallName); ?></p>
        </div>

        <div class="chat-list-body">
            <?php if (empty($chats)): ?>
                <div class="no-chats">
                    <div class="icon">📭</div>
                    <p>No messages yet.<br>Customers will appear here when they message you.</p>
                </div>
            <?php else: ?>
                <?php foreach ($chats as $chat): ?>
                    <?php
                        $userLabel   = 'Customer';
                        $userDoc     = firestoreGetDocument('users', $chat['userId']);
                        if (!$userDoc) {
                            $userDoc = firestoreGetByField('users', 'userId', $chat['userId']);
                        }
                        if ($userDoc) {
                            $uf = $userDoc['fields'] ?? [];
                            $userLabel = $uf['name']['stringValue']
                                      ?? $uf['displayName']['stringValue']
                                      ?? $uf['username']['stringValue']
                                      ?? 'Customer';
                        }
                        $timeLabel = '';
                        if (!empty($chat['updatedAt'])) {
                            $ts = strtotime($chat['updatedAt']);
                            $timeLabel = $ts ? date('h:i A', $ts) : '';
                        }
                        $isActive = ($chat['chatId'] === $activeChatId);
                    ?>
                    <a href="stallownerchat.php?chat=<?php echo urlencode($chat['chatId']); ?>"
                       class="chat-item <?php echo $isActive ? 'active' : ''; ?>">
                        <div class="chat-avatar">👤</div>
                        <div class="chat-item-info">
                            <div class="chat-item-name"><?php echo htmlspecialchars($userLabel); ?></div>
                            <div class="chat-item-preview"><?php echo htmlspecialchars($chat['lastMessage']); ?></div>
                        </div>
                        <?php if ($timeLabel): ?>
                            <div class="chat-item-time"><?php echo $timeLabel; ?></div>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- RIGHT: Chat Window -->
    <div class="chat-window">
        <?php if (!$activeChatId || !$activeChat): ?>
            <div class="no-chat-selected">
                <div class="icon">💬</div>
                <h3>Select a conversation</h3>
                <p>Choose a customer from the left to view their messages.</p>
            </div>
        <?php else: ?>
            <div class="chat-window-header">
                <div class="user-avatar">👤</div>
                <div class="user-info">
                    <?php
                        $headerName    = 'Customer';
                        $headerUserDoc = firestoreGetDocument('users', $activeChat['userId']);
                        if (!$headerUserDoc) {
                            $headerUserDoc = firestoreGetByField('users', 'userId', $activeChat['userId']);
                        }
                        if ($headerUserDoc) {
                            $huf = $headerUserDoc['fields'] ?? [];
                            $headerName = $huf['name']['stringValue']
                                       ?? $huf['displayName']['stringValue']
                                       ?? $huf['username']['stringValue']
                                       ?? 'Customer';
                        }
                    ?>
                    <h3><?php echo htmlspecialchars($headerName); ?></h3>
                    <p>Customer</p>
                </div>
                <a href="stallownerchat.php?chat=<?php echo urlencode($activeChatId); ?>" class="chat-refresh">
                    🔄 Refresh
                </a>
            </div>

            <div class="messages-area" id="messagesArea">
                <?php if (empty($messages)): ?>
                    <div style="text-align:center;color:#444;margin:auto;font-size:14px;">
                        No messages yet. Wait for the customer to say hello! 👋
                    </div>
                <?php else: ?>
                    <?php
                    $lastDate = '';
                    foreach ($messages as $msg):
                        $msgDate = '';
                        if (!empty($msg['rawTs'])) {
                            $ts = strtotime($msg['rawTs']);
                            $msgDate = $ts ? date('d M Y', $ts) : '';
                        }
                        if ($msgDate && $msgDate !== $lastDate):
                            $lastDate = $msgDate;
                    ?>
                        <div class="date-separator"><?php echo htmlspecialchars($msgDate); ?></div>
                    <?php endif;
                        $side  = ($msg['sentBy'] === 'owner') ? 'owner' : 'user';
                        $emoji = $side === 'owner' ? '🏪' : '👤';
                    ?>
                    <div class="msg-row <?php echo $side; ?>">
                        <div class="msg-avatar"><?php echo $emoji; ?></div>
                        <div class="msg-group">
                            <div class="msg-bubble"><?php echo htmlspecialchars($msg['text']); ?></div>
                            <?php if ($msg['time']): ?>
                                <div class="msg-time"><?php echo $msg['time']; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <div id="chat-bottom"></div>
            </div>

            <div class="chat-input-area">
                <form method="POST" class="chat-input-form" onsubmit="return validateMsg()">
                    <input type="hidden" name="chat_id" value="<?php echo htmlspecialchars($activeChatId); ?>">
                    <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($activeChat['userId']); ?>">
                    <input type="text" name="message" id="msgInput" placeholder="Type a reply…" autocomplete="off">
                    <button type="submit" name="send_message" class="btn-send" title="Send">➤</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

</div>

<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}
function validateMsg() {
    return document.getElementById('msgInput').value.trim().length > 0;
}
window.addEventListener('load', function () {
    const bottom = document.getElementById('chat-bottom');
    if (bottom) bottom.scrollIntoView({ behavior: 'smooth' });
});
<?php if ($activeChatId): ?>
setTimeout(function () { window.location.reload(); }, 10000);
<?php endif; ?>
</script>

</body>
</html>