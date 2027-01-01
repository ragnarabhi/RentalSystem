<?php
declare(strict_types=1);

/*
 * Owner "Manage Bookings" page.
 * Lists every booking on the owner's listings. POST handles accept/reject for
 * "requested" bookings; paid -> ongoing and ongoing -> completed live in owner_action.php.
 * Accept re-runs the overlap check inside a locked transaction, because another
 * booking may have been accepted since this request came in.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Manage Bookings';
$user = require_role('owner');

// Accept/reject handler (POST + CSRF).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Invalid request.');
    } else {
        $bookingId = $_POST['booking_id'] ?? '';
        $action = $_POST['action'] ?? '';

        if (!is_numeric($bookingId) || !in_array($action, ['accept', 'reject'], true)) {
            set_flash('error', 'Invalid request.');
        } else {
            $pdo->beginTransaction();
            try {
                // Lock the booking row and pull the listing's status/owner in the same query.
                $bookingStmt = $pdo->prepare(
                    'SELECT b.*, l.owner_id, l.status AS listing_status, l.is_active AS listing_active
                     FROM bookings b
                     JOIN listings l ON b.listing_id = l.id
                     WHERE b.id = ? FOR UPDATE'
                );
                $bookingStmt->execute([$bookingId]);
                $booking = $bookingStmt->fetch();

                if (!$booking) {
                    set_flash('error', 'Booking not found.');
                    $pdo->rollBack();
                    redirect(BASE_URL . '/bookings/manage.php');
                }

                // Verify this booking belongs to one of the owner's listings.
                if ((int)$booking['owner_id'] !== $user['id']) {
                    set_flash('error', 'You do not own this listing.');
                    $pdo->rollBack();
                    redirect(BASE_URL . '/bookings/manage.php');
                }

                if ($action === 'reject') {
                    // Only a pending request can be rejected. Without this check an owner
                    // could flip an already paid/ongoing/completed booking back to rejected.
                    if ($booking['status'] !== 'requested') {
                        set_flash('error', 'Only requested bookings can be rejected.');
                        $pdo->rollBack();
                        redirect(BASE_URL . '/bookings/manage.php');
                    }
                    $pdo->prepare('UPDATE bookings SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                        ->execute(['rejected', $bookingId]);
                    $pdo->commit();
                    set_flash('success', 'Booking rejected.');
                } else {
                    // accept
                    // Confirm booking is still 'requested'.
                    if ($booking['status'] !== 'requested') {
                        set_flash('error', 'This booking is no longer in requested status.');
                        $pdo->rollBack();
                        redirect(BASE_URL . '/bookings/manage.php');
                    }

                    // Confirm start is in the future.
                    $startDt = new DateTime($booking['start_datetime'], new DateTimeZone('Asia/Kolkata'));
                    $now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
                    if ($startDt <= $now) {
                        set_flash('error', 'Cannot accept a booking with a past start time.');
                        $pdo->rollBack();
                        redirect(BASE_URL . '/bookings/manage.php');
                    }

                    // Confirm listing is still approved and active.
                    if ($booking['listing_status'] !== 'approved' || $booking['listing_active'] != 1) {
                        set_flash('error', 'This listing is no longer approved or active.');
                        $pdo->rollBack();
                        redirect(BASE_URL . '/bookings/manage.php');
                    }

                    // Second overlap check, this time at accept. Same rule as the request:
                    // new_start < old_end AND new_end > old_start, ignoring this booking itself.
                    $overlapStmt = $pdo->prepare(
                        "SELECT COUNT(*) FROM bookings
                         WHERE listing_id = ?
                           AND id != ?
                           AND status IN ('accepted','paid','ongoing')
                           AND start_datetime < ?
                           AND end_datetime > ?"
                    );
                    $overlapStmt->execute([
                        $booking['listing_id'],
                        $bookingId,
                        $booking['end_datetime'],
                        $booking['start_datetime'],
                    ]);
                    $overlapCount = (int)$overlapStmt->fetchColumn();

                    if ($overlapCount > 0) {
                        // Leave booking as 'requested', show conflict
                        set_flash('error', 'Cannot accept: this listing is already booked for those dates by another booking.');
                        $pdo->rollBack();
                        redirect(BASE_URL . '/bookings/manage.php');
                    }

                    $pdo->prepare('UPDATE bookings SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                        ->execute(['accepted', $bookingId]);
                    $pdo->commit();
                    set_flash('success', 'Booking accepted.');
                }
            } catch (Exception $e) {
                // Generic message; the SQL error stays in the server log.
                $pdo->rollBack();
                set_flash('error', 'Something went wrong. Please try again.');
            }
            redirect(BASE_URL . '/bookings/manage.php');
        }
    }
    redirect(BASE_URL . '/bookings/manage.php');
}

// All bookings on this owner's listings, newest first, with listing, city and renter names.
$stmt = $pdo->prepare(
    'SELECT b.*, l.title AS listing_title, l.type AS listing_type, l.image_url,
            c.name AS city_name, u.name AS renter_name
     FROM bookings b
     JOIN listings l ON b.listing_id = l.id
     JOIN cities c ON l.city_id = c.id
     JOIN users u ON b.renter_id = u.id
     WHERE l.owner_id = ?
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
                <h2 class="card-title mb-0">Manage Bookings</h2>
            </div>
            <div class="card-body">
                <?php if (empty($bookings)): ?>
                    <?php // No one has booked yet. ?>
                    <div class="empty-state py-4">
                        <h3>No bookings yet</h3>
                        <p class="text-muted">Renters will send booking requests for your listings here.</p>
                        <a href="<?= BASE_URL ?>/listings/my-listings.php" class="btn btn-primary">My Listings</a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>Listing</th>
                                    <th>City</th>
                                    <th>Renter</th>
                                    <th>Start</th>
                                    <th>End</th>
                                    <th>Status</th>
                                    <th>Total</th>
                                    <th class="text-end" style="width: 200px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $b): ?>
                                    <tr>
                                        <td><?= (int)$b['id'] ?></td>
                                        <td>
                                            <img src="<?= e(listingImage($b['image_url'], $b['listing_type'])) ?>" alt="Listing" style="width: 50px; height: 50px; object-fit: cover; border-radius: 6px;">
                                            <?= e($b['listing_title']) ?>
                                        </td>
                                        <td><?= e($b['city_name']) ?></td>
                                        <td><?= e($b['renter_name']) ?></td>
                                        <td><?= date('M d, Y H:i', strtotime($b['start_datetime'])) ?></td>
                                        <td><?= date('M d, Y H:i', strtotime($b['end_datetime'])) ?></td>
                                        <td>
                                            <span class="status-pill pill-<?= e($b['status']) ?>">
                                                <?= ucfirst(e($b['status'])) ?>
                                            </span>
                                        </td>
                                        <td>₹<?= number_format((float)$b['total_amount'], 2) ?></td>
                                        <?php // Action buttons depend on the booking status:
                                              // requested -> Accept / Reject, paid -> Mark Ongoing,
                                              // ongoing -> Mark Complete. Everything else is read-only here. ?>
                                        <td class="text-end">
                                            <?php if ($b['status'] === 'requested'): ?>
                                                <form action="<?= BASE_URL ?>/bookings/manage.php" method="post" class="d-inline me-2" onsubmit="return confirm('Accept this booking request?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <input type="hidden" name="action" value="accept">
                                                    <button type="submit" class="btn btn-success btn-sm">Accept</button>
                                                </form>
                                                <form action="<?= BASE_URL ?>/bookings/manage.php" method="post" class="d-inline" onsubmit="return confirm('Reject this booking request?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <input type="hidden" name="action" value="reject">
                                                    <button type="submit" class="btn btn-danger btn-sm">Reject</button>
                                                </form>
                                            <?php elseif ($b['status'] === 'paid'): ?>
                                                <form action="<?= BASE_URL ?>/bookings/owner_action.php" method="post" class="d-inline" onsubmit="return confirm('Mark this booking as ongoing?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <input type="hidden" name="action" value="ongoing">
                                                    <?php if (in_array($b['listing_type'], ['bike', 'car'], true)): ?>
                                                        <input type="number" name="odometer_start" class="form-control form-control-sm d-inline-block w-auto" min="0" placeholder="Odometer start" required>
                                                    <?php endif ?>
                                                    <button type="submit" class="btn btn-primary btn-sm">Mark Ongoing</button>
                                                </form>
                                            <?php elseif ($b['status'] === 'ongoing'): ?>
                                                <form action="<?= BASE_URL ?>/bookings/owner_action.php" method="post" class="d-inline" onsubmit="return confirm('Mark this booking as completed?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <input type="hidden" name="action" value="completed">
                                                    <?php if (in_array($b['listing_type'], ['bike', 'car'], true)): ?>
                                                        <input type="number" name="odometer_end" class="form-control form-control-sm d-inline-block w-auto" min="0" placeholder="Odometer end" required>
                                                    <?php endif ?>
                                                    <button type="submit" class="btn btn-success btn-sm">Mark Completed</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted small"><?= ucfirst(e($b['status'])) ?></span>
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
