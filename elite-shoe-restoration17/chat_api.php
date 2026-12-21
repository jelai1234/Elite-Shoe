<?php
require_once __DIR__ . '/includes/functions.php';
start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function chat_json($data, $status = 200) { http_response_code($status); echo json_encode($data); exit; }
function chat_input() { $raw = file_get_contents('php://input'); $data = json_decode($raw, true); return is_array($data) ? $data : $_POST; }
function chat_online_count() { $r = fetch_one("SELECT COUNT(*) AS n FROM staff_availability WHERE is_available=1"); return (int)($r['n'] ?? 0); }
function chat_conv_by_token($token) { return fetch_one("SELECT * FROM chat_conversations WHERE public_token=?", 's', [$token]); }
function chat_messages($id) { return fetch_all("SELECT id,sender,body,is_read,created_at FROM chat_messages WHERE conversation_id=? ORDER BY created_at ASC,id ASC", 'i', [$id]); }

$action = $_GET['action'] ?? '';
$data = chat_input();

if ($action === 'status') chat_json(['online' => chat_online_count() > 0]);

if ($action === 'start') {
    $name = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $tracking = strtoupper(trim($data['tracking_id'] ?? ''));
    if ($name === '') chat_json(['error'=>'Please enter your name.'], 422);
    $existing = null;
    if ($email !== '') $existing = fetch_one("SELECT * FROM chat_conversations WHERE customer_name=? AND customer_email=? ORDER BY updated_at DESC LIMIT 1", 'ss', [$name,$email]);
    if (!$existing && $tracking !== '') $existing = fetch_one("SELECT * FROM chat_conversations WHERE customer_name=? AND tracking_id=? ORDER BY updated_at DESC LIMIT 1", 'ss', [$name,$tracking]);
    if ($existing) {
        execute_query("UPDATE chat_conversations SET status='open', updated_at=NOW() WHERE id=?", 'i', [$existing['id']]);
        chat_json(['token'=>$existing['public_token'],'resumed'=>true,'messages'=>chat_messages((int)$existing['id']),'online'=>chat_online_count()>0]);
    }
    $token = bin2hex(random_bytes(32));
    $id = insert_query("INSERT INTO chat_conversations (public_token,customer_name,customer_email,tracking_id,is_bot_active) VALUES (?,?,?,?,?)", 'ssssi', [$token,$name,$email ?: null,$tracking ?: null,chat_online_count()===0 ? 1 : 0]);
    if (!$id) chat_json(['error'=>'Unable to start chat. Please try again.'], 500);
    $online = chat_online_count() > 0;
    $welcome = $online ? "Hi {$name}! Welcome to Elite Shoe Restoration. How can we help you today?" : "Hi {$name}! Our team is currently away, but I'm here to assist. I can answer common questions, and a staff member will follow up when they're available.";
    insert_query("INSERT INTO chat_messages (conversation_id,sender,body) VALUES (?,'bot',?)", 'is', [(int)$id,$welcome]);
    chat_json(['token'=>$token,'resumed'=>false,'messages'=>chat_messages((int)$id),'online'=>$online]);
}

if ($action === 'poll') {
    $token = trim($_GET['token'] ?? ''); $conv = chat_conv_by_token($token);
    if (!$conv) chat_json(['error'=>'Conversation not found.'],404);
    if (($_GET['open'] ?? '0') === '1') execute_query("UPDATE chat_messages SET is_read=1 WHERE conversation_id=? AND sender IN ('staff','bot')", 'i', [(int)$conv['id']]);
    chat_json(['messages'=>chat_messages((int)$conv['id']),'online'=>chat_online_count()>0,'status'=>$conv['status']]);
}

if ($action === 'send') {
    $token = trim($data['token'] ?? ''); $body = trim($data['body'] ?? ''); $conv = chat_conv_by_token($token);
    if (!$conv) chat_json(['error'=>'Conversation not found.'],404);
    if ($body === '') chat_json(['error'=>'Message cannot be empty.'],422);
    if ($conv['status'] === 'closed') execute_query("UPDATE chat_conversations SET status='open' WHERE id=?",'i',[(int)$conv['id']]);
    insert_query("INSERT INTO chat_messages (conversation_id,sender,body) VALUES (?,'customer',?)", 'is', [(int)$conv['id'],$body]);
    $online = chat_online_count() > 0;
    if (!$online) {
        $replies = [
            "Thanks for reaching out! Our team is currently busy but will get back to you soon. How can the auto-assistant help you in the meantime?",
            "I'm the auto-assistant. For booking questions, visit our Book a Repair page. For tracking, use your Tracking ID on the Track Repair page.",
            "Our shop hours are 10 AM–8 PM, Monday to Saturday. Sundays are by appointment only.",
            "A 50% deposit is required to confirm your booking, with the remaining balance due at pickup.",
            "I've noted your message. A staff member will respond as soon as they're available. Thanks for your patience!",
            "For urgent concerns, please call our shop directly. Otherwise, leave your question here and we'll reply shortly."
        ];
        $reply = $replies[array_rand($replies)];
        insert_query("INSERT INTO chat_messages (conversation_id,sender,body) VALUES (?,'bot',?)", 'is', [(int)$conv['id'],$reply]);
    }
    execute_query("UPDATE chat_conversations SET updated_at=NOW() WHERE id=?",'i',[(int)$conv['id']]);
    chat_json(['ok'=>true]);
}

// Staff-only dashboard actions
if (strpos($action, 'admin_') === 0 || $action === 'availability') {
    if (!is_logged_in()) chat_json(['error'=>'Please sign in.'],401);
    $staffId = (int)$_SESSION['staff_id'];
    if ($action === 'availability') {
        $available = !empty($data['available']) ? 1 : 0;
        execute_query("INSERT INTO staff_availability (staff_id,is_available) VALUES (?,?) ON DUPLICATE KEY UPDATE is_available=VALUES(is_available),updated_at=NOW()", 'ii', [$staffId,$available]);
        chat_json(['ok'=>true,'online_count'=>chat_online_count()]);
    }
    if ($action === 'admin_list') {
        execute_query("INSERT IGNORE INTO staff_availability (staff_id,is_available) VALUES (?,1)", 'i', [$staffId]);
        $convs = fetch_all("SELECT c.*, (SELECT body FROM chat_messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) AS last_message, (SELECT COUNT(*) FROM chat_messages m2 WHERE m2.conversation_id=c.id AND m2.sender IN ('customer','bot') AND m2.is_read=0) AS unread FROM chat_conversations c ORDER BY c.updated_at DESC LIMIT 100");
        $availability = fetch_one("SELECT is_available FROM staff_availability WHERE staff_id=?",'i',[$staffId]);
        chat_json(['conversations'=>$convs,'available'=>$availability ? (bool)$availability['is_available'] : true,'online_count'=>chat_online_count()]);
    }
    if ($action === 'admin_messages') {
        $id = (int)($_GET['id'] ?? 0); $conv = fetch_one("SELECT * FROM chat_conversations WHERE id=?",'i',[$id]);
        if (!$conv) chat_json(['error'=>'Conversation not found.'],404);
        execute_query("UPDATE chat_messages SET is_read=1 WHERE conversation_id=? AND sender IN ('customer','bot')",'i',[$id]);
        chat_json(['conversation'=>$conv,'messages'=>chat_messages($id)]);
    }
    if ($action === 'admin_send') {
        $id = (int)($data['id'] ?? 0); $body = trim($data['body'] ?? '');
        if (!$id || $body==='') chat_json(['error'=>'Message cannot be empty.'],422);
        insert_query("INSERT INTO chat_messages (conversation_id,sender,sender_id,body) VALUES (?,'staff',?,?)",'iis',[$id,$staffId,$body]);
        execute_query("UPDATE chat_conversations SET is_bot_active=0,status='open',updated_at=NOW() WHERE id=?",'i',[$id]);
        chat_json(['ok'=>true]);
    }
    if ($action === 'admin_close') {
        $id = (int)($data['id'] ?? 0); execute_query("UPDATE chat_conversations SET status='closed',updated_at=NOW() WHERE id=?",'i',[$id]); chat_json(['ok'=>true]);
    }
}
chat_json(['error'=>'Unknown action.'],400);
