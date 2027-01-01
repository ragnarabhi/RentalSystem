<?php
declare(strict_types=1);

/*
 * Listing detail page (public) + booking request handler.
 * Shows the listing, its reviews and a booking form. POST validates the dates,
 * recalculates the price on the server (hours for stays, days for vehicles),
 * runs the overlap check against accepted/paid/ongoing bookings and saves the
 * booking as "requested". Nothing is trusted from the browser except the input values.
 */

require_once __DIR__ . '/includes/helpers.php';

$pageTitle = 'Listing Details';
$user = is_logged_in() ? current_user() : null;

// Bad or missing ?id= goes back to search with a message.
$listingId = $_GET['id'] ?? '';
if (!is_numeric($listingId)) {
    set_flash('error', 'Invalid listing ID.');
    redirect(BASE_URL . '/search.php');
}

// Listing + city + owner + review averages in one query.
$stmt = $pdo->prepare(
    'SELECT l.*, c.name AS city_name, u.name AS owner_name, u.is_active AS owner_active,
           COALESCE(r.avg_rating, 0) AS avg_rating,
           COALESCE(r.review_count, 0) AS review_count
     FROM listings l
     JOIN cities c ON l.city_id = c.id
     JOIN users u ON l.owner_id = u.id
     LEFT JOIN (
         SELECT listing_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count
         FROM reviews
         GROUP BY listing_id
     ) r ON l.id = r.listing_id
     WHERE l.id = ? LIMIT 1'
);
$stmt->execute([$listingId]);
$listing = $stmt->fetch();

if (!$listing) {
    set_flash('error', 'Listing not found.');
    redirect(BASE_URL . '/search.php');
}

// Only approved, active listings from active owners are visible/bookable.
if ($listing['status'] !== 'approved' || $listing['is_active'] != 1 || $listing['owner_active'] != 1) {
    set_flash('error', 'This listing is not available for booking.');
    redirect(BASE_URL . '/search.php');
}

// Reviews, newest first. Only the reviewer's first name is shown to the public.
$reviewStmt = $pdo->prepare(
    'SELECT r.rating, r.comment, r.created_at, u.name AS renter_name
     FROM reviews r
     JOIN users u ON r.renter_id = u.id
     WHERE r.listing_id = ?
     ORDER BY r.created_at DESC'
);
$reviewStmt->execute([$listingId]);
$reviews = $reviewStmt->fetchAll();

// Keeps the typed dates in the form if validation fails.
$errors = [];
$startValue = '';
$endValue = '';

// Booking request. Guests are sent to login first, then bounced back here.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$user) {
        $returnTo = BASE_URL . '/listing.php?id=' . (int)$listingId;
        redirect(BASE_URL . '/auth/login.php?return_to=' . urlencode($returnTo));
    }
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
        // The form posts the listing id again; make sure it is numeric.
        $listingId = $_POST['listing_id'] ?? '';
        $startStr = $_POST['start'] ?? '';
        $endStr = $_POST['end'] ?? '';

        if (!is_numeric($listingId)) {
            $errors[] = 'Invalid listing.';
        }

        // Parse datetime-local values in the project timezone (Asia/Kolkata).
        // The site is meant for Karnataka, so all bookings use IST.
        $start = null;
        $end = null;
        try {
            $start = new DateTime($startStr, new DateTimeZone('Asia/Kolkata'));
            $end = new DateTime($endStr, new DateTimeZone('Asia/Kolkata'));
        } catch (Exception $e) {
            $errors[] = 'Invalid date or time format.';
        }

        if ($start && $end) {
            // Basic date rules: must be in the future, end after start, max 30 days.
            $now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
            if ($start <= $now) {
                $errors[] = 'Start time must be in the future.';
            }
            if ($end <= $start) {
                $errors[] = 'End time must be after start time.';
            }
            // Duration in days including the partial part of the last day.
            $interval = $start->diff($end);
            $totalDays = $interval->days + ($interval->h + $interval->i / 60) / 24;
            if ($totalDays > 30) {
                $errors[] = 'Booking cannot be longer than 30 days.';
            }
        } else {
            $errors[] = 'Both start and end times are required.';
        }

        if (empty($errors)) {
            // Re-check the listing right before saving in case it was paused or
            // unapproved while the form was open.
            $stmt = $pdo->prepare(
                'SELECT l.*, u.is_active AS owner_active
                 FROM listings l
                 JOIN users u ON l.owner_id = u.id
                 WHERE l.id = ? AND l.status = ? AND l.is_active = 1 AND u.is_active = 1
                 LIMIT 1'
            );
            $stmt->execute([$listingId, 'approved']);
            $listingCheck = $stmt->fetch();

            if (!$listingCheck) {
                $errors[] = 'This listing is no longer available for booking.';
            } else {
                // Total is calculated here, never taken from the form.
                // Stays: hours rounded up to the next full hour x hourly rate.
                // Vehicles: hours rounded up to days x daily rate (km are billed later).
                $diffSeconds = $end->getTimestamp() - $start->getTimestamp();
                $hours = $diffSeconds / 3600;

                if ($listingCheck['type'] === 'room' || $listingCheck['type'] === 'homestay') {
                    $billableHours = ceil($hours);
                    $total = $billableHours * $listingCheck['hourly_rate'];
                } else {
                    // bike or car
                    $billableDays = ceil($hours / 24);
                    $total = $billableDays * $listingCheck['daily_rate'];
                }

                // Overlap rule: new_start < old_end AND new_end > old_start, checked
                // against accepted, paid and ongoing bookings only (not rejected/cancelled).
                $overlapStmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM bookings
                     WHERE listing_id = ?
                       AND status IN ('accepted','paid','ongoing')
                       AND start_datetime < ?
                       AND end_datetime > ?"
                );
                $overlapStmt->execute([$listingId, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
                $overlapCount = (int)$overlapStmt->fetchColumn();

                if ($overlapCount > 0) {
                    $errors[] = 'This listing is already booked for those dates. Please choose different times.';
                } else {
                    // Save as "requested" with paid_amount = 0 and the full total as balance due.
                    // Rate/km values are copied from the listing so later edits don't change this booking.
                    $insertStmt = $pdo->prepare(
                        'INSERT INTO bookings (listing_id, renter_id, start_datetime, end_datetime, status, rate_applied, included_km_per_day, extra_km_rate, total_amount, paid_amount, balance_due)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)'
                    );
                    $rateApplied = ($listingCheck['type'] === 'room' || $listingCheck['type'] === 'homestay') 
                        ? $listingCheck['hourly_rate'] 
                        : $listingCheck['daily_rate'];
                    $includedKm = ($listingCheck['type'] === 'bike' || $listingCheck['type'] === 'car') 
                        ? $listingCheck['included_km_per_day'] 
                        : null;
                    $extraKmRate = ($listingCheck['type'] === 'bike' || $listingCheck['type'] === 'car') 
                        ? $listingCheck['extra_km_rate'] 
                        : null;

                    $insertStmt->execute([
                        $listingId,
                        $user['id'],
                        $start->format('Y-m-d H:i:s'),
                        $end->format('Y-m-d H:i:s'),
                        'requested',
                        $rateApplied,
                        $includedKm,
                        $extraKmRate,
                        $total,
                        $total,
                    ]);
                    set_flash('success', 'Booking request submitted. Waiting for owner approval.');
                    redirect(BASE_URL . '/bookings/my-bookings.php');
                }
            }
        }

        // Keep the entered dates so the user doesn't retype them after an error.
        $startValue = $startStr;
        $endValue = $endStr;
    }
}

page_header($pageTitle);
?>

<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card shadow-sm overflow-hidden">
            <img src="<?= e(listingImage($listing['image_url'], $listing['type'])) ?>" class="card-img-top" alt="<?= e($listing['title']) ?>" style="width: 100%; height: 280px; object-fit: cover;">
            <div class="card-body">
                <h2 class="card-title mb-3"><?= e($listing['title']) ?></h2>
                <div class="listing-meta mb-3">
                    <span class="listing-badge">
                        <?= ucfirst(e($listing['type'])) ?>
                    </span>
                    <span class="status-pill pill-approved">Approved</span>
                    <span><strong><?= e($listing['city_name']) ?></strong></span>
                    <span>by <?= e($listing['owner_name']) ?></span>
                </div>
                <div class="rating-badge mb-3">
                    <?php if ((int)$listing['review_count'] > 0): ?>
                        <span class="badge bg-warning text-dark">
                            <span class="me-1">★</span>
                            <?= number_format((float)$listing['avg_rating'], 1) ?>
                            (<?= (int)$listing['review_count'] ?>)
                        </span>
                    <?php else: ?>
                        <span class="badge bg-secondary">No ratings yet</span>
                    <?php endif; ?>
                </div>
                <p class="card-text"><?= e($listing['description']) ?></p>
                <div class="mb-3">
                    <strong>Address:</strong> <?= e($listing['address']) ?>
                </div>
                <div class="mb-3">
                    <?php if ($listing['type'] === 'room' || $listing['type'] === 'homestay'): ?>
                        <strong>Rate:</strong> ₹<?= number_format((float)$listing['hourly_rate'], 2) ?> / hour
                    <?php else: ?>
                        <strong>Rate:</strong> ₹<?= number_format((float)$listing['daily_rate'], 2) ?> / day
                        <strong>Included km/day:</strong> <?= (int)$listing['included_km_per_day'] ?>
                        <strong>Extra km rate:</strong> ₹<?= number_format((float)$listing['extra_km_rate'], 2) ?>
                    <?php endif; ?>
                </div>

                <?php if (!empty($reviews)): ?>
                    <div class="mb-3">
                        <h6 class="text-muted mb-2">Reviews</h6>
                        <?php foreach ($reviews as $review): ?>
                            <div class="card border-light mb-2">
                                <div class="card-body p-3">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <span class="fw-bold"><?= e(getFirstName($review['renter_name'])) ?></span>
                                        <span class="text-warning">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <?= $i <= (int)$review['rating'] ? '★' : '☆' ?>
                                            <?php endfor; ?>
                                        </span>
                                    </div>
                                    <?php if ($review['comment']): ?>
                                        <p class="mb-1 small"><?= e($review['comment']) ?></p>
                                    <?php endif; ?>
                                    <div class="text-muted small"><?= date('M d, Y', strtotime($review['created_at'])) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($errors): ?>
                    <?php // Validation errors collected above. ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php // Booking request form. Server-side checks above are the real gate. ?>
                <form method="post" action="<?= BASE_URL ?>/listing.php?id=<?= (int)$listingId ?>" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="listing_id" value="<?= (int)$listingId ?>">
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Start date & time</label>
                            <input type="datetime-local" name="start" class="form-control" value="<?= e($startValue) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">End date & time</label>
                            <input type="datetime-local" name="end" class="form-control" value="<?= e($endValue) ?>" required>
                        </div>
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary px-4">Request Booking</button>
                    </div>
                </form>
                <a href="<?= BASE_URL ?>/search.php" class="btn btn-outline-secondary mt-2">Back to search</a>
            </div>
        </div>
    </div>
</div>

<?php page_footer(); ?>

