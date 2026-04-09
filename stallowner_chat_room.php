<?php
session_start();
if (!isset($_SESSION['stallOwnerEmail'])) { header("Location: login.php"); exit(); }

$chatRoomId = $_GET['chatRoomId'] ?? '';
$userId = $_GET['userId'] ?? 'Customer';
?>
<!DOCTYPE html>
<html>
<head>
    <title>Chat with <?= htmlspecialchars($userId) ?></title>
    <style>
        body { background: #0e0e0e; color: white; font-family: sans-serif; display: flex; flex-direction: column; height: 100vh; margin: 0; }
        #msgList { flex: 1; overflow-y: auto; padding: 20px; display: flex; flex-direction: column; gap: 10px; }
        .bubble { padding: 12px 18px; border-radius: 15px; max-width: 70%; line-height: 1.4; }
        .me { background: #e00000; align-self: flex-end; border-bottom-right-radius: 2px; }
        .them { background: #222; align-self: flex-start; border-bottom-left-radius: 2px; border: 1px solid #333; }
        .input-box { background: #161616; padding: 20px; display: flex; gap: 10px; border-top: 1px solid #222; }
        input { flex: 1; background: #222; border: 1px solid #333; padding: 12px; color: white; border-radius: 8px; outline: none; }
        button { background: #e00000; color: white; border: none; padding: 0 25px; border-radius: 8px; cursor: pointer; font-weight: bold; }
    </style>
</head>
<body>

<div style="padding: 20px; background: #161616; border-bottom: 1px solid #222;">
    <a href="stallowner_chat_inbox.php" style="color: #e00000; text-decoration: none;">← Back</a>
    <span style="margin-left: 20px;">Chatting with <strong><?= htmlspecialchars($userId) ?></strong></span>
</div>

<div id="msgList"></div>

<div class="input-box">
    <input type="text" id="mInput" placeholder="Type a message...">
    <button onclick="send()">Send</button>
</div>

<script type="module">
  import { initializeApp } from "https://www.gstatic.com/firebasejs/10.7.1/firebase-app.js";
  import { getFirestore, collection, query, orderBy, onSnapshot, addDoc, serverTimestamp, doc, updateDoc } from "https://www.gstatic.com/firebasejs/10.7.1/firebase-firestore.js";

  const firebaseConfig = {
    apiKey: "YOUR_API_KEY",
    authDomain: "nyam-nyam-77a54.firebaseapp.com",
    projectId: "nyam-nyam-77a54",
    storageBucket: "nyam-nyam-77a54.appspot.com",
    messagingSenderId: "YOUR_SENDER_ID",
    appId: "YOUR_APP_ID"
  };

  const app = initializeApp(firebaseConfig);
  const db = getFirestore(app);
  const roomId = "<?= $chatRoomId ?>";

  // Listen for Messages
  const q = query(collection(db, "chats", roomId, "messages"), orderBy("createdAt", "asc"));
  onSnapshot(q, (snap) => {
    const list = document.getElementById('msgList');
    list.innerHTML = "";
    snap.forEach(d => {
      const data = d.data();
      const div = document.createElement('div');
      div.className = `bubble ${data.sentBy === 'stallOwner' ? 'me' : 'them'}`;
      div.textContent = data.content;
      list.appendChild(div);
    });
    list.scrollTop = list.scrollHeight;
  });

  // Send Message
  window.send = async () => {
    const el = document.getElementById('mInput');
    const txt = el.value.trim();
    if(!txt) return;

    await addDoc(collection(db, "chats", roomId, "messages"), {
      content: txt,
      sentBy: 'stallOwner',
      createdAt: serverTimestamp()
    });

    await updateDoc(doc(db, "chats", roomId), {
      lastMessage: txt,
      lastUpdatedAt: serverTimestamp()
    });

    el.value = "";
  };
</script>
</body>
</html>