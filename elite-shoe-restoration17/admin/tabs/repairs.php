<?php
$flow = status_flow();
if ($_POST && isset($_POST['add_update'])) {
    $bid = (int)$_POST['booking_id']; $newStatus = trim($_POST['new_status'] ?? ''); $newNote = trim($_POST['new_note'] ?? '');
    if ($bid && $newStatus) { $noteText = $newNote ?: "Status updated to: $newStatus"; insert_query("INSERT INTO shoe_repair_updates (booking_id, status, note) VALUES (?, ?, ?)", 'iss', [$bid, $newStatus, $noteText]); execute_query("UPDATE shoe_bookings SET status=? WHERE id=?", 'si', [$newStatus, $bid]); sync_booking_materials($bid, $newStatus, $user['id'] ?? null); }
    header('Location: ?tab=repairs'); exit;
}
$search = trim($_GET['search'] ?? ''); $statusFilter = $_GET['status'] ?? 'all'; $detailId = (int)($_GET['detail'] ?? 0);
$bookings = fetch_all("SELECT * FROM shoe_bookings WHERE accepted=1 ORDER BY queue_position ASC");
$filtered = array_filter($bookings, function($b) use ($search, $statusFilter) {
    if ($search) { $s=strtolower($search); if(strpos(strtolower($b['tracking_code']),$s)===false && strpos(strtolower($b['customer_name']),$s)===false) return false; }
    if ($statusFilter!=='all' && $b['status']!==$statusFilter) return false; return true;
});
$detail = $detailId ? fetch_one("SELECT * FROM shoe_bookings WHERE id=?", 'i', [$detailId]) : null;
$updates = $detail ? fetch_all("SELECT * FROM shoe_repair_updates WHERE booking_id=? ORDER BY created_at ASC", 'i', [$detailId]) : [];
?>
<div class="admin-filters"><form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;flex:1;">
    <input type="hidden" name="tab" value="repairs" />
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Search repairs..." style="flex:1;min-width:200px;padding:10px 14px;border:1px solid var(--neutral-300);border-radius:var(--radius-sm);" />
    <select name="status" style="padding:10px 14px;border:1px solid var(--neutral-300);border-radius:var(--radius-sm);"><option value="all">All statuses</option><?php foreach ($flow as $s): ?><option value="<?= e($s) ?>" <?= $statusFilter===$s?'selected':'' ?>><?= e($s) ?></option><?php endforeach; ?></select>
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
</form></div>
<div class="dash-card"><?php if (empty($filtered)): ?><div class="admin-empty"><p>No accepted repairs yet. Accept bookings from the Bookings tab first.</p></div><?php else: ?>
    <div class="dash-table-wrap"><table class="admin-table">
        <thead><tr><th>Queue</th><th>Tracking ID</th><th>Customer</th><th>Service</th><th>Shoe</th><th>Status</th><th></th></tr></thead>
        <tbody><?php foreach ($filtered as $b): ?>
            <tr><td style="font-weight:700;color:var(--primary-600);">#<?= e($b['queue_position'] ?? '—') ?></td><td class="code-cell"><?= e($b['tracking_code']) ?></td><td><?= e($b['customer_name']) ?></td><td><?= e(booking_services_label($b)) ?></td><td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e($b['shoe_description']) ?></td><td><span class="status-badge <?= status_class($b['status']) ?>"><?= e($b['status']) ?></span></td><td><a href="?tab=repairs&detail=<?= $b['id'] ?>" class="btn btn-secondary btn-sm">Update</a></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
<?php endif; ?></div>
<?php if ($detail): ?>
<div class="modal-overlay" style="display:flex;" onclick="window.location.href='?tab=repairs'"><div class="modal" onclick="event.stopPropagation()">
    <div class="modal-header"><h2>Repair: <?= e($detail['tracking_code']) ?></h2><a href="?tab=repairs" class="modal-close">x</a></div>
    <div class="modal-body">
        <div class="booking-info">
            <div class="booking-info-row"><span class="booking-info-label">Customer</span><span class="booking-info-value"><?= e($detail['customer_name']) ?></span></div>
            <div class="booking-info-row"><span class="booking-info-label">Service</span><span class="booking-info-value"><?= e(booking_services_label($detail)) ?></span></div>
            <div class="booking-info-row"><span class="booking-info-label">Shoe</span><span class="booking-info-value"><?= e($detail['shoe_description']) ?></span></div>
            <div class="booking-info-row"><span class="booking-info-label">Current Status</span><span class="booking-info-value"><?= e($detail['status']) ?></span></div>
            <div class="booking-info-row"><span class="booking-info-label">Queue Position</span><span class="booking-info-value">#<?= e($detail['queue_position']) ?></span></div>
        </div>
        <?= booking_photos_html($detail) ?>
        <?= booking_materials_html($detail) ?>
        <h3 style="color:var(--primary-800);margin:20px 0 12px;font-size:1.1rem;">Progress Timeline</h3>
        <?php if (empty($updates)): ?><p style="color:var(--neutral-400);margin-bottom:20px;">No updates yet.</p><?php else: ?>
        <div class="timeline" style="margin-bottom:20px;"><?php foreach ($updates as $i => $u): ?>
            <div class="timeline-item <?= $i===count($updates)-1?'current':'active' ?>"><div class="timeline-dot"></div>
            <div class="timeline-status"><?= e($u['status']) ?></div><div class="timeline-date"><?= format_datetime($u['created_at']) ?></div><div class="timeline-note"><?= e($u['note']) ?></div></div>
        <?php endforeach; ?></div><?php endif; ?>
        <form method="POST" action="?tab=repairs" style="border-top:1px solid var(--neutral-200);padding-top:20px;">
            <input type="hidden" name="booking_id" value="<?= $detail['id'] ?>" />
            <h3 style="color:var(--primary-800);margin-bottom:12px;font-size:1.05rem;">Post Progress Update</h3>
            <div class="form-group"><label class="form-label">New Status</label><select class="form-select" name="new_status"><option value="">Select status...</option><?php foreach ($flow as $s): ?><option value="<?= e($s) ?>"><?= e($s) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label class="form-label">Update Note (optional)</label><textarea class="form-textarea" name="new_note" placeholder="Optional - describe what was done..."></textarea></div>
            <button type="submit" name="add_update" value="1" class="btn btn-primary">Post Update</button>
        </form>
    </div>
</div></div>
<?php endif; ?>
