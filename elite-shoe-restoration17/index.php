<?php
require_once __DIR__ . '/includes/functions.php';
$services = get_services_ordered(true);
$reviews = fetch_all("SELECT * FROM reviews WHERE is_approved = 1 ORDER BY created_at DESC LIMIT 3");
$activeDiscounts = get_active_discounts();

$iconMap = [
    'Sole Replacement' => 'M3.6 9h16.8M5.6 9l1.5 11h10.8L19.4 9M8 13h8M9 17h6',
    'Heel Repair' => 'M12 2L4 9v12h16V9l-8-7zM9 14h6',
    'Leather Conditioning' => 'M12 2v20M2 7l10 5 10-5M2 17l10-5 10 5',
];
$pageTitle = 'Elite Shoe Restoration - Premium Shoe Repair Service';
$currentPage = 'home';
include __DIR__ . '/includes/header.php';
?>
<section class="hero">
    <div class="hero-bg"></div>
    <div class="hero-overlay"></div>
    <div class="container">
        <div class="hero-content">
            <span class="hero-eyebrow">Premium Craftsmanship</span>
            <h1 class="hero-title">Restore Your Shoes to <em>Former Glory</em></h1>
            <p class="hero-subtitle">
                Elite Shoe Restoration brings decades of cobbling expertise to every pair.
                Book a repair online, receive a tracking ID, and follow the journey from
                worn to wonderful.
            </p>
            <div class="hero-actions">
                <a href="booking.php" class="btn btn-primary">Book a Repair &rarr;</a>
                <a href="track.php" class="btn btn-secondary">Track My Repair</a>
                <a href="gallery.php" class="btn btn-ghost" style="color:white;border-color:rgba(255,255,255,0.3);">Gallery</a>
            </div>
        </div>
    </div>
</section>

<section class="section services-showcase">
    <div class="container">
        <div class="section-header">
            <span class="section-eyebrow">Our Services</span>
            <h2 class="section-title">Craftsmanship for Every Shoe</h2>
            <p class="section-subtitle">Choose a service to view its details and current pricing. Every pair receives careful attention from our restoration team.</p>
        </div>
        <div class="service-picker-wrap">
            <label class="sr-only" for="homeServiceSelect">Select a service to view pricing</label>
            <select id="homeServiceSelect" class="home-service-select">
                <option value="">Select a service to view pricing</option>
                <?php $lastCat = null; foreach ($services as $i => $s): $cat = $s['category'] ?: 'Other';
                    if ($cat !== $lastCat) { if ($lastCat !== null) echo '</optgroup>'; echo '<optgroup label="' . e($cat) . '">'; $lastCat = $cat; } ?>
                    <option value="<?= (int)$i ?>"><?= e($s['name']) ?></option>
                <?php endforeach; if ($lastCat !== null) echo '</optgroup>'; ?>
            </select>
            <span class="select-chevron">⌄</span>
        </div>
        <div id="homeServiceDetail" class="home-service-detail" aria-live="polite">
            <div class="service-detail-icon">✦</div>
            <h3>Choose a service above</h3>
            <p>Select one of our restoration services to see its description and price.</p>
        </div>
        <script>
        const homeServices = <?= json_encode(array_map(function($s){ return ['name'=>$s['name'], 'description'=>$s['description'], 'price'=>(float)$s['price'], 'salePrice'=>$s['sale_price'] !== null ? (float)$s['sale_price'] : null, 'effective'=>(float)get_effective_price($s)]; }, $services), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;
        const serviceSelect = document.getElementById('homeServiceSelect');
        const serviceDetail = document.getElementById('homeServiceDetail');
        serviceSelect.addEventListener('change', function(){
            const item = homeServices[Number(this.value)];
            if (!item) { serviceDetail.innerHTML = '<div class="service-detail-icon">✦</div><h3>Choose a service above</h3><p>Select one of our restoration services to see its description and price.</p>'; return; }
            const hasSale = item.salePrice && item.salePrice > 0 && item.salePrice < item.price;
            serviceDetail.innerHTML = '<div class="service-detail-icon">✦</div><h3>'+escapeServiceText(item.name)+'</h3><p>'+escapeServiceText(item.description || 'Professional care and restoration for your footwear.')+'</p><div class="service-detail-price">'+(hasSale ? '<span class="old-price">₱'+item.price.toLocaleString('en-PH',{minimumFractionDigits:2})+'</span>' : '')+'<strong>₱'+item.effective.toLocaleString('en-PH',{minimumFractionDigits:2})+'</strong></div><a class="btn btn-primary" href="booking.php?service='+encodeURIComponent(item.name)+'">Book This Service <span>→</span></a>';
        });
        function escapeServiceText(value){const el=document.createElement('div');el.textContent=value;return el.innerHTML;}
        </script>
    </div>
</section>

<?php if (!empty($activeDiscounts)): ?>
<section class="section promo-section">
    <div class="container">
        <div class="section-header">
            <span class="section-eyebrow">Special Offers</span>
            <h2 class="section-title">Discounts &amp; Promos</h2>
            <p class="section-subtitle">Save on select services with our latest deals. Limited time only.</p>
        </div>
        <div class="discounts-grid">
            <?php foreach ($activeDiscounts as $d): ?>
                <?php $promoService = !empty($d['service_type_id']) ? fetch_one("SELECT name FROM service_types WHERE id = ?", 'i', [(int)$d['service_type_id']]) : null; ?>
                <article class="discount-card">
                    <span class="discount-card-badge"><?= $d['discount_type'] === 'percent' ? (int)$d['value'] . '% OFF' : format_peso($d['value']) . ' OFF' ?></span>
                    <h3 class="discount-card-title"><?= e($d['title']) ?></h3>
                    <div class="discount-card-service">Applies to: <?= e($promoService['name'] ?? 'Selected services') ?></div>
                    <?php if (!empty($d['description'])): ?><p class="discount-card-desc"><?= e($d['description']) ?></p><?php endif; ?>
                    <?php if (!empty($d['code'])): ?><div class="discount-card-code">Use code: <strong><?= e($d['code']) ?></strong></div><?php endif; ?>
                    <div class="discount-card-expiry">Ends: <?= !empty($d['ends_at']) ? date('M d, Y', strtotime($d['ends_at'])) : 'While available' ?></div>
                    <a href="booking.php?<?= http_build_query(array_filter(['service' => $promoService['name'] ?? null, 'promo' => $d['code'] ?? null])) ?>" class="btn btn-promo">Book Now <span>→</span></a>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="section process">
    <div class="container">
        <div class="section-header">
            <span class="section-eyebrow">How It Works</span>
            <h2 class="section-title">A Simple, Transparent Process</h2>
            <p class="section-subtitle">
                Four steps from booking to pickup, with progress updates at every stage.
            </p>
        </div>
        <div class="process-steps">
            <?php
            $steps = [
                ['01', 'Book a Repair', 'Choose your service and pick an available date from our calendar.'],
                ['02', 'Receive Tracking ID', 'We generate a unique code so you can follow progress in real time.'],
                ['03', 'We Restore', 'Our craftsmen inspect, repair, and recondition your footwear.'],
                ['04', 'Track & Pickup', 'Watch each stage update, then collect your restored shoes.']
            ];
            foreach ($steps as $s): ?>
                <div class="process-step">
                    <div class="process-step-num"><?= $s[0] ?></div>
                    <h3><?= $s[1] ?></h3>
                    <p><?= $s[2] ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php if (!empty($reviews)): ?>
<section class="section" style="background:var(--neutral-50);">
    <div class="container">
        <div class="section-header">
            <span class="section-eyebrow">What Customers Say</span>
            <h2 class="section-title">Reviews</h2>
            <div style="margin-top:24px;">
                <?php foreach ($reviews as $r): ?>
                    <div class="review-card" style="max-width:600px;margin:0 auto 16px;">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8px;">
                            <div style="font-weight:600;color:var(--neutral-800);"><?= e($r['reviewer_name']) ?></div>
                            <div style="display:flex;gap:2px;">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <span style="color:<?= $i <= $r['rating'] ? 'var(--accent-500)' : 'var(--neutral-300)' ?>;">&starf;</span>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <p style="color:var(--neutral-600);font-size:0.92rem;"><?= e($r['comment']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
            <a href="reviews.php" style="display:inline-block;margin-top:16px;color:var(--primary-600);font-weight:600;">See all reviews &rarr;</a>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="cta-section">
    <div class="container">
        <h2>Ready to Restore Your Footwear?</h2>
        <p>Book your repair in minutes and receive a tracking ID to follow every stage of the process.</p>
        <a href="booking.php" class="btn btn-primary">Book a Repair &rarr;</a>
    </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
