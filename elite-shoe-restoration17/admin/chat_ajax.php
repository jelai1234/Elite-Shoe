<?php
// JSON endpoint used by the admin/staff Chat tab and the availability heartbeat.
require_once __DIR__ . '/../includes/functions.php';
start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Please sign in again.']);
    exit;
}
$staffId = (int)$_SESSION['staff_id'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

function online_count() {
    $secs = (int)STAFF_ONLINE_SECONDS;
    $r = fetch_one("SELECT COUNT(*) AS n FROM staff_availability WHERE is_available = 1 AND last_seen IS NOT NULL AND last_seen >= (NOW() - INTERVAL $secs SECOND)");
    return (int)($r['n'] ?? 0);
}

if ($action === 'heartbeat') {
    staff_heartbeat($staffId);
    retry_outbox(5);
    json_response(['ok' => true, 'online_count' => online_count()]);
}

if ($action === 'availability') {
    $avail = !empty($_POST['is_available']) ? 1 : 0;
    set_staff_availability($staffId, $avail);
    json_response(['ok' => true, 'is_available' => (bool)$avail, 'online_count' => online_count()]);
}

if ($action === 'list') {
    staff_heartbeat($staffId);
    $convs = fetch_all("SELECT c.*,
        (SELECT body FROM chat_messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message,
        (SELECT COUNT(*) FROM chat_messages m2 WHERE m2.conversation_id = c.id AND m2.sender = 'customer' AND m2.is_read = 0) AS unread
        FROM chat_conversations c ORDER BY c.updated_at DESC LIMIT 100");
    $unreadTotal = 0;
    foreach ($convs as $c) $unreadTotal += (int)$c['unread'];
    json_response([
        'ok' => true,
        'conversations' => $convs,
        'unread_total' => $unreadTotal,
        'is_available' => get_staff_availability($staffId),
        'online_count' => online_count()
    ]);
}

if ($action === 'messages') {
    $id = (int)($_GET['id'] ?? 0);
    $conv = fetch_one("SELECT * FROM chat_conversations WHERE id = ?", 'i', [$id]);
    if (!$conv) json_response(['ok' => false, 'message' => 'Conversation not found.']);
    execute_query("UPDATE chat_messages SET is_read = 1 WHERE conversation_id = ? AND sender = 'customer'", 'i', [$id]);
    $msgs = fetch_all("SELECT id, sender, sender_id, body, created_at FROM chat_messages WHERE conversation_id = ? ORDER BY id ASC", 'i', [$id]);
    json_response(['ok' => true, 'conversation' => $conv, 'messages' => $msgs]);
}

if ($action === 'send') {
    $id = (int)($_POST['conv_id'] ?? 0);
    $body = trim($_POST['body'] ?? '');
    if (!$id || $body === '') json_response(['ok' => false, 'message' => 'Message cannot be empty.']);
    insert_query("INSERT INTO chat_messages (conversation_id, sender, sender_id, body, is_read) VALUES (?, 'staff', ?, ?, 1)", 'iis', [$id, $staffId, $body]);
    execute_query("UPDATE chat_conversations SET is_bot_active = 0, status = 'open', updated_at = CURRENT_TIMESTAMP WHERE id = ?", 'i', [$id]);
    staff_heartbeat($staffId);
    json_response(['ok' => true]);
}

if ($action === 'close') {
    $id = (int)($_POST['conv_id'] ?? 0);
    if ($id) execute_query("UPDATE chat_conversations SET status = 'closed', updated_at = CURRENT_TIMESTAMP WHERE id = ?", 'i', [$id]);
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'message' => 'Unknown action.']);
