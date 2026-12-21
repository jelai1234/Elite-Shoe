<?php
$user = current_user();
$flow = status_flow();
if (isset($_GET['accept'])) {
    $bid = (int)$_GET['accept'];
    $maxPos = fetch_one("SELECT MAX(queue_position) as mp FROM shoe_bookings WHERE queue_position IS NOT NULL");
    $nextPos = ($maxPos['mp'] ?? 0) + 1;
    execute_query("UPDATE shoe_bookings SET accepted=1, accepted_by=?, accepted_at=NOW(), queue_position=? WHERE id=?", 'iii', [$user['id'], $nextPos, $bid]);
    insert_query("INSERT INTO shoe_repair_updates (booking_id, status, note) VALUES (?, 'Request received', ?)", 'is', [$bid, "Booking accepted by {$user['full_name']}. Your repair is now in our queue."]);
    header('Location: ?tab=bookings'); exit;
}
if ($_POST && isset($_POST['add_update'])) {
    $bid = (int)$_POST['booking_id']; $newStatus = trim($_POST['new_status'] ?? ''); $newNote = trim($_POST['new_note'] ?? '');
    if ($bid && $newStatus) { $noteText = $newNote ?: "Status updated to: $newStatus"; insert_query("INSERT INTO shoe_repair_updates (booking_id, status, note) VALUES (?, ?, ?)", 'iss', [$bid, $newStatus, $noteText]); execute_query("UPDATE shoe_bookings SET status=? WHERE id=?", 'si', [$newStatus, $bid]); sync_booking_materials($bid, $newStatus, $user['id'] ?? null); }
    header('Location: ?tab=bookings'); exit;
}
$search = trim($_GET['search'] ?? ''); $statusFilter = $_GET['status'] ?? 'all'; $acceptFilter = $_GET['accept'] ?? 'all';
$detailId = (int)($_GET['detail'] ?? 0);
$bookings = fetch_all("SELECT * FROM shoe_bookings ORDER BY created_at DESC");
$filtered = array_filter($bookings, function($b) use ($search, $statusFilter, $acceptFilter) {
    if ($search) { $s=strtolower($search); if(strpos(strtolower($b['tracking_code']),$s)===false && strpos(strtolower($b['customer_name']),$s)===false && strpos(strtolower($b['customer_email']),$s)===false) return false; }
    if ($statusFilter!=='all' && $b['status']!==$statusFilter) return false;
    if ($acceptFilter==='pending' && $b['accepted']) return false;
    if ($acceptFilter==='accepted' && !$b['accepted']) return false;
    return true;
});
if (!empty($_GET['resend']) && $detailId) {
    $rb = fetch_one("SELECT * FROM shoe_bookings WHERE id=?", 'i', [$detailId]);
    if ($rb) {
        $rb['service_lines'] = [['name' => $rb['service_type'], 'pairs' => $rb['num_pairs'], 'subtotal' => null]];
        $err = null;
        $_SESSION['booking_msg'] = send_booking_email($rb['customer_email'], $rb['tracking_code'], $rb, $err) ? 'Email sent to ' . $rb['customer_email'] : 'Could not send: ' . $err;
    }
    header('Location: ?tab=bookings&detail=' . $detailId); exit;
}
$detail = $detailId ? fetch_one("SELECT * FROM shoe_bookings WHERE id=?", 'i', [$detailId]) : null;
$updates = $detail ? fetch_all("SELECT * FROM shoe_repair_updates WHERE booking_id=? ORDER BY created_at ASC", 'i', [$detailId]) : [];
?>
<div class="admin-filters">
    <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;flex:1;">
        <input type="hidden" name="tab" value="bookings" />
        <input type="text" name="search" value="<?= e($search) ?>" placeholder="Search by tracking ID, name, or email..." style="flex:1;min-width:200px;padding:10px 14px;border:1px solid var(--neutral-300);border-radius:var(--radius-sm);" />
        <select name="accept" style="padding:10px 14px;border:1px solid var(--neutral-300);border-radius:var(--radius-sm);"><option value="all">All acceptance</option><option value="pending" <?= $acceptFilter==='pending'?'selected':'' ?>>Pending</option><option value="accepted" <?= $acceptFilter==='accepted'?'selected':'' ?>>Accepted</option></select>
        <select name="status" style="padding:10px 14px;border:1px solid var(--neutral-300);border-radius:var(--radius-sm);"><option value="all">All statuses</option><?php foreach ($flow as $s): ?><option value="<?= e($s) ?>" <?= $statusFilter===$s?'selected':'' ?>><?= e($s) ?></option><?php endforeach; ?></select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    </form>
</div>
<div class="dash-card">
    <?php if (empty($filtered)): ?><div class="admin-empty"><p>No bookings found.</p></div><?php else: ?>
    <div class="dash-table-wrap"><table class="admin-table">
        <thead><tr><th>Tracking ID</th><th>Customer</th><th>Service</th><th>Appointment</th><th>Total</th><th>Status</th><th>Accepted</th><th>Queue</th><th></th></tr></thead>
        <tbody><?php foreach ($filtered as $b): ?>
            <tr><td class="code-cell"><?= e($b['tracking_code']) ?></td><td><div style="font-weight:600;"><?= e($b['customer_name']) ?></div><?php $thumbs = booking_photo_urls($b); if ($thumbs): ?><a href="?tab=bookings&detail=<?= $b['id'] ?>" title="View uploaded photos"><img src="<?= e($thumbs[0]) ?>" alt="" style="width:38px;height:38px;object-fit:cover;border-radius:6px;margin-top:4px;" /> <small style="color:var(--neutral-500);"><?= count($thumbs) ?> photo(s)</small></a><?php endif; ?><div style="font-size:0.82rem;color:var(--neutral-400);"><?= e($b['customer_email']) ?></div></td>
            <td><?= e(booking_services_label($b)) ?></td><td><div><?= format_date($b['appointment_date']) ?></div><div style="font-size:0.82rem;color:var(--neutral-400);"><?= e($b['appointment_time']) ?></div></td>
            <td><?php if ((float)($b['discount_amount'] ?? 0) > 0): ?><div style="text-decoration:line-through;color:var(--neutral-400);font-size:0.82rem;"><?= format_peso((float)$b['total_cost'] + (float)$b['discount_amount']) ?></div><?php endif; ?><div style="font-weight:600;"><?= format_peso($b['total_cost']) ?></div><?php if ((float)($b['discount_amount'] ?? 0) > 0): ?><div style="font-size:0.78rem;color:var(--success-600);">-<?= format_peso($b['discount_amount']) ?><?= $b['promo_code'] ? ' (' . e($b['promo_code']) . ')' : '' ?></div><?php endif; ?></td>
            <td><span class="status-badge <?= status_class($b['status']) ?>"><?= e($b['status']) ?></span></td>
            <td><?= $b['accepted'] ? 'Yes' : 'No' ?></td><td><?= e($b['queue_position'] ?? '—') ?></td>
            <td><div class="row-actions"><?php if (!$b['accepted']): ?><a href="?tab=bookings&accept=<?= $b['id'] ?>" class="btn btn-primary btn-sm">Accept</a><?php endif; ?><a href="?tab=bookings&detail=<?= $b['id'] ?>" class="btn btn-secondary btn-sm">View</a></div></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</div>
<?php if ($detail): ?>
<div class="modal-overlay" style="display:flex;" onclick="window.location.href='?tab=bookings'"><div class="modal" style="max-width:720px;" onclick="event.stopPropagation()">
    <div class="modal-header"><h2>Booking Details</h2><a href="?tab=bookings" class="modal-close">x</a></div>
    <div class="modal-body">
        <?= booking_photos_html($detail) ?>
        <div class="booking-info">
            <?= booking_detail_rows_html($detail) ?>
            <div class="booking-info-row"><span class="booking-info-label">Current Status</span><span class="booking-info-value"><?= e($detail['status']) ?></span></div>
            <div class="booking-info-row"><span class="booking-info-label">Accepted</span><span class="booking-info-value"><?= $detail['accepted'] ? 'Yes' : 'Not yet' ?></span></div>
        </div>
        <?php $payShot = trim((string)($detail['payment_screenshot_url'] ?? '')); if ($payShot !== ''): $payUrl = local_media_src($payShot); ?>
            <h3 style="color:var(--primary-800);margin:20px 0 12px;font-size:1.1rem;">Payment Screenshot</h3>
            <a href="<?= e($payUrl) ?>" target="_blank" rel="noopener" style="display:inline-block;margin-bottom:12px;"><img src="<?= e($payUrl) ?>" alt="Payment screenshot" loading="lazy" style="max-width:100%;max-height:320px;border-radius:var(--radius-md);border:1px solid var(--neutral-200);" /></a>
        <?php endif; ?>
        <div style="margin:12px 0;"><a class="btn btn-secondary btn-sm" href="?tab=bookings&detail=<?= (int)$detail['id'] ?>&resend=1">Resend booking copy to customer's email</a>
        <?php if (!empty($_SESSION['booking_msg'])): ?><span style="font-size:0.85rem;margin-left:8px;"><?= e($_SESSION['booking_msg']) ?></span><?php unset($_SESSION['booking_msg']); endif; ?></div>
        <?= booking_materials_html($detail) ?>
        <h3 style="color:var(--primary-800);margin:20px 0 12px;font-size:1.1rem;">Progress Timeline</h3>
        <?php if (empty($updates)): ?><p style="color:var(--neutral-400);margin-bottom:20px;">No updates posted yet.</p><?php else: ?>
        <div class="timeline" style="margin-bottom:20px;"><?php foreach ($updates as $i => $u): ?>
            <div class="timeline-item <?= $i===count($updates)-1?'current':'active' ?>"><div class="timeline-dot"></div>
            <div class="timeline-status"><?= e($u['status']) ?></div><div class="timeline-date"><?= format_datetime($u['created_at']) ?></div><div class="timeline-note"><?= e($u['note']) ?></div></div>
        <?php endforeach; ?></div><?php endif; ?>
        <?php if ($detail['accepted']): ?>
        <form method="POST" action="?tab=bookings" style="border-top:1px solid var(--neutral-200);padding-top:20px;">
            <input type="hidden" name="booking_id" value="<?= $detail['id'] ?>" />
            <h3 style="color:var(--primary-800);margin-bottom:12px;font-size:1.05rem;">Post a Progress Update</h3>
            <div class="form-group"><label class="form-label">New Status</label><select class="form-select" name="new_status"><option value="">Select status...</option><?php foreach ($flow as $s): ?><option value="<?= e($s) ?>"><?= e($s) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label class="form-label">Update Note (optional)</label><textarea class="form-textarea" name="new_note" placeholder="Optional - describe what was done..."></textarea></div>
            <button type="submit" name="add_update" value="1" class="btn btn-primary">Post Update</button>
        </form>
        <?php else: ?><a href="?tab=bookings&accept=<?= $detail['id'] ?>" class="btn btn-primary" style="width:100%;text-align:center;">Accept This Booking</a><?php endif; ?>
    </div>
</div></div>
<?php endif; ?>
