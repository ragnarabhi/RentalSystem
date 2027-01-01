<?php
declare(strict_types=1);

/*
 * Standalone booking-request endpoint (renters only).
 * The listing page normally handles booking itself; this keeps the same rules in
 * one POST target: CSRF, listing still approved, date checks, server-side total,
 * overlap check, then insert as "requested".
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Request Booking';
$user = require_role('renter');

// Only accepts POST; anyone opening this file directly is sent to search.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/search.php');
}

// Validate CSRF
if (!validate_csrf($_POST['csrf_token'] ?? '')) {
    set_flash('error', 'Invalid request. Please try again.');
    redirect(BASE_URL . '/search.php');
}

$listingId = $_POST['listing_id'] ?? '';
$startStr = $_POST['start'] ?? '';
$endStr = $_POST['end'] ?? '';
$returnTo = $_POST['return_to'] ?? '';

// return_to is only kept if it points inside this app.
if ($returnTo !== '' && !isValidReturnUrl($returnTo)) {
    $returnTo = '';
}

if (!is_numeric($listingId)) {
    set_flash('error', 'Invalid listing.');
    redirect(BASE_URL . '/search.php');
}

// Re-check the listing right now: still approved, still active, owner still active.
$stmt = $pdo->prepare(
    'SELECT l.*, u.name AS owner_name, u.is_active AS owner_active
     FROM listings l
     JOIN users u ON l.owner_id = u.id
     WHERE l.id = ? AND l.status = ? AND l.is_active = 1 AND u.is_active = 1
     LIMIT 1'
);
$stmt->execute([$listingId, 'approved']);
$listing = $stmt->fetch();

if (!$listing) {
    set_flash('error', 'This listing is no longer available for booking.');
    redirect(BASE_URL . '/search.php');
}

// Parse datetime-local strictly (Asia/Kolkata)
$start = null;
$end = null;
try {
    $start = new DateTime($startStr, new DateTimeZone('Asia/Kolkata'));
    $end = new DateTime($endStr, new DateTimeZone('Asia/Kolkata'));
} catch (Exception $e) {
    set_flash('error', 'Invalid date or time format.');
    redirect(BASE_URL . '/listing.php?id=' . (int)$listingId);
}

// Date rules, same as listing.php: future start, end after start, at most 30 days.
$now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
if ($start <= $now) {
    set_flash('error', 'Start time must be in the future.');
    redirect(BASE_URL . '/listing.php?id=' . (int)$listingId);
}
if ($end <= $start) {
    set_flash('error', 'End time must be after start time.');
    redirect(BASE_URL . '/listing.php?id=' . (int)$listingId);
}

// Reject bookings longer than 30 days
$interval = $start->diff($end);
$totalDays = $interval->days + ($interval->h + $interval->i / 60) / 24;
if ($totalDays > 30) {
    set_flash('error', 'Booking cannot be longer than 30 days.');
    redirect(BASE_URL . '/listing.php?id=' . (int)$listingId);
}

// Total is worked out on the server: hours rounded up for stays, days rounded up for vehicles.
$diffSeconds = $end->getTimestamp() - $start->getTimestamp();
$hours = $diffSeconds / 3600;

if ($listing['type'] === 'room' || $listing['type'] === 'homestay') {
    $billableHours = ceil($hours);
    $total = $billableHours * $listing['hourly_rate'];
} else {
    $billableDays = ceil($hours / 24);
    $total = $billableDays * $listing['daily_rate'];
}

// Overlap rule: new_start < old_end AND new_end > old_start, against
// accepted, paid and ongoing bookings only (requested/rejected/cancelled don't block).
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
    set_flash('error', 'This listing is already booked for those dates. Please choose different times.');
    redirect(BASE_URL . '/listing.php?id=' . (int)$listingId);
}

// Insert the booking as "requested" with the rate and km values copied from the
// listing so later listing edits don't change what this booking was priced at.
$insertStmt = $pdo->prepare(
    'INSERT INTO bookings (listing_id, renter_id, start_datetime, end_datetime, status, rate_applied, included_km_per_day, extra_km_rate, total_amount, paid_amount, balance_due)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)'
);
$rateApplied = ($listing['type'] === 'room' || $listing['type'] === 'homestay') 
    ? $listing['hourly_rate'] 
    : $listing['daily_rate'];
$includedKm = ($listing['type'] === 'bike' || $listing['type'] === 'car') 
    ? $listing['included_km_per_day'] 
    : null;
$extraKmRate = ($listing['type'] === 'bike' || $listing['type'] === 'car') 
    ? $listing['extra_km_rate'] 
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
$redirectUrl = $returnTo !== '' ? $returnTo : BASE_URL . '/bookings/my-bookings.php';
redirect($redirectUrl);
