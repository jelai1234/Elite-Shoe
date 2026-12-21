<?php
require_admin();
$DEFAULT_CATS = ['Cleaning Service', 'Regluing and Stitching', 'Replacement Starting Price', 'Repaint/Customize Service'];

function category_sort_base($cat, $default) {
    $r = fetch_one("SELECT MIN(sort_order) AS m FROM service_types WHERE category = ?", 's', [$cat]);
    if ($r && $r['m'] !== null) return (int)floor(((int)$r['m']) / 100) * 100;
    $max = fetch_one("SELECT MAX(sort_order) AS m FROM service_types WHERE sort_order < 900");
    return (((int)floor(((int)($max['m'] ?? 0)) / 100)) + 1) * 100;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $name = trim($_POST['name'] ?? ''); $desc = trim($_POST['description'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $sale = ($_POST['sale_price'] ?? '') !== '' ? (float)$_POST['sale_price'] : null;
    $cat = trim($_POST['category'] ?? '') ?: 'Other';
    if ($act === 'add' && $name) {
        $order = category_sort_base($cat, 500) + 50;
        $dup = fetch_one("SELECT id FROM service_types WHERE name = ?", 's', [$name]);
        if (!$dup) insert_query("INSERT INTO service_types (name, description, price, sale_price, category, sort_order) VALUES (?, ?, ?, ?, ?, ?)", 'ssddsi', [$name, $desc, $price, $sale, $cat, $order]);
    } elseif ($act === 'edit' && $name) {
        $id = (int)$_POST['id'];
        $old = fetch_one("SELECT category, sort_order FROM service_types WHERE id = ?", 'i', [$id]);
        $order = ($old && $old['category'] === $cat) ? (int)$old['sort_order'] : category_sort_base($cat, 500) + 50;
        execute_query("UPDATE service_types SET name=?, description=?, price=?, sale_price=?, category=?, sort_order=? WHERE id=?", 'ssddsii', [$name, $desc, $price, $sale, $cat, $order, $id]);
    }
    header('Location: ?tab=service-types'); exit;
}
if (isset($_GET['toggle'])) { $sid=(int)$_GET['toggle']; $svc=fetch_one("SELECT is_active FROM service_types WHERE id=?", 'i', [$sid]); if ($svc) execute_query("UPDATE service_types SET is_active=? WHERE id=?", 'ii', [$svc['is_active']?0:1, $sid]); header('Location: ?tab=service-types'); exit; }
if (isset($_GET['delete'])) { $sid=(int)$_GET['delete']; execute_query("DELETE FROM service_materials WHERE service_id=?", 'i', [$sid]); execute_query("DELETE FROM service_types WHERE id=?", 'i', [$sid]); header('Location: ?tab=service-types'); exit; }

$services = get_services_ordered(false);
$grouped = group_services_by_category($services);
$allCats = array_unique(array_merge($DEFAULT_CATS, array_keys($grouped), ['Other']));
?>
<div class="admin-filters"><span style="color:var(--neutral-500);font-size:0.9rem;">Services are grouped by category. Customers see them grouped like this when booking.</span><div style="flex:1;"></div><button class="btn btn-primary" onclick="openSvc()">+ Add Service</button></div>

<?php if (empty($services)): ?>
    <div class="dash-card"><div class="admin-empty"><p>No service types yet.</p></div></div>
<?php else: foreach ($grouped as $catName => $list): ?>
<div class="dash-card" style="margin-bottom:20px;">
    <div class="dash-card-header"><h2><?= e($catName) ?></h2></div>
    <div class="dash-table-wrap"><table class="admin-table"><thead><tr><th>Name</th><th>Description</th><th>Price</th><th>Active</th><th></th></tr></thead>
    <tbody><?php foreach ($list as $s): ?>
        <tr>
            <td style="font-weight:600;"><?= e($s['name']) ?></td>
            <td style="color:var(--neutral-500);"><?= e($s['description'] ?: '—') ?></td>
            <td style="font-weight:600;color:var(--accent-700);"><?= format_peso($s['price']) ?><?php if ($s['sale_price'] !== null && (float)$s['sale_price'] > 0): ?> <small style="color:var(--success-600);">(sale <?= format_peso($s['sale_price']) ?>)</small><?php endif; ?></td>
            <td><?= $s['is_active'] ? 'Yes' : 'No' ?></td>
            <td><div class="row-actions">
                <button type="button" class="btn btn-ghost btn-sm" onclick='openSvc(<?= json_encode(['id'=>(int)$s['id'],'name'=>$s['name'],'description'=>$s['description'],'price'=>(float)$s['price'],'sale_price'=>$s['sale_price'],'category'=>$s['category']], JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>Edit</button>
                <a href="?tab=service-types&toggle=<?= $s['id'] ?>" class="btn btn-ghost btn-sm"><?= $s['is_active'] ? 'Hide' : 'Show' ?></a>
                <a href="?tab=service-types&delete=<?= $s['id'] ?>" class="btn btn-ghost btn-sm" style="color:var(--error-600);" onclick="return confirm('Delete this service?')">Delete</a>
            </div></td>
        </tr>
    <?php endforeach; ?></tbody></table></div>
</div>
<?php endforeach; endif; ?>

<div id="svcModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'"><div class="modal" onclick="event.stopPropagation()">
    <div class="modal-header"><h2 id="svcTitle">Add Service</h2><button class="modal-close" onclick="document.getElementById('svcModal').style.display='none'">x</button></div>
    <form method="POST" action="?tab=service-types"><div class="modal-body">
        <input type="hidden" name="action" id="svcAction" value="add"><input type="hidden" name="id" id="svcId" value="">
        <div class="form-group"><label class="form-label">Category</label>
            <input class="form-input" name="category" id="svcCategory" list="catList" placeholder="Choose or type a new category" required />
            <datalist id="catList"><?php foreach ($allCats as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist></div>
        <div class="form-group"><label class="form-label">Name</label><input class="form-input" name="name" id="svcName" placeholder="e.g. Deep Cleaning" required /></div>
        <div class="form-group"><label class="form-label">Description</label><textarea class="form-textarea" name="description" id="svcDesc" placeholder="Service description..."></textarea></div>
        <div class="form-row">
            <div class="form-group"><label class="form-label">Price (PHP)</label><input class="form-input" type="number" step="0.01" name="price" id="svcPrice" required /></div>
            <div class="form-group"><label class="form-label">Sale price (optional)</label><input class="form-input" type="number" step="0.01" name="sale_price" id="svcSale" /></div>
        </div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-ghost" onclick="document.getElementById('svcModal').style.display='none'">Cancel</button><button type="submit" class="btn btn-primary">Save Service</button></div></form>
</div></div>
<script>
function openSvc(d) {
    document.getElementById('svcTitle').textContent = d ? 'Edit Service' : 'Add Service';
    document.getElementById('svcAction').value = d ? 'edit' : 'add';
    document.getElementById('svcId').value = d ? d.id : '';
    document.getElementById('svcCategory').value = d ? d.category : '';
    document.getElementById('svcName').value = d ? d.name : '';
    document.getElementById('svcDesc').value = d && d.description ? d.description : '';
    document.getElementById('svcPrice').value = d ? d.price : '';
    document.getElementById('svcSale').value = d && d.sale_price ? d.sale_price : '';
    document.getElementById('svcModal').style.display = 'flex';
}
</script>
