<?php
require_once __DIR__ . '/includes/functions.php';
start_session();

if (is_logged_in()) {
    header('Location: admin/');
    exit;
}


$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$login || !$password) {
        $error = 'Please enter your username/email and password.';
    } else {
        // Check both username and email
        $user = fetch_one(
            "SELECT * FROM staff_accounts WHERE username = ? OR email = ?",
            'ss', [$login, $login]
        );
        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['staff_id'] = $user['id'];
            $_SESSION['staff_full_name'] = $user['full_name'];
            $_SESSION['staff_email'] = $user['email'];
            $_SESSION['staff_role'] = $user['role'];
            set_staff_availability((int)$user['id'], 1);
            header('Location: admin/');
            exit;
        } else {
            $error = 'Invalid username/email or password.';
        }
    }
}

$pageTitle = 'Staff Login - Elite Shoe Restoration';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<section class="auth-section">
    <div class="auth-card">
        <div class="auth-brand">
            <div class="auth-logo">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3.6 9h16.8M5.6 9l1.5 11h10.8L19.4 9"/></svg>
            </div>
            <h1>Elite Shoe Restoration</h1>
            <p>Staff &amp; Admin Portal</p>
        </div>

        <form method="POST" action="login.php" class="auth-form">
            <div class="form-group">
                <label class="form-label">Username or Email</label>
                <input class="form-input" type="text" name="login" value="<?= e($_POST['login'] ?? '') ?>" placeholder="Enter your username / email" required autofocus />
            </div>
            <div class="form-group">
                <label class="form-label">Password</label>
                <div style="position:relative;">
                    <input class="form-input" style="padding-right:48px;" type="password" name="password" id="passwordField" placeholder="••••••••" required />
                    <button type="button" id="togglePassword" aria-label="Show password" title="Show password" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--neutral-500);padding:4px;display:flex;align-items:center;">
                        <span id="passwordToggleText" style="font-size:.8rem;font-weight:700;">Show</span>
                    </button>
                </div>
            </div>
            <?php if ($error): ?><div class="form-error" style="margin-bottom:16px;"><?= e($error) ?></div><?php endif; ?>
            <button type="submit" class="btn btn-primary" style="width:100%;">Sign In &rarr;</button>
        </form>

        <p class="auth-note">
            Accounts are created by the admin. Customers don't need an account &mdash; use the
            <a href="booking.php">Book a Repair</a> and <a href="track.php">Track Repair</a> pages directly.
        </p>
    </div>
</section>
<script>
(function () {
    var field = document.getElementById('passwordField');
    var toggle = document.getElementById('togglePassword');
    var toggleText = document.getElementById('passwordToggleText');
    if (!field || !toggle) return;

    function setPasswordVisibility(show) {
        field.type = show ? 'text' : 'password';
        if (toggleText) toggleText.textContent = show ? 'Hide' : 'Show';
        toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        toggle.setAttribute('title', show ? 'Hide password' : 'Show password');
    }

    toggle.addEventListener('click', function () {
        setPasswordVisibility(field.type === 'password');
        field.focus();
    });
    setPasswordVisibility(false);
})();
</script>
</body>
</html>
