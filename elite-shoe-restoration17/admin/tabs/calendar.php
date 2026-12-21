<?php
if ($_POST && isset($_POST['save_day'])) {
    $date=$_POST['date']??''; $isClosed=isset($_POST['is_closed'])?1:0; $maxBookings=(int)($_POST['max_bookings']??DEFAULT_MAX_DAILY_BOOKINGS); $note=trim($_POST['note']??'');
    if ($date) execute_query("INSERT INTO shop_calendar (date, is_closed, max_bookings, note) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE is_closed=?, max_bookings=?, note=?", 'siissii', [$date, $isClosed, $maxBookings, $note, $isClosed, $maxBookings, $note]);
    header('Location: ?tab=calendar'); exit;
}
if (isset($_GET['delete'])) { execute_query("DELETE FROM shop_calendar WHERE date=?", 's', [$_GET['delete']]); header('Location: ?tab=calendar'); exit; }
$overrides = fetch_all("SELECT * FROM shop_calendar ORDER BY date DESC");
?>
<div class="admin-filters"><span style="color:var(--neutral-500);font-size:0.9rem;">Set per-day overrides: close shop, change max bookings, or add notes.</span><div style="flex:1;"></div><button class="btn btn-primary" onclick="document.getElementById('calModal').style.display='flex'">+ Add Override</button></div>
<div class="dash-card"><?php if (empty($overrides)): ?><div class="admin-empty"><p>No calendar overrides yet. Default max bookings per day: <?= DEFAULT_MAX_DAILY_BOOKINGS ?></p></div><?php else: ?>
    <div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>Closed</th><th>Max Bookings</th><th>Note</th><th></th></tr></thead>
    <tbody><?php foreach ($overrides as $c): ?>
        <tr><td style="font-weight:600;"><?= format_date($c['date'], 'l, F j, Y') ?></td><td><?= $c['is_closed']?'Closed':'Open' ?></td><td><?= e($c['max_bookings']) ?></td><td style="color:var(--neutral-500);"><?= e($c['note'] ?? '—') ?></td>
        <td><a href="?tab=calendar&delete=<?= e($c['date']) ?>" class="btn btn-ghost btn-sm" style="color:var(--error-600);" onclick="return confirm('Remove this override?')">Remove</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
<?php endif; ?></div>
<div id="calModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'"><div class="modal" onclick="event.stopPropagation()">
    <div class="modal-header"><h2>Add Calendar Override</h2><button class="modal-close" onclick="document.getElementById('calModal').style.display='none'">x</button></div>
    <form method="POST" action="?tab=calendar"><div class="modal-body">
        <div class="form-group"><label class="form-label">Date</label><input class="form-input" type="date" name="date" required /></div>
        <div class="form-group"><label class="form-label">Max Bookings</label><input class="form-input" type="number" name="max_bookings" value="<?= DEFAULT_MAX_DAILY_BOOKINGS ?>" /></div>
        <div class="form-group"><label class="form-label"><input type="checkbox" name="is_closed" /> Close shop on this date</label></div>
        <div class="form-group"><label class="form-label">Note (optional)</label><input class="form-input" name="note" placeholder="e.g. Holiday, special hours..." /></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-ghost" onclick="document.getElementById('calModal').style.display='none'">Cancel</button><button type="submit" name="save_day" value="1" class="btn btn-primary">Save Override</button></div></form>
</div></div>
