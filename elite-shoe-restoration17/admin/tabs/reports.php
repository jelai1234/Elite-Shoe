<?php
$bookings = fetch_all("SELECT * FROM shoe_bookings");
$payments = fetch_all("SELECT p.*, b.tracking_code, b.customer_name, b.service_type FROM payments p JOIN shoe_bookings b ON p.booking_id=b.id ORDER BY p.created_at DESC");
$monthFilter = $_GET['month'] ?? '';
$paidPayments = array_filter($payments, fn($p) => $p['status']==='paid');
$filteredPayments = $monthFilter ? array_filter($paidPayments, fn($p) => substr($p['created_at'],0,7)===$monthFilter) : $paidPayments;
$monthlySales = array_sum(array_map(fn($p) => (float)$p['amount'], $filteredPayments));
$serviceCounts = []; foreach ($bookings as $b) $serviceCounts[$b['service_type']] = ($serviceCounts[$b['service_type']] ?? 0) + 1; arsort($serviceCounts);
$mostRequested = !empty($serviceCounts) ? array_key_first($serviceCounts) : null; $mostRequestedCount = $mostRequested ? $serviceCounts[$mostRequested] : 0;
$completedBookings = array_filter($bookings, fn($b) => $b['status']==='Completed');
$totalShoesRestored = array_sum(array_map(fn($b) => (int)($b['num_pairs'] ?? 1), $completedBookings));
$monthlyData = []; foreach ($paidPayments as $p) { $m=substr($p['created_at'],0,7); if ($m) { $monthlyData[$m] = $monthlyData[$m] ?? ['sales'=>0,'count'=>0]; $monthlyData[$m]['sales'] += (float)$p['amount']; $monthlyData[$m]['count']++; } } krsort($monthlyData); $sortedMonths = array_slice($monthlyData, 0, 12, true);
// --- Materials report (pantry) ---
$matParams = []; $matTypes = ''; $periodSql = '';
if ($monthFilter) { $periodSql = " AND DATE_FORMAT(l.created_at, '%Y-%m') = ?"; $matParams = [$monthFilter]; $matTypes = 's'; }
$materialReport = fetch_all("SELECT m.*,
    COALESCE(SUM(CASE WHEN l.change_type='purchase' $periodSql THEN l.quantity END),0) AS bought,
    COALESCE(SUM(CASE WHEN l.change_type='usage' $periodSql THEN l.quantity WHEN l.change_type='return' $periodSql THEN -l.quantity END),0) AS used
    FROM materials m LEFT JOIN material_stock_log l ON l.material_id = m.id GROUP BY m.id ORDER BY m.name ASC",
    $matTypes ? str_repeat($matTypes, 3) : '', $matParams ? array_merge($matParams, $matParams, $matParams) : []);
$usageLog = fetch_all("SELECT l.*, m.name, m.unit, m.cost_per_unit, b.tracking_code, b.service_type FROM material_stock_log l JOIN materials m ON m.id = l.material_id
    LEFT JOIN shoe_bookings b ON b.id = l.booking_id WHERE l.change_type = 'usage'" . ($monthFilter ? " AND DATE_FORMAT(l.created_at, '%Y-%m') = ?" : "") . " ORDER BY l.id DESC LIMIT 50",
    $monthFilter ? 's' : '', $monthFilter ? [$monthFilter] : []);
function fmtMonth($m) { $parts = explode('-', $m); return date('F Y', mktime(0,0,0,(int)$parts[1],1,(int)$parts[0])); }
?>
<div class="dash-stats-grid">
    <div class="dash-stat-card"><div class="dash-stat-icon success"></div><div><div class="dash-stat-value"><?= format_peso($monthlySales) ?></div><div class="dash-stat-label"><?= $monthFilter ? fmtMonth($monthFilter).' Sales' : 'Total Paid Sales' ?></div></div></div>
    <div class="dash-stat-card"><div class="dash-stat-icon primary"></div><div><div class="dash-stat-value"><?= $totalShoesRestored ?></div><div class="dash-stat-label">Total Shoes Restored</div></div></div>
    <div class="dash-stat-card"><div class="dash-stat-icon accent"></div><div><div class="dash-stat-value" style="font-size:1rem;"><?= e($mostRequested ?? '—') ?></div><div class="dash-stat-label">Most Requested<?= $mostRequested ? " ({$mostRequestedCount})" : '' ?></div></div></div>
</div>
<div class="admin-filters" style="margin-top:24px;"><form method="GET" style="display:flex;gap:12px;align-items:center;">
    <input type="hidden" name="tab" value="reports" />
    <input type="month" name="month" value="<?= e($monthFilter) ?>" style="padding:8px 12px;border:1px solid var(--neutral-300);border-radius:var(--radius-sm);font-size:0.88rem;" />
    <?php if ($monthFilter): ?><button type="submit" class="btn btn-ghost btn-sm">Clear</button><?php endif; ?>
</form></div>
<div class="dash-card" style="margin-top:16px;"><div class="dash-card-header"><h2>Monthly Sales Report</h2></div>
<?php if (empty($sortedMonths)): ?><div class="admin-empty"><p>No sales data yet.</p></div><?php else: ?>
<div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Month</th><th>Total Sales</th><th>Payments</th><th>Avg per Payment</th></tr></thead>
<tbody><?php foreach ($sortedMonths as $m => $d): ?><tr><td style="font-weight:600;"><?= fmtMonth($m) ?></td><td style="font-weight:700;color:var(--success-600);"><?= format_peso($d['sales']) ?></td><td><?= $d['count'] ?></td><td><?= format_peso($d['sales']/$d['count']) ?></td></tr><?php endforeach; ?></tbody>
</table></div><?php endif; ?></div>
<div class="dash-card" style="margin-top:24px;"><div class="dash-card-header"><h2>Service Request Summary</h2></div>
<?php if (empty($serviceCounts)): ?><div class="admin-empty"><p>No bookings yet.</p></div><?php else: ?>
<div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Service</th><th>Requests</th><th>Percentage</th></tr></thead>
<tbody><?php foreach ($serviceCounts as $name => $count): ?><tr><td style="font-weight:600;"><?= e($name) ?></td><td><?= $count ?></td><td><?= number_format(($count/count($bookings))*100, 1) ?>%</td></tr><?php endforeach; ?></tbody>
</table></div><?php endif; ?></div>
<div class="dash-card" style="margin-top:24px;"><div class="dash-card-header"><h2>Total Shoes Restored Report</h2></div>
<div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Tracking ID</th><th>Customer</th><th>Service</th><th>Pairs</th><th>Completed Date</th></tr></thead>
<tbody><?php if (empty($completedBookings)): ?><tr><td colspan="5" style="text-align:center;color:var(--neutral-400);">No completed repairs yet.</td></tr><?php else: foreach ($completedBookings as $b): ?>
<tr><td class="code-cell"><?= e($b['tracking_code']) ?></td><td><?= e($b['customer_name']) ?></td><td><?= e($b['service_type']) ?></td><td style="font-weight:600;"><?= e($b['num_pairs'] ?? 1) ?></td><td style="font-size:0.85rem;color:var(--neutral-500);"><?= format_date($b['created_at']) ?></td></tr>
<?php endforeach; endif; ?></tbody></table></div></div>

<div class="dash-card" style="margin-top:24px;"><div class="dash-card-header"><h2>Materials Pantry Report<?= $monthFilter ? ' &mdash; ' . fmtMonth($monthFilter) : '' ?></h2></div>
<?php if (empty($materialReport)): ?><div class="admin-empty"><p>No materials added yet.</p></div><?php else: ?>
<div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Material</th><th>Bought</th><th>Used</th><th>Left Now</th><th>Cost of Used</th><th>Status</th></tr></thead><tbody>
<?php $totalUsedCost = 0; foreach ($materialReport as $m): $left = (float)$m['stock_qty']; $low = (float)$m['low_stock_level']; $usedCost = (float)$m['used'] * (float)$m['cost_per_unit']; $totalUsedCost += $usedCost;
    $st = $left <= 0 ? ['Out of stock', '#b91c1c'] : ($low > 0 && $left <= $low ? ['Low', '#b45309'] : ['OK', 'var(--success-600)']); ?>
<tr><td style="font-weight:600;"><?= e($m['name']) ?></td><td><?= e(fmt_qty($m['bought'])) ?> <?= e($m['unit']) ?></td><td><?= e(fmt_qty($m['used'])) ?> <?= e($m['unit']) ?></td>
<td style="font-weight:700;"><?= e(fmt_qty($left)) ?> <?= e($m['unit']) ?></td><td><?= format_peso($usedCost) ?></td><td style="color:<?= $st[1] ?>;font-weight:600;"><?= $st[0] ?></td></tr>
<?php endforeach; ?>
<tr><td colspan="4" style="text-align:right;font-weight:700;">Total cost of materials used</td><td style="font-weight:700;"><?= format_peso($totalUsedCost) ?></td><td></td></tr>
</tbody></table></div>
<p style="padding:10px 16px;font-size:0.8rem;color:var(--neutral-500);"><?= $monthFilter ? 'Bought and Used are for the selected month; Left Now is the current stock.' : 'Bought and Used are all-time totals; Left Now is the current stock.' ?></p>
<?php endif; ?></div>
<div class="dash-card" style="margin-top:24px;"><div class="dash-card-header"><h2>Materials Used per Repair</h2></div>
<div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>Tracking ID</th><th>Service</th><th>Material</th><th>Quantity Used</th></tr></thead><tbody>
<?php if (empty($usageLog)): ?><tr><td colspan="5" style="text-align:center;color:var(--neutral-400);">No materials used yet. Usage is recorded when a repair is marked Completed.</td></tr>
<?php else: foreach ($usageLog as $u): ?><tr><td style="font-size:0.85rem;color:var(--neutral-500);"><?= e(format_date($u['created_at'])) ?></td><td class="code-cell"><?= e($u['tracking_code'] ?? '—') ?></td><td><?= e($u['service_type'] ?? '—') ?></td><td style="font-weight:600;"><?= e($u['name']) ?></td><td><?= e(fmt_qty($u['quantity'])) ?> <?= e($u['unit']) ?></td></tr>
<?php endforeach; endif; ?></tbody></table></div></div>
