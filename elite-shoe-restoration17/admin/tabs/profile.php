<?php
require_once __DIR__ . '/../../includes/functions.php';
require_login();
$user = current_user();

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $newPassword = $_POST['new_password'] ?? '';

    if (!$fullName) {
        $error = 'Full name is required';
    } elseif ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address';
    } else {
        // Check username uniqueness
        if ($username) {
            $existing = fetch_one("SELECT id FROM staff_accounts WHERE username = ? AND id != ?", 'si', [$username, $user['id']]);
            if ($existing) {
                $error = 'Username already taken';
            }
        }
        if (!$error) {
            $ok = execute_query(
                "UPDATE staff_accounts SET full_name = ?, username = ?, email = ? WHERE id = ?",
                'sssi',
                [$fullName, $username ?: null, $email, $user['id']]
            );
            if ($ok) {
                if ($newPassword && strlen($newPassword) >= 6) {
                    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                    execute_query("UPDATE staff_accounts SET password_hash = ? WHERE id = ?", 'si', [$hash, $user['id']]);
                }
                $_SESSION['staff_full_name'] = $fullName;
                $_SESSION['staff_email'] = $email;
                $success = 'Profile updated successfully.';
                $user['full_name'] = $fullName;
                $user['email'] = $email;
            } else {
                $error = 'Could not update profile. Please try again.';
            }
        }
    }
}

$staff = fetch_one("SELECT * FROM staff_accounts WHERE id = ?", 'i', [$user['id']]);
?>
<div class="admin-header">
    <h1>My Profile</h1>
    <p>Update your account information and password.</p>
</div>

<div style="max-width:560px;margin:0 auto;">
    <div class="dash-card">
        <div style="padding:28px;">
            <div style="text-align:center;margin-bottom:28px;">
                <div style="width:72px;height:72px;border-radius:50%;background:linear-gradient(135deg,var(--accent-500),var(--accent-700));color:var(--primary-900);display:flex;align-items:center;justify-content:center;margin:0 auto 12px;font-size:2rem;font-weight:700;font-family:var(--font-display);">
                    <?= e(strtoupper(substr($staff['full_name'], 0, 1))) ?>
                </div>
                <div style="font-size:1.2rem;font-weight:600;color:var(--primary-800);"><?= e($staff['full_name']) ?></div>
                <span class="status-badge <?= $staff['role'] === 'admin' ? 'done' : 'received' ?>" style="margin-top:8px;display:inline-block;text-transform:capitalize;"><?= e($staff['role']) ?></span>
            </div>

            <?php if ($success): ?>
                <div class="form-success" style="margin-bottom:20px;"><?= e($success) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="form-error" style="margin-bottom:20px;padding:12px 16px;background:var(--error-100);border-radius:var(--radius-md);"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="?tab=profile">
                <div class="form-group">
                    <label class="form-label">Full Name <span class="req">*</span></label>
                    <input class="form-input" name="full_name" value="<?= e($staff['full_name']) ?>" required />
                </div>
                <div class="form-group">
                    <label class="form-label">Username</label>
                    <input class="form-input" name="username" value="<?= e($staff['username']) ?>" placeholder="Optional username for login" />
                </div>
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input class="form-input" type="email" name="email" value="<?= e($staff['email']) ?>" required />
                </div>
                <div class="form-group">
                    <label class="form-label">New Password</label>
                    <div class="password-field-wrap"><input class="form-input" type="password" id="profileNewPassword" name="new_password" placeholder="Leave empty to keep current password" /><button type="button" class="password-toggle" onclick="toggleFieldPassword('profileNewPassword', this)" aria-label="Show password">Show</button></div>
                    <div style="font-size:0.8rem;color:var(--neutral-500);margin-top:4px;">Minimum 6 characters.</div>
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%;">Save Changes</button>
            </form>
        </div>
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
