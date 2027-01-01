<?php
declare(strict_types=1);

/*
 * Cancel a booking (renters only, own bookings only).
 * A booking can be cancelled while it is requested, accepted or paid - before it
 * starts. Uses a transaction + row lock so two requests can't race each other.
 * There is no real refund: the message says so plainly.
 */

require_once __DIR__ . '/../includes/helpers.php';

// Only renters can cancel their own bookings before ongoing
$user = require_role('renter');

// Cancel is a POST-only action; opening the URL directly just goes back to the list.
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
    // Lock the booking row and verify ownership + cancellable status in one go.
    $stmt = $pdo->prepare(
        'SELECT b.id, b.status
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

    // Once a booking is ongoing or finished it can't be cancelled.
    if (!in_array($booking['status'], ['requested', 'accepted', 'paid'], true)) {
        set_flash('error', 'Cannot cancel a booking that is already ' . $booking['status'] . '.');
        $pdo->rollBack();
        redirect(BASE_URL . '/bookings/my-bookings.php');
    }

    $pdo->prepare(
        'UPDATE bookings
         SET status = ?, updated_at = CURRENT_TIMESTAMP
         WHERE id = ?'
    )->execute(['cancelled', $bookingId]);

    $pdo->commit();
    set_flash('success', 'Booking cancelled. No refund processed.');
} catch (Exception $e) {
    // Roll back so a half-finished cancellation never sticks, and keep DB details out of the UI.
    $pdo->rollBack();
    set_flash('error', 'Cancellation failed. Please try again.');
}

redirect(BASE_URL . '/bookings/my-bookings.php');
