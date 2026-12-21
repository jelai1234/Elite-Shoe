<?php
ob_start(); // lets tabs redirect (header Location) after saving, even though the page layout is printed first
require_once __DIR__ . '/../includes/functions.php';
require_login();
$user = current_user();
$tab = $_GET['tab'] ?? 'overview';
$admin = is_admin();
$ALL_TABS = [
    ['id'=>'overview','label'=>'Overview','admin_only'=>false],
    ['id'=>'chat','label'=>'Chat','admin_only'=>false],
    ['id'=>'bookings','label'=>'Bookings','admin_only'=>false],
    ['id'=>'repairs','label'=>'Repairs','admin_only'=>false],
    ['id'=>'orders','label'=>'Orders & Queue','admin_only'=>false],
    ['id'=>'payments','label'=>'Payments','admin_only'=>false],
    ['id'=>'gallery','label'=>'Gallery','admin_only'=>false],
    ['id'=>'reviews','label'=>'Reviews','admin_only'=>false],
    ['id'=>'reports','label'=>'Reports','admin_only'=>false],
    ['id'=>'service-types','label'=>'Service Types','admin_only'=>true],
    ['id'=>'discounts','label'=>'Discounts','admin_only'=>false],
    ['id'=>'calendar','label'=>'Shop Calendar','admin_only'=>false],
    ['id'=>'materials','label'=>'Materials','admin_only'=>false],
    ['id'=>'earnings','label'=>'Earnings','admin_only'=>true],
    ['id'=>'accounts','label'=>'Accounts','admin_only'=>true],
    ['id'=>'email-settings','label'=>'Email Settings','admin_only'=>true],
    ['id'=>'profile','label'=>'My Profile','admin_only'=>false],
];
$tabs = array_filter($ALL_TABS, fn($t) => !$t['admin_only'] || $admin);
$currentLabel = '';
foreach ($tabs as $t) { if ($t['id'] === $tab) $currentLabel = $t['label']; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?= e($currentLabel) ?> - Elite Shoe Restoration</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<div class="dash-layout">
    <aside class="dash-sidebar" id="dashSidebar">
        <div class="dash-sidebar-header">
            <div class="dash-logo"><div class="nav-logo-mark" style="width:36px;height:36px;font-size:0.95rem;">ES</div><span>Elite Shoe</span></div>
            <button class="dash-sidebar-close" onclick="document.getElementById('dashSidebar').classList.remove('open')"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
        </div>
        <div class="dash-user">
            <div class="dash-user-avatar"><?= e(strtoupper(substr($user['full_name'],0,1))) ?></div>
            <div><div class="dash-user-name"><?= e($user['full_name']) ?></div><div class="dash-user-role"><?= e($user['role']) ?></div></div>
        </div>
        <nav class="dash-nav">
            <?php foreach ($tabs as $t): ?>
                <a href="?tab=<?= $t['id'] ?>" class="dash-nav-item <?= $tab===$t['id']?'active':'' ?>"><?= e($t['label']) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="dash-sidebar-footer"><a href="logout.php" class="dash-nav-item">Sign Out</a></div>
    </aside>
    <div class="dash-main">
        <header class="dash-topbar">
            <button class="dash-menu-btn" onclick="document.getElementById('dashSidebar').classList.add('open')"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
            <h1 class="dash-page-title"><?= e($currentLabel) ?></h1>
        </header>
        <div class="dash-content">
            <?php $tabFile = __DIR__ . '/tabs/' . $tab . '.php'; if (file_exists($tabFile)) include $tabFile; else echo '<p>Tab not found.</p>'; ?>
        </div>
    </div>
</div>
<script>setInterval(function(){fetch('chat_ajax.php?action=heartbeat',{credentials:'same-origin',cache:'no-store'}).catch(function(){});},20000);</script>
</body>
</html>
