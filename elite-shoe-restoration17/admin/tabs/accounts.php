<?php
require_admin();
if ($_POST && isset($_POST['add_account'])) {
    $fullName = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'staff';
    if ($fullName && $username && $email && $password) {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $exists = fetch_one("SELECT id FROM staff_accounts WHERE username = ? OR email = ?", 'ss', [$username, $email]);
        if (!$exists) {
            insert_query("INSERT INTO staff_accounts (full_name, username, email, password_hash, role) VALUES (?, ?, ?, ?, ?)", 'sssss', [$fullName, $username, $email, $hash, $role]);
        }
    }
    header('Location: ?tab=accounts');
    exit;
}
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    $user = current_user();
    if ($delId !== $user['id']) {
        execute_query("DELETE FROM staff_accounts WHERE id=?", 'i', [$delId]);
    }
    header('Location: ?tab=accounts');
    exit;
}
$accounts = fetch_all("SELECT id, full_name, username, email, role, created_at FROM staff_accounts ORDER BY created_at ASC");
?>
<div class="admin-filters">
    <span style="color:var(--neutral-500);font-size:0.9rem;">Manage staff and admin accounts.</span>
    <div style="flex:1;"></div>
    <button class="btn btn-primary" onclick="document.getElementById('acctModal').style.display='flex'">+ Add Account</button>
</div>
<div class="dash-card">
    <?php if (empty($accounts)): ?>
        <div class="admin-empty"><p>No accounts yet.</p></div>
    <?php else: ?>
        <div class="dash-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Created</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($accounts as $a): ?>
                        <tr>
                            <td style="font-weight:600;"><?= e($a['full_name']) ?></td>
                            <td><?= e($a['username']) ?></td>
                            <td style="color:var(--neutral-500);"><?= e($a['email']) ?></td>
                            <td><span class="status-badge <?= $a['role']==='admin'?'done':'progress' ?>" style="text-transform:capitalize;"><?= e($a['role']) ?></span></td>
                            <td style="font-size:0.85rem;color:var(--neutral-500);"><?= format_date($a['created_at']) ?></td>
                            <td><?php if ($a['id'] != current_user()['id']): ?><a href="?tab=accounts&delete=<?= $a['id'] ?>" class="btn btn-ghost btn-sm" style="color:var(--error-600);" onclick="return confirm('Delete this account?')">Delete</a><?php else: ?><span style="color:var(--neutral-400);font-size:0.82rem;">You</span><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<div id="acctModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'">
    <div class="modal" onclick="event.stopPropagation()">
        <div class="modal-header"><h2>Add Account</h2><button class="modal-close" onclick="document.getElementById('acctModal').style.display='none'">x</button></div>
        <form method="POST" action="?tab=accounts">
            <div class="modal-body">
                <div class="form-group"><label class="form-label">Full Name</label><input class="form-input" name="full_name" placeholder="Juan Dela Cruz" required /></div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Username</label><input class="form-input" name="username" placeholder="juan123" required /></div>
                    <div class="form-group"><label class="form-label">Email</label><input class="form-input" type="email" name="email" placeholder="juan@example.com" required /></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Password</label><div class="password-field-wrap"><input class="form-input" type="password" id="newStaffPassword" name="password" placeholder="Set a password" required /><button type="button" class="password-toggle" onclick="toggleFieldPassword('newStaffPassword', this)" aria-label="Show password">Show</button></div></div>
                    <div class="form-group"><label class="form-label">Role</label><select class="form-select" name="role"><option value="staff">Staff</option><option value="admin">Admin</option></select></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('acctModal').style.display='none'">Cancel</button>
                <button type="submit" name="add_account" value="1" class="btn btn-primary">Create Account</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleFieldPassword(id, button) {
    var field = document.getElementById(id);
    if (!field) return;
    var show = field.type === 'password';
    field.type = show ? 'text' : 'password';
    button.textContent = show ? 'Hide' : 'Show';
    button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
}
</script>
