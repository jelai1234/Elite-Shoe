<?php
require_once __DIR__ . '/includes/functions.php';

$services = get_services_ordered(true);
$requestedService = trim($_GET['service'] ?? '');
$slots = time_slots();
$deliveries = delivery_types();
auto_toggle_discounts();

$success = null;
$errors = [];
$appliedDiscount = null;
$promoError = '';

// Handle promo code check via AJAX (accepts one or more services)
if (($_GET['action'] ?? '') === 'check_promo') {
    $code = trim($_GET['code'] ?? '');
    $names = $_GET['services'] ?? ($_GET['service'] ?? []);
    if (!is_array($names)) $names = [$names];
    $names = array_values(array_filter(array_map('trim', $names)));
    if (!$code || !$names) {
        json_response(['valid' => false, 'message' => 'Missing code or service']);
    }
    $discount = validate_promo_code_for_services($code, $names);
    if ($discount) {
        json_response([
            'valid' => true,
            'discount' => [
                'id' => $discount['id'],
                'title' => $discount['title'],
                'discount_type' => $discount['discount_type'],
                'value' => (float)$discount['value'],
                'service_type_id' => $discount['service_type_id'] !== null ? (int)$discount['service_type_id'] : null
            ]
        ]);
    }
    json_response(['valid' => false, 'message' => 'Invalid or expired promo code for the selected services']);
}

// When the photos are bigger than the server allows, PHP drops the whole form. Detect that and explain it.
$postTooBig = $_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
$postLimitBytes = php_ini_bytes(ini_get('post_max_size'));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$postTooBig) {
    $form = [
        'customer_name'    => trim($_POST['customer_name'] ?? ''),
        'customer_phone'   => trim($_POST['customer_phone'] ?? ''),
        'customer_email'   => trim($_POST['customer_email'] ?? ''),
        'address'          => trim($_POST['address'] ?? ''),
        'num_pairs'        => (int)($_POST['num_pairs'] ?? 1),
        'shoe_brand'       => trim($_POST['shoe_brand'] ?? ''),
        'service_type'     => trim($_POST['service_type'] ?? ''),
        'shoe_description' => trim($_POST['shoe_description'] ?? ''),
        'appointment_date' => trim($_POST['appointment_date'] ?? ''),
        'appointment_time' => trim($_POST['appointment_time'] ?? ''),
        'delivery_type'    => trim($_POST['delivery_type'] ?? 'dropoff'),
        'promo_code'       => strtoupper(trim($_POST['promo_code'] ?? ($_GET['promo'] ?? ''))),
    ];
    $form['customer_phone'] = preg_replace('/\s+/', '', $form['customer_phone']);

    // Additional service types (name + number of pairs for each)
    $extraNames = (array)($_POST['extra_service'] ?? []);
    $extraPairs = (array)($_POST['extra_pairs'] ?? []);
    $extraBrands = (array)($_POST['extra_brand'] ?? []);
    $extraLines = [];
    foreach ($extraNames as $i => $n) {
        $n = trim((string)$n);
        if ($n === '') continue;
        $brandX = trim((string)($extraBrands[$i] ?? ''));
        if ($brandX === '') $errors['extra_service'] = 'Please enter the shoe brand for each additional service.';
        $extraLines[] = ['name' => $n, 'pairs' => max(1, (int)($extraPairs[$i] ?? 1)), 'brand' => $brandX];
    }

    // Validation
    if (!$form['customer_name']) $errors['customer_name'] = 'Your name is required';
    if (!$form['customer_phone']) $errors['customer_phone'] = 'Your number is required';
    elseif (!preg_match('/^\d{11}$/', $form['customer_phone'])) $errors['customer_phone'] = 'Enter exactly 11 digits (e.g. 09123456789)';
    if (!$form['customer_email']) $errors['customer_email'] = 'Email is required';
    elseif (!filter_var($form['customer_email'], FILTER_VALIDATE_EMAIL)) $errors['customer_email'] = 'Enter a valid email';
    if (!$form['address']) $errors['address'] = 'Address is required';
    if ($form['num_pairs'] < 1) $errors['num_pairs'] = 'Enter at least 1 pair';
    if (!$form['shoe_brand']) $errors['shoe_brand'] = 'Shoe brand is required';
    if (!$form['service_type']) $errors['service_type'] = 'Select a service';
    if (!$form['shoe_description']) $errors['shoe_description'] = 'Tell us about your shoes';
    if (!$form['appointment_date']) $errors['appointment_date'] = 'Pick a date from the calendar';
    if (!$form['appointment_time']) $errors['appointment_time'] = 'Select a time';

    if (empty($errors)) {
        // Build service lines (primary + extras) and calculate total cost
        $byName = [];
        foreach ($services as $sv) $byName[$sv['name']] = $sv;
        $serviceLines = [];
        $lineInput = array_merge([['name' => $form['service_type'], 'pairs' => $form['num_pairs'], 'brand' => $form['shoe_brand']]], $extraLines);
        foreach ($lineInput as $li) {
            if (!isset($byName[$li['name']])) { $errors['service_type'] = 'Select a valid service'; continue; }
            $sv = $byName[$li['name']];
            $price = get_effective_price($sv);
            $serviceLines[] = ['id' => (int)$sv['id'], 'name' => $sv['name'], 'pairs' => (int)$li['pairs'], 'brand' => $li['brand'] ?? '', 'price' => $price, 'subtotal' => round($price * (int)$li['pairs'], 2)];
        }
        $totalCost = 0;
        foreach ($serviceLines as $l) $totalCost += $l['subtotal'];
        $totalPairs = 0;
        foreach ($serviceLines as $l) $totalPairs += $l['pairs'];
        $discountAmount = 0;
        $discountId = null;

        // Validate promo code if provided
        if ($form['promo_code'] && empty($errors)) {
            $discount = validate_promo_code_for_services($form['promo_code'], array_column($serviceLines, 'name'));
            if ($discount) {
                $discountAmount = calculate_discount_for_lines($discount, $serviceLines);
                $discountId = $discount['id'];
                $totalCost -= $discountAmount;
                $totalCost = round($totalCost, 2);
            } else {
                $promoError = 'Invalid or expired promo code for the selected services';
                $errors['promo_code'] = $promoError;
            }
        }

        if (empty($errors)) {
            $form['service_lines'] = $serviceLines;
            $form['num_pairs'] = $totalPairs;
            $extraJson = $extraLines ? json_encode(array_map(function ($l) { return ['name' => $l['name'], 'pairs' => $l['pairs'], 'brand' => $l['brand'], 'price' => $l['price']]; }, array_slice($serviceLines, 1))) : null;
            $depositAmount = round($totalCost * 0.5, 2);
            $form['total_cost'] = $totalCost;
            $form['deposit_amount'] = $depositAmount;
            $form['discount_amount'] = $discountAmount;
            $form['discount_id'] = $discountId;

            $code = unique_tracking_code();

            // Save shoe photos
            $shoePhotos = save_multiple_uploads('shoe_photos', 'shoe-photos', $code);
            $shoePhotosJson = !empty($shoePhotos) ? json_encode($shoePhotos) : null;

            // Save payment screenshot
            $paymentScreenshotUrl = save_uploaded_file('payment_screenshot', 'payment-screenshots', $code);

            $paymentStatus = $paymentScreenshotUrl ? 'partial' : 'unpaid';

            $id = insert_query(
                "INSERT INTO shoe_bookings (tracking_code, customer_name, customer_email, customer_phone, address, num_pairs, shoe_brand, service_type, extra_services, shoe_description, appointment_date, appointment_time, delivery_type, total_cost, deposit_amount, shoe_photos, payment_screenshot_url, discount_id, promo_code, discount_amount, payment_status, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Request received')",
                'sssssisssssssddssisds',
                [
                    $code, $form['customer_name'], $form['customer_email'], $form['customer_phone'],
                    $form['address'], $form['num_pairs'], $form['shoe_brand'], $form['service_type'], $extraJson,
                    $form['shoe_description'], $form['appointment_date'], $form['appointment_time'],
                    $form['delivery_type'], $totalCost, $depositAmount, $shoePhotosJson,
                    $paymentScreenshotUrl, $discountId, $form['promo_code'] ?: null,
                    $discountAmount, $paymentStatus
                ]
            );

            if ($id) {
                execute_query(
                    "INSERT INTO shoe_repair_updates (booking_id, status, note) VALUES (?, 'Request received', 'Your booking has been received. Our team will review it shortly.')",
                    'i', [$id]
                );
                // Record the upfront deposit in the payments table so the remaining
                // balance everywhere (admin, staff, customer tracking) reflects it.
                if ($depositAmount > 0) {
                    insert_query(
                        "INSERT INTO payments (booking_id, amount, method, status, recorded_by) VALUES (?, ?, 'gcash', 'pending', NULL)",
                        'id', [$id, $depositAmount]
                    );
                }
                $mailError = null;
                $mailSent = send_booking_email($form['customer_email'], $code, $form, $mailError);
                $success = ['skipped' => $uploadSkipped ?? [], 'code' => $code, 'name' => $form['customer_name'], 'email' => $form['customer_email'], 'mail_sent' => $mailSent, 'mail_error' => $mailError];
            } else {
                $errors['submit'] = 'Something went wrong. Please try again.';
            }
        }
    }
}

// Build only the active promo codes that apply to each service.
$servicePromoMap = [];
foreach ($services as $serviceRow) {
    $servicePromos = get_discounts_for_service($serviceRow['name']);
    $codes = array_values(array_filter($servicePromos, function ($promo) {
        return !empty($promo['code']);
    }));
    if ($codes) {
        $servicePromoMap[$serviceRow['name']] = true;
    }
}

$pageTitle = 'Book a Repair - Elite Shoe Restoration';
$currentPage = 'booking';
include __DIR__ . '/includes/header.php';
?>

<?php if ($success): ?>
<section class="booking-section">
    <div class="container">
        <div class="booking-card">
            <div style="text-align:center;margin-bottom:32px;">
                <div style="width:64px;height:64px;border-radius:50%;background:var(--success-100);color:var(--success-600);display:flex;align-items:center;justify-content:center;margin:0 auto 20px;">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/></svg>
                </div>
                <h1>Booking Confirmed</h1>
                <p class="subtitle">Thank you, <?= e($success['name']) ?>. Your repair request has been received.</p>
            </div>
            <div class="form-success" style="text-align:center;font-size:1rem;">
                <strong>Your Tracking ID</strong>
                Save this code to follow your repair progress.
                <div style="margin-top:12px;">
                    <code><?= e($success['code']) ?></code>
                </div>
            </div>
            <?php if (!empty($success['skipped'])): ?>
            <p style="text-align:center;color:var(--error-600);font-size:0.88rem;margin-top:12px;">Some photos could not be uploaded: <?= e(implode('; ', $success['skipped'])) ?>. You can send them to us through the chat.</p>
            <?php endif; ?>
            <?php if (!empty($form['discount_amount']) && $form['discount_amount'] > 0): ?>
            <div style="max-width:360px;margin:20px auto 0;background:var(--neutral-50);border:1px solid var(--neutral-200);border-radius:var(--radius-md);padding:14px 18px;text-align:left;">
                <div style="display:flex;justify-content:space-between;font-size:0.9rem;color:var(--neutral-500);"><span>Original Price</span><span style="text-decoration:line-through;"><?= format_peso($form['total_cost'] + $form['discount_amount']) ?></span></div>
                <div style="display:flex;justify-content:space-between;font-size:0.9rem;color:var(--success-600);font-weight:600;"><span>Discount<?= !empty($form['promo_code']) ? ' (' . e($form['promo_code']) . ')' : '' ?></span><span>-<?= format_peso($form['discount_amount']) ?></span></div>
                <div style="display:flex;justify-content:space-between;font-weight:700;border-top:1px solid var(--neutral-200);margin-top:6px;padding-top:6px;"><span>Total Cost</span><span><?= format_peso($form['total_cost']) ?></span></div>
                <?php if (!empty($form['deposit_amount']) && $form['deposit_amount'] > 0): ?>
                <div style="display:flex;justify-content:space-between;font-size:0.88rem;color:var(--accent-700);margin-top:4px;"><span>50% Deposit Due</span><span><?= format_peso($form['deposit_amount']) ?></span></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <p style="text-align:center;color:var(--neutral-500);font-size:0.88rem;margin-top:16px;">
                <?php if (!empty($success['mail_sent'])): ?>
                    A copy of your booking, including your tracking ID, has been sent to <strong><?= e($success['email']) ?></strong>.
                <?php else: ?>
                    Your booking is saved. Your email copy is queued and will be sent to <strong><?= e($success['email']) ?></strong> automatically. Please save your tracking ID above.
                <?php endif; ?>
            </p>
            <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;margin-top:20px;">
                <a href="track.php" class="btn btn-primary">Track My Repair &rarr;</a>
                <a href="booking.php" class="btn btn-secondary">Book Another</a>
            </div>
        </div>
    </div>
</section>
<?php else: ?>
<section class="booking-section">
    <div class="container">
        <div class="booking-card">
            <h1>Book a Repair</h1>
            <p class="subtitle">
                Fill in the details below and pick an available date. We'll generate a tracking ID
                so you can follow your repair from start to finish.
            </p>
            <p style="font-size:0.85rem;color:var(--neutral-500);margin-bottom:24px;padding:10px 14px;background:var(--neutral-100);border-radius:var(--radius-sm);">
                Shop hours: 10 AM &ndash; 8 PM, Monday to Saturday. Sundays by appointment only.<br>
                A 50% deposit is required at booking to secure your slot.
            </p>


            <form method="POST" action="booking.php" id="bookingForm" enctype="multipart/form-data">
                <?php if (!empty($postTooBig)): ?>
                    <div class="form-error" style="margin-bottom:16px;padding:12px 14px;background:#fee2e2;border-radius:8px;">Your photos are too large to send all at once (the server accepts up to <?= e(ini_get('post_max_size')) ?> per booking). Please choose fewer or smaller photos and try again.</div>
                <?php endif; ?>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Name <span class="req">*</span></label>
                        <input class="form-input" name="customer_name" value="<?= e($_POST['customer_name'] ?? '') ?>" placeholder="Enter your name" />
                        <?php if (isset($errors['customer_name'])): ?><div class="form-error"><?= e($errors['customer_name']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Number <span class="req">*</span></label>
                        <input class="form-input" type="tel" name="customer_phone" id="customerPhone" inputmode="numeric" maxlength="11" minlength="11" pattern="[0-9]{11}" title="Enter exactly 11 digits" value="<?= e($_POST['customer_phone'] ?? '') ?>" placeholder="09XXXXXXXXX (11 digits)" autocomplete="tel" />
                        <?php if (isset($errors['customer_phone'])): ?><div class="form-error"><?= e($errors['customer_phone']) ?></div><?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Email <span class="req">*</span></label>
                    <input class="form-input" type="email" name="customer_email" value="<?= e($_POST['customer_email'] ?? '') ?>" placeholder="Enter you email" />
                    <?php if (isset($errors['customer_email'])): ?><div class="form-error"><?= e($errors['customer_email']) ?></div><?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label">Address <span class="req">*</span></label>
                    <textarea class="form-textarea" name="address" placeholder="Enter your full address"><?= e($_POST['address'] ?? '') ?></textarea>
                    <?php if (isset($errors['address'])): ?><div class="form-error"><?= e($errors['address']) ?></div><?php endif; ?>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">No. of Pairs <span class="req">*</span> <span id="pairsHint" style="font-weight:400;color:var(--neutral-500);"></span></label>
                        <input class="form-input" type="number" min="1" name="num_pairs" id="numPairs" value="<?= e($_POST['num_pairs'] ?? '1') ?>" />
                        <?php if (isset($errors['num_pairs'])): ?><div class="form-error"><?= e($errors['num_pairs']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Shoe Brand <span class="req">*</span></label>
                        <input class="form-input" name="shoe_brand" value="<?= e($_POST['shoe_brand'] ?? '') ?>" placeholder="e.g. Nike, Adidas, Leather Oxford" />
                        <?php if (isset($errors['shoe_brand'])): ?><div class="form-error"><?= e($errors['shoe_brand']) ?></div><?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Service Type <span class="req">*</span></label>
                    <select class="form-select" name="service_type" id="serviceType">
                        <option value="">Select a service...</option>
                        <?php foreach (group_services_by_category($services) as $catName => $catServices): ?>
                        <optgroup label="<?= e($catName) ?>">
                            <?php foreach ($catServices as $s): ?>
                            <option value="<?= e($s['name']) ?>" <?= ($_POST['service_type'] ?? $requestedService) === $s['name'] ? 'selected' : '' ?> data-price="<?= (float)$s['price'] ?>" data-sale-price="<?= $s['sale_price'] !== null ? (float)$s['sale_price'] : '' ?>">
                                <?= e($s['name']) ?> &mdash; <?= format_peso(get_effective_price($s)) ?>
                            </option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['service_type'])): ?><div class="form-error"><?= e($errors['service_type']) ?></div><?php endif; ?>
                </div>

                <div class="form-group" id="extraServiceBox" style="background:var(--neutral-50);border:1px dashed var(--neutral-300);border-radius:var(--radius-md);padding:14px;">
                    <div style="font-weight:600;margin-bottom:4px;">Do your other pairs need a different service type?</div>
                    <p style="font-size:0.85rem;color:var(--neutral-500);margin-bottom:10px;">Not every pair needs the same service. The pairs entered above use the service selected above. Add another service type and tell us how many pairs it is for and the shoe brand.</p>
                    <div id="extraServiceList"></div>
                    <?php if (isset($errors['extra_service'])): ?><div class="form-error"><?= e($errors['extra_service']) ?></div><?php endif; ?>
                    <button type="button" class="btn btn-secondary btn-sm" id="addServiceBtn">+ Yes, add another service type</button>
                </div>

                <div class="form-group" id="promoCodeGroup" style="display:none;">
                    <label class="form-label">Promo Code (optional)</label>
                    <div style="display:flex;gap:8px;">
                        <input class="form-input" type="text" name="promo_code" id="promoCode" value="<?= e($_POST['promo_code'] ?? ($_GET['promo'] ?? '')) ?>" placeholder="Enter promo code" style="text-transform:uppercase;letter-spacing:1px;" />
                        <button type="button" class="btn btn-secondary" id="applyPromoBtn" onclick="checkPromo()">Apply</button>
                    </div>
                    <div id="promoResult" style="font-size:0.85rem;margin-top:6px;"></div>
                    <?php if (isset($errors['promo_code'])): ?><div class="form-error"><?= e($errors['promo_code']) ?></div><?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label">Shoe Description <span class="req">*</span></label>
                    <textarea class="form-textarea" name="shoe_description" placeholder="e.g. Black leather Oxford, sole worn through at the heel"><?= e($_POST['shoe_description'] ?? '') ?></textarea>
                    <?php if (isset($errors['shoe_description'])): ?><div class="form-error"><?= e($errors['shoe_description']) ?></div><?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label">Upload Shoe Photos <span style="font-weight:400;color:var(--neutral-500);">(optional, up to <?= (int)MAX_BOOKING_PHOTOS ?>)</span></label>
                    <p class="upload-help">Upload pictures of your shoes so our team can assess the condition before your appointment. You can add photos a few at a time.</p>
                    <label class="upload-dropzone" for="shoePhotos" id="shoePhotosDrop">
                        <input type="file" name="shoe_photos[]" id="shoePhotos" accept="image/jpeg,image/png,image/webp" multiple hidden />
                        <span class="upload-icon" aria-hidden="true">&#8679;</span>
                        <strong>Click to choose photos, or drag and drop them here</strong>
                        <span class="upload-hint">JPG, PNG, WEBP &middot; up to <?= (int)MAX_BOOKING_PHOTO_MB ?>MB each &middot; max <?= (int)MAX_BOOKING_PHOTOS ?> photos</span>
                    </label>
                    <div class="upload-status" id="shoePhotosStatus" aria-live="polite"></div>
                    <div class="photo-grid" id="shoePhotosPreview"></div>
                </div>
                <div class="form-group">
                    <label class="form-label">Payment Screenshot <span style="font-weight:400;color:var(--neutral-500);">(optional)</span></label>
                    <p class="upload-help">▱ &nbsp;Upload a screenshot of your payment so our team can verify it faster.</p>
                    <label class="upload-dropzone" for="paymentScreenshot" id="paymentScreenshotDrop">
                        <input type="file" name="payment_screenshot" id="paymentScreenshot" accept="image/jpeg,image/png,image/webp" hidden />
                        <span class="upload-icon" aria-hidden="true">⇧</span>
                        <strong>Click to upload payment screenshot</strong>
                        <span class="upload-hint">JPG, PNG, WEBP up to <?= (int)MAX_BOOKING_PHOTO_MB ?>MB</span>
                    </label>
                    <div class="upload-status" id="paymentScreenshotStatus" aria-live="polite"></div>
                    <div class="photo-grid" id="paymentScreenshotPreview"></div>
                </div>
                <div class="form-group">
                    <label class="form-label">Service Method <span class="req">*</span></label>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <?php foreach ($deliveries as $val => $label): ?>
                            <button type="button" class="btn btn-sm delivery-btn <?= ($_POST['delivery_type'] ?? 'dropoff') === $val ? 'btn-primary' : 'btn-secondary' ?>" data-val="<?= $val ?>" style="padding:10px 16px;"><?= $label ?></button>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="delivery_type" id="deliveryType" value="<?= e($_POST['delivery_type'] ?? 'dropoff') ?>" />
                </div>

                <div class="form-group">
                    <label class="form-label">Appointment Date <span class="req">*</span></label>
                    <div id="calendarContainer"></div>
                    <input type="hidden" name="appointment_date" id="appointmentDate" value="<?= e($_POST['appointment_date'] ?? '') ?>" />
                    <?php if (isset($errors['appointment_date'])): ?><div class="form-error"><?= e($errors['appointment_date']) ?></div><?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label">Preferred Time <span class="req">*</span></label>
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;color:var(--neutral-500);font-size:0.85rem;">
                        Select a time slot (10 AM &ndash; 8 PM)
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(80px,1fr));gap:8px;">
                        <?php foreach ($slots as $t): ?>
                            <button type="button" class="btn btn-sm time-btn <?= ($_POST['appointment_time'] ?? '') === $t ? 'btn-primary' : 'btn-secondary' ?>" data-val="<?= $t ?>" style="padding:8px 4px;font-size:0.82rem;"><?= $t ?></button>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="appointment_time" id="appointmentTime" value="<?= e($_POST['appointment_time'] ?? '') ?>" />
                    <?php if (isset($errors['appointment_time'])): ?><div class="form-error"><?= e($errors['appointment_time']) ?></div><?php endif; ?>
                </div>


                <div id="priceSummary" style="background:var(--neutral-50);border:1px solid var(--neutral-200);border-radius:var(--radius-md);padding:16px;margin-bottom:20px;display:none;">
                    <div style="display:flex;justify-content:space-between;padding:4px 0;font-size:0.9rem;">
                        <span>Service Price:</span><span id="summaryPrice">&mdash;</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:4px 0;font-size:0.9rem;">
                        <span>Total Pairs:</span><span id="summaryPairs">&mdash;</span>
                    </div>
                    <div id="summaryLines" style="font-size:0.85rem;color:var(--neutral-600);padding:2px 0 4px;"></div>
                    <div id="summaryDiscountRow" style="display:flex;justify-content:space-between;padding:4px 0;font-size:0.9rem;display:none;color:var(--success-600);">
                        <span>Discount:</span><span id="summaryDiscount">&mdash;</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:8px 0;font-weight:700;font-size:1rem;border-top:1px solid var(--neutral-200);margin-top:8px;">
                        <span>Total:</span><span id="summaryTotal">&mdash;</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:4px 0;font-size:0.88rem;color:var(--accent-700);">
                        <span>50% Deposit Due:</span><span id="summaryDeposit">&mdash;</span>
                    </div>
                </div>

                <?php if (isset($errors['submit'])): ?><div class="form-error" style="margin-bottom:16px;"><?= e($errors['submit']) ?></div><?php endif; ?>

                <button type="submit" class="btn btn-primary" style="width:100%;">Confirm Booking</button>
            </form>
        </div>
    </div>
</section>
<script src="assets/js/calendar.js"></script>
<script>
var appliedDiscount = null;
var SERVICES = <?= json_encode(array_map(function ($sv) { return ['id' => (int)$sv['id'], 'name' => $sv['name'], 'category' => $sv['category'], 'price' => get_effective_price($sv), 'label' => $sv['name'] . ' — ' . format_peso(get_effective_price($sv))]; }, $services), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
var SERVICE_BY_NAME = {};
SERVICES.forEach(function(sv) { SERVICE_BY_NAME[sv.name] = sv; });
var initialExtras = <?= json_encode(array_map(null, array_values((array)($_POST['extra_service'] ?? [])), array_values((array)($_POST['extra_pairs'] ?? [])), array_values((array)($_POST['extra_brand'] ?? []))), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

function peso(n) { return '\u20b1' + n.toFixed(2); }

// Collect every chosen service line (primary + extras)
function getLines() {
    var lines = [];
    var primary = document.getElementById('serviceType').value;
    var pairs = Math.max(1, parseInt(document.getElementById('numPairs').value) || 1);
    if (primary && SERVICE_BY_NAME[primary]) lines.push({ sv: SERVICE_BY_NAME[primary], pairs: pairs });
    document.querySelectorAll('#extraServiceList .extra-row').forEach(function(row) {
        var name = row.querySelector('select').value;
        var p = Math.max(1, parseInt(row.querySelector('input').value) || 1);
        if (name && SERVICE_BY_NAME[name]) lines.push({ sv: SERVICE_BY_NAME[name], pairs: p });
    });
    return lines;
}

function addExtraRow(name, pairs, brand) {
    var row = document.createElement('div');
    row.className = 'extra-row';
    row.style.cssText = 'display:flex;gap:8px;align-items:center;margin-bottom:8px;flex-wrap:wrap;';
    var sel = document.createElement('select');
    sel.name = 'extra_service[]'; sel.className = 'form-select'; sel.style.cssText = 'flex:2;min-width:180px;';
    var o0 = document.createElement('option'); o0.value = ''; o0.textContent = 'Select another service...'; sel.appendChild(o0);
    var groups = {};
    SERVICES.forEach(function(sv) {
        var g = groups[sv.category];
        if (!g) { g = document.createElement('optgroup'); g.label = sv.category; groups[sv.category] = g; sel.appendChild(g); }
        var o = document.createElement('option'); o.value = sv.name; o.textContent = sv.label; if (sv.name === name) o.selected = true; g.appendChild(o);
    });
    var num = document.createElement('input');
    num.type = 'number'; num.min = '1'; num.name = 'extra_pairs[]'; num.className = 'form-input'; num.style.cssText = 'flex:1;min-width:90px;max-width:120px;'; num.value = pairs || 1; num.title = 'Pairs for this service';
    var br = document.createElement('input');
    br.type = 'text'; br.name = 'extra_brand[]'; br.className = 'form-input'; br.placeholder = 'Shoe brand (e.g. Nike)'; br.required = true; br.maxLength = 100; br.value = brand || ''; br.style.cssText = 'flex:1 1 100%;';
    var lbl = document.createElement('span'); lbl.textContent = 'pair(s)'; lbl.style.cssText = 'font-size:0.85rem;color:var(--neutral-500);';
    var rm = document.createElement('button');
    rm.type = 'button'; rm.className = 'btn btn-ghost btn-sm'; rm.textContent = 'Remove'; rm.style.color = 'var(--error-600)';
    rm.addEventListener('click', function() { row.remove(); onServicesChanged(); });
    sel.addEventListener('change', onServicesChanged);
    num.addEventListener('input', onServicesChanged);
    row.appendChild(sel); row.appendChild(num); row.appendChild(lbl); row.appendChild(rm); row.appendChild(br);
    document.getElementById('extraServiceList').appendChild(row);
    onServicesChanged();
}

function discountAmountFor(lines) {
    if (!appliedDiscount) return 0;
    var base = 0;
    lines.forEach(function(l) {
        if (appliedDiscount.service_type_id === null || appliedDiscount.service_type_id === l.sv.id) base += l.sv.price * l.pairs;
    });
    if (appliedDiscount.discount_type === 'percent') return Math.round(base * appliedDiscount.value / 100 * 100) / 100;
    return Math.min(appliedDiscount.value, base);
}

function updatePriceSummary() {
    var lines = getLines();
    var summary = document.getElementById('priceSummary');
    if (!lines.length) { summary.style.display = 'none'; return; }
    var total = 0, pairs = 0, desc = [];
    lines.forEach(function(l) { total += l.sv.price * l.pairs; pairs += l.pairs; desc.push(l.sv.name + ' \u00d7 ' + l.pairs + ' = ' + peso(l.sv.price * l.pairs)); });
    var discountAmt = discountAmountFor(lines);
    total = Math.round((total - discountAmt) * 100) / 100;
    var deposit = Math.round(total * 0.5 * 100) / 100;
    summary.style.display = 'block';
    document.getElementById('summaryPrice').textContent = lines.length > 1 ? lines.length + ' services' : peso(lines[0].sv.price);
    document.getElementById('summaryPairs').textContent = pairs;
    document.getElementById('summaryLines').innerHTML = desc.map(function(d) { return '<div>' + d.replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</div>'; }).join('');
    document.getElementById('summaryTotal').textContent = peso(total);
    document.getElementById('summaryDeposit').textContent = peso(deposit);
    var row = document.getElementById('summaryDiscountRow');
    if (discountAmt > 0) { row.style.display = 'flex'; document.getElementById('summaryDiscount').textContent = '-' + peso(discountAmt); }
    else row.style.display = 'none';
}

function checkPromo() {
    var code = document.getElementById('promoCode').value.toUpperCase().trim();
    var names = getLines().map(function(l) { return l.sv.name; });
    var result = document.getElementById('promoResult');
    if (!code || !names.length) {
        result.innerHTML = '<span style="color:var(--error-600);">Enter a promo code and select a service first.</span>';
        return;
    }
    var url = 'booking.php?action=check_promo&code=' + encodeURIComponent(code) + names.map(function(n) { return '&services[]=' + encodeURIComponent(n); }).join('');
    var xhr = new XMLHttpRequest();
    xhr.open('GET', url, true);
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4) {
            try {
                var data = JSON.parse(xhr.responseText);
                if (data.valid) {
                    appliedDiscount = data.discount;
                    result.textContent = '\u2713 ' + data.discount.title + ' applied!';
                    result.style.color = 'var(--success-600)';
                } else {
                    appliedDiscount = null;
                    result.textContent = data.message || 'Invalid promo code';
                    result.style.color = 'var(--error-600)';
                }
                updatePriceSummary();
            } catch(e) {
                result.innerHTML = '<span style="color:var(--error-600);">Could not validate promo code.</span>';
            }
        }
    };
    xhr.send();
}

document.querySelectorAll('.delivery-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.delivery-btn').forEach(function(b) { b.classList.remove('btn-primary'); b.classList.add('btn-secondary'); });
        btn.classList.remove('btn-secondary'); btn.classList.add('btn-primary');
        document.getElementById('deliveryType').value = btn.dataset.val;
    });
});
document.querySelectorAll('.time-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.time-btn').forEach(function(b) { b.classList.remove('btn-primary'); b.classList.add('btn-secondary'); });
        btn.classList.remove('btn-secondary'); btn.classList.add('btn-primary');
        document.getElementById('appointmentTime').value = btn.dataset.val;
    });
});
var promoServices = <?= json_encode($servicePromoMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
function updatePromoVisibility() {
    var hasPromo = getLines().some(function(l) { return !!promoServices[l.sv.name]; });
    var group = document.getElementById('promoCodeGroup');
    group.style.display = hasPromo ? 'block' : 'none';
    if (!hasPromo) {
        document.getElementById('promoCode').value = '';
        document.getElementById('promoResult').textContent = '';
        appliedDiscount = null;
    }
}
function onServicesChanged() {
    updatePromoVisibility();
    if (document.getElementById('promoCode').value.trim() && document.getElementById('promoCodeGroup').style.display !== 'none') checkPromo();
    else updatePriceSummary();
    var extras = document.querySelectorAll('#extraServiceList .extra-row').length;
    document.getElementById('pairsHint').textContent = extras ? '(pairs for the first service)' : '';
}
document.getElementById('serviceType').addEventListener('change', onServicesChanged);
document.getElementById('numPairs').addEventListener('input', onServicesChanged);
document.getElementById('addServiceBtn').addEventListener('click', function() { addExtraRow('', 1, ''); });
initialExtras.forEach(function(x) { addExtraRow(x[0], x[1], x[2]); });
onServicesChanged();

// Phone: digits only, max 11
var phoneInput = document.getElementById('customerPhone');
phoneInput.addEventListener('input', function() { this.value = this.value.replace(/\D/g, '').slice(0, 11); });
phoneInput.addEventListener('keypress', function(e) { if (e.key.length === 1 && !/\d/.test(e.key)) e.preventDefault(); });
document.getElementById('bookingForm').addEventListener('submit', function(e) {
    if (!/^\d{11}$/.test(phoneInput.value)) {
        e.preventDefault();
        alert('Please enter a valid 11-digit mobile number (e.g. 09123456789).');
        phoneInput.focus();
    }
});

// Photo uploader: add photos a few at a time, drag and drop, preview thumbnails and remove single photos.
function initUploader(o) {
    var input = document.getElementById(o.input), drop = document.getElementById(o.drop);
    var grid = document.getElementById(o.preview), status = document.getElementById(o.status);
    var MAX_BYTES = <?= (int)MAX_BOOKING_PHOTO_MB ?> * 1024 * 1024;
    var POST_LIMIT = <?= (int)$postLimitBytes ?>;
    var files = [], urls = [];
    var canRebuild = typeof DataTransfer !== 'undefined';

    function key(f) { return f.name + '|' + f.size + '|' + f.lastModified; }
    function totalSize() { return files.reduce(function(n, f) { return n + f.size; }, 0); }
    function say(msg, bad) { status.textContent = msg || ''; status.className = 'upload-status' + (bad ? ' is-error' : ''); }

    function sync() {
        if (!canRebuild) return;
        var dt = new DataTransfer();
        files.forEach(function(f) { dt.items.add(f); });
        input.files = dt.files;
    }

    function render() {
        urls.forEach(function(u) { URL.revokeObjectURL(u); });
        urls = [];
        grid.innerHTML = '';
        files.forEach(function(f, i) {
            var url = URL.createObjectURL(f); urls.push(url);
            var tile = document.createElement('div'); tile.className = 'photo-tile';
            var img = document.createElement('img'); img.src = url; img.alt = f.name;
            var rm = document.createElement('button');
            rm.type = 'button'; rm.className = 'photo-remove'; rm.innerHTML = '&times;'; rm.title = 'Remove this photo'; rm.setAttribute('aria-label', 'Remove ' + f.name);
            rm.addEventListener('click', function() { files.splice(i, 1); sync(); render(); say(describe()); });
            var cap = document.createElement('small'); cap.textContent = (f.size / 1048576).toFixed(1) + ' MB';
            tile.appendChild(img); tile.appendChild(rm); tile.appendChild(cap);
            grid.appendChild(tile);
        });
    }

    function describe() {
        if (!files.length) return '';
        return o.max > 1 ? files.length + ' of ' + o.max + ' photos selected (' + (totalSize() / 1048576).toFixed(1) + ' MB)' : '1 photo selected';
    }

    function add(list) {
        var problems = [];
        Array.prototype.slice.call(list).forEach(function(f) {
            if (!/^image\/(jpeg|png|webp)$/.test(f.type) && !/\.(jpe?g|png|webp)$/i.test(f.name)) { problems.push(f.name + ' is not a JPG, PNG or WEBP photo'); return; }
            if (f.size > MAX_BYTES) { problems.push(f.name + ' is over <?= (int)MAX_BOOKING_PHOTO_MB ?>MB'); return; }
            if (o.max === 1) { files = [f]; return; }
            if (files.some(function(x) { return key(x) === key(f); })) return;
            if (files.length >= o.max) { problems.push('Only ' + o.max + ' photos are allowed'); return; }
            if (POST_LIMIT && totalSize() + f.size > POST_LIMIT - 1048576) { problems.push(f.name + ' would make the upload too large for the server'); return; }
            files.push(f);
        });
        sync(); render();
        var uniq = problems.filter(function(p, i) { return problems.indexOf(p) === i; });
        say(uniq.length ? uniq.join('. ') + '.' : describe(), uniq.length > 0);
    }

    input.addEventListener('change', function() { add(Array.from(input.files || [])); });
    if (canRebuild) {
        ['dragenter', 'dragover'].forEach(function(ev) { drop.addEventListener(ev, function(e) { e.preventDefault(); drop.classList.add('is-dragover'); }); });
        ['dragleave', 'drop'].forEach(function(ev) { drop.addEventListener(ev, function(e) { e.preventDefault(); drop.classList.remove('is-dragover'); }); });
        drop.addEventListener('drop', function(e) { if (e.dataTransfer && e.dataTransfer.files) add(e.dataTransfer.files); });
    }
}
initUploader({ input: 'shoePhotos', drop: 'shoePhotosDrop', preview: 'shoePhotosPreview', status: 'shoePhotosStatus', max: <?= (int)MAX_BOOKING_PHOTOS ?> });
initUploader({ input: 'paymentScreenshot', drop: 'paymentScreenshotDrop', preview: 'paymentScreenshotPreview', status: 'paymentScreenshotStatus', max: 1 });
</script>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
