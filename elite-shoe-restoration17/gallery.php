<?php
require_once __DIR__ . '/includes/functions.php';
$items = fetch_all("SELECT * FROM gallery_media ORDER BY created_at DESC");
$pageTitle = 'Gallery - Elite Shoe Restoration';
$currentPage = 'gallery';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
    <div class="container">
        <div class="section-header">
            <span class="section-eyebrow">Our Work</span>
            <h2 class="section-title">Restoration Gallery</h2>
            <p class="section-subtitle">See the craftsmanship behind every pair we restore.</p>
        </div>

        <div style="display:flex;gap:8px;justify-content:center;margin-bottom:32px;">
            <button class="btn btn-sm btn-primary gallery-filter active" data-filter="all">All</button>
            <button class="btn btn-sm btn-secondary gallery-filter" data-filter="image">Photos</button>
            <button class="btn btn-sm btn-secondary gallery-filter" data-filter="video">Videos</button>
        </div>

        <?php if (empty($items)): ?>
            <div class="admin-empty">
                <p>No media yet. Check back soon!</p>
            </div>
        <?php else: ?>
            <div class="gallery-grid" id="galleryGrid">
                <?php foreach (gallery_groups($items) as $group): $item = $group[0]; $isCollage = count($group) > 1;
                    $types = array_values(array_unique(array_column($group, 'media_type')));
                    $payload = array_map(fn($g) => ['url' => resolve_media_url($g['media_url']), 'type' => $g['media_type']], $group); ?>
                    <div class="gallery-item" data-type="<?= e(implode(' ', $types)) ?>" data-url="<?= e(resolve_media_url($item['media_url'])) ?>" data-title="<?= e($item['title']) ?>" data-description="<?= e($item['description']) ?>" data-items="<?= e(json_encode($payload)) ?>" tabindex="0" role="button" aria-label="View <?= e($item['title'] ?: 'gallery item') ?>">
                        <?php if ($isCollage): ?>
                            <?= gallery_collage_html($group) ?>
                        <?php elseif ($item['media_type'] === 'video'): ?>
                            <div class="gallery-thumb-video">
                                <video src="<?= e(resolve_media_url($item['media_url'])) ?>" preload="metadata" muted playsinline></video>
                                <div class="gallery-play-overlay">
                                    <svg width="32" height="32" viewBox="0 0 24 24" fill="white"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                                </div>
                            </div>
                        <?php else: ?>
                            <img src="<?= e(resolve_media_url($item['media_url'])) ?>" alt="<?= e($item['title']) ?>" loading="lazy" />
                        <?php endif; ?>
                        <?php if ($item['title'] || $item['description']): ?>
                            <div class="gallery-caption">
                                <?php if ($item['title']): ?><div style="font-weight:600;font-size:0.9rem;"><?= e($item['title']) ?></div><?php endif; ?>
                                <?php if ($item['description']): ?><div style="font-size:0.82rem;color:var(--neutral-400);"><?= e($item['description']) ?></div><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<div id="lightbox" class="modal-overlay" style="display:none;background:rgba(0,0,0,0.85);" onclick="closeLightbox()">
    <div onclick="event.stopPropagation()" style="max-width:800px;width:90%;">
        <button type="button" class="gallery-lightbox-nav gallery-lightbox-prev" onclick="stepLightbox(-1)" aria-label="Previous item">&#10094;</button>
        <div id="lightboxContent"></div>
        <button type="button" class="gallery-lightbox-nav gallery-lightbox-next" onclick="stepLightbox(1)" aria-label="Next item">&#10095;</button>
        <div id="lightboxCounter" class="gallery-lightbox-counter"></div>
        <h3 id="lightboxTitle" style="color:white;text-align:center;margin-top:16px;display:none;"></h3>
        <p id="lightboxDesc" style="color:var(--neutral-300);text-align:center;margin-top:4px;display:none;"></p>
    </div>
</div>

<script>
var lightboxItems = [];
var lightboxIndex = 0;
var lightboxStarts = [];
function collectGalleryItems() {
    lightboxItems = []; lightboxStarts = [];
    Array.from(document.querySelectorAll('.gallery-item')).filter(function(el) { return el.style.display !== 'none'; }).forEach(function(el) {
        lightboxStarts.push({ el: el, start: lightboxItems.length });
        var list = [];
        try { list = JSON.parse(el.dataset.items || '[]'); } catch (e) {}
        if (!list.length) list = [{ url: el.dataset.url, type: el.dataset.type.split(' ')[0] || 'image' }];
        list.forEach(function(m) { lightboxItems.push({ url: m.url, type: m.type, title: el.dataset.title || '', desc: el.dataset.description || '' }); });
    });
}
function renderLightboxItem() {
    var item = lightboxItems[lightboxIndex];
    if (!item) return;
    var content = document.getElementById('lightboxContent');
    var titleEl = document.getElementById('lightboxTitle');
    var descEl = document.getElementById('lightboxDesc');
    content.innerHTML = '';
    if (item.type === 'video') {
        var video = document.createElement('video');
        video.src = item.url; video.controls = true; video.autoplay = true; video.playsInline = true;
        video.style.cssText = 'width:100%;border-radius:var(--radius-lg);';
        content.appendChild(video);
    } else {
        var image = document.createElement('img');
        image.src = item.url; image.alt = item.title;
        image.style.cssText = 'width:100%;max-height:70vh;object-fit:contain;border-radius:var(--radius-lg);';
        content.appendChild(image);
    }
    titleEl.textContent = item.title;
    titleEl.style.display = item.title ? 'block' : 'none';
    descEl.textContent = item.desc;
    descEl.style.display = item.desc ? 'block' : 'none';
    document.getElementById('lightboxCounter').textContent = (lightboxIndex + 1) + ' / ' + lightboxItems.length;
}
document.querySelectorAll('.gallery-item').forEach(function(item) {
    item.addEventListener('click', function() {
        openLightbox(item.dataset.url, item.dataset.type, item.dataset.title, item.dataset.description, item);
    });
    item.addEventListener('keydown', function(event) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            openLightbox(item.dataset.url, item.dataset.type, item.dataset.title, item.dataset.description, item);
        }
    });
});

function openLightbox(url, type, title, desc, clicked) {
    collectGalleryItems();
    
    lightboxIndex = 0;
    lightboxStarts.forEach(function(s) { if (s.el === clicked) lightboxIndex = s.start; });
    if (!lightboxItems.length) lightboxItems = [{url:url,type:type,title:title,desc:desc}];
    renderLightboxItem();
    document.getElementById('lightbox').style.display = 'flex';
}
function stepLightbox(direction) {
    if (!lightboxItems.length) return;
    lightboxIndex = (lightboxIndex + direction + lightboxItems.length) % lightboxItems.length;
    renderLightboxItem();
}
function closeLightbox() {
    document.getElementById('lightbox').style.display = 'none';
    document.getElementById('lightboxContent').innerHTML = '';
}
var lightboxTouchStartX = 0;
document.getElementById('lightboxContent').addEventListener('touchstart', function(e) {
    if (e.changedTouches.length) lightboxTouchStartX = e.changedTouches[0].clientX;
}, {passive:true});
document.getElementById('lightboxContent').addEventListener('touchend', function(e) {
    if (!e.changedTouches.length) return;
    var delta = e.changedTouches[0].clientX - lightboxTouchStartX;
    if (Math.abs(delta) > 45) stepLightbox(delta < 0 ? 1 : -1);
}, {passive:true});
document.querySelectorAll('.gallery-filter').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.gallery-filter').forEach(function(b) {
            b.classList.remove('btn-primary'); b.classList.add('btn-secondary');
        });
        btn.classList.remove('btn-secondary'); btn.classList.add('btn-primary');
        var filter = btn.dataset.filter;
        document.querySelectorAll('.gallery-item').forEach(function(item) {
            if (filter === 'all' || item.dataset.type.split(' ').indexOf(filter) >= 0) {
                item.style.display = '';
            } else {
                item.style.display = 'none';
            }
        });
    });
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
