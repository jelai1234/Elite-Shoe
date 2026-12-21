<?php
require_once __DIR__ . '/../../includes/functions.php';
require_login();
$user = current_user();

auto_toggle_discounts();

$services = get_services_ordered(true);

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create' || $action === 'update') {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $discountType = $_POST['discount_type'] ?? 'percent';
        $value = (float)($_POST['value'] ?? 0);
        $serviceTypeId = $_POST['service_type_id'] ?? null;
        $code = trim($_POST['code'] ?? '');
        $startsAt = $_POST['starts_at'] ?? null;
        $endsAt = $_POST['ends_at'] ?? null;
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($serviceTypeId === '' || $serviceTypeId === 'null') $serviceTypeId = null;
        if ($startsAt === '') $startsAt = date('Y-m-d H:i:s');
        if ($endsAt === '') $endsAt = null;
        // Promo codes are always auto-generated; keep the posted one only if it is not used by another discount.
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        $editId = ($action === 'update') ? (int)($_POST['id'] ?? 0) : 0;
        $clash = $code !== '' ? fetch_one("SELECT id FROM discounts WHERE code = ? AND id <> ?", 'si', [$code, $editId]) : true;
        if ($code === '' || $clash) $code = unique_promo_code();

        if ($title && $value > 0) {
            if ($action === 'create') {
                $id = insert_query(
                    "INSERT INTO discounts (title, description, discount_type, value, service_type_id, code, starts_at, ends_at, is_active) VALUES (?,?,?,?,?,?,?,?,?)",
                    'sssdisssi',
                    [$title, $description ?: null, $discountType, $value, $serviceTypeId, $code, $startsAt, $endsAt, $isActive]
                );
            } else {
                $id = (int)($_POST['id'] ?? 0);
                execute_query(
                    "UPDATE discounts SET title=?, description=?, discount_type=?, value=?, service_type_id=?, code=?, starts_at=?, ends_at=?, is_active=? WHERE id=?",
                    'sssdisssii',
                    [$title, $description ?: null, $discountType, $value, $serviceTypeId, $code, $startsAt, $endsAt, $isActive, $id]
                );
            }
        }
    } elseif ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        execute_query("UPDATE discounts SET is_active = NOT is_active WHERE id = ?", 'i', [$id]);
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        execute_query("DELETE FROM discounts WHERE id = ?", 'i', [$id]);
    }
    header('Location: ?tab=discounts');
    exit;
}

$discounts = fetch_all("SELECT d.*, s.name as service_name FROM discounts d LEFT JOIN service_types s ON d.service_type_id = s.id ORDER BY d.created_at DESC");
$editingId = $_GET['edit'] ?? null;
$editing = null;
if ($editingId) {
    foreach ($discounts as $d) {
        if ((int)$d['id'] === (int)$editingId) { $editing = $d; break; }
    }
}
?>
<div class="admin-header">
    <h1>Discounts &amp; Promos</h1>
    <p>Create and manage promotional discounts for your services.</p>
</div>

<div style="margin-bottom:24px;">
    <button class="btn btn-primary" onclick="openNewDiscount()">+ New Discount</button>
</div>

<?php if (empty($discounts)): ?>
    <div class="admin-empty"><p>No discounts yet. Create one to offer promotions to your customers.</p></div>
<?php else: ?>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Type</th>
                    <th>Value</th>
                    <th>Service</th>
                    <th>Code</th>
                    <th>Starts</th>
                    <th>Ends</th>
                    <th>Active</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($discounts as $d): ?>
                    <tr>
                        <td><?= e($d['title']) ?></td>
                        <td><?= $d['discount_type'] === 'percent' ? 'Percent' : 'Fixed' ?></td>
                        <td><?= $d['discount_type'] === 'percent' ? (int)$d['value'] . '%' : format_peso($d['value']) ?></td>
                        <td><?= e($d['service_name'] ?? 'Shop-wide') ?></td>
                        <td style="font-family:'Courier New',monospace;font-weight:600;"><?= e($d['code'] ?? '—') ?></td>
                        <td><?= format_date($d['starts_at'], 'M j, Y') ?></td>
                        <td><?= $d['ends_at'] ? format_date($d['ends_at'], 'M j, Y') : 'No expiry' ?></td>
                        <td>
                            <span class="status-badge <?= $d['is_active'] ? 'done' : 'received' ?>"><?= $d['is_active'] ? 'Active' : 'Inactive' ?></span>
                        </td>
                        <td style="white-space:nowrap;">
                            <a href="?tab=discounts&edit=<?= $d['id'] ?>" class="btn btn-sm btn-secondary" onclick="loadEdit(<?= (int)$d['id'] ?>);return false;">Edit</a>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Toggle this discount?')">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-secondary">Toggle</button>
                            </form>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this discount?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<!-- Discount Modal -->
<div id="discountModal" class="modal-overlay" style="display:none;">
    <div class="modal">
        <div class="modal-header">
            <h2 id="modalTitle">New Discount</h2>
            <button class="modal-close" onclick="document.getElementById('discountModal').style.display='none'"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
        </div>
        <form method="POST" action="?tab=discounts" class="modal-body">
            <input type="hidden" name="action" id="formAction" value="create">
            <input type="hidden" name="id" id="formId" value="">
            <div class="form-group">
                <label class="form-label">Title <span class="req">*</span></label>
                <input class="form-input" name="title" id="f_title" required />
            </div>
            <div class="form-group">
                <label class="form-label">Description</label>
                <textarea class="form-textarea" name="description" id="f_description"></textarea>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Type <span class="req">*</span></label>
                    <select class="form-select" name="discount_type" id="f_type">
                        <option value="percent">Percent (%)</option>
                        <option value="fixed">Fixed (₱)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Value <span class="req">*</span></label>
                    <input class="form-input" type="number" step="0.01" min="0" name="value" id="f_value" required />
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Service (leave empty for shop-wide)</label>
                <select class="form-select" name="service_type_id" id="f_service">
                    <option value="">Shop-wide</option>
                    <?php foreach (group_services_by_category($services) as $catName => $catServices): ?>
                        <optgroup label="<?= e($catName) ?>">
                        <?php foreach ($catServices as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Promo Code</label>
                    <div style="display:flex;gap:8px;">
                        <input class="form-input" name="code" id="f_code" readonly style="text-transform:uppercase;letter-spacing:1px;font-family:'Courier New',monospace;font-weight:600;background:var(--neutral-100);" />
                        <button type="button" class="btn btn-secondary" onclick="document.getElementById('f_code').value = generateCode()">New random code</button>
                    </div>
                    <small style="color:var(--neutral-500);">Generated automatically.</small>
                </div>
                <div class="form-group">
                    <label class="form-label">Active</label>
                    <label style="display:flex;align-items:center;gap:8px;padding:12px 0;">
                        <input type="checkbox" name="is_active" id="f_active" checked /> Active now
                    </label>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Starts At</label>
                    <input class="form-input" type="datetime-local" name="starts_at" id="f_starts" />
                </div>
                <div class="form-group">
                    <label class="form-label">Ends At (leave empty = no expiry)</label>
                    <input class="form-input" type="datetime-local" name="ends_at" id="f_ends" />
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('discountModal').style.display='none'">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Discount</button>
            </div>
        </form>
    </div>
</div>

<script>
function generateCode() {
    var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    var code = '';
    for (var i = 0; i < 8; i++) code += chars.charAt(Math.floor(Math.random() * chars.length));
    return code;
}
function openNewDiscount() {
    document.getElementById('modalTitle').textContent = 'New Discount';
    document.getElementById('formAction').value = 'create';
    document.getElementById('formId').value = '';
    ['f_title','f_description','f_value','f_starts','f_ends'].forEach(function(i) { document.getElementById(i).value = ''; });
    document.getElementById('f_type').value = 'percent';
    document.getElementById('f_service').value = '';
    document.getElementById('f_active').checked = true;
    document.getElementById('f_code').value = generateCode();
    document.getElementById('discountModal').style.display = 'flex';
}
function loadEdit(id) {
    // Fetch discount data from page data
    var data = <?= json_encode(array_map(function($d) { return ['id'=>(int)$d['id'],'title'=>$d['title'],'description'=>$d['description']??'','discount_type'=>$d['discount_type'],'value'=>(float)$d['value'],'service_type_id'=>$d['service_type_id']??"",'code'=>$d['code']??'','starts_at'=>$d['starts_at']??'','ends_at'=>$d['ends_at']??'','is_active'=>(int)$d['is_active']]; }, $discounts)) ?>;
    var d = data.find(function(x) { return x.id === id; });
    if (!d) return;
    document.getElementById('modalTitle').textContent = 'Edit Discount';
    document.getElementById('formAction').value = 'update';
    document.getElementById('formId').value = d.id;
    document.getElementById('f_title').value = d.title;
    document.getElementById('f_description').value = d.description;
    document.getElementById('f_type').value = d.discount_type;
    document.getElementById('f_value').value = d.value;
    document.getElementById('f_service').value = d.service_type_id || '';
    document.getElementById('f_code').value = d.code || '';
    document.getElementById('f_active').checked = d.is_active === 1;
    if (d.starts_at) { var s = d.starts_at.replace(' ', 'T').substring(0, 16); document.getElementById('f_starts').value = s; }
    if (d.ends_at) { var e = d.ends_at.replace(' ', 'T').substring(0, 16); document.getElementById('f_ends').value = e; }
    document.getElementById('discountModal').style.display = 'flex';
}
</script>
