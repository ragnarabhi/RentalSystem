<?php
declare(strict_types=1);

/*
 * Pay the extra-km balance on a completed vehicle booking (renters only).
 * After the owner closes a booking with extra kilometres, the extra amount sits in
 * balance_due. This records the demo payment for that balance and clears it.
 */

require_once __DIR__ . '/../includes/helpers.php';

// Only renters can pay the balance on their own completed bookings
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
    // Lock the booking row and verify ownership + status + balance.
    $stmt = $pdo->prepare(
        'SELECT b.*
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

    // Balance only exists once the owner has completed the trip and entered extra km.
    if ($booking['status'] !== 'completed') {
        set_flash('error', 'Balance payment is only available for completed bookings.');
        $pdo->rollBack();
        redirect(BASE_URL . '/bookings/my-bookings.php');
    }

    if (!isset($booking['balance_due']) || $booking['balance_due'] <= 0) {
        set_flash('error', 'No balance due on this booking.');
        $pdo->rollBack();
        redirect(BASE_URL . '/bookings/my-bookings.php');
    }

    // Record the demo extra-km payment for the balance stored in the database.
    $pdo->prepare(
        'INSERT INTO payments (booking_id, payment_type, amount, status, note)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([
        $bookingId,
        'extra_km',
        $booking['balance_due'],
        'demo',
        'Demo payment for extra-km balance',
    ]);

    // Add the balance to what was already paid, then zero the balance.
    $newPaid = (float)$booking['paid_amount'] + (float)$booking['balance_due'];
    $pdo->prepare(
        'UPDATE bookings
         SET paid_amount = ?, balance_due = 0, updated_at = CURRENT_TIMESTAMP
         WHERE id = ?'
    )->execute([$newPaid, $bookingId]);

    $pdo->commit();
    set_flash('success', 'Balance demo payment recorded.');
} catch (Exception $e) {
    // Generic error only; the exception details stay in the server logs.
    $pdo->rollBack();
    set_flash('error', 'Balance payment failed. Please try again.');
}

redirect(BASE_URL . '/bookings/my-bookings.php');
