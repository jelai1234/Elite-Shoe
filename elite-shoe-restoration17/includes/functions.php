<?php
require_once __DIR__ . '/config.php';

// --- Database connection (mysqli) ---
function db() {
    static $conn = null;
    if ($conn === null) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        if ($conn->connect_error) {
            die('Database connection failed: ' . $conn->connect_error);
        }
        $conn->set_charset('utf8mb4');
        ensure_schema($conn);
    }
    return $conn;
}

// One-time: organise services into the shop's categories (old services are hidden, not deleted).
function migrate_service_categories($conn) {
    $r = $conn->query("SELECT 1 FROM site_settings WHERE k = 'services_categorized_v1'");
    if (!$r || $r->num_rows > 0) return;
    $t = $conn->query("SHOW COLUMNS FROM service_types LIKE 'category'");
    if (!$t || $t->num_rows === 0) return;
    $plan = [
        'Cleaning Service' => [['Standard Cleaning', 400, 'Regular cleaning of the shoe'], ['Deep Cleaning', 700, 'Thorough deep clean inside and out'], ['Bag Cleaning', 500, 'Cleaning for bags'], ['Sole Unyellowing', 600, 'Restores yellowed soles']],
        'Regluing and Stitching' => [['Single Sole', 500, 'Regluing of a single sole'], ['Multi Sole', 800, 'Regluing of multiple soles'], ['Sole Stitching', 600, 'Hand-stitched sole repair']],
        'Replacement Starting Price' => [['Change Partly Leather', 1200, 'Starting price - replacement of worn leather parts'], ['Sole Replacement', 1500, 'Starting price - complete sole renewal'], ['Bag/Zipper Replacement', 800, 'Starting price - bag or zipper replacement']],
        'Repaint/Customize Service' => [['Sole Repaint', 500, 'Repainting of the sole'], ['Body Paint', 1500, 'Repaint of the shoe body'], ['Logo Repaint', 400, 'Repaint of the logo'], ['Change Color', 1500, 'Change the color of the shoe'], ['Bag Repaint', 1500, 'Repaint for bags']],
    ];
    $names = [];
    foreach ($plan as $cat => $list) foreach ($list as $x) $names[] = "'" . $conn->real_escape_string($x[0]) . "'";
    $conn->query("UPDATE service_types SET is_active = 0, category = 'Old services (hidden)', sort_order = 900 WHERE name NOT IN (" . implode(',', $names) . ")");
    $ci = 0;
    foreach ($plan as $cat => $list) {
        $ci++; $i = 0;
        foreach ($list as $x) {
            $i++;
            $n = $conn->real_escape_string($x[0]); $c = $conn->real_escape_string($cat); $d = $conn->real_escape_string($x[2]); $order = $ci * 100 + $i;
            $conn->query("INSERT INTO service_types (name, description, price, category, sort_order, is_active) VALUES ('$n', '$d', {$x[1]}, '$c', $order, 1)
                ON DUPLICATE KEY UPDATE category = '$c', sort_order = $order, is_active = 1");
        }
    }
    $conn->query("INSERT INTO site_settings (k, v) VALUES ('services_categorized_v1', '1')");
}

// Adds columns introduced by newer versions so existing databases keep working.
function ensure_schema($conn) {
    $has = function ($table, $col) use ($conn) {
        $r = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
        return $r && $r->num_rows > 0;
    };
    $tableExists = function ($table) use ($conn) {
        $r = $conn->query("SHOW TABLES LIKE '$table'");
        return $r && $r->num_rows > 0;
    };
    if ($tableExists('shoe_bookings') && !$has('shoe_bookings', 'extra_services')) {
        $conn->query("ALTER TABLE shoe_bookings ADD COLUMN extra_services TEXT NULL AFTER service_type");
    }
    // Service categories
    if ($tableExists('service_types') && !$has('service_types', 'category')) {
        $conn->query("ALTER TABLE service_types ADD COLUMN category VARCHAR(100) NOT NULL DEFAULT 'Other', ADD COLUMN sort_order INT NOT NULL DEFAULT 500");
    }
    // Pantry / materials
    if ($tableExists('materials') && !$has('materials', 'stock_qty')) {
        $conn->query("ALTER TABLE materials ADD COLUMN stock_qty DECIMAL(12,2) NOT NULL DEFAULT 0, ADD COLUMN low_stock_level DECIMAL(12,2) NOT NULL DEFAULT 0");
    }
    $conn->query("CREATE TABLE IF NOT EXISTS material_stock_log (
        id INT AUTO_INCREMENT PRIMARY KEY, material_id INT NOT NULL, change_type VARCHAR(20) NOT NULL, quantity DECIMAL(12,2) NOT NULL,
        unit_cost DECIMAL(10,2) DEFAULT NULL, note VARCHAR(255) DEFAULT NULL, booking_id INT DEFAULT NULL, created_by INT DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_material (material_id), INDEX idx_booking (booking_id))");
    $conn->query("CREATE TABLE IF NOT EXISTS service_materials (
        id INT AUTO_INCREMENT PRIMARY KEY, service_id INT NOT NULL, material_id INT NOT NULL, qty_per_pair DECIMAL(10,2) NOT NULL DEFAULT 1,
        UNIQUE KEY uq_service_material (service_id, material_id))");
    if ($tableExists('shoe_bookings') && !$has('shoe_bookings', 'materials_deducted')) {
        $conn->query("ALTER TABLE shoe_bookings ADD COLUMN materials_deducted TINYINT(1) NOT NULL DEFAULT 0");
    }
    $conn->query("CREATE TABLE IF NOT EXISTS site_settings (k VARCHAR(60) PRIMARY KEY, v TEXT)");
    $conn->query("CREATE TABLE IF NOT EXISTS email_outbox (
        id INT AUTO_INCREMENT PRIMARY KEY, to_email VARCHAR(190) NOT NULL, subject VARCHAR(255) NOT NULL, html MEDIUMTEXT NOT NULL,
        attempts INT NOT NULL DEFAULT 0, last_error VARCHAR(255) NULL, sent_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_pending (sent_at, attempts))");
    migrate_service_categories($conn);
    if ($tableExists('gallery_media') && !$has('gallery_media', 'collage_id')) {
        $conn->query("ALTER TABLE gallery_media ADD COLUMN collage_id VARCHAR(32) NULL, ADD INDEX idx_collage (collage_id)");
    }
    if ($tableExists('staff_availability') && !$has('staff_availability', 'last_seen')) {
        $conn->query("ALTER TABLE staff_availability ADD COLUMN last_seen DATETIME NULL");
    }
}

// --- Utility helpers ---
function format_peso($amount) {
    return '₱' . number_format((float)($amount ?? 0), 2, '.', ',');
}

// Price breakdown rows using the discounted total already stored on the booking.
// Deposit Paid / Balance Due are computed from actual payments recorded for the booking.
function price_breakdown_rows(array $booking) {
    $rows = [];
    $total = (float)($booking['total_cost'] ?? 0);
    $discount = (float)($booking['discount_amount'] ?? 0);
    if ($total <= 0) return $rows;
    if ($discount > 0) {
        $rows[] = ['Original Price', format_peso($total + $discount), 'muted'];
        $rows[] = ['Discount' . (!empty($booking['promo_code']) ? ' (' . $booking['promo_code'] . ')' : ''), '-' . format_peso($discount), 'discount'];
    }
    $rows[] = ['Total Cost', format_peso($total), 'total'];
    if (!empty($booking['id'])) {
        $paidRow = fetch_one("SELECT COALESCE(SUM(amount),0) as paid FROM payments WHERE booking_id = ? AND status = 'paid'", 'i', [$booking['id']]);
        $paid = (float)($paidRow['paid'] ?? 0);
        $pendingRow = fetch_one("SELECT COALESCE(SUM(amount),0) as pending FROM payments WHERE booking_id = ? AND status = 'pending'", 'i', [$booking['id']]);
        $pending = (float)($pendingRow['pending'] ?? 0);
        if ($paid > 0 || $pending > 0) {
            $rows[] = ['Deposit Paid', format_peso($paid), 'muted'];
            if ($pending > 0) {
                $rows[] = ['Awaiting Verification', format_peso($pending), 'muted'];
            }
            $rows[] = ['Balance Due', format_peso(max(0, $total - $paid - $pending)), 'balance'];
        } else {
            $rows[] = ['Balance Due', format_peso($total), 'balance'];
        }
    }
    return $rows;
}

function price_breakdown_html(array $booking) {
    $rows = price_breakdown_rows($booking);
    if (empty($rows)) return '';
    $styles = [
        'muted' => 'color:var(--neutral-500);',
        'discount' => 'color:var(--success-600);font-weight:600;',
        'total' => 'font-weight:700;',
        'balance' => 'color:var(--accent-700);font-weight:600;',
    ];
    $html = '';
    foreach ($rows as $r) {
        $style = $styles[$r[2]] ?? '';
        $html .= '<div class="booking-info-row"><span class="booking-info-label">' . e($r[0]) . '</span><span class="booking-info-value" style="' . $style . '">' . e($r[1]) . '</span></div>';
    }
    return $html;
}

function generate_tracking_code() {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 8; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $code;
}

function generate_promo_code() {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 8; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $code;
}

function unique_promo_code() {
    for ($i = 0; $i < 20; $i++) {
        $code = generate_promo_code();
        if (!fetch_one("SELECT id FROM discounts WHERE code = ?", 's', [$code])) return $code;
    }
    return generate_promo_code() . random_int(10, 99);
}

function unique_tracking_code() {
    $conn = db();
    for ($i = 0; $i < 5; $i++) {
        $code = generate_tracking_code();
        $stmt = $conn->prepare("SELECT id FROM shoe_bookings WHERE tracking_code = ?");
        $stmt->bind_param('s', $code);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows === 0) {
            $stmt->close();
            return $code;
        }
        $stmt->close();
    }
    return generate_tracking_code();
}

function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function format_date($date, $fmt = 'M j, Y') {
    if (!$date) return '';
    $ts = strtotime($date);
    return date($fmt, $ts);
}

function format_datetime($datetime) {
    if (!$datetime) return '';
    return date('F j, Y \a\t g:i A', strtotime($datetime));
}

function time_slots() {
    return unserialize(TIME_SLOTS);
}

function status_flow() {
    return unserialize(STATUS_FLOW);
}

function payment_methods() {
    return unserialize(PAYMENT_METHODS);
}

function delivery_types() {
    return unserialize(DELIVERY_TYPES);
}

function bot_replies() {
    return unserialize(BOT_REPLIES);
}

// --- Session / Auth ---
function start_session() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function is_logged_in() {
    start_session();
    return isset($_SESSION['staff_id']);
}

function is_admin() {
    start_session();
    return isset($_SESSION['staff_role']) && $_SESSION['staff_role'] === 'admin';
}

function require_login() {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function require_admin() {
    require_login();
    if (!is_admin()) {
        die('Access denied. Admin only.');
    }
}

function current_user() {
    start_session();
    if (!isset($_SESSION['staff_id'])) return null;
    return [
        'id'        => $_SESSION['staff_id'],
        'full_name' => $_SESSION['staff_full_name'] ?? 'Staff',
        'email'     => $_SESSION['staff_email'] ?? '',
        'role'      => $_SESSION['staff_role'] ?? 'staff'
    ];
}

// --- Query helpers ---
function fetch_all($sql, $types = '', $params = []) {
    $conn = db();
    if (empty($params)) {
        $result = $conn->query($sql);
        if ($result === false) return [];
        return $result->fetch_all(MYSQLI_ASSOC);
    }
    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    if (!empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

function fetch_one($sql, $types = '', $params = []) {
    $rows = fetch_all($sql, $types, $params);
    return $rows ? $rows[0] : null;
}

function execute_query($sql, $types = '', $params = []) {
    $conn = db();
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;
    if (!empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function insert_query($sql, $types = '', $params = []) {
    $conn = db();
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;
    if (!empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $id = $stmt->insert_id;
    $stmt->close();
    return $id;
}

// Convert previously saved local upload URLs to the current project URL.
function resolve_media_url($url) {
    $url = trim((string)$url);
    if ($url === '') return '';
    $path = parse_url($url, PHP_URL_PATH);
    if (!$path) $path = $url;
    if (preg_match('#uploads/((?:gallery|shoe-photos|payment-screenshots)/[A-Za-z0-9._-]+)$#', str_replace('\\', '/', $path), $m)) {
        $inAdmin = basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'admin';
        return ($inAdmin ? '../' : '') . 'media.php?f=' . $m[1];
    }
    return $url;
}

// --- Upload helpers ---
function ensure_upload_dir($subdir = '') {
    $dir = UPLOAD_PATH . ($subdir ? '/' . ltrim($subdir, '/') : '');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function save_uploaded_file($fileInput, $subdir, $filename) {
    if (!isset($_FILES[$fileInput]) || $_FILES[$fileInput]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    $ext = strtolower(pathinfo($_FILES[$fileInput]['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed)) return null;
    if ($_FILES[$fileInput]['size'] > MAX_BOOKING_PHOTO_MB * 1024 * 1024) return null;

    $dir = ensure_upload_dir($subdir);
    $fullFilename = $filename . '.' . $ext;
    $targetPath = $dir . '/' . $fullFilename;
    if (move_uploaded_file($_FILES[$fileInput]['tmp_name'], $targetPath)) {
        return UPLOAD_URL . '/' . $subdir . '/' . $fullFilename;
    }
    return null;
}

// Converts php.ini sizes such as "40M" or "2G" to bytes.
function php_ini_bytes($v) {
    $v = trim((string)$v); if ($v === '') return 0;
    $n = (float)$v; $u = strtolower(substr($v, -1));
    if ($u === 'g') $n *= 1073741824; elseif ($u === 'm') $n *= 1048576; elseif ($u === 'k') $n *= 1024;
    return (int)$n;
}

function save_multiple_uploads($fileInput, $subdir, $baseFilename) {
    global $uploadSkipped;
    if (!isset($uploadSkipped)) $uploadSkipped = [];
    $urls = [];
    if (!isset($_FILES[$fileInput])) return $urls;
    $files = $_FILES[$fileInput];
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    $count = is_array($files['name']) ? count($files['name']) : 0;
    for ($i = 0; $i < $count && $i < MAX_BOOKING_PHOTOS; $i++) {
        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        if ($files['error'][$i] !== UPLOAD_ERR_OK) { $uploadSkipped[] = $files['name'][$i] . ' (too large for the server)'; continue; }
        $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) { $uploadSkipped[] = $files['name'][$i] . ' (use JPG, PNG or WEBP)'; continue; }
        if ($files['size'][$i] > MAX_BOOKING_PHOTO_MB * 1024 * 1024) { $uploadSkipped[] = $files['name'][$i] . ' (over ' . MAX_BOOKING_PHOTO_MB . 'MB)'; continue; }
        $dir = ensure_upload_dir($subdir);
        $fullFilename = $baseFilename . '_' . $i . '.' . $ext;
        $targetPath = $dir . '/' . $fullFilename;
        if (move_uploaded_file($files['tmp_name'][$i], $targetPath)) {
            $urls[] = UPLOAD_URL . '/' . $subdir . '/' . $fullFilename;
        }
    }
    return $urls;
}

// --- Discount helpers ---
function auto_toggle_discounts() {
    $conn = db();
    // Activate: start date reached and not yet expired
    $conn->query("UPDATE discounts SET is_active = 1 WHERE is_active = 0 AND starts_at IS NOT NULL AND starts_at <= NOW() AND (ends_at IS NULL OR ends_at > NOW())");
    // Deactivate: end date passed
    $conn->query("UPDATE discounts SET is_active = 0 WHERE is_active = 1 AND ends_at IS NOT NULL AND ends_at <= NOW()");
}

function get_active_discounts() {
    auto_toggle_discounts();
    return fetch_all("SELECT * FROM discounts WHERE is_active = 1 AND (ends_at IS NULL OR ends_at > NOW()) ORDER BY created_at DESC");
}

function get_discounts_for_service($serviceName) {
    $all = get_active_discounts();
    $svc = fetch_one("SELECT id FROM service_types WHERE name = ?", 's', [$serviceName]);
    $svcId = $svc ? (int)$svc['id'] : null;
    $result = [];
    foreach ($all as $d) {
        if ($d['service_type_id'] === null || (int)$d['service_type_id'] === $svcId) {
            $result[] = $d;
        }
    }
    return $result;
}

function validate_promo_code($code, $serviceName) {
    $discounts = get_discounts_for_service($serviceName);
    $code = strtoupper(trim($code));
    foreach ($discounts as $d) {
        if ($d['code'] && strtoupper($d['code']) === $code) {
            return $d;
        }
    }
    return null;
}

// Valid when the code exists and is shop-wide, or matches at least one chosen service.
function validate_promo_code_for_services($code, array $serviceNames) {
    $code = strtoupper(trim($code));
    foreach (get_active_discounts() as $d) {
        if (!$d['code'] || strtoupper($d['code']) !== $code) continue;
        if ($d['service_type_id'] === null) return $d;
        foreach ($serviceNames as $n) {
            $svc = fetch_one("SELECT id FROM service_types WHERE name = ?", 's', [$n]);
            if ($svc && (int)$svc['id'] === (int)$d['service_type_id']) return $d;
        }
    }
    return null;
}

// $lines: [['id'=>serviceId,'subtotal'=>float], ...]. Only lines the promo applies to are discounted.
function calculate_discount_for_lines($discount, array $lines) {
    $base = 0.0;
    foreach ($lines as $l) {
        if ($discount['service_type_id'] === null || (int)$discount['service_type_id'] === (int)$l['id']) $base += (float)$l['subtotal'];
    }
    return calculate_discount($discount, $base);
}

// --- Multi-service helpers ---
function booking_extra_services(array $b) {
    $x = json_decode($b['extra_services'] ?? '', true);
    return is_array($x) ? $x : [];
}

// Every service on a booking (first = main service) with its pairs, shoe brand and price.
function booking_service_lines(array $b) {
    $extras = booking_extra_services($b);
    $extraPairs = 0; $extraTotal = 0.0;
    foreach ($extras as $x) { $extraPairs += (int)($x['pairs'] ?? 0); $extraTotal += (float)($x['price'] ?? 0) * (int)($x['pairs'] ?? 0); }
    $orig = (float)($b['total_cost'] ?? 0) + (float)($b['discount_amount'] ?? 0);
    $lines = [['name' => $b['service_type'] ?? '', 'pairs' => max(1, (int)($b['num_pairs'] ?? 1) - $extraPairs), 'brand' => $b['shoe_brand'] ?? '', 'subtotal' => $orig > 0 ? max(0, $orig - $extraTotal) : null]];
    foreach ($extras as $x) {
        $lines[] = ['name' => $x['name'] ?? '', 'pairs' => max(1, (int)($x['pairs'] ?? 1)), 'brand' => $x['brand'] ?? '', 'subtotal' => isset($x['price']) ? (float)$x['price'] * (int)($x['pairs'] ?? 1) : null];
    }
    return $lines;
}

// One complete list of booking details, used by the admin/staff window, the customer tracking page and the email.
// Each row: [label, value, style] where style is '', 'code', 'muted', 'discount', 'total' or 'balance'.
function booking_detail_rows(array $b) {
    $rows = [];
    $rows[] = ['Tracking ID', $b['tracking_code'], 'code'];
    $rows[] = ['Name', $b['customer_name'], ''];
    $rows[] = ['Contact Number', $b['customer_phone'], ''];
    $rows[] = ['Email', $b['customer_email'], ''];
    $rows[] = ['Address', $b['address'] ?: '—', ''];
    $rows[] = ['Total Pairs', (string)(int)$b['num_pairs'], ''];
    $lines = booking_service_lines($b); $multi = count($lines) > 1;
    foreach ($lines as $i => $l) {
        $n = $multi ? ' ' . ($i + 1) : '';
        $val = $l['name'] . ' × ' . $l['pairs'] . ' pair(s)' . ($multi && $l['subtotal'] !== null ? ' — ' . format_peso($l['subtotal']) : '');
        $rows[] = ['Service' . $n, $val, ''];
        $rows[] = [$multi ? 'Shoe Brand (Service ' . ($i + 1) . ')' : 'Shoe Brand', $l['brand'] !== '' ? $l['brand'] : '—', ''];
    }
    $rows[] = ['Shoe Description', $b['shoe_description'] ?: '—', ''];
    $rows[] = ['Service Method', delivery_types()[$b['delivery_type']] ?? $b['delivery_type'], ''];
    $rows[] = ['Appointment', format_date($b['appointment_date'], 'F j, Y') . ' at ' . $b['appointment_time'], ''];
    $photos = count(booking_photo_urls($b));
    $rows[] = ['Shoe Photos Uploaded', $photos ? $photos . ' photo(s)' : 'None', ''];
    foreach (price_breakdown_rows($b) as $r) $rows[] = [$r[0], $r[1], $r[2]];
    if ((float)($b['deposit_amount'] ?? 0) > 0) $rows[] = ['50% Deposit Required', format_peso($b['deposit_amount']), ''];
    $rows[] = ['Payment Status', ucfirst($b['payment_status'] ?? 'unpaid'), ''];
    return $rows;
}

function booking_detail_rows_html(array $b) {
    $styles = ['code' => "font-family:'Courier New',monospace;color:var(--primary-600);", 'muted' => 'color:var(--neutral-500);', 'discount' => 'color:var(--success-600);font-weight:600;', 'total' => 'font-weight:700;', 'balance' => 'color:var(--accent-700);font-weight:600;'];
    $h = '';
    foreach (booking_detail_rows($b) as $r) {
        $h .= '<div class="booking-info-row"><span class="booking-info-label">' . e($r[0]) . '</span><span class="booking-info-value" style="text-align:right;max-width:62%;word-break:break-word;' . ($styles[$r[2]] ?? '') . '">' . nl2br(e($r[1])) . '</span></div>';
    }
    return $h;
}

function booking_services_label(array $b) {
    $extras = booking_extra_services($b);
    if (!$extras) return $b['service_type'] ?? '';
    $extraPairs = 0;
    foreach ($extras as $x) $extraPairs += (int)($x['pairs'] ?? 0);
    $parts = [($b['service_type'] ?? '') . ' (' . max(1, (int)$b['num_pairs'] - $extraPairs) . ')'];
    foreach ($extras as $x) $parts[] = ($x['name'] ?? '') . ' (' . (int)($x['pairs'] ?? 1) . ')';
    return implode(' + ', $parts);
}

function calculate_discount($discount, $totalCost) {
    if ($discount['discount_type'] === 'percent') {
        return round($totalCost * (float)$discount['value'] / 100, 2);
    } else {
        return min((float)$discount['value'], $totalCost);
    }
}

function get_effective_price($service) {
    if ($service['sale_price'] !== null && (float)$service['sale_price'] > 0 && (float)$service['sale_price'] < (float)$service['price']) {
        return (float)$service['sale_price'];
    }
    return (float)$service['price'];
}

// --- Chat helpers ---
function is_staff_online() {
    $secs = (int)STAFF_ONLINE_SECONDS;
    $count = fetch_one("SELECT COUNT(*) as cnt FROM staff_availability WHERE is_available = 1 AND last_seen IS NOT NULL AND last_seen >= (NOW() - INTERVAL $secs SECOND)");
    return (int)($count['cnt'] ?? 0) > 0;
}

function staff_heartbeat($staffId) {
    execute_query("INSERT INTO staff_availability (staff_id, is_available, last_seen) VALUES (?, 1, NOW()) ON DUPLICATE KEY UPDATE last_seen = NOW()", 'i', [(int)$staffId]);
}

function get_staff_availability($staffId) {
    $row = fetch_one("SELECT is_available FROM staff_availability WHERE staff_id = ?", 'i', [$staffId]);
    return $row ? (bool)$row['is_available'] : true;
}

function set_staff_availability($staffId, $isAvailable) {
    $conn = db();
    $stmt = $conn->prepare("INSERT INTO staff_availability (staff_id, is_available, last_seen) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE is_available = VALUES(is_available), last_seen = NOW()");
    $stmt->bind_param('ii', $staffId, $isAvailable);
    $stmt->execute();
    $stmt->close();
}

function send_bot_reply($conversationId) {
    $replies = bot_replies();
    $reply = $replies[array_rand($replies)];
    insert_query(
        "INSERT INTO chat_messages (conversation_id, sender, body, is_read) VALUES (?, 'bot', ?, 0)",
        'is', [$conversationId, $reply]
    );
    execute_query("UPDATE chat_conversations SET updated_at = CURRENT_TIMESTAMP WHERE id = ?", 'i', [$conversationId]);
}

function json_response($data) {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// --- Settings stored in the database (editable from the dashboard) ---
function get_setting($key, $default = '') {
    $r = fetch_one("SELECT v FROM site_settings WHERE k = ?", 's', [$key]);
    return $r ? (string)$r['v'] : $default;
}
function set_setting($key, $value) {
    execute_query("INSERT INTO site_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", 'ss', [$key, (string)$value]);
}
// Works out the mail server automatically from the shop's email address.
function mail_provider_defaults($email) {
    $domain = strtolower(substr(strrchr((string)$email, '@') ?: '', 1));
    if ($domain === '' ) return ['host' => SMTP_HOST, 'port' => (int)SMTP_PORT, 'secure' => SMTP_SECURE];
    if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) return ['host' => 'smtp.gmail.com', 'port' => 465, 'secure' => 'ssl'];
    if (in_array($domain, ['outlook.com', 'hotmail.com', 'live.com', 'msn.com'], true)) return ['host' => 'smtp-mail.outlook.com', 'port' => 587, 'secure' => 'tls'];
    if (in_array($domain, ['yahoo.com', 'ymail.com', 'yahoo.com.ph'], true)) return ['host' => 'smtp.mail.yahoo.com', 'port' => 465, 'secure' => 'ssl'];
    if ($domain === 'icloud.com' || $domain === 'me.com') return ['host' => 'smtp.mail.me.com', 'port' => 587, 'secure' => 'tls'];
    return ['host' => 'smtp.' . $domain, 'port' => 465, 'secure' => 'ssl'];
}

function mail_config() {
    $user = get_setting('smtp_user', SMTP_USER);
    $def = mail_provider_defaults($user);
    $host = get_setting('smtp_host', '');
    $port = (int)get_setting('smtp_port', '0');
    $secure = get_setting('smtp_secure', '-');
    return [
        'host' => $host !== '' ? $host : $def['host'],
        'port' => $port > 0 ? $port : $def['port'],
        'secure' => $secure !== '-' ? $secure : $def['secure'],
        'user' => $user,
        'pass' => get_setting('smtp_pass', SMTP_PASS),
        'from' => $user !== '' ? $user : MAIL_FROM_EMAIL,
    ];
}

// Sends now; if it fails the email is saved in the outbox and retried automatically.
function send_email_queued($to, $subject, $html, &$error = null) {
    if (send_email($to, $subject, $html, $error)) return true;
    $err = substr((string)$error, 0, 250);
    insert_query("INSERT INTO email_outbox (to_email, subject, html, attempts, last_error) VALUES (?, ?, ?, 1, ?)", 'ssss', [$to, $subject, $html, $err]);
    return false;
}

function retry_outbox($limit = 10) {
    $cfg = mail_config();
    if ($cfg['user'] === '' || $cfg['pass'] === '') return 0;
    $sent = 0;
    foreach (fetch_all("SELECT * FROM email_outbox WHERE sent_at IS NULL AND attempts < 20 ORDER BY id ASC LIMIT " . (int)$limit) as $m) {
        $err = null;
        if (send_email($m['to_email'], $m['subject'], $m['html'], $err)) {
            execute_query("UPDATE email_outbox SET sent_at = NOW(), attempts = attempts + 1, last_error = NULL WHERE id = ?", 'i', [$m['id']]);
            $sent++;
        } else {
            execute_query("UPDATE email_outbox SET attempts = attempts + 1, last_error = ? WHERE id = ?", 'si', [substr((string)$err, 0, 250), $m['id']]);
        }
    }
    return $sent;
}

// --- Email helper (SMTP with fallback to PHP mail) ---
function smtp_read($fp) {
    $data = '';
    while (($line = fgets($fp, 515)) !== false) {
        $data .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') break;
    }
    return $data;
}

function smtp_cmd($fp, $cmd, $expect) {
    if ($cmd !== null) fwrite($fp, $cmd . "\r\n");
    $resp = smtp_read($fp);
    if (strpos($resp, (string)$expect) !== 0) throw new Exception(trim($resp) ?: 'No response from mail server');
    return $resp;
}

function send_email($to, $subject, $html, &$error = null) {
    $cfg = mail_config();
    $fromEmail = $cfg['from']; $fromName = MAIL_FROM_NAME;
    $encSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $body = chunk_split(base64_encode($html));
    $headers = "Date: " . date('r') . "\r\n"
        . "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <$fromEmail>\r\n"
        . "To: <$to>\r\n"
        . "Subject: $encSubject\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n";

    if ($cfg['user'] !== '' && $cfg['pass'] !== '') {
        try {
            $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]);
            $remote = ($cfg['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . $cfg['port'];
            $fp = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
            if (!$fp) throw new Exception("Cannot connect to mail server: $errstr");
            stream_set_timeout($fp, 20);
            smtp_cmd($fp, null, 220);
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            smtp_cmd($fp, "EHLO $host", 250);
            if ($cfg['secure'] === 'tls') {
                smtp_cmd($fp, 'STARTTLS', 220);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new Exception('TLS failed');
                smtp_cmd($fp, "EHLO $host", 250);
            }
            smtp_cmd($fp, 'AUTH LOGIN', 334);
            smtp_cmd($fp, base64_encode($cfg['user']), 334);
            smtp_cmd($fp, base64_encode($cfg['pass']), 235);
            smtp_cmd($fp, "MAIL FROM:<$fromEmail>", 250);
            smtp_cmd($fp, "RCPT TO:<$to>", 250);
            smtp_cmd($fp, 'DATA', 354);
            fwrite($fp, $headers . "\r\n" . $body . "\r\n.\r\n");
            smtp_cmd($fp, null, 250);
            smtp_cmd($fp, 'QUIT', 221);
            fclose($fp);
            return true;
        } catch (Exception $ex) {
            $error = $ex->getMessage();
            error_log('[EliteShoe mail] ' . $error);
            return false;
        }
    }
    $ok = @mail($to, $encSubject, $html, "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: $fromName <$fromEmail>\r\n");
    if (!$ok) $error = 'Email is not set up yet. Open Dashboard > Email Settings and enter the shop email account.';
    return $ok;
}

function send_booking_email($to, $trackingCode, $formData, &$error = null) {
    $b = fetch_one("SELECT * FROM shoe_bookings WHERE tracking_code = ?", 's', [$trackingCode]);
    if (!$b) { $error = 'Booking not found.'; return false; }
    $styles = ['code' => "font-family:'Courier New',monospace;font-size:16px;font-weight:bold;", 'muted' => 'color:#888;', 'discount' => 'color:#16a34a;font-weight:600;', 'total' => 'font-weight:bold;', 'balance' => 'color:#b45309;font-weight:600;'];
    $rowsHtml = '';
    foreach (booking_detail_rows($b) as $r) {
        $rowsHtml .= "<tr><td style='padding:7px 14px 7px 0;color:#555;vertical-align:top;border-bottom:1px solid #eee;'><strong>" . e($r[0]) . "</strong></td><td style='padding:7px 0;border-bottom:1px solid #eee;" . ($styles[$r[2]] ?? '') . "'>" . nl2br(e($r[1])) . "</td></tr>";
    }
    $subject = "Booking Confirmed - Tracking ID: $trackingCode";
    $html = "<div style='font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;color:#222;'>"
        . "<h2 style='color:#1a2b4a;'>Booking Confirmed - " . e(SITE_NAME) . "</h2>"
        . "<p>Hi " . e($b['customer_name']) . ",</p><p>Thank you! Your repair request has been received. Here is a complete copy of your booking:</p>"
        . "<table cellpadding='0' cellspacing='0' style='font-size:14px;width:100%;'>" . $rowsHtml . "</table>"
        . "<p style='margin-top:18px;'>Use your Tracking ID <strong>" . e($trackingCode) . "</strong> on our <a href='" . e(SITE_URL) . "/track.php?code=" . e($trackingCode) . "'>Track Repair</a> page to follow your progress.</p>"
        . "<p>Thank you for choosing " . e(SITE_NAME) . "!</p></div>";
    return send_email_queued($to, $subject, $html, $error);
}

// --- Service categories ---
function get_services_ordered($onlyActive = true) {
    return fetch_all("SELECT * FROM service_types" . ($onlyActive ? " WHERE is_active = 1" : "") . " ORDER BY sort_order ASC, category ASC, name ASC");
}
function group_services_by_category(array $services) {
    $g = [];
    foreach ($services as $sv) $g[$sv['category'] ?: 'Other'][] = $sv;
    return $g;
}

// --- Pantry / materials ---
function fmt_qty($n) {
    $v = rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.');
    return $v === '' || $v === '-0' ? '0' : $v;
}

function log_material($materialId, $type, $qty, $unitCost = null, $note = null, $bookingId = null, $staffId = null) {
    $qty = (float)$qty;
    $delta = ($type === 'usage') ? -$qty : $qty;     // purchase/return/adjustment add, usage subtracts
    execute_query("UPDATE materials SET stock_qty = stock_qty + ? WHERE id = ?", 'di', [$delta, (int)$materialId]);
    insert_query("INSERT INTO material_stock_log (material_id, change_type, quantity, unit_cost, note, booking_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)",
        'isddsii', [(int)$materialId, $type, $qty, $unitCost, $note, $bookingId, $staffId]);
}

// Materials a booking needs, based on each chosen service x number of pairs.
function booking_required_materials(array $b) {
    $extras = booking_extra_services($b);
    $extraPairs = 0; foreach ($extras as $x) $extraPairs += (int)($x['pairs'] ?? 0);
    $lines = [['name' => $b['service_type'], 'pairs' => max(1, (int)$b['num_pairs'] - $extraPairs)]];
    foreach ($extras as $x) $lines[] = ['name' => $x['name'] ?? '', 'pairs' => (int)($x['pairs'] ?? 1)];
    $need = [];
    foreach ($lines as $l) {
        $rows = fetch_all("SELECT m.id, m.name, m.unit, m.stock_qty, sm.qty_per_pair FROM service_materials sm
            JOIN service_types st ON st.id = sm.service_id JOIN materials m ON m.id = sm.material_id WHERE st.name = ?", 's', [$l['name']]);
        foreach ($rows as $r) {
            $k = (int)$r['id'];
            if (!isset($need[$k])) $need[$k] = ['id' => $k, 'name' => $r['name'], 'unit' => $r['unit'], 'stock' => (float)$r['stock_qty'], 'qty' => 0.0];
            $need[$k]['qty'] += (float)$r['qty_per_pair'] * $l['pairs'];
        }
    }
    return array_values($need);
}

// Deduct materials when a repair is Completed; give them back if it is moved out of Completed.
function sync_booking_materials($bookingId, $newStatus, $staffId = null) {
    $b = fetch_one("SELECT * FROM shoe_bookings WHERE id = ?", 'i', [(int)$bookingId]);
    if (!$b) return;
    if ($newStatus === 'Completed' && !(int)$b['materials_deducted']) {
        foreach (booking_required_materials($b) as $m) {
            if ($m['qty'] > 0) log_material($m['id'], 'usage', $m['qty'], null, 'Used for ' . $b['tracking_code'], $b['id'], $staffId);
        }
        execute_query("UPDATE shoe_bookings SET materials_deducted = 1 WHERE id = ?", 'i', [$b['id']]);
    } elseif ($newStatus !== 'Completed' && (int)$b['materials_deducted']) {
        $rows = fetch_all("SELECT material_id, SUM(CASE WHEN change_type = 'usage' THEN quantity WHEN change_type = 'return' THEN -quantity ELSE 0 END) AS net
            FROM material_stock_log WHERE booking_id = ? GROUP BY material_id", 'i', [$b['id']]);
        foreach ($rows as $r) {
            if ((float)$r['net'] > 0) log_material($r['material_id'], 'return', $r['net'], null, 'Returned - ' . $b['tracking_code'] . ' reopened', $b['id'], $staffId);
        }
        execute_query("UPDATE shoe_bookings SET materials_deducted = 0 WHERE id = ?", 'i', [$b['id']]);
    }
}

function booking_materials_html(array $b) {
    $need = booking_required_materials($b);
    $h = '<h3 style="color:var(--primary-800);margin:20px 0 12px;font-size:1.1rem;">Materials Needed</h3>';
    if (!$need) return $h . '<p style="color:var(--neutral-400);margin-bottom:12px;">No materials are set for this service yet (Materials &rarr; Materials per Service).</p>';
    $h .= '<table class="admin-table" style="margin-bottom:8px;"><thead><tr><th>Material</th><th>Needed</th><th>In stock</th></tr></thead><tbody>';
    foreach ($need as $m) {
        $short = $m['stock'] < $m['qty'];
        $h .= '<tr><td>' . e($m['name']) . '</td><td>' . e(fmt_qty($m['qty'])) . ' ' . e($m['unit']) . '</td><td style="' . ($short ? 'color:#b91c1c;font-weight:600;' : '') . '">' . e(fmt_qty($m['stock'])) . ' ' . e($m['unit']) . ($short ? ' (short)' : '') . '</td></tr>';
    }
    $h .= '</tbody></table><p style="font-size:0.78rem;color:var(--neutral-400);margin-bottom:12px;">' . ((int)($b['materials_deducted'] ?? 0) ? 'These materials were already deducted from stock.' : 'Stock is deducted automatically when the repair is marked Completed.') . '</p>';
    return $h;
}

// --- Gallery helpers (collage = several photos/videos posted together) ---
function gallery_groups(array $items) {
    $groups = []; $index = [];
    foreach ($items as $it) {
        $cid = $it['collage_id'] ?? null;
        if ($cid) {
            if (!isset($index[$cid])) { $index[$cid] = count($groups); $groups[] = []; }
            $groups[$index[$cid]][] = $it;
        } else {
            $groups[] = [$it];
        }
    }
    foreach ($groups as &$g) { if (count($g) > 1) usort($g, fn($a, $b) => (int)$a['id'] <=> (int)$b['id']); }
    unset($g);
    return $groups;
}

function gallery_collage_html(array $group, $admin = false) {
    $n = count($group); $show = array_slice($group, 0, 4); $h = '<div class="gallery-collage count-' . count($show) . '">';
    foreach ($show as $i => $it) {
        $u = e(resolve_media_url($it['media_url']));
        $h .= '<div class="gc-cell">';
        $h .= $it['media_type'] === 'video' ? '<video src="' . $u . '" preload="metadata" muted playsinline></video><span class="gc-play">&#9654;</span>' : '<img src="' . $u . '" alt="' . e($it['title']) . '" loading="lazy" />';
        if ($i === 3 && $n > 4) $h .= '<span class="gc-more">+' . ($n - 4) . '</span>';
        if ($admin) $h .= '<a class="gc-del" href="?tab=gallery&delete=' . (int)$it['id'] . '" onclick="event.stopPropagation();return confirm(\'Remove this item from the collage?\')" title="Remove item">&times;</a>';
        $h .= '</div>';
    }
    return $h . '</div>';
}

function delete_gallery_rows(array $rows) {
    foreach ($rows as $r) {
        $path = parse_url($r['media_url'], PHP_URL_PATH);
        if ($path && strpos($path, '/uploads/gallery/') !== false) {
            $f = UPLOAD_PATH . '/gallery/' . basename($path);
            if (is_file($f)) @unlink($f);
        }
        execute_query("DELETE FROM gallery_media WHERE id = ?", 'i', [(int)$r['id']]);
    }
}

// --- Customer photos ---
function local_media_src($url) { return resolve_media_url($url); }

function booking_photo_urls(array $b) {
    $urls = [];
    $list = json_decode($b['shoe_photos'] ?? '', true);
    if (is_array($list)) foreach ($list as $u) { $r = local_media_src($u); if ($r !== '') $urls[$r] = $r; }
    if (!empty($b['tracking_code']) && preg_match('/^[A-Za-z0-9]+$/', $b['tracking_code'])) {
        foreach (glob(UPLOAD_PATH . '/shoe-photos/' . $b['tracking_code'] . '_*.*') ?: [] as $f) { $r = local_media_src('uploads/shoe-photos/' . basename($f)); $urls[$r] = $r; }
    }
    return array_values($urls);
}

function booking_photos_html(array $b, $heading = "Customer's Shoe Photos") {
    $urls = booking_photo_urls($b);
    $h = '<h3 style="color:var(--primary-800);margin:20px 0 12px;font-size:1.1rem;">' . e($heading) . '</h3>';
    if (!$urls) return $h . '<p style="color:var(--neutral-400);margin-bottom:12px;">No shoe photos were uploaded.</p>';
    $h .= '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin-bottom:12px;">';
    foreach ($urls as $u) {
        $h .= '<a href="' . e($u) . '" target="_blank" rel="noopener" title="Click to open full size"><img src="' . e($u) . '" alt="Shoe photo" style="width:100%;aspect-ratio:1/1;object-fit:cover;border-radius:var(--radius-md);border:1px solid var(--neutral-200);background:var(--neutral-100);" /></a>';
    }
    return $h . '</div><p style="font-size:0.78rem;color:var(--neutral-400);margin:-4px 0 12px;">' . count($urls) . ' photo(s) uploaded by the customer. Click a photo to enlarge.</p>';
}

// --- Receipts ---
function receipt_data($paymentId) {
    $p = fetch_one("SELECT * FROM payments WHERE id = ?", 'i', [(int)$paymentId]);
    if (!$p) return null;
    $b = fetch_one("SELECT * FROM shoe_bookings WHERE id = ?", 'i', [$p['booking_id']]);
    if (!$b) return null;
    $row = fetch_one("SELECT COALESCE(SUM(amount),0) AS paid FROM payments WHERE booking_id = ? AND status = 'paid' AND id <= ?", 'ii', [$b['id'], $p['id']]);
    $paid = (float)($row['paid'] ?? 0);
    $staff = !empty($p['recorded_by']) ? fetch_one("SELECT full_name FROM staff_accounts WHERE id = ?", 'i', [$p['recorded_by']]) : null;
    return [
        'payment' => $p, 'booking' => $b,
        'receipt_no' => 'OR-' . str_pad((string)$p['id'], 6, '0', STR_PAD_LEFT),
        'paid_to_date' => $paid,
        'balance' => max(0, (float)$b['total_cost'] - $paid),
        'received_by' => $staff['full_name'] ?? SITE_NAME,
    ];
}

function receipt_html(array $d) {
    $b = $d['booking']; $p = $d['payment'];
    $methods = payment_methods();
    $total = (float)$b['total_cost']; $disc = (float)($b['discount_amount'] ?? 0);
    $r = function ($l, $v, $style = '') { return "<tr><td style='padding:6px 0;color:#555;'>" . e($l) . "</td><td style='padding:6px 0;text-align:right;$style'>" . $v . "</td></tr>"; };
    $rows = $r('Customer', e($b['customer_name'])) . $r('Tracking ID', "<span style='font-family:Courier New,monospace;'>" . e($b['tracking_code']) . '</span>')
        . $r('Services', e(booking_services_label($b))) . $r('Total pairs', (int)$b['num_pairs']);
    $sum = '';
    if ($disc > 0) {
        $sum .= $r('Original price', e(format_peso($total + $disc)));
        $sum .= $r('Discount' . (!empty($b['promo_code']) ? ' (' . $b['promo_code'] . ')' : ''), '-' . e(format_peso($disc)), 'color:#16a34a;');
    }
    $sum .= $r('Total cost', e(format_peso($total)), 'font-weight:700;');
    $sum .= $r('This payment (' . ($methods[$p['method']] ?? $p['method']) . ')', e(format_peso($p['amount'])), 'font-weight:700;font-size:1.05em;');
    $sum .= $r('Total paid to date', e(format_peso($d['paid_to_date'])));
    $sum .= $r('Remaining balance', e(format_peso($d['balance'])), $d['balance'] > 0 ? 'color:#b45309;font-weight:700;' : 'color:#16a34a;font-weight:700;');
    $badge = $d['balance'] <= 0 ? 'PAID IN FULL' : 'PARTIAL PAYMENT';
    return "<div style='font-family:Arial,Helvetica,sans-serif;max-width:520px;margin:0 auto;border:1px solid #ddd;padding:28px;color:#222;background:#fff;'>"
        . "<div style='text-align:center;border-bottom:2px solid #1a2b4a;padding-bottom:14px;margin-bottom:16px;'>"
        . "<div style='font-size:20px;font-weight:700;color:#1a2b4a;'>" . e(SITE_NAME) . "</div>"
        . "<div style='font-size:13px;color:#666;'>Official Receipt</div></div>"
        . "<table width='100%' cellspacing='0' style='font-size:14px;margin-bottom:10px;'>"
        . $r('Receipt No.', '<strong>' . e($d['receipt_no']) . '</strong>') . $r('Date', e(format_datetime($p['created_at']))) . "</table>"
        . "<table width='100%' cellspacing='0' style='font-size:14px;border-top:1px dashed #bbb;border-bottom:1px dashed #bbb;margin:8px 0;'>" . $rows . "</table>"
        . "<table width='100%' cellspacing='0' style='font-size:14px;'>" . $sum . "</table>"
        . "<div style='text-align:center;margin:18px 0 6px;padding:8px;border:2px solid #16a34a;color:#16a34a;font-weight:700;letter-spacing:1px;'>$badge</div>"
        . "<div style='text-align:center;font-size:12px;color:#777;'>Received by: " . e($d['received_by']) . "<br>Thank you for choosing " . e(SITE_NAME) . "!</div></div>";
}

function send_receipt_email($paymentId, &$error = null) {
    $d = receipt_data($paymentId);
    if (!$d || $d['payment']['status'] !== 'paid') { $error = 'Payment not found or not yet paid.'; return false; }
    $b = $d['booking'];
    $html = "<p style='font-family:Arial,sans-serif;'>Hi " . e($b['customer_name']) . ",<br>Thank you! We received your payment. Your soft-copy receipt is below.</p>" . receipt_html($d);
    return send_email_queued($b['customer_email'], 'Receipt ' . $d['receipt_no'] . ' - ' . SITE_NAME, $html, $error);
}

// --- Status badge helper ---
function status_class($status) {
    $s = strtolower($status);
    if (strpos($s, 'ready') !== false || strpos($s, 'completed') !== false) return 'done';
    if (strpos($s, 'progress') !== false || strpos($s, 'cleaning') !== false || strpos($s, 'inspection') !== false || strpos($s, 'quality') !== false) return 'progress';
    return 'received';
}
