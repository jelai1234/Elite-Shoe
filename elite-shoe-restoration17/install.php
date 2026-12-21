<?php
mysqli_report(MYSQLI_REPORT_OFF);
$done = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dbHost = trim($_POST['db_host'] ?? 'localhost');
    $dbUser = trim($_POST['db_user'] ?? 'root');
    $dbPass = $_POST['db_pass'] ?? '';
    $dbName = trim($_POST['db_name'] ?? 'elite_shoe_restoration');
    $dbPort = (int)($_POST['db_port'] ?? 3306);
    if ($dbPort < 1 || $dbPort > 65535) $dbPort = 3306;

    $conn = new mysqli($dbHost, $dbUser, $dbPass, '', $dbPort);
    if ($conn->connect_errno) {
        $error = 'Hindi makakonekta sa MySQL. Siguraduhing naka-start ang MySQL sa XAMPP, pagkatapos gamitin ang username root at iwanang blangko ang password. Technical detail: ' . $conn->connect_error;
    } else {
        $conn->query("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $conn->select_db($dbName);
        $conn->set_charset('utf8mb4');

        $sqlFile = __DIR__ . '/database/elite_shoe_restoration.sql';
        $sql = file_get_contents($sqlFile);
        if ($sql === false) {
            $error = 'Cannot read database/elite_shoe_restoration.sql';
        } else {
            // Remove full-line SQL comments BEFORE splitting statements.
            // This prevents comments containing semicolons from causing CREATE TABLE
            // statements (including service_types) to be skipped.
            $sql = preg_replace('/^\\s*--.*$/m', '', $sql);
            $statements = array_filter(array_map('trim', explode(';', $sql)));
            $allOk = true;
            foreach ($statements as $stmt) {
                $stmt = trim($stmt);
                if ($stmt === '') continue;
                if (!$conn->query($stmt)) {
                    $allOk = false;
                    $error = 'SQL error: ' . $conn->error . ' (statement: ' . substr($stmt, 0, 80) . '...)';
                    break;
                }
            }
            if ($allOk) {
                $done = true;
            }
        }

        if ($done) {
            $configContent = "<?php\n";
            $configContent .= "// Database configuration for XAMPP\n";
            $configContent .= "define('DB_HOST', " . var_export($dbHost, true) . ");\n";
            $configContent .= "define('DB_PORT', " . (int)$dbPort . ");\n";
            $configContent .= "define('DB_USER', " . var_export($dbUser, true) . ");\n";
            $configContent .= "define('DB_PASS', " . var_export($dbPass, true) . ");\n";
            $configContent .= "define('DB_NAME', " . var_export($dbName, true) . ");\n\n";
            $configContent .= "define('SITE_NAME', 'Elite Shoe Restoration');\n";
            $configContent .= "define('SITE_URL', 'http://localhost/elite-shoe-restoration');\n\n";
            $configContent .= "define('TIME_SLOTS', serialize(['10:00','10:30','11:00','11:30','12:00','12:30','13:00','13:30','14:00','14:30','15:00','15:30','16:00','16:30','17:00','17:30','18:00','18:30','19:00','19:30','20:00']));\n";
            $configContent .= "define('DEFAULT_MAX_DAILY_BOOKINGS', 8);\n";
            $configContent .= "define('STATUS_FLOW', serialize(['Request received','Inspection scheduled','In progress','Cleaning & reconditioning','Quality check','Ready for pickup','Completed']));\n";
            $configContent .= "define('PAYMENT_METHODS', serialize(['gcash'=>'GCash','gotym'=>'GoTym','cash'=>'Cash']));\n";
            $configContent .= "define('DELIVERY_TYPES', serialize(['dropoff'=>'Drop-off','walkin'=>'Walk-in','courier'=>'Courier Pickup/Delivery']));\n";

            file_put_contents(__DIR__ . '/includes/config.php', $configContent);
        }
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Install - Elite Shoe Restoration</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<section class="auth-section">
    <div class="auth-card">
        <div class="auth-brand">
            <h1>Elite Shoe Restoration</h1>
            <p>Installation Wizard</p>
        </div>
        <?php if ($done): ?>
            <div style="text-align:center;padding:20px 0;">
                <div style="font-size:3rem;color:var(--success-600);margin-bottom:16px;">&#10003;</div>
                <h2 style="margin-bottom:8px;">Installation Complete!</h2>
                <p style="color:var(--neutral-500);margin-bottom:24px;">Your database has been created and configured.</p>
                <div style="background:var(--neutral-50);border:1px solid var(--neutral-200);border-radius:var(--radius-md);padding:16px;margin-bottom:24px;text-align:left;">
                    <p style="font-weight:600;margin-bottom:8px;">Admin Login Credentials:</p>
                    <p>Username: <strong>Admin</strong></p>
                    <p>Password: <strong>admin1234567</strong></p>
                </div>
                <a href="login.php" class="btn btn-primary" style="width:100%;text-align:center;">Go to Login &rarr;</a>
            </div>
        <?php else: ?>
            <?php if ($error): ?><div class="form-error" style="margin-bottom:16px;"><?= htmlspecialchars($error) ?></div><?php endif; ?>
            <form method="POST" action="install.php" class="auth-form">
                <p style="color:var(--neutral-500);margin-bottom:20px;">These fields are for XAMPP MySQL, not your website login. The installer will create the database, all tables, and your admin account automatically.</p>
                <div style="background:var(--accent-100);border:1px solid var(--accent-300);border-radius:var(--radius-md);padding:14px;margin-bottom:20px;color:var(--primary-900);font-size:0.9rem;">
                    <strong>Default XAMPP values:</strong><br>
                    MySQL Host: <strong>localhost</strong><br>
                    MySQL Username: <strong>root</strong><br>
                    MySQL Password: <strong>leave blank</strong><br><br>
                    After installation, use the website login with Username <strong>Admin</strong> and Password <strong>admin1234567</strong>.
                </div>
                <div class="form-group">
                    <label class="form-label">MySQL Host</label>
                    <input class="form-input" type="text" name="db_host" value="localhost" required />
                </div>
                <div class="form-group">
                    <label class="form-label">MySQL Port</label>
                    <input class="form-input" type="number" name="db_port" value="3306" min="1" max="65535" required />
                    <small style="color:var(--neutral-500);">Use 3308 only if your XAMPP MySQL is configured to use port 3308.</small>
                </div>
                <div class="form-group">
                    <label class="form-label">MySQL Username <span style="font-size:0.8rem;color:var(--neutral-500);font-weight:400;">(usually root)</span></label>
                    <input class="form-input" type="text" name="db_user" value="root" required />
                </div>
                <div class="form-group">
                    <label class="form-label">MySQL Password <span style="font-size:0.8rem;color:var(--neutral-500);font-weight:400;">(leave blank by default)</span></label>
                    <input class="form-input" type="password" name="db_pass" placeholder="Leave blank for default XAMPP" />
                </div>
                <div class="form-group">
                    <label class="form-label">Database Name</label>
                    <input class="form-input" type="text" name="db_name" value="elite_shoe_restoration" required />
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%;">Install Database &rarr;</button>
            </form>
        <?php endif; ?>
    </div>
</section>
</body>
</html>
