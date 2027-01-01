<?php
declare(strict_types=1);

/*
 * Submit a rating (1-5 stars + optional comment) for a completed booking.
 * Renters only, own booking only, one review per booking (checked here and by the
 * UNIQUE booking_id in the DB). Reviews are tied to the listing for averages.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Rate Booking';
$user = require_role('renter');

// Ratings are POSTed from the "My Bookings" page.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/bookings/my-bookings.php');
}

if (!validate_csrf($_POST['csrf_token'] ?? '')) {
    set_flash('error', 'Invalid request.');
    redirect(BASE_URL . '/bookings/my-bookings.php');
}

$bookingId = $_POST['booking_id'] ?? '';
$rating = $_POST['rating'] ?? '';
$comment = $_POST['comment'] ?? '';

// Basic input checks before opening the transaction.
if (!is_numeric($bookingId)) {
    set_flash('error', 'Invalid booking.');
    redirect(BASE_URL . '/bookings/my-bookings.php');
}

if (!is_numeric($rating) || $rating < 1 || $rating > 5) {
    set_flash('error', 'Rating must be between 1 and 5.');
    redirect(BASE_URL . '/bookings/my-bookings.php');
}

if ($comment !== '' && strlen($comment) > 1000) {
    set_flash('error', 'Comment must be 1000 characters or less.');
    redirect(BASE_URL . '/bookings/my-bookings.php');
}

$pdo->beginTransaction();
try {
    // Lock the booking row and verify ownership + completed status.
    $stmt = $pdo->prepare(
        'SELECT b.id, b.listing_id, b.status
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

    if ($booking['status'] !== 'completed') {
        set_flash('error', 'You can only rate completed bookings.');
        $pdo->rollBack();
        redirect(BASE_URL . '/bookings/my-bookings.php');
    }

    // Check if already rated (reviews.booking_id is UNIQUE, but double-check here).
    $existing = $pdo->prepare('SELECT id FROM reviews WHERE booking_id = ? LIMIT 1');
    $existing->execute([$bookingId]);
    if ($existing->fetch() !== false) {
        set_flash('error', 'You have already rated this booking.');
        $pdo->rollBack();
        redirect(BASE_URL . '/bookings/my-bookings.php');
    }

    $listingId = $booking['listing_id'];

    // Rating is stored as an integer; an empty comment becomes NULL.
    $pdo->prepare(
        'INSERT INTO reviews (booking_id, renter_id, listing_id, rating, comment)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([
        $bookingId,
        $user['id'],
        $listingId,
        (int)$rating,
        $comment === '' ? null : trim($comment)
    ]);

    $pdo->commit();
    set_flash('success', 'Thank you for your rating!');
} catch (Exception $e) {
    // Keep database error text out of the flash message.
    $pdo->rollBack();
    set_flash('error', 'Rating failed. Please try again.');
}

redirect(BASE_URL . '/bookings/my-bookings.php');
