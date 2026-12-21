<?php
// Database configuration for XAMPP
define('DB_HOST', 'localhost');
define('DB_PORT', 3306); // Change to 3308 if that is your XAMPP MySQL port
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'elite_shoe_restoration');

// Site configuration
define('SITE_NAME', 'Elite Shoe Restoration');
// Detect the actual project folder under Apache so uploaded media and links
// continue working even when the extracted folder is renamed or nested.
$httpsOn = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$siteScheme = $httpsOn ? 'https' : 'http';
$siteHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/elite-shoe-restoration/index.php'));
if (basename($scriptDir) === 'admin') $scriptDir = dirname($scriptDir);
$scriptDir = rtrim($scriptDir, '/');
if ($scriptDir === '.' || $scriptDir === '/') $scriptDir = '';
define('SITE_URL', $siteScheme . '://' . $siteHost . $scriptDir);

// Upload paths (relative to project root)
define('UPLOAD_PATH', __DIR__ . '/../uploads');
define('UPLOAD_URL', SITE_URL . '/uploads');

// Time slots for booking
define('TIME_SLOTS', serialize([
    '10:00', '10:30', '11:00', '11:30', '12:00', '12:30',
    '13:00', '13:30', '14:00', '14:30', '15:00', '15:30',
    '16:00', '16:30', '17:00', '17:30', '18:00', '18:30',
    '19:00', '19:30', '20:00'
]));

define('DEFAULT_MAX_DAILY_BOOKINGS', 8);

define('STATUS_FLOW', serialize([
    'Request received',
    'Inspection scheduled',
    'In progress',
    'Cleaning & reconditioning',
    'Quality check',
    'Ready for pickup',
    'Completed'
]));

define('PAYMENT_METHODS', serialize([
    'gcash' => 'GCash',
    'gotym' => 'GoTym',
    'cash'  => 'Cash'
]));

define('DELIVERY_TYPES', serialize([
    'dropoff' => 'Drop-off',
    'walkin'  => 'Walk-in',
    'courier' => 'Courier Pickup/Delivery'
]));

// Chat bot canned replies (used when no staff are online)
define('BOT_REPLIES', serialize([
    "Our shop hours are 10 AM to 8 PM, Monday to Saturday. Sundays by appointment only.",
    "A 50% deposit is required at booking to secure your slot. The remaining balance is due on pickup.",
    "You can book a repair on our Booking page and track progress anytime with your Tracking ID.",
    "You can find your Tracking ID in the confirmation email or on the booking success page.",
    "Our team will follow up with you as soon as they're back online. Thanks for your patience!",
    "For urgent concerns, please call us at (000) 000-0000 during business hours."
]));

// ---------------------------------------------------------------------------
// Email (booking confirmation copy sent to the customer's inbox)
// ---------------------------------------------------------------------------
// XAMPP cannot send mail by itself, so fill in an SMTP account below.
// Gmail example: host smtp.gmail.com, port 465, secure 'ssl', user = your Gmail,
// pass = a Google "App Password" (Google Account > Security > 2-Step Verification > App passwords).
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 465);
define('SMTP_SECURE', 'ssl');            // 'ssl' (port 465), 'tls' (port 587) or '' (none)
define('SMTP_USER', '');                  // e.g. yourshop@gmail.com  <-- FILL IN
define('SMTP_PASS', '');                  // 16-character app password <-- FILL IN
define('MAIL_FROM_EMAIL', SMTP_USER !== '' ? SMTP_USER : 'noreply@eliteshoe.com');
define('MAIL_FROM_NAME', 'Elite Shoe Restoration');

// Upload limits
define('MAX_GALLERY_FILE_MB', 500);       // per photo/video in the gallery
define('MAX_BOOKING_PHOTO_MB', 10);       // per customer shoe photo
define('MAX_BOOKING_PHOTOS', 20);         // shoe photos per booking
define('STAFF_ONLINE_SECONDS', 75);       // staff counted as online if seen within this many seconds
