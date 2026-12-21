<?php
// Customer-facing floating chat widget. Include this in footer.php.
// Uses session to remember the conversation during the current page visit only.
if (session_status() === PHP_SESSION_NONE) session_start();
$chatStaffOnline = is_staff_online();
?>
<div id="chatWidgetRoot">
    <button id="chatFab" class="chat-fab" onclick="toggleChatWidget()" aria-label="Chat with us">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        <span id="chatUnreadBadge" class="chat-unread-badge" style="display:none;">0</span>
    </button>

    <div id="chatWindow" class="chat-window" style="display:none;">
        <div class="chat-window-header">
            <div>
                <div style="font-weight:600;">Elite Shoe Restoration</div>
                <div style="font-size:0.78rem;display:flex;align-items:center;gap:6px;" id="chatOnlineStatus">
                    <span class="chat-status-dot <?= $chatStaffOnline ? 'online' : '' ?>"></span>
                    <span id="chatOnlineText"><?= $chatStaffOnline ? "Available — staff online" : 'Away — auto-assistant active' ?></span>
                </div>
            </div>
            <button onclick="toggleChatWidget()" style="color:white;background:none;border:none;cursor:pointer;padding:4px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>

        <!-- Pre-chat form -->
        <div id="chatPreForm" class="chat-body">
            <p style="color:var(--neutral-600);font-size:0.9rem;margin-bottom:16px;">
                Hi! Tell us who you are to start chatting with our team.
            </p>
            <div class="form-group">
                <label class="form-label">Name: <span class="req">*</span></label>
                <input class="form-input" id="chatName" placeholder="Enter your name" />
            </div>
            <div class="form-group">
                <label class="form-label">Email: (optional)</label>
                <input class="form-input" id="chatEmail" type="email" placeholder="Enter your email" />
            </div>
            <div class="form-group">
                <label class="form-label">Tracking ID:</label>
                <input class="form-input" id="chatTracking" placeholder="Enter you tracking ID" maxlength="8" style="text-transform:uppercase;" />
            </div>
            <button class="btn btn-primary" style="width:100%;" onclick="startChat()">Start Chat</button>
            <div id="chatPreError" class="form-error" style="margin-top:8px;display:none;"></div>
        </div>

        <!-- Messages -->
        <div id="chatMessagesWrap" class="chat-body" style="display:none;">
            <div id="chatResumeBanner" class="chat-resume-banner" style="display:none;">— Previous conversation loaded —</div>
            <div id="chatMessages" class="chat-messages"></div>
            <div class="chat-reply">
                <input type="text" id="chatInput" class="form-input" placeholder="Type your message..." onkeydown="if(event.key==='Enter')sendCustomerMessage()" />
                <button class="btn btn-primary btn-sm" onclick="sendCustomerMessage()">Send</button>
            </div>
        </div>
    </div>
</div>

<style>
.chat-fab {
    position: fixed;
    bottom: 24px;
    right: 24px;
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background: var(--accent-500);
    color: var(--primary-900);
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: var(--shadow-lg);
    z-index: 300;
    transition: transform 0.2s, background 0.2s;
}
.chat-fab:hover {
    background: var(--accent-400);
    transform: translateY(-2px);
}
.chat-unread-badge {
    position: absolute;
    top: -4px;
    right: -4px;
    background: var(--error-600);
    color: white;
    border-radius: 50%;
    min-width: 20px;
    height: 20px;
    font-size: 0.72rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0 4px;
}
.chat-window {
    position: fixed;
    bottom: 92px;
    right: 24px;
    width: 360px;
    max-width: calc(100vw - 32px);
    height: 480px;
    max-height: calc(100vh - 120px);
    background: white;
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-lg);
    border: 1px solid var(--neutral-200);
    z-index: 300;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    animation: chatSlideUp 0.25s;
}
@keyframes chatSlideUp {
    from { transform: translateY(16px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}
.chat-window-header {
    background: var(--primary-900);
    color: white;
    padding: 16px 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.chat-status-dot {
    display: inline-block;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--neutral-400);
}
.chat-status-dot.online {
    background: #4ade80;
}
.chat-body {
    padding: 20px;
    flex: 1;
    display: flex;
    flex-direction: column;
    overflow-y: auto;
}
.chat-resume-banner {
    text-align: center;
    font-size: 0.78rem;
    color: var(--neutral-500);
    background: var(--neutral-100);
    border-radius: var(--radius-sm);
    padding: 6px 12px;
    margin-bottom: 12px;
}
.chat-messages {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 10px;
    overflow-y: auto;
    padding-bottom: 8px;
}
.chat-msg {
    max-width: 80%;
    padding: 10px 14px;
    border-radius: var(--radius-md);
    font-size: 0.9rem;
}
.chat-msg-customer {
    align-self: flex-end;
    background: var(--primary-600);
    color: white;
    border-bottom-right-radius: 4px;
}
.chat-msg-staff {
    align-self: flex-start;
    background: var(--neutral-100);
    color: var(--neutral-800);
    border-bottom-left-radius: 4px;
}
.chat-msg-bot {
    align-self: flex-start;
    background: var(--neutral-100);
    color: var(--neutral-800);
    border-bottom-left-radius: 4px;
}
.chat-msg-sender {
    font-size: 0.7rem;
    font-weight: 600;
    opacity: 0.7;
    margin-bottom: 2px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.chat-msg-time {
    font-size: 0.68rem;
    opacity: 0.5;
    margin-top: 4px;
}
.chat-typing {
    align-self: flex-start;
    background: var(--neutral-100);
    padding: 10px 16px;
    border-radius: var(--radius-md);
    border-bottom-left-radius: 4px;
    display: flex;
    gap: 4px;
}
.chat-typing span {
    width: 6px;
    height: 6px;
    background: var(--neutral-400);
    border-radius: 50%;
    animation: chatBlink 1.4s infinite;
}
.chat-typing span:nth-child(2) { animation-delay: 0.2s; }
.chat-typing span:nth-child(3) { animation-delay: 0.4s; }
@keyframes chatBlink {
    0%, 80%, 100% { opacity: 0.3; }
    40% { opacity: 1; }
}
.chat-reply {
    display: flex;
    gap: 8px;
    padding-top: 12px;
    border-top: 1px solid var(--neutral-200);
}
.chat-reply .form-input {
    flex: 1;
}
@media (max-width: 480px) {
    .chat-window {
        right: 12px;
        left: 12px;
        bottom: 84px;
        width: auto;
    }
}
</style>

<script>
var chatConvId = null;
var chatPollTimer = null;
var chatIsOpen = false;

function toggleChatWidget() {
    chatIsOpen = !chatIsOpen;
    document.getElementById('chatWindow').style.display = chatIsOpen ? 'flex' : 'none';
    if (chatIsOpen) {
        document.getElementById('chatUnreadBadge').style.display = 'none';
        if (chatConvId) {
            document.getElementById('chatPreForm').style.display = 'none';
            document.getElementById('chatMessagesWrap').style.display = 'flex';
            pollCustomerChat();
        }
        if (!chatPollTimer) chatPollTimer = setInterval(pollCustomerChat, 3000);
    } else if (chatPollTimer) {
        clearInterval(chatPollTimer);
        chatPollTimer = null;
    }
}

function startChat() {
    var name = document.getElementById('chatName').value.trim();
    var email = document.getElementById('chatEmail').value.trim();
    var tracking = document.getElementById('chatTracking').value.trim().toUpperCase();
    var errEl = document.getElementById('chatPreError');
    if (!name) {
        errEl.textContent = 'Please enter your name.';
        errEl.style.display = 'block';
        return;
    }
    errEl.style.display = 'none';
    var body = 'name=' + encodeURIComponent(name)
        + '&email=' + encodeURIComponent(email)
        + '&tracking_id=' + encodeURIComponent(tracking);
    fetch('chat.php?action=start', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (!data.ok) {
            errEl.textContent = data.message || 'Could not start chat.';
            errEl.style.display = 'block';
            return;
        }
        chatConvId = data.conversation.id;
        document.getElementById('chatResumeBanner').style.display = data.resumed ? 'block' : 'none';
        document.getElementById('chatPreForm').style.display = 'none';
        document.getElementById('chatMessagesWrap').style.display = 'flex';
        updateOnlineStatus(data.staff_online);
        pollCustomerChat();
        if (!chatPollTimer) chatPollTimer = setInterval(pollCustomerChat, 3000);
    })
    .catch(function() {
        errEl.textContent = 'Could not start chat. Please try again.';
        errEl.style.display = 'block';
    });
}

function sendCustomerMessage() {
    var input = document.getElementById('chatInput');
    var body = input.value.trim();
    if (!body || !chatConvId) return;
    input.value = '';
    fetch('chat.php?action=send', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'conv_id=' + chatConvId + '&body=' + encodeURIComponent(body)
    }).then(function() { pollCustomerChat(); });
}

function pollCustomerChat() {
    if (!chatConvId) return;
    fetch('chat.php?action=poll&conv_id=' + chatConvId)
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (!data.ok) return;
            renderCustomerMessages(data.messages);
            updateOnlineStatus(data.staff_online);
        });
}

function renderCustomerMessages(messages) {
    var container = document.getElementById('chatMessages');
    var html = '';
    messages.forEach(function(m) {
        var cls = m.sender === 'customer' ? 'chat-msg-customer' : (m.sender === 'bot' ? 'chat-msg-bot chat-msg-staff' : 'chat-msg-staff');
        var label = m.sender === 'customer' ? 'You' : (m.sender === 'bot' ? 'Auto-Assistant' : 'Staff');
        html += '<div class="chat-msg ' + cls + '">';
        html += '<div class="chat-msg-sender">' + label + '</div>';
        html += '<div>' + escapeChatHtml(m.body) + '</div>';
        html += '</div>';
    });
    container.innerHTML = html;
    container.scrollTop = container.scrollHeight;
}

function updateOnlineStatus(online) {
    var dot = document.querySelector('#chatOnlineStatus .chat-status-dot');
    var text = document.getElementById('chatOnlineText');
    if (dot) dot.classList.toggle('online', !!online);
    if (text) text.textContent = online ? 'Available — staff online' : 'Away — auto-assistant active';
    var fab = document.getElementById('chatFab');
    if (fab) fab.title = online ? 'Staff available — chat with us' : 'Staff away — auto-assistant active';
}
function checkStaffStatus() {
    fetch('chat.php?action=status', {cache: 'no-store'}).then(function(r) { return r.json(); }).then(function(d) { if (d && d.ok) updateOnlineStatus(d.staff_online); }).catch(function() {});
}
checkStaffStatus();
setInterval(checkStaffStatus, 8000);

function escapeChatHtml(s) {
    var d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
}
</script>
