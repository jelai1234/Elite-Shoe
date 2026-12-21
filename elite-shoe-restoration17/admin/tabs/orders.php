<?php
$bookings = fetch_all("SELECT * FROM shoe_bookings WHERE accepted=1 ORDER BY queue_position ASC");
$filter = $_GET['filter'] ?? 'all'; $detailId = (int)($_GET['detail'] ?? 0);
$filtered = $filter === 'all' ? $bookings : array_filter($bookings, fn($b) => $b['delivery_type'] === $filter);
$counts = ['dropoff'=>0, 'walkin'=>0, 'courier'=>0];
foreach ($bookings as $b) $counts[$b['delivery_type']] = ($counts[$b['delivery_type']] ?? 0) + 1;
$detail = $detailId ? fetch_one("SELECT * FROM shoe_bookings WHERE id=?", 'i', [$detailId]) : null;
$deliveries = delivery_types();
?>
<div class="admin-filters"><form method="GET"><input type="hidden" name="tab" value="orders" />
    <select name="filter" style="padding:10px 14px;border:1px solid var(--neutral-300);border-radius:var(--radius-sm);" onchange="this.form.submit()">
        <option value="all">All order types</option><option value="dropoff" <?= $filter==='dropoff'?'selected':'' ?>>Drop-off</option><option value="walkin" <?= $filter==='walkin'?'selected':'' ?>>Walk-in</option><option value="courier" <?= $filter==='courier'?'selected':'' ?>>Courier</option>
    </select>
</form></div>
<div class="dash-stats-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr));">
    <div class="dash-stat-card"><div class="dash-stat-icon primary"></div><div><div class="dash-stat-value"><?= $counts['dropoff'] ?></div><div class="dash-stat-label">Drop-offs</div></div></div>
    <div class="dash-stat-card"><div class="dash-stat-icon accent"></div><div><div class="dash-stat-value"><?= $counts['walkin'] ?></div><div class="dash-stat-label">Walk-ins</div></div></div>
    <div class="dash-stat-card"><div class="dash-stat-icon warning"></div><div><div class="dash-stat-value"><?= $counts['courier'] ?></div><div class="dash-stat-label">Couriers</div></div></div>
</div>
<div class="dash-card" style="margin-top:24px;"><?php if (empty($filtered)): ?><div class="admin-empty"><p>No orders yet.</p></div><?php else: ?>
    <div class="dash-table-wrap"><table class="admin-table">
        <thead><tr><th>Queue</th><th>Tracking ID</th><th>Customer</th><th>Type</th><th>Total</th><th>Status</th><th>Payment</th><th></th></tr></thead>
        <tbody><?php foreach ($filtered as $b): ?>
            <tr><td style="font-weight:700;color:var(--primary-600);">#<?= e($b['queue_position'] ?? '—') ?></td><td class="code-cell"><?= e($b['tracking_code']) ?></td><td><?= e($b['customer_name']) ?></td><td><?= e($deliveries[$b['delivery_type']] ?? $b['delivery_type']) ?></td><td><?php if ((float)($b['discount_amount'] ?? 0) > 0): ?><div style="text-decoration:line-through;color:var(--neutral-400);font-size:0.82rem;"><?= format_peso((float)$b['total_cost'] + (float)$b['discount_amount']) ?></div><?php endif; ?><div style="font-weight:600;"><?= format_peso($b['total_cost']) ?></div><?php if ((float)($b['discount_amount'] ?? 0) > 0): ?><div style="font-size:0.78rem;color:var(--success-600);">-<?= format_peso($b['discount_amount']) ?><?= $b['promo_code'] ? ' (' . e($b['promo_code']) . ')' : '' ?></div><?php endif; ?></td><td><span class="status-badge <?= status_class($b['status']) ?>"><?= e($b['status']) ?></span></td><td style="text-transform:capitalize;"><?= e($b['payment_status']) ?></td><td><a href="?tab=orders&detail=<?= $b['id'] ?>" class="btn btn-secondary btn-sm">View</a></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
<?php endif; ?></div>
<?php if ($detail): ?>
<div class="modal-overlay" style="display:flex;" onclick="window.location.href='?tab=orders'"><div class="modal" onclick="event.stopPropagation()">
    <div class="modal-header"><h2>Order: <?= e($detail['tracking_code']) ?></h2><a href="?tab=orders" class="modal-close">x</a></div>
    <div class="modal-body"><div class="booking-info">
        <div class="booking-info-row"><span class="booking-info-label">Customer</span><span class="booking-info-value"><?= e($detail['customer_name']) ?></span></div>
        <div class="booking-info-row"><span class="booking-info-label">Phone</span><span class="booking-info-value"><?= e($detail['customer_phone']) ?></span></div>
        <div class="booking-info-row"><span class="booking-info-label">Order Type</span><span class="booking-info-value"><?= e($deliveries[$detail['delivery_type']] ?? $detail['delivery_type']) ?></span></div>
        <div class="booking-info-row"><span class="booking-info-label">Address</span><span class="booking-info-value"><?= e($detail['address'] ?? '—') ?></span></div>
        <div class="booking-info-row"><span class="booking-info-label">Service</span><span class="booking-info-value"><?= e(booking_services_label($detail)) ?></span></div>
        <div class="booking-info-row"><span class="booking-info-label">Shoe</span><span class="booking-info-value"><?= e($detail['shoe_description']) ?></span></div>
        <div class="booking-info-row"><span class="booking-info-label">Status</span><span class="booking-info-value"><?= e($detail['status']) ?></span></div>
        <div class="booking-info-row"><span class="booking-info-label">Payment Status</span><span class="booking-info-value" style="text-transform:capitalize;"><?= e($detail['payment_status']) ?></span></div>
        <?= price_breakdown_html($detail) ?>
        <div class="booking-info-row"><span class="booking-info-label">Queue Position</span><span class="booking-info-value">#<?= e($detail['queue_position'] ?? '—') ?></span></div>
        <div class="booking-info-row"><span class="booking-info-label">Booked</span><span class="booking-info-value"><?= format_date($detail['appointment_date'],'F j, Y') ?> at <?= e($detail['appointment_time']) ?></span></div>
    </div><?= booking_photos_html($detail) ?></div>
</div></div>
<?php endif; ?>
