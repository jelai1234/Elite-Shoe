<?php
require_once __DIR__ . '/includes/functions.php';
start_session();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Lightweight availability check (polled by the widget even when closed)
if ($action === 'status') {
    json_response(['ok' => true, 'staff_online' => is_staff_online()]);
}

// Start or resume a conversation
if ($action === 'start') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $trackingId = strtoupper(trim($_POST['tracking_id'] ?? ''));

    if (!$name) {
        json_response(['ok' => false, 'message' => 'Name is required']);
    }

    $conversation = null;

    // Try to find an existing conversation to resume
    if ($email) {
        $conversation = fetch_one(
            "SELECT * FROM chat_conversations WHERE customer_name = ? AND customer_email = ? ORDER BY updated_at DESC LIMIT 1",
            'ss', [$name, $email]
        );
    } elseif ($trackingId) {
        $conversation = fetch_one(
            "SELECT * FROM chat_conversations WHERE customer_name = ? AND tracking_id = ? ORDER BY updated_at DESC LIMIT 1",
            'ss', [$name, $trackingId]
        );
    }

    $staffOnline = is_staff_online();

    if ($conversation) {
        // Resume: reopen if closed
        if ($conversation['status'] === 'closed') {
            execute_query("UPDATE chat_conversations SET status = 'open', updated_at = CURRENT_TIMESTAMP WHERE id = ?", 'i', [$conversation['id']]);
            $conversation['status'] = 'open';
        }
        $resumed = true;
    } else {
        $conversationId = insert_query(
            "INSERT INTO chat_conversations (customer_name, customer_email, tracking_id, is_bot_active) VALUES (?,?,?,?)",
            'sssi', [$name, $email ?: null, $trackingId ?: null, $staffOnline ? 0 : 1]
        );
        // Welcome message
        $welcome = $staffOnline
            ? "Hi $name! Welcome to Elite Shoe Restoration. How can we help you today?"
            : "Hi $name! Our team is currently away, but I'm here to assist. Ask me about our shop hours, deposit policy, or how to book a repair.";
        insert_query(
            "INSERT INTO chat_messages (conversation_id, sender, body, is_read) VALUES (?, 'bot', ?, 0)",
            'is', [$conversationId, $welcome]
        );
        $conversation = fetch_one("SELECT * FROM chat_conversations WHERE id = ?", 'i', [$conversationId]);
        $resumed = false;
    }

    json_response([
        'ok' => true,
        'resumed' => $resumed,
        'staff_online' => $staffOnline,
        'conversation' => $conversation
    ]);
}

// Send a customer message
if ($action === 'send') {
    $convId = (int)($_POST['conv_id'] ?? 0);
    $body = trim($_POST['body'] ?? '');
    if (!$convId || !$body) {
        json_response(['ok' => false, 'message' => 'Missing data']);
    }
    insert_query(
        "INSERT INTO chat_messages (conversation_id, sender, body, is_read) VALUES (?, 'customer', ?, 0)",
        'is', [$convId, $body]
    );
    execute_query("UPDATE chat_conversations SET updated_at = CURRENT_TIMESTAMP WHERE id = ?", 'i', [$convId]);

    // Bot reply if no staff online and bot is active
    $conv = fetch_one("SELECT * FROM chat_conversations WHERE id = ?", 'i', [$convId]);
    if ($conv && $conv['is_bot_active'] && !is_staff_online()) {
        send_bot_reply($convId);
    }
    json_response(['ok' => true]);
}

// Poll for messages
if ($action === 'poll') {
    $convId = (int)($_GET['conv_id'] ?? 0);
    if (!$convId) {
        json_response(['ok' => false, 'messages' => []]);
    }
    // Mark staff/bot messages as read when customer is viewing
    execute_query("UPDATE chat_messages SET is_read = 1 WHERE conversation_id = ? AND sender IN ('staff','bot')", 'i', [$convId]);
    $messages = fetch_all("SELECT * FROM chat_messages WHERE conversation_id = ? ORDER BY created_at ASC", 'i', [$convId]);
    $conv = fetch_one("SELECT status FROM chat_conversations WHERE id = ?", 'i', [$convId]);
    json_response([
        'ok' => true,
        'staff_online' => is_staff_online(),
        'status' => $conv ? $conv['status'] : 'open',
        'messages' => $messages
    ]);
}

json_response(['ok' => false, 'message' => 'Unknown action']);
