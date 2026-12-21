<?php
require_once __DIR__ . '/includes/functions.php';

$code = trim($_GET['code'] ?? '');
$booking = null;
$updates = [];
$notFound = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' || $code) {
    $code = $code ?: trim($_POST['code'] ?? '');
    $code = strtoupper($code);
    if ($code) {
        $booking = fetch_one("SELECT * FROM shoe_bookings WHERE tracking_code = ?", 's', [$code]);
        if ($booking) {
            $updates = fetch_all("SELECT * FROM shoe_repair_updates WHERE booking_id = ? ORDER BY created_at ASC", 'i', [$booking['id']]);
        } else {
            $notFound = true;
        }
    }
}

$deliveryLabels = delivery_types();

$pageTitle = 'Track Your Repair - Elite Shoe Restoration';
$currentPage = 'track';
include __DIR__ . '/includes/header.php';
?>
<section class="tracking-section">
    <div class="container">
        <div class="tracking-card">
            <h1>Track Your Repair</h1>
            <p class="subtitle">Enter the tracking ID we gave you when you booked to see the latest progress on your shoe restoration.</p>

            <form method="GET" action="track.php">
                <div class="tracking-search">
                    <input class="form-input" name="code" value="<?= e($code) ?>" placeholder="Enter tracking ID" maxlength="8" style="text-transform:uppercase;letter-spacing:1px;font-family:'Courier New',monospace;" />
                    <button type="submit" class="btn btn-primary">Track</button>
                </div>
            </form>

            <?php if ($notFound): ?>
                <div class="tracking-not-found">No booking found for that tracking ID. Please check the code and try again.</div>
            <?php endif; ?>

            <?php if ($booking): ?>
                <div class="tracking-result">
                    <div class="booking-info">
                        <?= booking_detail_rows_html($booking) ?>
                        <div class="booking-info-row"><span class="booking-info-label">Current Status</span><span class="status-badge <?= status_class($booking['status']) ?>"><?= e($booking['status']) ?></span></div>
                        <div class="booking-info-row"><span class="booking-info-label">Booking Status</span><span class="booking-info-value"><?= $booking['accepted'] ? 'Accepted by our team' : 'Awaiting staff acceptance' ?></span></div>
                    </div>

                    <?= booking_photos_html($booking, 'Your Uploaded Shoe Photos') ?>

                    

                    <h3 style="color:var(--primary-800);margin-bottom:20px;font-size:1.2rem;margin-top:24px;">Repair Progress Timeline</h3>
                    <?php if (empty($updates)): ?>
                        <p style="color:var(--neutral-400);">No updates posted yet. Check back soon.</p>
                    <?php else: ?>
                        <div class="timeline">
                            <?php foreach ($updates as $i => $u): ?>
                                <div class="timeline-item <?= $i === count($updates) - 1 ? 'current' : 'active' ?>">
                                    <div class="timeline-dot">
                                        <?php if ($i === count($updates) - 1): ?>
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                        <?php else: ?>
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                                        <?php endif; ?>
                                    </div>
                                    <div class="timeline-status"><?= e($u['status']) ?></div>
                                    <div class="timeline-date"><?= format_datetime($u['created_at']) ?></div>
                                    <div class="timeline-note"><?= e($u['note']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
