<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'About - Elite Shoe Restoration';
$currentPage = 'about';
include __DIR__ . '/includes/header.php';
$stats = [
    ['15+', 'Years of Craft'],
    ['12,000+', 'Pairs Restored'],
    ['98%', 'Happy Customers']
];
?>
<section class="section">
    <div class="container">
        <div class="about-grid">
            <div class="about-image">
                <img src="https://images.pexels.com/photos/34942790/pexels-photo-34942790.jpeg?auto=compress&cs=tinysrgb&w=1200" alt="A craftsman repairing a leather shoe">
            </div>
            <div class="about-text">
                <span class="section-eyebrow">Our Story</span>
                <h2>Master Cobblers, Modern Service</h2>
                <p>
                    Elite Shoe Restoration was founded on a simple belief: that every pair of
                    shoes deserves a second life. For over fifteen years our craftsmen have
                    repaired, reconditioned, and restored footwear of every kind, from everyday
                    work boots to designer leather.
                </p>
                <p>
                    We combine traditional cobbling techniques with modern materials and a
                    transparent online booking system. Customers can schedule a repair from home,
                    receive a unique tracking ID, and follow the restoration journey stage by
                    stage until their shoes are ready for pickup.
                </p>
                <div class="about-stats">
                    <?php foreach ($stats as $s): ?>
                        <div>
                            <div class="about-stat-num"><?= $s[0] ?></div>
                            <div class="about-stat-label"><?= $s[1] ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section" style="background:var(--neutral-100);">
    <div class="container">
        <div class="section-header">
            <span class="section-eyebrow">Our Values</span>
            <h2 class="section-title">What Guides Our Work</h2>
        </div>
        <div class="services-grid">
            <div class="service-card">
                <div class="service-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="6"/><path d="M15.5 13.5L17 22l-5-3-5 3 1.5-8.5"/></svg></div>
                <h3>Quality First</h3>
                <p>We never cut corners. Every stitch, sole, and polish meets our master standard.</p>
            </div>
            <div class="service-card">
                <div class="service-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3.6 9h16.8M5.6 9l1.5 11h10.8L19.4 9"/></svg></div>
                <h3>Care for Every Pair</h3>
                <p>From sneakers to oxfords, we treat each shoe as if it were our own.</p>
            </div>
            <div class="service-card">
                <div class="service-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></div>
                <h3>Transparent Timing</h3>
                <p>Our tracking system keeps you informed at every stage of the restoration.</p>
            </div>
            <div class="service-card">
                <div class="service-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>
                <h3>Customer Focused</h3>
                <p>We built our booking and tracking tools around what customers actually need.</p>
            </div>
        </div>
    </div>
</section>

<section class="cta-section">
    <div class="container">
        <h2>Experience the Difference</h2>
        <p>Book your restoration today and see why thousands trust Elite Shoe Restoration.</p>
        <a href="booking.php" class="btn btn-primary">Book a Repair &rarr;</a>
    </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
