<?php
$user = current_user();

$imageExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
$videoExts = ['mp4', 'm4v', 'mov', 'webm'];
$maxBytes = MAX_GALLERY_FILE_MB * 1048576;
$phpFile = php_ini_bytes(ini_get('upload_max_filesize'));
$phpPost = php_ini_bytes(ini_get('post_max_size'));
$phpMaxFiles = (int)ini_get('max_file_uploads') ?: 20;

$galleryMsg = $_SESSION['gallery_msg'] ?? null;
unset($_SESSION['gallery_msg']);

// Saves one gallery row. Returns true only when the database really stored it.
function gallery_add_row($url, $type, $title, $desc, $userId, $collageId) {
    $id = insert_query("INSERT INTO gallery_media (media_url, media_type, title, description, uploaded_by, collage_id) VALUES (?, ?, ?, ?, ?, ?)",
        'ssssis', [$url, $type, $title, $desc, $userId, $collageId]);
    return (bool)$id;
}

// The whole request was bigger than post_max_size, so PHP dropped everything.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $_SESSION['gallery_msg'] = ['error', 'That upload is bigger than the server allows (' . ini_get('post_max_size') . ' per upload). Upload fewer files at once, or raise post_max_size and upload_max_filesize in php.ini (XAMPP: C:\xampp\php\php.ini) and restart Apache.'];
    header('Location: ?tab=gallery'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_media'])) {
    $skipped = [];
    $saved = 0;
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $collageId = (($_POST['post_mode'] ?? 'individual') === 'collage') ? bin2hex(random_bytes(8)) : null;

    // 1) Files from the device
    if (isset($_FILES['media_files']) && is_array($_FILES['media_files']['name'])) {
        $uploadDir = ensure_upload_dir('gallery');
        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            $skipped[] = 'the uploads/gallery folder cannot be written to (check its folder permissions)';
        } else {
            foreach ($_FILES['media_files']['name'] as $i => $origName) {
                $err = $_FILES['media_files']['error'][$i];
                $tmp = $_FILES['media_files']['tmp_name'][$i];
                $size = (int)$_FILES['media_files']['size'][$i];
                if ($err === UPLOAD_ERR_NO_FILE) continue;
                if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) { $skipped[] = "$origName (bigger than the server limit of " . ini_get('upload_max_filesize') . ")"; continue; }
                if ($err !== UPLOAD_ERR_OK) { $skipped[] = "$origName (upload error $err)"; continue; }
                if ($size > $maxBytes) { $skipped[] = "$origName (over " . MAX_GALLERY_FILE_MB . "MB)"; continue; }

                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $isVideo = in_array($ext, $videoExts, true);
                if (!$isVideo && !in_array($ext, $imageExts, true)) { $skipped[] = "$origName (use JPG, PNG, WEBP, GIF, MP4, MOV or WEBM)"; continue; }

                // Content check (lenient: only reject files that are clearly the wrong kind)
                if (function_exists('finfo_open') && ($finfo = finfo_open(FILEINFO_MIME_TYPE))) {
                    $mime = (string)finfo_file($finfo, $tmp); finfo_close($finfo);
                    $okMime = $isVideo
                        ? (strpos($mime, 'video/') === 0 || in_array($mime, ['application/octet-stream', 'application/mp4', 'audio/webm', 'audio/mp4'], true))
                        : strpos($mime, 'image/') === 0;
                    if ($mime !== '' && !$okMime) { $skipped[] = "$origName (the file content is not a real " . ($isVideo ? 'video' : 'photo') . ")"; continue; }
                }

                $fileName = 'gallery_' . bin2hex(random_bytes(10)) . '.' . $ext;
                if (!move_uploaded_file($tmp, $uploadDir . '/' . $fileName)) { $skipped[] = "$origName (could not be saved to the uploads folder)"; continue; }
                if (gallery_add_row(UPLOAD_URL . '/gallery/' . $fileName, $isVideo ? 'video' : 'image', $title, $desc, $user['id'], $collageId)) {
                    $saved++;
                } else {
                    @unlink($uploadDir . '/' . $fileName);
                    $skipped[] = "$origName (database error: " . db()->error . ")";
                }
            }
        }
    }

    // 2) Links to photos/videos hosted elsewhere (one per line)
    $forcedType = in_array($_POST['url_type'] ?? '', ['image', 'video'], true) ? $_POST['url_type'] : '';
    foreach (preg_split('/\R+/', (string)($_POST['media_urls'] ?? '')) as $u) {
        $u = trim($u);
        if ($u === '') continue;
        if (!preg_match('#^https?://#i', $u) || !filter_var($u, FILTER_VALIDATE_URL)) { $skipped[] = "$u (the link must start with http:// or https://)"; continue; }
        if (strlen($u) > 500) { $skipped[] = substr($u, 0, 40) . '... (link is too long)'; continue; }
        $ext = strtolower(pathinfo((string)parse_url($u, PHP_URL_PATH), PATHINFO_EXTENSION));
        $type = $forcedType ?: (in_array($ext, $videoExts, true) ? 'video' : 'image');
        if (gallery_add_row($u, $type, $title, $desc, $user['id'], $collageId)) $saved++;
        else $skipped[] = "$u (database error: " . db()->error . ")";
    }

    if ($saved === 0 && !$skipped) $skipped[] = 'nothing was selected. Choose a photo/video or paste a link';
    $msg = $saved ? "$saved item(s) added to the gallery." : '';
    if ($skipped) $msg .= ($msg ? ' ' : '') . 'Not added: ' . implode('; ', $skipped) . '.';
    $_SESSION['gallery_msg'] = [$skipped ? 'error' : 'ok', $msg];
    header('Location: ?tab=gallery'); exit;
}

if (isset($_GET['delete'])) { delete_gallery_rows(fetch_all("SELECT * FROM gallery_media WHERE id=?", 'i', [(int)$_GET['delete']])); header('Location: ?tab=gallery'); exit; }
if (!empty($_GET['delete_collage'])) { delete_gallery_rows(fetch_all("SELECT * FROM gallery_media WHERE collage_id=?", 's', [$_GET['delete_collage']])); header('Location: ?tab=gallery'); exit; }
$items = fetch_all("SELECT * FROM gallery_media ORDER BY created_at DESC, id DESC");
?>
<?php if ($galleryMsg): ?><div style="margin-bottom:16px;padding:12px 16px;border-radius:var(--radius-md);font-size:0.9rem;<?= $galleryMsg[0] === 'ok' ? 'background:var(--success-100);color:var(--success-600);' : 'background:#fee2e2;color:#b91c1c;' ?>"><?= e($galleryMsg[1]) ?></div><?php endif; ?>
<div class="admin-filters"><span style="color:var(--neutral-500);font-size:0.9rem;">Upload photos and videos of your restoration work.</span><div style="flex:1;"></div><button class="btn btn-primary" onclick="document.getElementById('galleryModal').style.display='flex'">+ Upload Media</button></div>
<div class="dash-card" style="padding:24px;"><?php if (empty($items)): ?><div class="admin-empty"><p>No media uploaded yet.</p></div><?php else: ?>
    <div class="gallery-grid"><?php foreach (gallery_groups($items) as $group): $item = $group[0]; $isCollage = count($group) > 1; ?>
        <div class="gallery-item-admin">
            <?php if ($isCollage): ?>
                <?= gallery_collage_html($group, true) ?>
            <?php elseif ($item['media_type'] === 'video'): ?><video src="<?= e(resolve_media_url($item['media_url'])) ?>" controls playsinline preload="metadata" style="width:100%;border-radius:var(--radius-md);"></video><?php else: ?><img src="<?= e(resolve_media_url($item['media_url'])) ?>" loading="lazy" alt="<?= e($item['title']) ?>" style="width:100%;border-radius:var(--radius-md);object-fit:cover;aspect-ratio:4/3;" /><?php endif; ?>
            <div style="padding:12px 0;"><div style="font-weight:600;font-size:0.9rem;color:var(--neutral-800);"><?= e($item['title'] ?: 'Untitled') ?></div>
            <?php if ($item['description']): ?><div style="font-size:0.82rem;color:var(--neutral-500);margin-top:4px;"><?= e($item['description']) ?></div><?php endif; ?>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;"><span style="font-size:0.72rem;color:var(--neutral-400);text-transform:uppercase;"><?= $isCollage ? 'Collage &middot; ' . count($group) . ' items' : e($item['media_type']) ?></span>
            <?php if ($isCollage): ?><a href="?tab=gallery&delete_collage=<?= e($item['collage_id']) ?>" class="btn btn-ghost btn-sm" style="color:var(--error-600);" onclick="return confirm('Delete this whole collage?')">Delete collage</a>
            <?php else: ?><a href="?tab=gallery&delete=<?= (int)$item['id'] ?>" class="btn btn-ghost btn-sm" style="color:var(--error-600);" onclick="return confirm('Delete this media?')">Delete</a><?php endif; ?></div></div>
        </div>
    <?php endforeach; ?></div>
<?php endif; ?></div>

<div id="galleryModal" class="modal-overlay" style="display:none;"><div class="modal" style="max-width:640px;">
    <div class="modal-header"><h2>Upload Media</h2><button type="button" class="modal-close" onclick="document.getElementById('galleryModal').style.display='none'">x</button></div>
    <form method="POST" action="?tab=gallery" enctype="multipart/form-data" id="galleryForm"><div class="modal-body">
        <div class="form-group"><label class="form-label">Title (optional)</label><input class="form-input" name="title" placeholder="e.g. Before &amp; After Restoration" /></div>
        <div class="form-group"><label class="form-label">Description (optional)</label><textarea class="form-textarea" name="description" placeholder="Describe the work..."></textarea></div>
        <div class="form-group"><label class="form-label">How should they be posted?</label>
            <label style="display:flex;gap:8px;align-items:flex-start;margin-bottom:6px;"><input type="radio" name="post_mode" value="individual" checked style="margin-top:4px;" /> <span><strong>Post individually</strong><br><small>Each photo/video becomes its own gallery post.</small></span></label>
            <label style="display:flex;gap:8px;align-items:flex-start;"><input type="radio" name="post_mode" value="collage" style="margin-top:4px;" /> <span><strong>Post as one collage</strong><br><small>Everything you add here (files and links) becomes a single post.</small></span></label></div>

        <div class="form-group"><label class="form-label">Photos and videos from your device</label>
            <label class="gal-drop" id="galDrop" for="galleryFiles">
                <input type="file" id="galleryFiles" name="media_files[]" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime,video/webm,.mov,.m4v" multiple hidden />
                <strong>Click to choose files, or drag and drop them here</strong>
                <small>JPG, PNG, WEBP, GIF, MP4, MOV, WEBM &middot; up to <?= (int)MAX_GALLERY_FILE_MB ?>MB each &middot; server limit <?= e(ini_get('upload_max_filesize')) ?> per file, <?= e(ini_get('post_max_size')) ?> per upload, <?= (int)$phpMaxFiles ?> files at a time</small>
            </label>
            <div id="galStatus" class="gal-status" aria-live="polite"></div>
            <div id="galPreview" class="gal-preview"></div>
        </div>

        <div class="form-group"><label class="form-label">Or paste links to photos/videos (one per line)</label>
            <textarea class="form-textarea" name="media_urls" id="galUrls" rows="3" placeholder="https://example.com/photo.jpg&#10;https://example.com/video.mp4"></textarea>
            <div style="display:flex;gap:8px;align-items:center;margin-top:6px;flex-wrap:wrap;"><small style="color:var(--neutral-500);">Use direct links that end in .jpg, .png, .mp4 ... Type of link:</small>
                <select class="form-select" name="url_type" style="width:auto;"><option value="">Detect automatically</option><option value="image">Photo</option><option value="video">Video</option></select></div>
        </div>

        <div id="galProgress" class="gal-progress" style="display:none;"><div class="gal-bar"><span id="galBar"></span></div><small id="galPct">Uploading...</small></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-ghost" id="galCancel" onclick="document.getElementById('galleryModal').style.display='none'">Cancel</button><button type="submit" id="galSubmit" class="btn btn-primary">Upload</button></div></form>
</div></div>
<style>
.gal-drop{display:flex;flex-direction:column;align-items:center;gap:6px;text-align:center;padding:22px 14px;border:2px dashed var(--neutral-300);border-radius:12px;background:var(--neutral-50);cursor:pointer}
.gal-drop.is-dragover{border-color:var(--accent-600);background:#fff8e8}
.gal-drop small{color:var(--neutral-500)}
.gal-status{margin-top:8px;font-size:.85rem;color:var(--neutral-600)}
.gal-status.is-error{color:#b91c1c}
.gal-preview{display:grid;grid-template-columns:repeat(auto-fill,minmax(84px,1fr));gap:8px;margin-top:8px}
.gal-preview:empty{display:none}
.gal-tile{position:relative;border:1px solid var(--neutral-200);border-radius:8px;overflow:hidden;background:#fff}
.gal-tile img,.gal-tile video{display:block;width:100%;aspect-ratio:1/1;object-fit:cover;background:#eee}
.gal-tile small{display:block;padding:2px 4px;font-size:.68rem;text-align:center;color:var(--neutral-500)}
.gal-tile .gal-rm{position:absolute;top:3px;right:3px;width:22px;height:22px;border:0;border-radius:50%;background:rgba(17,24,39,.75);color:#fff;cursor:pointer;line-height:22px;padding:0;font-size:15px}
.gal-tile .gal-rm:hover{background:#b91c1c}
.gal-bar{height:10px;background:var(--neutral-200);border-radius:99px;overflow:hidden}
.gal-bar span{display:block;height:100%;width:0;background:var(--accent-600);transition:width .15s}
</style>
<script>
(function() {
    var LIMIT_FILE = <?= (int)$phpFile ?>, LIMIT_POST = <?= (int)$phpPost ?>, LIMIT_APP = <?= (int)$maxBytes ?>, MAX_FILES = <?= (int)$phpMaxFiles ?>;
    var form = document.getElementById('galleryForm'), input = document.getElementById('galleryFiles');
    var drop = document.getElementById('galDrop'), grid = document.getElementById('galPreview'), status = document.getElementById('galStatus');
    var submitBtn = document.getElementById('galSubmit'), progress = document.getElementById('galProgress');
    var files = [], urls = [];
    var canRebuild = typeof DataTransfer !== 'undefined';

    function key(f) { return f.name + '|' + f.size + '|' + f.lastModified; }
    function total() { return files.reduce(function(n, f) { return n + f.size; }, 0); }
    function mb(n) { return (n / 1048576).toFixed(1) + ' MB'; }
    function say(msg, bad) { status.textContent = msg || ''; status.className = 'gal-status' + (bad ? ' is-error' : ''); }
    function summary() { return files.length ? files.length + ' file(s) selected, ' + mb(total()) : ''; }

    function sync() {
        if (!canRebuild) return;
        var dt = new DataTransfer();
        files.forEach(function(f) { dt.items.add(f); });
        input.files = dt.files;
    }
    function render() {
        urls.forEach(function(u) { URL.revokeObjectURL(u); }); urls = [];
        grid.innerHTML = '';
        files.forEach(function(f, i) {
            var isVideo = /^video\//.test(f.type) || /\.(mp4|m4v|mov|webm)$/i.test(f.name);
            var tile = document.createElement('div'); tile.className = 'gal-tile';
            var media = document.createElement(isVideo ? 'video' : 'img');
            var u = URL.createObjectURL(f); urls.push(u);
            media.src = u; if (isVideo) { media.muted = true; media.preload = 'metadata'; }
            var rm = document.createElement('button'); rm.type = 'button'; rm.className = 'gal-rm'; rm.innerHTML = '&times;'; rm.title = 'Remove';
            rm.addEventListener('click', function() { files.splice(i, 1); sync(); render(); say(summary()); });
            var cap = document.createElement('small'); cap.textContent = mb(f.size);
            tile.appendChild(media); tile.appendChild(rm); tile.appendChild(cap); grid.appendChild(tile);
        });
    }
    function add(list) {
        var problems = [];
        Array.prototype.slice.call(list).forEach(function(f) {
            if (!/\.(jpe?g|png|webp|gif|mp4|m4v|mov|webm)$/i.test(f.name)) { problems.push(f.name + ' is not a supported photo/video'); return; }
            if (LIMIT_FILE && f.size > LIMIT_FILE) { problems.push(f.name + ' (' + mb(f.size) + ') is over the server limit of ' + mb(LIMIT_FILE) + ' per file'); return; }
            if (f.size > LIMIT_APP) { problems.push(f.name + ' is over ' + mb(LIMIT_APP)); return; }
            if (files.some(function(x) { return key(x) === key(f); })) return;
            if (files.length >= MAX_FILES) { problems.push('Only ' + MAX_FILES + ' files can be uploaded at a time'); return; }
            if (LIMIT_POST && total() + f.size > LIMIT_POST - 1048576) { problems.push(f.name + ' would exceed the ' + mb(LIMIT_POST) + ' per-upload limit. Upload it separately'); return; }
            files.push(f);
        });
        sync(); render();
        var uniq = problems.filter(function(p, i) { return problems.indexOf(p) === i; });
        say(uniq.length ? uniq.join('. ') + '.' : summary(), uniq.length > 0);
    }

    input.addEventListener('change', function() { add(Array.from(input.files || [])); });
    if (canRebuild) {
        ['dragenter', 'dragover'].forEach(function(ev) { drop.addEventListener(ev, function(e) { e.preventDefault(); drop.classList.add('is-dragover'); }); });
        ['dragleave', 'drop'].forEach(function(ev) { drop.addEventListener(ev, function(e) { e.preventDefault(); drop.classList.remove('is-dragover'); }); });
        drop.addEventListener('drop', function(e) { if (e.dataTransfer && e.dataTransfer.files) add(e.dataTransfer.files); });
    }

    // Upload with a progress bar (big videos can take a while)
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        var hasUrls = document.getElementById('galUrls').value.trim() !== '';
        if (!files.length && !hasUrls) { say('Choose at least one photo/video, or paste a link.', true); return; }
        var fd = new FormData(form); fd.append('add_media', '1');
        var xhr = new XMLHttpRequest();
        xhr.open('POST', form.getAttribute('action'));
        submitBtn.disabled = true; submitBtn.textContent = 'Uploading...';
        progress.style.display = 'block';
        xhr.upload.onprogress = function(ev) {
            if (!ev.lengthComputable) return;
            var pct = Math.round(ev.loaded / ev.total * 100);
            document.getElementById('galBar').style.width = pct + '%';
            document.getElementById('galPct').textContent = pct < 100 ? 'Uploading... ' + pct + '%' : 'Saving...';
        };
        xhr.onload = function() {
            if (xhr.status >= 200 && xhr.status < 400) { window.location.href = '?tab=gallery'; return; }
            fail('The server returned an error (' + xhr.status + '). Please try again.');
        };
        xhr.onerror = function() { fail('The upload was interrupted. Check your connection and try again.'); };
        xhr.send(fd);
        function fail(msg) { submitBtn.disabled = false; submitBtn.textContent = 'Upload'; progress.style.display = 'none'; say(msg, true); }
    });
})();
</script>
