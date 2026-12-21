<?php
if (isset($_GET['toggle'])) { $rid=(int)$_GET['toggle']; $rev=fetch_one("SELECT is_approved FROM reviews WHERE id=?", 'i', [$rid]); if ($rev) { execute_query("UPDATE reviews SET is_approved=? WHERE id=?", 'ii', [$rev['is_approved']?0:1, $rid]); } header('Location: ?tab=reviews'); exit; }
if (isset($_GET['delete'])) { execute_query("DELETE FROM reviews WHERE id=?", 'i', [(int)$_GET['delete']]); header('Location: ?tab=reviews'); exit; }
$reviews = fetch_all("SELECT * FROM reviews ORDER BY created_at DESC");
?>
<div class="dash-card" style="padding:24px;"><?php if (empty($reviews)): ?><div class="admin-empty"><p>No reviews yet.</p></div><?php else: ?>
    <div style="display:flex;flex-direction:column;gap:16px;"><?php foreach ($reviews as $r): ?>
        <div style="border:1px solid var(--neutral-200);border-radius:var(--radius-md);padding:20px;background:<?= $r['is_approved']?'white':'var(--neutral-50)' ?>;">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8px;">
                <div><div style="font-weight:600;color:var(--neutral-800);"><?= e($r['reviewer_name']) ?></div>
                <div style="display:flex;gap:2px;margin-top:4px;"><?php for ($i=1;$i<=5;$i++): ?><span style="color:<?= $i<=$r['rating']?'var(--accent-500)':'var(--neutral-300)' ?>;">&starf;</span><?php endfor; ?></div></div>
                <div style="display:flex;gap:8px;"><a href="?tab=reviews&toggle=<?= $r['id'] ?>" class="btn btn-ghost btn-sm" style="color:<?= $r['is_approved']?'var(--success-600)':'var(--warning-600)' ?>;"><?= $r['is_approved']?'Approved':'Hidden' ?></a><a href="?tab=reviews&delete=<?= $r['id'] ?>" class="btn btn-ghost btn-sm" style="color:var(--error-600);" onclick="return confirm('Delete this review?')">Delete</a></div>
            </div>
            <p style="color:var(--neutral-600);font-size:0.92rem;margin-top:8px;"><?= e($r['comment']) ?></p>
            <div style="font-size:0.78rem;color:var(--neutral-400);margin-top:8px;"><?= format_date($r['created_at']) ?></div>
        </div>
    <?php endforeach; ?></div>
<?php endif; ?></div>
