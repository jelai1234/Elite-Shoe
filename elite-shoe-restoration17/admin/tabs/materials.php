<?php
$user = current_user();
$view = $_GET['view'] ?? 'pantry';
if (!in_array($view, ['pantry', 'services', 'history'], true)) $view = 'pantry';

// Typical materials for each service (quantities are per pair). These are starting estimates the shop can edit.
function suggested_materials() {
    $mats = [
        'Shoe Cleaner' => 'ml', 'Microfiber Cloth' => 'piece', 'Cotton Swabs' => 'piece', 'Sole Unyellowing Cream' => 'g',
        'Cling Wrap' => 'meter', 'Shoe Glue (Contact Cement)' => 'ml', 'Sandpaper' => 'piece', 'Masking Tape' => 'meter',
        'Waxed Thread' => 'meter', 'Rubber Outsole' => 'pair', 'Leather Piece' => 'piece', 'Zipper' => 'piece',
        'Sole Paint' => 'ml', 'Leather Paint' => 'ml', 'Leather Deglazer / Prep' => 'ml', 'Finisher / Sealer' => 'ml',
    ];
    $map = [
        'Standard Cleaning' => [['Shoe Cleaner', 15], ['Microfiber Cloth', 1], ['Cotton Swabs', 2]],
        'Deep Cleaning' => [['Shoe Cleaner', 30], ['Microfiber Cloth', 2], ['Cotton Swabs', 4]],
        'Bag Cleaning' => [['Shoe Cleaner', 30], ['Microfiber Cloth', 2], ['Cotton Swabs', 4]],
        'Sole Unyellowing' => [['Sole Unyellowing Cream', 20], ['Cling Wrap', 1], ['Microfiber Cloth', 1]],
        'Single Sole' => [['Shoe Glue (Contact Cement)', 20], ['Sandpaper', 1], ['Masking Tape', 1]],
        'Multi Sole' => [['Shoe Glue (Contact Cement)', 40], ['Sandpaper', 2], ['Masking Tape', 2]],
        'Sole Stitching' => [['Waxed Thread', 3], ['Shoe Glue (Contact Cement)', 5]],
        'Change Partly Leather' => [['Leather Piece', 1], ['Shoe Glue (Contact Cement)', 15], ['Waxed Thread', 2]],
        'Sole Replacement' => [['Rubber Outsole', 1], ['Shoe Glue (Contact Cement)', 40], ['Sandpaper', 2], ['Waxed Thread', 2]],
        'Bag/Zipper Replacement' => [['Zipper', 1], ['Waxed Thread', 3]],
        'Sole Repaint' => [['Sole Paint', 15], ['Masking Tape', 1], ['Finisher / Sealer', 5], ['Sandpaper', 1]],
        'Body Paint' => [['Leather Paint', 40], ['Leather Deglazer / Prep', 15], ['Masking Tape', 2], ['Finisher / Sealer', 15]],
        'Logo Repaint' => [['Leather Paint', 5], ['Masking Tape', 0.5], ['Finisher / Sealer', 3]],
        'Change Color' => [['Leather Paint', 50], ['Leather Deglazer / Prep', 20], ['Masking Tape', 2], ['Finisher / Sealer', 20]],
        'Bag Repaint' => [['Leather Paint', 50], ['Leather Deglazer / Prep', 20], ['Masking Tape', 2], ['Finisher / Sealer', 20]],
    ];
    return [$mats, $map];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'load_suggested') {
        [$sugMats, $sugMap] = suggested_materials();
        $ids = [];
        foreach ($sugMats as $mname => $munit) {
            $ex = fetch_one("SELECT id FROM materials WHERE LOWER(name) = LOWER(?)", 's', [$mname]);
            $ids[$mname] = $ex ? (int)$ex['id'] : insert_query("INSERT INTO materials (name, unit, cost_per_unit) VALUES (?, ?, 0)", 'ss', [$mname, $munit]);
        }
        foreach ($sugMap as $svcName => $reqs) {
            $svc = fetch_one("SELECT id FROM service_types WHERE name = ?", 's', [$svcName]);
            if (!$svc) continue;
            foreach ($reqs as $r) {
                if (!empty($ids[$r[0]])) execute_query("INSERT IGNORE INTO service_materials (service_id, material_id, qty_per_pair) VALUES (?, ?, ?)", 'iid', [$svc['id'], $ids[$r[0]], $r[1]]);
            }
        }
        header('Location: ?tab=materials&view=services&loaded=1'); exit;
    }
    $mid = (int)($_POST['material_id'] ?? 0);
    $back = '?tab=materials&view=' . $view;
    if ($act === 'add_material') {
        $name = trim($_POST['name'] ?? ''); $unit = trim($_POST['unit'] ?? '') ?: 'piece';
        $cost = (float)($_POST['cost_per_unit'] ?? 0); $qty = (float)($_POST['initial_qty'] ?? 0); $low = (float)($_POST['low_stock_level'] ?? 0);
        if ($name) {
            $id = insert_query("INSERT INTO materials (name, unit, cost_per_unit, low_stock_level) VALUES (?, ?, ?, ?)", 'ssdd', [$name, $unit, $cost, $low]);
            if ($id && $qty > 0) log_material($id, 'purchase', $qty, $cost, 'Starting stock', null, $user['id']);
        }
    } elseif ($act === 'edit_material' && $mid) {
        execute_query("UPDATE materials SET name=?, unit=?, cost_per_unit=?, low_stock_level=? WHERE id=?", 'ssddi',
            [trim($_POST['name'] ?? ''), trim($_POST['unit'] ?? '') ?: 'piece', (float)($_POST['cost_per_unit'] ?? 0), (float)($_POST['low_stock_level'] ?? 0), $mid]);
    } elseif ($act === 'restock' && $mid) {
        $qty = (float)($_POST['qty'] ?? 0); $uc = ($_POST['unit_cost'] ?? '') !== '' ? (float)$_POST['unit_cost'] : null;
        if ($qty > 0) {
            log_material($mid, 'purchase', $qty, $uc, trim($_POST['note'] ?? '') ?: 'Bought', null, $user['id']);
            if ($uc !== null && $uc > 0) execute_query("UPDATE materials SET cost_per_unit=? WHERE id=?", 'di', [$uc, $mid]);
        }
    } elseif ($act === 'count' && $mid) {
        $m = fetch_one("SELECT stock_qty FROM materials WHERE id=?", 'i', [$mid]);
        $actual = (float)($_POST['actual_qty'] ?? 0);
        if ($m && abs($actual - (float)$m['stock_qty']) > 0.0001) log_material($mid, 'adjustment', $actual - (float)$m['stock_qty'], null, trim($_POST['note'] ?? '') ?: 'Stock count correction', null, $user['id']);
    } elseif ($act === 'add_req') {
        $sid = (int)($_POST['service_id'] ?? 0); $q = (float)($_POST['qty_per_pair'] ?? 0);
        if ($sid && $mid && $q > 0) execute_query("INSERT INTO service_materials (service_id, material_id, qty_per_pair) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE qty_per_pair = VALUES(qty_per_pair)", 'iid', [$sid, $mid, $q]);
    } elseif ($act === 'del_req') {
        execute_query("DELETE FROM service_materials WHERE id=?", 'i', [(int)($_POST['req_id'] ?? 0)]);
    }
    header('Location: ' . $back); exit;
}
if (isset($_GET['delete']) && is_admin()) {
    $did = (int)$_GET['delete'];
    execute_query("DELETE FROM service_materials WHERE material_id=?", 'i', [$did]);
    execute_query("DELETE FROM material_stock_log WHERE material_id=?", 'i', [$did]);
    execute_query("DELETE FROM materials WHERE id=?", 'i', [$did]);
    header('Location: ?tab=materials'); exit;
}

$materials = fetch_all("SELECT m.*,
    COALESCE(SUM(CASE WHEN l.change_type='purchase' THEN l.quantity END),0) AS bought,
    COALESCE(SUM(CASE WHEN l.change_type='usage' THEN l.quantity WHEN l.change_type='return' THEN -l.quantity END),0) AS used
    FROM materials m LEFT JOIN material_stock_log l ON l.material_id = m.id GROUP BY m.id ORDER BY m.name ASC");
$lowCount = 0; foreach ($materials as $m) if ((float)$m['stock_qty'] <= (float)$m['low_stock_level'] && (float)$m['low_stock_level'] > 0) $lowCount++;
$tabLink = fn($v, $label) => '<a href="?tab=materials&view=' . $v . '" class="btn ' . ($view === $v ? 'btn-primary' : 'btn-secondary') . ' btn-sm">' . $label . '</a>';
?>
<div class="admin-filters" style="gap:8px;flex-wrap:wrap;">
    <?= $tabLink('pantry', 'Pantry (Stock)') ?> <?= $tabLink('services', 'Materials per Service') ?> <?= $tabLink('history', 'Stock History') ?>
    <div style="flex:1;"></div>
    <?php if ($view === 'pantry'): ?><button class="btn btn-primary" onclick="openMat()">+ Add Material</button><?php endif; ?>
</div>

<?php if ($view === 'pantry'): ?>
<div class="dash-stats-grid" style="margin-bottom:20px;">
    <div class="dash-stat-card"><div class="dash-stat-icon primary"></div><div><div class="dash-stat-value"><?= count($materials) ?></div><div class="dash-stat-label">Materials</div></div></div>
    <div class="dash-stat-card"><div class="dash-stat-icon accent"></div><div><div class="dash-stat-value" style="<?= $lowCount ? 'color:#b91c1c;' : '' ?>"><?= $lowCount ?></div><div class="dash-stat-label">Low / Out of Stock</div></div></div>
</div>
<div class="dash-card"><?php if (empty($materials)): ?><div class="admin-empty"><p>No materials yet. Add what you buy for the shop (glue, soles, paint, thread...).</p></div><?php else: ?>
<div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Material</th><th>Bought</th><th>Used</th><th>Left</th><th>Cost / Unit</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($materials as $m):
    $left = (float)$m['stock_qty']; $low = (float)$m['low_stock_level'];
    $status = $left <= 0 ? ['Out of stock', '#b91c1c'] : ($low > 0 && $left <= $low ? ['Low', '#b45309'] : ['OK', 'var(--success-600)']); ?>
    <tr>
        <td style="font-weight:600;"><?= e($m['name']) ?></td>
        <td><?= e(fmt_qty($m['bought'])) ?> <?= e($m['unit']) ?></td>
        <td><?= e(fmt_qty($m['used'])) ?> <?= e($m['unit']) ?></td>
        <td style="font-weight:700;"><?= e(fmt_qty($left)) ?> <?= e($m['unit']) ?></td>
        <td><?= format_peso($m['cost_per_unit']) ?></td>
        <td style="color:<?= $status[1] ?>;font-weight:600;"><?= $status[0] ?></td>
        <td><div class="row-actions">
            <button type="button" class="btn btn-primary btn-sm" onclick='openRestock(<?= json_encode(['id'=>(int)$m['id'],'name'=>$m['name'],'unit'=>$m['unit'],'cost'=>(float)$m['cost_per_unit']], JSON_HEX_APOS|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>+ Stock</button>
            <button type="button" class="btn btn-secondary btn-sm" onclick='openCount(<?= json_encode(['id'=>(int)$m['id'],'name'=>$m['name'],'unit'=>$m['unit'],'left'=>(float)$left], JSON_HEX_APOS|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>Count</button>
            <button type="button" class="btn btn-ghost btn-sm" onclick='openMat(<?= json_encode(['id'=>(int)$m['id'],'name'=>$m['name'],'unit'=>$m['unit'],'cost'=>(float)$m['cost_per_unit'],'low'=>(float)$m['low_stock_level']], JSON_HEX_APOS|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>Edit</button>
            <?php if (is_admin()): ?><a href="?tab=materials&delete=<?= $m['id'] ?>" class="btn btn-ghost btn-sm" style="color:var(--error-600);" onclick="return confirm('Delete this material and its history?')">Delete</a><?php endif; ?>
        </div></td>
    </tr>
<?php endforeach; ?></tbody></table></div>
<p style="padding:12px 16px;font-size:0.82rem;color:var(--neutral-500);"><strong>Bought</strong> = everything you added as stock. <strong>Used</strong> = taken out automatically when a repair is marked Completed. <strong>Left</strong> = what is still in the pantry. Use <em>Count</em> after counting what is physically left to correct the number.</p>
<?php endif; ?></div>

<?php elseif ($view === 'services'): ?>
<?php
$services = get_services_ordered(false);
$reqRows = fetch_all("SELECT sm.id, sm.service_id, sm.qty_per_pair, m.name, m.unit, m.cost_per_unit FROM service_materials sm JOIN materials m ON m.id = sm.material_id ORDER BY m.name");
$reqBy = []; foreach ($reqRows as $r) $reqBy[$r['service_id']][] = $r;
?>
<?php if (!empty($_GET['loaded'])): ?><div style="margin-bottom:16px;padding:12px 16px;border-radius:var(--radius-md);background:var(--success-100);color:var(--success-600);font-size:0.9rem;">Suggested materials were added. Please check the quantities and set the cost and starting stock in the Pantry.</div><?php endif; ?>
<div class="dash-card" style="padding:16px 20px;margin-bottom:16px;display:flex;gap:16px;align-items:center;flex-wrap:wrap;">
    <div style="flex:1;min-width:240px;"><strong>Not sure what each service uses?</strong><br><span style="color:var(--neutral-500);font-size:0.88rem;">Load the usual materials for every service (cleaner, glue, thread, soles, paint, sealer...) with estimated amounts per pair. Nothing you already set is overwritten, and you can edit every amount afterwards.</span></div>
    <form method="POST" action="?tab=materials&view=services" onsubmit="return confirm('Add the suggested materials and amounts to your services?')"><input type="hidden" name="action" value="load_suggested"><button class="btn btn-primary" type="submit">Load suggested materials</button></form>
</div>
<p style="color:var(--neutral-500);font-size:0.9rem;margin-bottom:16px;">Choose the materials each service uses <strong>per pair</strong>. Staff see these on every repair, and stock is deducted when the repair is completed.</p>
<?php if (empty($materials)): ?><div class="dash-card"><div class="admin-empty"><p>No materials yet. Press "Load suggested materials" above, or add your own in the Pantry.</p></div></div>
<?php else: foreach (group_services_by_category($services) as $catName => $list): ?>
<div class="dash-card" style="margin-bottom:20px;"><div class="dash-card-header"><h2><?= e($catName) ?></h2></div>
<div class="dash-table-wrap"><table class="admin-table"><thead><tr><th style="width:22%;">Service</th><th>Materials needed (per pair)</th><th style="width:34%;">Add material</th></tr></thead><tbody>
<?php foreach ($list as $s): $reqs = $reqBy[$s['id']] ?? []; $costPair = 0; ?>
<tr>
    <td style="font-weight:600;vertical-align:top;"><?= e($s['name']) ?></td>
    <td style="vertical-align:top;">
        <?php if (!$reqs): ?><span style="color:var(--neutral-400);">None set</span><?php endif; ?>
        <?php foreach ($reqs as $r): $costPair += (float)$r['qty_per_pair'] * (float)$r['cost_per_unit']; ?>
            <form method="POST" action="?tab=materials&view=services" style="display:flex;gap:8px;align-items:center;margin-bottom:4px;">
                <input type="hidden" name="action" value="del_req"><input type="hidden" name="req_id" value="<?= (int)$r['id'] ?>">
                <span><?= e($r['name']) ?> &mdash; <strong><?= e(fmt_qty($r['qty_per_pair'])) ?> <?= e($r['unit']) ?></strong></span>
                <button class="btn btn-ghost btn-sm" style="color:var(--error-600);padding:0 6px;" title="Remove">&times;</button>
            </form>
        <?php endforeach; ?>
        <?php if ($reqs): ?><small style="color:var(--neutral-500);">Material cost per pair: <?= format_peso($costPair) ?></small><?php endif; ?>
    </td>
    <td style="vertical-align:top;">
        <form method="POST" action="?tab=materials&view=services" style="display:flex;gap:6px;flex-wrap:wrap;">
            <input type="hidden" name="action" value="add_req"><input type="hidden" name="service_id" value="<?= (int)$s['id'] ?>">
            <select class="form-select" name="material_id" required style="flex:2;min-width:120px;"><option value="">Material...</option><?php foreach ($materials as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?> (<?= e($m['unit']) ?>)</option><?php endforeach; ?></select>
            <input class="form-input" type="number" step="0.01" min="0.01" name="qty_per_pair" placeholder="Qty" required style="flex:1;min-width:70px;max-width:90px;">
            <button class="btn btn-secondary btn-sm" type="submit">Add</button>
        </form>
    </td>
</tr>
<?php endforeach; ?></tbody></table></div></div>
<?php endforeach; endif; ?>

<?php else: ?>
<?php $log = fetch_all("SELECT l.*, m.name, m.unit, b.tracking_code, s.full_name FROM material_stock_log l JOIN materials m ON m.id = l.material_id
    LEFT JOIN shoe_bookings b ON b.id = l.booking_id LEFT JOIN staff_accounts s ON s.id = l.created_by ORDER BY l.id DESC LIMIT 200"); ?>
<div class="dash-card"><?php if (empty($log)): ?><div class="admin-empty"><p>No stock movements yet.</p></div><?php else: ?>
<div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>Material</th><th>Type</th><th>Quantity</th><th>Note</th><th>By</th></tr></thead><tbody>
<?php $labels = ['purchase'=>['Bought','var(--success-600)','+'], 'usage'=>['Used','#b45309','-'], 'return'=>['Returned','var(--success-600)','+'], 'adjustment'=>['Count correction','var(--neutral-600)','']]; ?>
<?php foreach ($log as $l): $lb = $labels[$l['change_type']] ?? [$l['change_type'], '#555', '']; ?>
<tr><td style="font-size:0.85rem;color:var(--neutral-500);"><?= e(format_datetime($l['created_at'])) ?></td><td style="font-weight:600;"><?= e($l['name']) ?></td>
<td style="color:<?= $lb[1] ?>;font-weight:600;"><?= $lb[0] ?></td><td><?= $lb[2] . e(fmt_qty($l['quantity'])) ?> <?= e($l['unit']) ?></td>
<td style="font-size:0.85rem;"><?= e($l['note']) ?><?= $l['tracking_code'] ? ' <span class="code-cell">' . e($l['tracking_code']) . '</span>' : '' ?></td><td style="font-size:0.85rem;"><?= e($l['full_name'] ?? '—') ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php endif; ?>

<!-- Add / edit material -->
<div id="matModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'"><div class="modal" onclick="event.stopPropagation()">
    <div class="modal-header"><h2 id="matTitle">Add Material</h2><button class="modal-close" onclick="document.getElementById('matModal').style.display='none'">x</button></div>
    <form method="POST" action="?tab=materials&view=<?= e($view) ?>"><div class="modal-body">
        <input type="hidden" name="action" id="matAction" value="add_material"><input type="hidden" name="material_id" id="matId">
        <div class="form-group"><label class="form-label">Name</label><input class="form-input" name="name" id="matName" placeholder="e.g. Shoe glue" required /></div>
        <div class="form-row"><div class="form-group"><label class="form-label">Unit</label><input class="form-input" name="unit" id="matUnit" value="piece" placeholder="pc, ml, bottle, pair..." /></div>
        <div class="form-group"><label class="form-label">Cost per unit (PHP)</label><input class="form-input" type="number" step="0.01" name="cost_per_unit" id="matCost" value="0" /></div></div>
        <div class="form-row"><div class="form-group" id="matInitWrap"><label class="form-label">How many bought (starting stock)</label><input class="form-input" type="number" step="0.01" min="0" name="initial_qty" id="matInit" value="0" /></div>
        <div class="form-group"><label class="form-label">Warn me when left is</label><input class="form-input" type="number" step="0.01" min="0" name="low_stock_level" id="matLow" value="0" /></div></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-ghost" onclick="document.getElementById('matModal').style.display='none'">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div></form>
</div></div>

<!-- Add stock -->
<div id="stockModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'"><div class="modal" onclick="event.stopPropagation()">
    <div class="modal-header"><h2 id="stockTitle">Add Stock</h2><button class="modal-close" onclick="document.getElementById('stockModal').style.display='none'">x</button></div>
    <form method="POST" action="?tab=materials&view=<?= e($view) ?>"><div class="modal-body">
        <input type="hidden" name="action" value="restock"><input type="hidden" name="material_id" id="stockId">
        <div class="form-row"><div class="form-group"><label class="form-label">How many did you buy? <span id="stockUnit"></span></label><input class="form-input" type="number" step="0.01" min="0.01" name="qty" required /></div>
        <div class="form-group"><label class="form-label">Cost per unit (PHP)</label><input class="form-input" type="number" step="0.01" min="0" name="unit_cost" id="stockCost" /></div></div>
        <div class="form-group"><label class="form-label">Note (optional)</label><input class="form-input" name="note" placeholder="e.g. Bought from supplier" /></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-ghost" onclick="document.getElementById('stockModal').style.display='none'">Cancel</button><button type="submit" class="btn btn-primary">Add to Pantry</button></div></form>
</div></div>

<!-- Count -->
<div id="countModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'"><div class="modal" onclick="event.stopPropagation()">
    <div class="modal-header"><h2 id="countTitle">Stock Count</h2><button class="modal-close" onclick="document.getElementById('countModal').style.display='none'">x</button></div>
    <form method="POST" action="?tab=materials&view=<?= e($view) ?>"><div class="modal-body">
        <input type="hidden" name="action" value="count"><input type="hidden" name="material_id" id="countId">
        <div class="form-group"><label class="form-label">How many are actually left? <span id="countUnit"></span></label><input class="form-input" type="number" step="0.01" min="0" name="actual_qty" id="countQty" required /></div>
        <div class="form-group"><label class="form-label">Note (optional)</label><input class="form-input" name="note" placeholder="e.g. Monthly count" /></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-ghost" onclick="document.getElementById('countModal').style.display='none'">Cancel</button><button type="submit" class="btn btn-primary">Save Count</button></div></form>
</div></div>
<script>
function show(id) { document.getElementById(id).style.display = 'flex'; }
function openMat(d) {
    document.getElementById('matTitle').textContent = d ? 'Edit Material' : 'Add Material';
    document.getElementById('matAction').value = d ? 'edit_material' : 'add_material';
    document.getElementById('matId').value = d ? d.id : '';
    document.getElementById('matName').value = d ? d.name : '';
    document.getElementById('matUnit').value = d ? d.unit : 'piece';
    document.getElementById('matCost').value = d ? d.cost : 0;
    document.getElementById('matLow').value = d ? d.low : 0;
    document.getElementById('matInit').value = 0;
    document.getElementById('matInitWrap').style.display = d ? 'none' : 'block';
    show('matModal');
}
function openRestock(d) {
    document.getElementById('stockTitle').textContent = 'Add Stock: ' + d.name;
    document.getElementById('stockId').value = d.id;
    document.getElementById('stockUnit').textContent = '(' + d.unit + ')';
    document.getElementById('stockCost').value = d.cost || '';
    show('stockModal');
}
function openCount(d) {
    document.getElementById('countTitle').textContent = 'Stock Count: ' + d.name;
    document.getElementById('countId').value = d.id;
    document.getElementById('countUnit').textContent = '(' + d.unit + ')';
    document.getElementById('countQty').value = d.left;
    show('countModal');
}
</script>
