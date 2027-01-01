<?php
declare(strict_types=1);

/*
 * Demo payment for an accepted booking (renters only, own bookings only).
 * Inserts a "demo" payment row and marks the booking as paid. The amount always
 * comes from the booking row in the database, never from the browser.
 * The booking row is locked during the transaction so it can't be paid twice.
 */

require_once __DIR__ . '/../includes/helpers.php';

// Only renters can pay for their own bookings
$user = require_role('renter');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/bookings/my-bookings.php');
}

if (!validate_csrf($_POST['csrf_token'] ?? '')) {
    set_flash('error', 'Invalid request.');
    redirect(BASE_URL . '/bookings/my-bookings.php');
}

$bookingId = $_POST['booking_id'] ?? '';

if (!is_numeric($bookingId)) {
    set_flash('error', 'Invalid booking.');
    redirect(BASE_URL . '/bookings/my-bookings.php');
}

$pdo->beginTransaction();
try {
    // Lock the booking row and verify ownership + status.
    $stmt = $pdo->prepare(
        'SELECT b.*, l.title AS listing_title
         FROM bookings b
         WHERE b.id = ? AND b.renter_id = ?
         FOR UPDATE'
    );
    $stmt->execute([$bookingId, $user['id']]);
    $booking = $stmt->fetch();

    if (!$booking) {
        set_flash('error', 'Booking not found or you do not own it.');
        $pdo->rollBack();
        redirect(BASE_URL . '/bookings/my-bookings.php');
    }

    // Only an owner-accepted booking can be paid; the lock makes a double payment impossible.
    if ($booking['status'] !== 'accepted') {
        set_flash('error', 'Only accepted bookings can be paid.');
        $pdo->rollBack();
        redirect(BASE_URL . '/bookings/my-bookings.php');
    }

    // Record the demo payment for the full booking total.
    $pdo->prepare(
        'INSERT INTO payments (booking_id, payment_type, amount, status, note)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([
        $bookingId,
        'booking',
        $booking['total_amount'],
        'demo',
        'Demo payment for accepted booking',
    ]);

    // Paid in full now, so balance_due drops to zero.
    $pdo->prepare(
        'UPDATE bookings
         SET status = ?, paid_amount = ?, balance_due = 0, updated_at = CURRENT_TIMESTAMP
         WHERE id = ?'
    )->execute(['paid', $booking['total_amount'], $bookingId]);

    $pdo->commit();
    set_flash('success', 'Demo payment recorded. Booking is now paid.');
} catch (Exception $e) {
    // Generic message only; don't show raw database errors to the user.
    $pdo->rollBack();
    set_flash('error', 'Payment failed. Please try again.');
}

redirect(BASE_URL . '/bookings/my-bookings.php');
