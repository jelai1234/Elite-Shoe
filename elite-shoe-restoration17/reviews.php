<?php
require_once __DIR__ . '/includes/functions.php';

$reviews = fetch_all("SELECT * FROM reviews WHERE is_approved = 1 ORDER BY created_at DESC");
$avgRating = null;
if (count($reviews) > 0) {
    $sum = 0;
    foreach ($reviews as $r) $sum += $r['rating'];
    $avgRating = number_format($sum / count($reviews), 1);
}

$success = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['reviewer_name'] ?? '');
    $rating = (int)($_POST['rating'] ?? 5);
    $comment = trim($_POST['comment'] ?? '');

    if (!$name || !$comment) {
        $error = 'Name and comment are required';
    } elseif ($rating < 1 || $rating > 5) {
        $error = 'Rating must be between 1 and 5';
    } else {
        $ok = execute_query(
            "INSERT INTO reviews (reviewer_name, rating, comment) VALUES (?, ?, ?)",
            'sis', [$name, $rating, $comment]
        );
        if ($ok) {
            $success = true;
            $reviews = fetch_all("SELECT * FROM reviews WHERE is_approved = 1 ORDER BY created_at DESC");
            $sum = 0;
            foreach ($reviews as $r) $sum += $r['rating'];
            $avgRating = count($reviews) > 0 ? number_format($sum / count($reviews), 1) : null;
        } else {
            $error = 'Could not submit review. Please try again.';
        }
    }
}

$pageTitle = 'Reviews - Elite Shoe Restoration';
$currentPage = 'reviews';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
    <div class="container">
        <div class="section-header">
            <span class="section-eyebrow">Customer Feedback</span>
            <h2 class="section-title">Reviews &amp; Comments</h2>
            <p class="section-subtitle">
                <?= $avgRating ? "Average rating: {$avgRating} / 5 from " . count($reviews) . " reviews" : 'Share your experience with Elite Shoe Restoration' ?>
            </p>
        </div>

        <div class="reviews-layout">
            <div class="reviews-list">
                <?php if (empty($reviews)): ?>
                    <div class="admin-empty">
                        <p>No reviews yet. Be the first to leave one!</p>
                    </div>
                <?php else: ?>
                    <div style="display:flex;flex-direction:column;gap:16px;">
                        <?php foreach ($reviews as $r): ?>
                            <div class="review-card">
                                <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8px;">
                                    <div>
                                        <div style="font-weight:600;color:var(--neutral-800);"><?= e($r['reviewer_name']) ?></div>
                                        <div style="display:flex;gap:2px;margin-top:4px;">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <span style="color:<?= $i <= $r['rating'] ? 'var(--accent-500)' : 'var(--neutral-300)' ?>;">&starf;</span>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                    <span style="font-size:0.78rem;color:var(--neutral-400);"><?= format_date($r['created_at']) ?></span>
                                </div>
                                <p style="color:var(--neutral-600);font-size:0.92rem;"><?= e($r['comment']) ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="review-form-wrap">
                <h3 style="color:var(--primary-800);margin-bottom:16px;font-size:1.15rem;">Leave a Review</h3>
                <?php if ($success): ?>
                    <div class="form-success" style="margin-bottom:16px;padding:12px 16px;">
                        Thank you! Your review has been submitted.
                    </div>
                <?php endif; ?>
                <form method="POST" action="reviews.php">
                    <div class="form-group">
                        <label class="form-label">Your Name <span class="req">*</span></label>
                        <input class="form-input" name="reviewer_name" value="<?= e($_POST['reviewer_name'] ?? '') ?>" placeholder="Juan Dela Cruz" />
                    </div>
                    <div class="form-group">
                        <label class="form-label">Rating</label>
                        <div style="display:flex;gap:6px;" id="starRating">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <button type="button" class="star-btn" data-val="<?= $i ?>" style="background:none;border:none;padding:2px;cursor:pointer;font-size:24px;color:<?= $i <= 5 ? 'var(--accent-500)' : 'var(--neutral-300)' ?>;">&starf;</button>
                            <?php endfor; ?>
                        </div>
                        <input type="hidden" name="rating" id="ratingInput" value="5" />
                    </div>
                    <div class="form-group">
                        <label class="form-label">Comment <span class="req">*</span></label>
                        <textarea class="form-textarea" name="comment" placeholder="Tell us about your experience..."></textarea>
                    </div>
                    <?php if ($error): ?><div class="form-error" style="margin-bottom:12px;"><?= e($error) ?></div><?php endif; ?>
                    <button type="submit" class="btn btn-primary" style="width:100%;">Submit Review</button>
                </form>
            </div>
        </div>
    </div>
</section>
<script>
document.querySelectorAll('.star-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var val = parseInt(btn.dataset.val);
        document.getElementById('ratingInput').value = val;
        document.querySelectorAll('.star-btn').forEach(function(b) {
            var bVal = parseInt(b.dataset.val);
            b.style.color = bVal <= val ? 'var(--accent-500)' : 'var(--neutral-300)';
        });
    });
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
