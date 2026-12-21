<?php
require_admin();
$payments = fetch_all("SELECT p.*, b.tracking_code, b.customer_name, b.service_type FROM payments p JOIN shoe_bookings b ON p.booking_id=b.id ORDER BY p.created_at DESC");
$paid = array_filter($payments, fn($p) => $p['status']==='paid');
$pending = array_filter($payments, fn($p) => $p['status']==='pending');
$refunded = array_filter($payments, fn($p) => $p['status']==='refunded');
$totalPaid = array_sum(array_map(fn($p) => (float)$p['amount'], $paid));
$totalPending = array_sum(array_map(fn($p) => (float)$p['amount'], $pending));
$totalRefunded = array_sum(array_map(fn($p) => (float)$p['amount'], $refunded));
$netEarnings = $totalPaid - $totalRefunded;
$monthly = [];
foreach ($paid as $p) { $m = substr($p['created_at'],0,7); $monthly[$m] = ($monthly[$m] ?? 0) + (float)$p['amount']; }
krsort($monthly);
function fmtMonth($m) { $parts = explode('-', $m); return date('F Y', mktime(0,0,0,(int)$parts[1],1,(int)$parts[0])); }
?>
<div class="dash-stats-grid">
    <div class="dash-stat-card"><div class="dash-stat-icon success"></div><div><div class="dash-stat-value"><?= format_peso($totalPaid) ?></div><div class="dash-stat-label">Total Paid</div></div></div>
    <div class="dash-stat-card"><div class="dash-stat-icon warning"></div><div><div class="dash-stat-value"><?= format_peso($totalPending) ?></div><div class="dash-stat-label">Pending</div></div></div>
    <div class="dash-stat-card"><div class="dash-stat-icon primary"></div><div><div class="dash-stat-value"><?= format_peso($netEarnings) ?></div><div class="dash-stat-label">Net Earnings</div></div></div>
    <div class="dash-stat-card"><div class="dash-stat-icon accent"></div><div><div class="dash-stat-value"><?= format_peso($totalRefunded) ?></div><div class="dash-stat-label">Refunded</div></div></div>
</div>
<div class="dash-card" style="margin-top:24px;">
    <div class="dash-card-header"><h2>Monthly Earnings</h2></div>
    <?php if (empty($monthly)): ?><div class="admin-empty"><p>No earnings data yet.</p></div><?php else: ?>
    <div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Month</th><th>Earnings</th></tr></thead>
        <tbody><?php foreach ($monthly as $m => $amt): ?>
            <tr><td style="font-weight:600;"><?= fmtMonth($m) ?></td><td style="font-weight:700;color:var(--success-600);"><?= format_peso($amt) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</div>
<div class="dash-card" style="margin-top:24px;">
    <div class="dash-card-header"><h2>All Payment Records</h2></div>
    <?php if (empty($payments)): ?><div class="admin-empty"><p>No payments recorded yet.</p></div><?php else: ?>
    <div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Tracking ID</th><th>Customer</th><th>Service</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr></thead>
        <tbody><?php foreach ($payments as $p): ?>
            <tr>
                <td class="code-cell"><?= e($p['tracking_code']) ?></td>
                <td><?= e($p['customer_name']) ?></td>
                <td><?= e($p['service_type']) ?></td>
                <td style="font-weight:600;"><?= format_peso($p['amount']) ?></td>
                <td style="text-transform:uppercase;"><?= e($p['method']) ?></td>
                <td><span class="status-badge <?= $p['status']==='paid'?'done':($p['status']==='pending'?'progress':'received') ?>"><?= e($p['status']) ?></span></td>
                <td style="font-size:0.85rem;color:var(--neutral-500);"><?= format_date($p['created_at']) ?></td>
            </tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</div>
