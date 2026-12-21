<?php
require_once __DIR__ . '/../includes/functions.php';
$currentUser = current_user();
$currentPage = $currentPage ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? SITE_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
    <?php if (isset($extraHead)): ?>
        <style><?= $extraHead ?></style>
    <?php endif; ?>
</head>
<body>
<nav class="navbar">
    <div class="container navbar-inner">
        <a href="index.php" class="nav-logo">
            <span class="nav-logo-mark">ES</span>
            <span class="nav-logo-text">Elite<span> Shoe</span> Restoration</span>
        </a>
        <button class="nav-toggle" onclick="document.getElementById('navLinks').classList.toggle('open')" aria-label="Menu">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>
        <div class="nav-links <?= $currentPage === 'home' ? '' : '' ?>" id="navLinks">
            <a href="index.php" class="nav-link <?= $currentPage === 'home' ? 'active' : '' ?>">Home</a>
            <a href="about.php" class="nav-link <?= $currentPage === 'about' ? 'active' : '' ?>">About</a>
            <a href="booking.php" class="nav-link <?= $currentPage === 'booking' ? 'active' : '' ?>">Book a Repair</a>
            <a href="gallery.php" class="nav-link <?= $currentPage === 'gallery' ? 'active' : '' ?>">Gallery</a>
            <a href="reviews.php" class="nav-link <?= $currentPage === 'reviews' ? 'active' : '' ?>">Reviews</a>
            <a href="track.php" class="nav-link <?= $currentPage === 'track' ? 'active' : '' ?>">Track Repair</a>
            <?php if ($currentUser): ?>
                <a href="admin/" class="nav-link nav-link-cta">Dashboard</a>
            <?php else: ?>
                <a href="login.php" class="nav-link nav-link-cta">Dashboard</a>
            <?php endif; ?>
        </div>
    </div>
</nav>
