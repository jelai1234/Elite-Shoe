<?php
$user = current_user(); $methods = payment_methods();
$payMsg = $_SESSION['pay_msg'] ?? null; unset($_SESSION['pay_msg']);
function mail_receipt_msg($pid) {
    $err = null;
    $b = fetch_one("SELECT b.customer_email FROM payments p JOIN shoe_bookings b ON b.id = p.booking_id WHERE p.id = ?", 'i', [$pid]);
    return send_receipt_email($pid, $err) ? 'Receipt emailed to ' . ($b['customer_email'] ?? 'customer') . '.' : 'The receipt email could not be sent: ' . $err;
}
if ($_GET['email_receipt'] ?? 0) {
    $_SESSION['pay_msg'] = mail_receipt_msg((int)$_GET['email_receipt']);
    header('Location: ?tab=payments'); exit;
}
// Verify (mark as paid) or reject a pending payment
if ($_GET['verify'] ?? 0) {
    $pid = (int)$_GET['verify'];
    $pay = fetch_one("SELECT booking_id FROM payments WHERE id = ? AND status = 'pending'", 'i', [$pid]);
    if ($pay) {
        execute_query("UPDATE payments SET status='paid' WHERE id=?", 'i', [$pid]);
        $booking = fetch_one("SELECT total_cost FROM shoe_bookings WHERE id=?", 'i', [$pay['booking_id']]);
        $allPays = fetch_all("SELECT amount FROM payments WHERE booking_id=? AND status='paid'", 'i', [$pay['booking_id']]);
        $totalPaid = array_sum(array_map(fn($p) => (float)$p['amount'], $allPays));
        $totalCost = (float)($booking['total_cost'] ?? 0);
        $payStatus = $totalPaid >= $totalCost ? 'paid' : 'partial';
        execute_query("UPDATE shoe_bookings SET payment_status=? WHERE id=?", 'si', [$payStatus, $pay['booking_id']]);
        $_SESSION['pay_msg'] = 'Payment verified. You can now print the receipt or email a soft copy to the customer.';
    }
    header('Location: ?tab=payments'); exit;
}
if ($_POST && isset($_POST['add_payment'])) {
    $bid = (int)$_POST['booking_id']; $amount = (float)$_POST['amount']; $method = $_POST['method'] ?? 'cash'; $status = $_POST['status'] ?? 'paid';
    if ($bid && $amount) {
        $newPid = insert_query("INSERT INTO payments (booking_id, amount, method, status, recorded_by) VALUES (?, ?, ?, ?, ?)", 'idssi', [$bid, $amount, $method, $status, $user['id']]);
        $booking = fetch_one("SELECT total_cost FROM shoe_bookings WHERE id=?", 'i', [$bid]);
        $allPays = fetch_all("SELECT amount FROM payments WHERE booking_id=? AND status='paid'", 'i', [$bid]);
        $totalPaid = array_sum(array_map(fn($p) => (float)$p['amount'], $allPays));
        $totalCost = (float)($booking['total_cost'] ?? $amount);
        $payStatus = $totalPaid >= $totalCost ? 'paid' : 'partial';
        execute_query("UPDATE shoe_bookings SET payment_status=? WHERE id=?", 'si', [$payStatus, $bid]);
        if ($newPid && $status === 'paid') $_SESSION['pay_msg'] = 'Payment recorded. You can now print the receipt or email a soft copy to the customer.';
    }
    header('Location: ?tab=payments'); exit;
}
$search = trim($_GET['search'] ?? ''); $statusFilter = $_GET['status'] ?? 'all';
$payments = fetch_all("SELECT p.*, b.tracking_code, b.customer_email, b.customer_name, b.total_cost, b.discount_amount, b.promo_code FROM payments p JOIN shoe_bookings b ON p.booking_id=b.id ORDER BY p.created_at DESC");
$bookings = fetch_all("SELECT id, tracking_code, customer_name, payment_status, total_cost, discount_amount, promo_code FROM shoe_bookings ORDER BY created_at DESC");
$balanceByBooking = [];
foreach (fetch_all("SELECT booking_id, COALESCE(SUM(amount),0) as paid FROM payments WHERE status='paid' GROUP BY booking_id") as $pr) $balanceByBooking[$pr['booking_id']] = (float)$pr['paid'];
$filtered = array_filter($payments, function($p) use ($search, $statusFilter) {
    if ($search) { $s=strtolower($search); if(strpos(strtolower($p['tracking_code']),$s)===false && strpos(strtolower($p['customer_name']),$s)===false) return false; }
    if ($statusFilter!=='all' && $p['status']!==$statusFilter) return false; return true;
});
$totalPaid = array_sum(array_map(fn($p) => (float)$p['amount'], array_filter($payments, fn($p) => $p['status']==='paid')));
$totalPending = array_sum(array_map(fn($p) => (float)$p['amount'], array_filter($payments, fn($p) => $p['status']==='pending')));
?>
<?php if ($payMsg): ?><div style="margin-bottom:16px;padding:12px 16px;border-radius:var(--radius-md);background:var(--neutral-100);font-size:0.9rem;"><?= e($payMsg) ?></div><?php endif; ?>
<div class="dash-stats-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr));margin-bottom:24px;">
    <div class="dash-stat-card"><div class="dash-stat-icon success"></div><div><div class="dash-stat-value"><?= format_peso($totalPaid) ?></div><div class="dash-stat-label">Total Paid</div></div></div>
    <div class="dash-stat-card"><div class="dash-stat-icon warning"></div><div><div class="dash-stat-value"><?= format_peso($totalPending) ?></div><div class="dash-stat-label">Pending</div></div></div>
</div>
<div class="admin-filters">
    <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;flex:1;">
        <input type="hidden" name="tab" value="payments" />
        <input type="text" name="search" value="<?= e($search) ?>" placeholder="Search by tracking ID or customer..." style="flex:1;min-width:200px;padding:10px 14px;border:1px solid var(--neutral-300);border-radius:var(--radius-sm);" />
        <select name="status" style="padding:10px 14px;border:1px solid var(--neutral-300);border-radius:var(--radius-sm);"><option value="all">All statuses</option><option value="paid" <?= $statusFilter==='paid'?'selected':'' ?>>Paid</option><option value="pending" <?= $statusFilter==='pending'?'selected':'' ?>>Pending</option><option value="refunded" <?= $statusFilter==='refunded'?'selected':'' ?>>Refunded</option></select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    </form>
    <button class="btn btn-primary" onclick="document.getElementById('addPaymentModal').style.display='flex'">+ Record Payment</button>
</div>
<div class="dash-card"><?php if (empty($filtered)): ?><div class="admin-empty"><p>No payment records yet.</p></div><?php else: ?>
    <div class="dash-table-wrap"><table class="admin-table">
        <thead><tr><th>Tracking ID</th><th>Customer</th><th>Price Breakdown</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th><th></th></tr></thead>
        <tbody><?php foreach ($filtered as $p): $bTotal = (float)$p['total_cost']; $bDisc = (float)($p['discount_amount'] ?? 0); $bOrig = $bTotal + $bDisc; $bPaid = $balanceByBooking[$p['booking_id']] ?? 0; $bBalance = max(0, $bTotal - $bPaid); ?>
            <tr><td class="code-cell"><?= e($p['tracking_code']) ?></td><td><?= e($p['customer_name']) ?></td><td><?php if ($bDisc > 0): ?><div style="text-decoration:line-through;color:var(--neutral-400);font-size:0.82rem;"><?= format_peso($bOrig) ?></div><div style="font-size:0.78rem;color:var(--success-600);">-<?= format_peso($bDisc) ?><?= $p['promo_code'] ? ' (' . e($p['promo_code']) . ')' : '' ?></div><?php else: ?><div style="font-size:0.85rem;color:var(--neutral-400);">No discount</div><?php endif; ?><div style="font-weight:700;"><?= format_peso($bTotal) ?></div><div style="font-size:0.78rem;color:var(--accent-700);margin-top:2px;">Balance: <?= format_peso($bBalance) ?></div></td><td style="font-weight:600;"><?= format_peso($p['amount']) ?></td><td style="text-transform:uppercase;"><?= e($p['method']) ?></td><td><span class="status-badge <?= $p['status']==='paid'?'done':($p['status']==='pending'?'progress':'received') ?>"><?= e($p['status']) ?></span></td><td style="font-size:0.85rem;color:var(--neutral-500);"><?= format_date($p['created_at']) ?></td><td><?php if ($p['status']==='pending'): ?><a href="?tab=payments&verify=<?= $p['id'] ?>" class="btn btn-primary btn-sm">Verify</a><?php elseif ($p['status']==='paid'): ?><div style="display:flex;gap:6px;flex-wrap:wrap;"><a href="../receipt.php?p=<?= (int)$p['id'] ?>&code=<?= e($p['tracking_code']) ?>" target="_blank" class="btn btn-secondary btn-sm">Receipt / Print</a><a href="?tab=payments&email_receipt=<?= (int)$p['id'] ?>" class="btn btn-secondary btn-sm" onclick="return confirm('Email this receipt to <?= e($p['customer_email']) ?>?')">Email soft copy</a></div><?php endif; ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
<?php endif; ?></div>
<div id="addPaymentModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'"><div class="modal" onclick="event.stopPropagation()">
    <div class="modal-header"><h2>Record Payment</h2><button class="modal-close" onclick="document.getElementById('addPaymentModal').style.display='none'">x</button></div>
    <form method="POST" action="?tab=payments"><div class="modal-body">
        <div class="form-group"><label class="form-label">Booking</label><select class="form-select" name="booking_id" onchange="updatePayAmountHint()"><option value="">Select a booking...</option><?php foreach ($bookings as $b): $bTotal = (float)$b['total_cost']; $bDisc = (float)($b['discount_amount'] ?? 0); $bPaid = $balanceByBooking[$b['id']] ?? 0; $bBalance = max(0, $bTotal - $bPaid); ?><option value="<?= $b['id'] ?>" data-total="<?= $bTotal ?>" data-balance="<?= $bBalance ?>"><?= e($b['tracking_code']) ?> - <?= e($b['customer_name']) ?> (<?= e($b['payment_status']) ?><?= $bDisc > 0 ? ' — Orig ' . format_peso($bTotal + $bDisc) . ', Discount -' . format_peso($bDisc) : '' ?>, Total <?= format_peso($bTotal) ?>, Balance <?= format_peso($bBalance) ?>)</option><?php endforeach; ?></select></div>
        <div class="form-group"><label class="form-label">Amount (PHP)</label><input class="form-input" type="number" step="0.01" name="amount" id="payAmount" placeholder="0.00" /><div id="payAmountHint" style="font-size:0.82rem;color:var(--neutral-500);margin-top:4px;"></div></div>
        <div class="form-row"><div class="form-group"><label class="form-label">Method</label><select class="form-select" name="method"><?php foreach ($methods as $v => $l): ?><option value="<?= $v ?>"><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label class="form-label">Status</label><select class="form-select" name="status"><option value="paid">Paid</option><option value="pending">Pending</option></select></div></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-ghost" onclick="document.getElementById('addPaymentModal').style.display='none'">Cancel</button><button type="submit" name="add_payment" value="1" class="btn btn-primary">Record Payment</button></div></form>
</div></div>
<script>
function updatePayAmountHint() {
    var sel = document.querySelector('#addPaymentModal select[name="booking_id"]');
    var hint = document.getElementById('payAmountHint');
    var amount = document.getElementById('payAmount');
    if (!sel || !hint) return;
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) { hint.textContent = ''; return; }
    var balance = parseFloat(opt.dataset.balance) || 0;
    hint.textContent = balance > 0 ? 'Remaining balance: \u20b1' + balance.toFixed(2) : 'Fully paid';
    if (balance > 0 && amount && !amount.value) amount.value = balance.toFixed(2);
}
</script>
