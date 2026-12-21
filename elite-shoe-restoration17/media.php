<?php
// Serves uploaded photos/videos through PHP so they display no matter how Apache or the folder URL is set up.
require_once __DIR__ . '/includes/functions.php';
start_session();
$f = str_replace('\\', '/', (string)($_GET['f'] ?? ''));
if (!preg_match('#^(gallery|shoe-photos|payment-screenshots)/[A-Za-z0-9._-]+$#', $f) || strpos($f, '..') !== false) { http_response_code(404); exit; }
if (strpos($f, 'payment-screenshots/') === 0 && !is_logged_in()) { http_response_code(403); exit; }
session_write_close();

$base = realpath(UPLOAD_PATH);
$path = realpath(UPLOAD_PATH . '/' . $f);
if (!$base || !$path || strpos($path, $base) !== 0 || !is_file($path)) { http_response_code(404); exit; }

$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm'];
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
if (!isset($types[$ext])) { http_response_code(404); exit; }

$size = filesize($path); $start = 0; $end = $size - 1;
header('Content-Type: ' . $types[$ext]);
header('X-Content-Type-Options: nosniff');
header('Accept-Ranges: bytes');
header('Cache-Control: ' . (strpos($f, 'payment-screenshots/') === 0 ? 'private, max-age=3600' : 'public, max-age=86400'));
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
    if ($m[1] !== '') $start = (int)$m[1];
    if ($m[2] !== '') $end = min((int)$m[2], $size - 1);
    if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int)$m[2]); $end = $size - 1; }
    if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: ' . ($end - $start + 1));
$fp = fopen($path, 'rb'); fseek($fp, $start); $left = $end - $start + 1;
while ($left > 0 && !feof($fp)) { $chunk = fread($fp, min(8192 * 8, $left)); echo $chunk; $left -= strlen($chunk); flush(); }
fclose($fp);
