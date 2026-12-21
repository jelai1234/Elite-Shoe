<?php
$bookings = fetch_all("SELECT * FROM shoe_bookings ORDER BY created_at DESC");
$payments = fetch_all("SELECT amount, status, created_at FROM payments");
$today = date('Y-m-d');
$totalBookings = count($bookings);
$pendingAcceptance = count(array_filter($bookings, fn($b) => !$b['accepted']));
$inProgress = count(array_filter($bookings, fn($b) => $b['accepted'] && !in_array($b['status'], ['Ready for pickup', 'Completed'])));
$readyForPickup = count(array_filter($bookings, fn($b) => $b['status'] === 'Ready for pickup'));
$paidPayments = array_filter($payments, fn($p) => $p['status'] === 'paid');
$totalEarnings = array_sum(array_map(fn($p) => (float)$p['amount'], $paidPayments));
$todayEarnings = array_sum(array_map(fn($p) => (float)$p['amount'], array_filter($paidPayments, fn($p) => substr($p['created_at'],0,10) === $today)));
$recent = array_slice($bookings, 0, 5);
$cards = [
    ['label'=>'Total Bookings','value'=>$totalBookings,'color'=>'primary'],
    ['label'=>'Pending Acceptance','value'=>$pendingAcceptance,'color'=>'warning'],
    ['label'=>'In Progress','value'=>$inProgress,'color'=>'primary'],
    ['label'=>'Ready for Pickup','value'=>$readyForPickup,'color'=>'accent'],
    ['label'=>"Today's Earnings",'value'=>format_peso($todayEarnings),'color'=>'success'],
    ['label'=>'Total Earnings','value'=>format_peso($totalEarnings),'color'=>'success'],
];
?>
<div class="dash-stats-grid">
    <?php foreach ($cards as $c): ?>
        <div class="dash-stat-card"><div class="dash-stat-icon <?= $c['color'] ?>"></div><div><div class="dash-stat-value"><?= e($c['value']) ?></div><div class="dash-stat-label"><?= e($c['label']) ?></div></div></div>
    <?php endforeach; ?>
</div>
<div class="dash-card">
    <div class="dash-card-header"><h2>Recent Bookings</h2></div>
    <?php if (empty($recent)): ?><div class="admin-empty"><p>No bookings yet.</p></div><?php else: ?>
    <div class="dash-table-wrap"><table class="admin-table">
        <thead><tr><th>Tracking ID</th><th>Customer</th><th>Service</th><th>Status</th><th>Accepted</th><th>Date</th></tr></thead>
        <tbody><?php foreach ($recent as $b): ?>
            <tr><td class="code-cell"><?= e($b['tracking_code']) ?></td><td><?= e($b['customer_name']) ?></td><td><?= e(booking_services_label($b)) ?></td>
            <td><span class="status-badge <?= status_class($b['status']) ?>"><?= e($b['status']) ?></span></td>
            <td><?= $b['accepted'] ? 'Yes' : 'No' ?></td>
            <td style="font-size:0.85rem;color:var(--neutral-500);"><?= format_date($b['created_at']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</div>
