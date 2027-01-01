<?php
declare(strict_types=1);

/*
 * "My Bookings" page for renters.
 * Lists every booking the logged-in renter made, with status, amounts and the
 * buttons for whatever step comes next: pay, cancel, pay balance, or rate.
 * The action buttons POST to the small endpoint scripts in this folder.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'My Bookings';
$user = require_role('renter');

// Bookings for this renter, newest first, joined with listing/city/owner details.
// already_rated is 1 when a review exists for the booking, 0 otherwise.
$stmt = $pdo->prepare(
    'SELECT b.*, l.title AS listing_title, l.type AS listing_type, l.image_url, l.address,
            c.name AS city_name, u.name AS owner_name,
            COALESCE(r.id IS NOT NULL, 0) AS already_rated
     FROM bookings b
     JOIN listings l ON b.listing_id = l.id
     JOIN cities c ON l.city_id = c.id
     JOIN users u ON l.owner_id = u.id
     LEFT JOIN reviews r ON r.booking_id = b.id
     WHERE b.renter_id = ?
     ORDER BY b.created_at DESC'
);
$stmt->execute([$user['id']]);
$bookings = $stmt->fetchAll();

page_header($pageTitle);
?>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card shadow-sm">
            <div class="card-header border-bottom">
                <h2 class="card-title mb-0">My Bookings</h2>
            </div>
            <div class="card-body">
                <?php if (empty($bookings)): ?>
                    <?php // Nothing booked yet. ?>
                    <div class="empty-state py-4">
                        <h3>No bookings yet</h3>
                        <p class="text-muted">Start by searching for a listing and requesting a booking.</p>
                        <a href="<?= BASE_URL ?>/search.php" class="btn btn-primary">Search Listings</a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>Image</th>
                                    <th>Listing</th>
                                    <th>City</th>
                                    <th>Owner</th>
                                    <th>Start</th>
                                    <th>End</th>
                                    <th>Status</th>
                                    <th>Total</th>
                                    <th>Paid</th>
                                    <th>Balance</th>
                                    <th class="text-end" style="width: 200px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $b): ?>
                                    <tr>
                                        <td><?= (int)$b['id'] ?></td>
                                        <td>
                                            <img src="<?= e(listingImage($b['image_url'], $b['listing_type'])) ?>" alt="Listing" style="width: 50px; height: 50px; object-fit: cover; border-radius: 6px;">
                                        </td>
                                        <td><?= e($b['listing_title']) ?></td>
                                        <td><?= e($b['city_name']) ?></td>
                                        <td><?= e($b['owner_name']) ?></td>
                                        <td><?= date('M d, Y H:i', strtotime($b['start_datetime'])) ?></td>
                                        <td><?= date('M d, Y H:i', strtotime($b['end_datetime'])) ?></td>
                                        <td>
                                            <span class="status-pill pill-<?= e($b['status']) ?>">
                                                <?= ucfirst(e($b['status'])) ?>
                                            </span>
                                        </td>
                                        <td>₹<?= number_format((float)$b['total_amount'], 2) ?></td>
                                        <td>₹<?= number_format((float)$b['paid_amount'], 2) ?></td>
                                        <td>₹<?= number_format((float)$b['balance_due'], 2) ?></td>
                                        <?php // Buttons follow the booking flow: requested waits for the
                                              // owner; accepted shows Pay; paid and accepted can be cancelled;
                                              // completed shows Pay Balance (if any) and Rate (if not yet rated). ?>
                                        <td class="text-end">
                                            <?php if ($b['status'] === 'accepted'): ?>
                                                <form action="<?= BASE_URL ?>/bookings/pay.php" method="post" class="d-inline me-2" onsubmit="return confirm('Pay for this booking?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <button type="submit" class="btn btn-success btn-sm">Pay</button>
                                                </form>
                                            <?php endif ?>
                                            <?php if (in_array($b['status'], ['requested', 'accepted', 'paid'], true)): ?>
                                                <form action="<?= BASE_URL ?>/bookings/cancel.php" method="post" class="d-inline me-2" onsubmit="return confirm('Cancel this booking? No refund will be processed.');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                                                </form>
                                            <?php endif ?>
                                            <?php if ($b['status'] === 'completed' && (float)$b['balance_due'] > 0): ?>
                                                <form action="<?= BASE_URL ?>/bookings/pay_balance.php" method="post" class="d-inline" onsubmit="return confirm('Pay balance of ₹<?= number_format((float)$b['balance_due'], 2) ?>?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <button type="submit" class="btn btn-warning btn-sm">Pay Balance</button>
                                                </form>
                                                <?php endif ?>
                                            <?php // Rate form: star rating is required, comment optional.
                                                  // Only shown once the booking is completed and has no review yet. ?>
                                            <?php if ($b['status'] === 'completed' && (int)$b['already_rated'] === 0): ?>
                                                <form action="<?= BASE_URL ?>/bookings/rate.php" method="post" class="d-inline-flex flex-wrap gap-1 align-items-center mt-1" onsubmit="return confirm('Rate this booking?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <select name="rating" class="form-select form-select-sm w-auto" required aria-label="Rating">
                                                        <option value="">Stars</option>
                                                        <option value="5">5 ★</option>
                                                        <option value="4">4 ★</option>
                                                        <option value="3">3 ★</option>
                                                        <option value="2">2 ★</option>
                                                        <option value="1">1 ★</option>
                                                    </select>
                                                    <input type="text" name="comment" class="form-control form-control-sm w-auto" maxlength="1000" placeholder="Comment (optional)" aria-label="Comment">
                                                    <button type="submit" class="btn btn-info btn-sm">Rate</button>
                                                </form>
                                            <?php endif ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php page_footer(); ?>
