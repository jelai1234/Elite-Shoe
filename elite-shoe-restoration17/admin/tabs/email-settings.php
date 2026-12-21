<?php
require_once __DIR__ . '/../../includes/functions.php';
require_admin();
$msg = null; $msgType = 'ok';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'save') {
        // Server details are detected from the email address; only advanced overrides are stored.
        set_setting('smtp_host', trim($_POST['smtp_host'] ?? ''));
        set_setting('smtp_port', (string)(int)($_POST['smtp_port'] ?? 0));
        $sec = $_POST['smtp_secure'] ?? '-';
        set_setting('smtp_secure', in_array($sec, ['ssl', 'tls', ''], true) ? $sec : '-');
        set_setting('smtp_user', trim($_POST['smtp_user'] ?? ''));
        if (($_POST['smtp_pass'] ?? '') !== '') set_setting('smtp_pass', str_replace(' ', '', $_POST['smtp_pass']));
        $sent = retry_outbox(20);
        $msg = 'Settings saved.' . ($sent ? " $sent waiting email(s) were sent." : '');
    } elseif ($act === 'test') {
        $to = trim($_POST['test_to'] ?? '');
        $err = null;
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $msg = 'Enter a valid email address.'; $msgType = 'err'; }
        elseif (send_email($to, 'Test email - ' . SITE_NAME, '<p>Email is working. Customers will now receive their booking copies and receipts automatically.</p>', $err)) $msg = "Test email sent to $to.";
        else { $msg = 'Could not send: ' . $err; $msgType = 'err'; }
    } elseif ($act === 'retry') {
        $n = retry_outbox(50); $msg = $n ? "$n email(s) sent." : 'Nothing was sent. Check the settings and try again.'; if (!$n) $msgType = 'err';
    }
}
$cfg = mail_config();
$pending = fetch_all("SELECT * FROM email_outbox WHERE sent_at IS NULL ORDER BY id DESC LIMIT 20");
$sentCount = (int)(fetch_one("SELECT COUNT(*) c FROM email_outbox WHERE sent_at IS NOT NULL")['c'] ?? 0);
?>
<div class="admin-header"><h1>Email Settings</h1><p>Enter the shop's email once. Booking copies and receipts are sent to customers from it.</p></div>
<?php if ($msg): ?><div style="margin-bottom:16px;padding:12px 16px;border-radius:var(--radius-md);font-size:0.9rem;<?= $msgType==='ok' ? 'background:var(--success-100);color:var(--success-600);' : 'background:#fee2e2;color:#b91c1c;' ?>"><?= e($msg) ?></div><?php endif; ?>
<div class="dash-card" style="padding:24px;max-width:640px;margin-bottom:24px;">
    <form method="POST">
        <input type="hidden" name="action" value="save">
        <div class="form-group"><label class="form-label">Shop email address</label><input class="form-input" type="email" name="smtp_user" value="<?= e($cfg['user']) ?>" placeholder="yourshop@gmail.com" required></div>
        <div class="form-group"><label class="form-label">Email password</label><input class="form-input" type="password" name="smtp_pass" placeholder="<?= $cfg['pass'] !== '' ? '(saved - leave blank to keep)' : 'Password of this email' ?>" autocomplete="new-password">
            <small style="color:var(--neutral-500);">The mail server is detected automatically from the email address. Gmail needs a special 16-letter <strong>app password</strong> instead of the normal password (Google Account &rarr; Security &rarr; App passwords).</small></div>
        <details style="margin-bottom:16px;"><summary style="cursor:pointer;color:var(--neutral-500);font-size:0.85rem;">Advanced (only if sending fails)</summary>
            <div class="form-row" style="margin-top:10px;">
                <div class="form-group"><label class="form-label">Mail server (blank = automatic)</label><input class="form-input" name="smtp_host" value="<?= e(get_setting('smtp_host', '')) ?>" placeholder="<?= e($cfg['host']) ?>"></div>
                <div class="form-group"><label class="form-label">Port</label><input class="form-input" name="smtp_port" type="number" value="<?= (int)get_setting('smtp_port', '0') ?: '' ?>" placeholder="<?= (int)$cfg['port'] ?>"></div>
            </div>
            <div class="form-group"><label class="form-label">Security</label><select class="form-select" name="smtp_secure"><option value="-">Automatic</option><option value="ssl" <?= get_setting('smtp_secure','-')==='ssl'?'selected':'' ?>>SSL</option><option value="tls" <?= get_setting('smtp_secure','-')==='tls'?'selected':'' ?>>TLS</option></select></div>
        </details>
        <button class="btn btn-primary" type="submit">Save settings</button>
    </form>
</div>
<div class="dash-card" style="padding:24px;max-width:640px;margin-bottom:24px;">
    <h3 style="margin-bottom:10px;">Send a test email</h3>
    <form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;"><input type="hidden" name="action" value="test"><input class="form-input" style="flex:1;min-width:220px;" type="email" name="test_to" placeholder="your@email.com" required><button class="btn btn-secondary" type="submit">Send test</button></form>
</div>
<div class="dash-card" style="padding:24px;max-width:960px;">
    <h3 style="margin-bottom:6px;">Waiting to be sent (<?= count($pending) ?>)</h3>
    <p style="font-size:0.85rem;color:var(--neutral-500);margin-bottom:10px;">If an email can't be sent, it waits here and is retried automatically. <?= $sentCount ?> previously queued email(s) have been delivered.</p>
    <?php if ($pending): ?>
        <div class="dash-table-wrap">
        <table class="admin-table" style="table-layout:fixed;width:100%;min-width:640px;">
            <colgroup><col style="width:17%"><col style="width:24%"><col style="width:27%"><col style="width:8%"><col style="width:24%"></colgroup>
            <thead><tr><th>Queued</th><th>To</th><th>Subject</th><th>Tries</th><th>Last error</th></tr></thead>
            <tbody>
            <?php foreach ($pending as $m): ?>
                <tr>
                    <td style="font-size:0.85rem;color:var(--neutral-500);"><?= e(format_datetime($m['created_at'])) ?></td>
                    <td style="word-break:break-all;"><?= e($m['to_email']) ?></td>
                    <td><?= e($m['subject']) ?></td>
                    <td><?= (int)$m['attempts'] ?></td>
                    <td style="font-size:0.8rem;color:#b91c1c;"><?= e($m['last_error'] ?: '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <form method="POST" style="margin-top:12px;"><input type="hidden" name="action" value="retry"><button class="btn btn-primary btn-sm" type="submit">Send waiting emails now</button></form>
    <?php else: ?><p style="color:var(--neutral-400);">No emails are waiting.</p><?php endif; ?>
</div>
