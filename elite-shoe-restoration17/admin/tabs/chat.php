<?php
require_once __DIR__ . '/../../includes/functions.php';
require_login();
$user = current_user();
staff_heartbeat($user['id']);
$onlineCount = (int)fetch_one("SELECT COUNT(*) as cnt FROM staff_availability WHERE is_available = 1 AND last_seen IS NOT NULL AND last_seen >= (NOW() - INTERVAL " . (int)STAFF_ONLINE_SECONDS . " SECOND)")['cnt'];
$myAvail = get_staff_availability($user['id']);
?>
<div class="admin-header">
    <h1>Chat Console</h1>
    <p>Respond to customer inquiries in real time.</p>
</div>

<div style="display:flex;gap:16px;align-items:center;margin-bottom:24px;flex-wrap:wrap;">
    <div class="dash-stat-card" style="min-width:200px;">
        <div class="dash-stat-icon <?= $onlineCount > 0 ? 'success' : 'warning' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="3"/></svg>
        </div>
        <div>
            <div class="dash-stat-value" id="onlineCount"><?= $onlineCount ?></div>
            <div class="dash-stat-label">Staff Online</div>
        </div>
    </div>
    <div class="dash-stat-card" style="min-width:200px;">
        <div class="dash-stat-icon accent">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        </div>
        <div>
            <div class="dash-stat-value" id="unreadTotal">0</div>
            <div class="dash-stat-label">Unread Messages</div>
        </div>
    </div>
    <div style="margin-left:auto;display:flex;align-items:center;gap:12px;">
        <span style="font-size:0.9rem;color:var(--neutral-600);">Your availability:</span>
        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
            <input type="checkbox" id="availToggle" <?= $myAvail ? 'checked' : '' ?> onchange="toggleAvailability()" style="width:20px;height:20px;" />
            <span id="availLabel" style="font-weight:600;color:<?= $myAvail ? 'var(--success-600)' : 'var(--neutral-500)' ?>;"><?= $myAvail ? 'Available' : 'Away' ?></span>
        </label>
    </div>
</div>

<div class="chat-console">
    <div class="chat-sidebar" id="chatSidebar"><div class="admin-empty" style="padding:40px 16px;"><p>Loading conversations...</p></div></div>
    <div class="chat-main" id="chatMain">
        <div class="chat-empty">
            <p style="color:var(--neutral-400);">Select a conversation to view messages.</p>
        </div>
    </div>
</div>

<script>
var currentConvId = 0;
var convClosed = false;
var lastMsgSig = '';
var CHAT_URL = 'chat_ajax.php';

function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
function post(action, data) {
    var body = 'action=' + encodeURIComponent(action);
    Object.keys(data || {}).forEach(function(k) { body += '&' + k + '=' + encodeURIComponent(data[k]); });
    return fetch(CHAT_URL, { method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: body }).then(function(r) { return r.json(); });
}
function get(qs) {
    return fetch(CHAT_URL + '?' + qs, { credentials: 'same-origin', cache: 'no-store' }).then(function(r) { return r.json(); });
}

function setAvailUI(isAvail) {
    var label = document.getElementById('availLabel');
    document.getElementById('availToggle').checked = !!isAvail;
    label.textContent = isAvail ? 'Available' : 'Away';
    label.style.color = isAvail ? 'var(--success-600)' : 'var(--neutral-500)';
}
function toggleAvailability() {
    var isAvail = document.getElementById('availToggle').checked ? 1 : 0;
    post('availability', { is_available: isAvail }).then(function(d) {
        if (d.ok) { setAvailUI(d.is_available); document.getElementById('onlineCount').textContent = d.online_count; }
    });
}

function loadList() {
    get('action=list').then(function(d) {
        if (!d.ok) return;
        document.getElementById('onlineCount').textContent = d.online_count;
        document.getElementById('unreadTotal').textContent = d.unread_total;
        setAvailUI(d.is_available);
        var box = document.getElementById('chatSidebar');
        if (!d.conversations.length) { box.innerHTML = '<div class="admin-empty" style="padding:40px 16px;"><p>No conversations yet.</p></div>'; return; }
        box.innerHTML = d.conversations.map(function(c) {
            var badge = '';
            if (c.status === 'closed') badge = '<span class="status-badge received" style="font-size:0.7rem;">Closed</span>';
            else if (parseInt(c.is_bot_active)) badge = '<span class="status-badge progress" style="font-size:0.7rem;">Bot</span>';
            var unread = parseInt(c.unread) > 0 ? '<span class="chat-unread-badge" style="position:static;display:inline-flex;margin-left:6px;">' + parseInt(c.unread) + '</span>' : '';
            return '<div class="chat-conv-item' + (parseInt(c.id) === currentConvId ? ' active' : '') + '" data-id="' + parseInt(c.id) + '" onclick="selectConv(' + parseInt(c.id) + ')">'
                + '<div style="display:flex;justify-content:space-between;align-items:flex-start;"><div style="font-weight:600;font-size:0.9rem;">' + esc(c.customer_name) + unread + '</div>' + badge + '</div>'
                + '<div style="font-size:0.8rem;color:var(--neutral-500);margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + esc(c.last_message || '') + '</div>'
                + '<div style="font-size:0.75rem;color:var(--neutral-400);margin-top:2px;">' + (c.tracking_id ? '<span style="font-family:Courier New,monospace;">' + esc(c.tracking_id) + '</span> &middot; ' : '') + esc(c.updated_at) + '</div></div>';
        }).join('');
    }).catch(function() {});
}

function buildThread(conv) {
    var main = document.getElementById('chatMain');
    main.innerHTML = '<div style="padding:12px 16px;border-bottom:1px solid var(--neutral-200);font-weight:600;" id="chatHeader"></div>'
        + '<div class="chat-messages" id="adminMsgs" style="flex:1;overflow-y:auto;padding:16px;"></div>'
        + '<div class="chat-reply" style="padding:12px 16px;">'
        + '<input type="text" id="replyInput" class="form-input" placeholder="Type your reply..." />'
        + '<button class="btn btn-primary" id="sendBtn">Send</button>'
        + '<button class="btn btn-secondary" id="closeBtn">Close chat</button></div>';
    document.getElementById('replyInput').addEventListener('keydown', function(e) { if (e.key === 'Enter') sendReply(); });
    document.getElementById('sendBtn').addEventListener('click', sendReply);
    document.getElementById('closeBtn').addEventListener('click', closeConv);
}

function selectConv(id) {
    currentConvId = id; lastMsgSig = '';
    document.querySelectorAll('.chat-conv-item').forEach(function(el) { el.classList.toggle('active', parseInt(el.dataset.id) === id); });
    buildThread();
    loadMessages(true);
}

function loadMessages(forceScroll) {
    if (!currentConvId) return;
    var id = currentConvId;
    get('action=messages&id=' + id).then(function(d) {
        if (!d.ok || id !== currentConvId) return;
        var conv = d.conversation;
        convClosed = conv.status === 'closed';
        var header = document.getElementById('chatHeader');
        if (header) header.innerHTML = esc(conv.customer_name) + (conv.customer_email ? ' <span style="font-weight:400;color:var(--neutral-500);font-size:0.85rem;">&middot; ' + esc(conv.customer_email) + '</span>' : '') + (conv.tracking_id ? ' <span style="font-weight:400;font-family:Courier New,monospace;font-size:0.85rem;color:var(--primary-600);">&middot; ' + esc(conv.tracking_id) + '</span>' : '') + (convClosed ? ' <span class="status-badge received" style="font-size:0.7rem;">Closed</span>' : '');
        var sig = d.messages.length + ':' + (d.messages.length ? d.messages[d.messages.length - 1].id : 0);
        if (sig === lastMsgSig && !forceScroll) return;
        lastMsgSig = sig;
        var box = document.getElementById('adminMsgs');
        if (!box) return;
        var atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 60;
        if (!d.messages.length) { box.innerHTML = '<p style="color:var(--neutral-400);text-align:center;">No messages yet.</p>'; return; }
        box.innerHTML = d.messages.map(function(m) {
            var mine = m.sender === 'staff' || m.sender === 'bot';
            var label = m.sender === 'bot' ? 'Auto-Assistant' : (m.sender === 'staff' ? 'Staff' : 'Customer');
            return '<div class="chat-msg ' + (mine ? 'chat-msg-staff' : 'chat-msg-customer') + '" style="' + (mine ? 'align-self:flex-end;' : 'align-self:flex-start;') + '">'
                + '<div class="chat-msg-sender">' + label + '</div><div class="chat-msg-body">' + esc(m.body) + '</div><div class="chat-msg-time">' + esc(m.created_at) + '</div></div>';
        }).join('');
        if (forceScroll || atBottom) box.scrollTop = box.scrollHeight;
        loadList();
    }).catch(function() {});
}

function sendReply() {
    var input = document.getElementById('replyInput');
    if (!input || !input.value.trim() || !currentConvId) return;
    var text = input.value;
    input.value = '';
    post('send', { conv_id: currentConvId, body: text }).then(function(d) {
        if (!d.ok) { alert(d.message || 'Could not send.'); input.value = text; return; }
        loadMessages(true);
    });
}

function closeConv() {
    if (!currentConvId || !confirm('Close this conversation?')) return;
    post('close', { conv_id: currentConvId }).then(function() { loadMessages(true); loadList(); });
}

loadList();
setInterval(loadList, 4000);
setInterval(function() { loadMessages(false); }, 2500);
</script>
