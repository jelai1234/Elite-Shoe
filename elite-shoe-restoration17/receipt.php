<?php
require_once __DIR__ . '/includes/functions.php';
start_session();
$pid = (int)($_GET['p'] ?? 0);
$code = strtoupper(trim($_GET['code'] ?? ''));
$d = $pid ? receipt_data($pid) : null;
if (!is_logged_in()) { header('Location: login.php'); exit; }
$allowed = (bool)$d;
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Receipt <?= $d ? e($d['receipt_no']) : '' ?> - <?= e(SITE_NAME) ?></title>
<style>
body{margin:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;padding:24px;}
.bar{max-width:520px;margin:0 auto 16px;display:flex;gap:8px;justify-content:center;flex-wrap:wrap;}
.bar a,.bar button{padding:10px 18px;border:0;border-radius:6px;background:#1a2b4a;color:#fff;font-size:14px;cursor:pointer;text-decoration:none;}
.bar a.alt{background:#fff;color:#1a2b4a;border:1px solid #1a2b4a;}
.msg{max-width:520px;margin:60px auto;text-align:center;color:#555;}
@media print{body{background:#fff;padding:0}.bar{display:none}}
</style></head><body>
<?php if (!$allowed): ?>
    <div class="msg"><h2>Receipt not found</h2><a href="admin/?tab=payments">Back to payments</a></div>
<?php elseif ($d['payment']['status'] !== 'paid'): ?>
    <div class="msg"><h2>Payment not yet verified</h2><p>A receipt is issued once the payment is confirmed by our team.</p><a href="admin/?tab=payments">Back to payments</a></div>
<?php else: ?>
    <div class="bar"><button onclick="window.print()">Print receipt</button><a class="alt" href="admin/?tab=payments">Back</a></div>
    <?= receipt_html($d) ?>
<?php endif; ?>
</body></html>
