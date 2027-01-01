<?php
declare(strict_types=1);

/*
 * Owner booking actions: paid -> ongoing, and ongoing -> completed.
 * Owners can only act on bookings for their own listings (checked by joining
 * listings and matching owner_id). Vehicle bookings collect odometer readings:
 * the start reading at pickup, and the end reading at completion, which is where
 * the extra-km charge is worked out and added to the total and balance due.
 */

require_once __DIR__ . '/../includes/helpers.php';

// Only owners can act on bookings for their own listings
$user = require_role('owner');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/bookings/manage.php');
}

if (!validate_csrf($_POST['csrf_token'] ?? '')) {
    set_flash('error', 'Invalid request.');
    redirect(BASE_URL . '/bookings/manage.php');
}

$bookingId = $_POST['booking_id'] ?? '';
$action = $_POST['action'] ?? ''; // 'ongoing' or 'completed'

if (!is_numeric($bookingId) || !in_array($action, ['ongoing', 'completed'], true)) {
    set_flash('error', 'Invalid request.');
    redirect(BASE_URL . '/bookings/manage.php');
}

$pdo->beginTransaction();
try {
    // Lock the booking row and verify it belongs to one of the owner's listings.
    // The listing's current km/rate values are joined in for the extra-km maths.
    $stmt = $pdo->prepare(
        'SELECT b.*, l.title AS listing_title, l.type AS listing_type,
                l.included_km_per_day, l.extra_km_rate
         FROM bookings b
         JOIN listings l ON b.listing_id = l.id
         WHERE b.id = ? AND l.owner_id = ?
         FOR UPDATE'
    );
    $stmt->execute([$bookingId, $user['id']]);
    $booking = $stmt->fetch();

    if (!$booking) {
        set_flash('error', 'Booking not found or you do not own its listing.');
        $pdo->rollBack();
        redirect(BASE_URL . '/bookings/manage.php');
    }

    $isVehicle = in_array($booking['listing_type'], ['bike', 'car'], true);

    if ($action === 'ongoing') {
        // Transition: paid -> ongoing. Vehicles also need the starting odometer reading.
        if ($booking['status'] !== 'paid') {
            set_flash('error', 'Only paid bookings can be marked ongoing.');
            $pdo->rollBack();
            redirect(BASE_URL . '/bookings/manage.php');
        }

        // Build the SET clause piece by piece; each '?' gets its value in $updateParams.
        $updateFields = ['status = ?'];
        $updateParams = ['ongoing'];

        if ($isVehicle) {
            $odometerStart = $_POST['odometer_start'] ?? '';
            if ($odometerStart === '' || !is_numeric($odometerStart) || (int)$odometerStart < 0) {
                set_flash('error', 'Vehicles require a whole-number odometer start reading.');
                $pdo->rollBack();
                redirect(BASE_URL . '/bookings/manage.php');
            }
            $updateFields[] = 'odometer_start = ?';
            $updateParams[] = (int)$odometerStart;
        }

        $setClause = implode(', ', $updateFields);
        $pdo->prepare(
            "UPDATE bookings SET $setClause, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
        )->execute(array_merge($updateParams, [$bookingId]));

        $pdo->commit();
        set_flash('success', 'Booking marked ongoing.');
    } else {
        // Transition: ongoing -> completed. Vehicles need the ending odometer reading.
        if ($booking['status'] !== 'ongoing') {
            set_flash('error', 'Only ongoing bookings can be marked completed.');
            $pdo->rollBack();
            redirect(BASE_URL . '/bookings/manage.php');
        }

        $updateFields = ['status = ?'];
        $updateParams = ['completed'];
        $extraKmCharged = 0.00;

        if ($isVehicle) {
            $odometerStart = $booking['odometer_start'];
            $odometerEnd = $_POST['odometer_end'] ?? '';

            if ($odometerStart === null || $odometerEnd === '' || !is_numeric($odometerEnd) || (int)$odometerEnd < 0) {
                set_flash('error', 'Vehicles require whole-number odometer start and end readings.');
                $pdo->rollBack();
                redirect(BASE_URL . '/bookings/manage.php');
            }

            $odometerEnd = (int)$odometerEnd;
            if ($odometerEnd < $odometerStart) {
                set_flash('error', 'End odometer reading cannot be lower than start reading.');
                $pdo->rollBack();
                redirect(BASE_URL . '/bookings/manage.php');
            }

            // Billable days are recalculated from the stored datetimes (rounded up).
            $startDt = new DateTime($booking['start_datetime'], new DateTimeZone('Asia/Kolkata'));
            $endDt = new DateTime($booking['end_datetime'], new DateTimeZone('Asia/Kolkata'));
            $diffSeconds = $endDt->getTimestamp() - $startDt->getTimestamp();
            $hours = $diffSeconds / 3600;
            $billableDays = (int)ceil($hours / 24);

            // Free km = included km per day x billable days. Anything above that is charged per km.
            $includedKmTotal = (int)$booking['included_km_per_day'] * $billableDays;
            $extraKm = max(0, $odometerEnd - (int)$odometerStart - $includedKmTotal);
            $extraKmCharged = round($extraKm * (float)$booking['extra_km_rate'], 2);

            // New total = original booking total + extra-km charge; the charge is the balance now due.
            $newTotal = round((float)$booking['total_amount'] + $extraKmCharged, 2);

            $updateFields[] = 'odometer_end = ?';
            $updateFields[] = 'extra_km_charged = ?';
            $updateFields[] = 'total_amount = ?';
            $updateFields[] = 'balance_due = ?';
            $updateParams[] = $odometerEnd;
            $updateParams[] = $extraKmCharged;
            $updateParams[] = $newTotal;
            $updateParams[] = $extraKmCharged;
        }

        $setClause = implode(', ', $updateFields);
        $pdo->prepare(
            "UPDATE bookings SET $setClause, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
        )->execute(array_merge($updateParams, [$bookingId]));

        $pdo->commit();
        if ($isVehicle) {
            set_flash('success', 'Booking completed. Extra-km charge: ₹' . number_format($extraKmCharged, 2));
        } else {
            set_flash('success', 'Booking completed.');
        }
    }
} catch (Exception $e) {
    // Roll back any partial update and show a generic error, not the SQL message.
    $pdo->rollBack();
    set_flash('error', 'Action failed. Please try again.');
}

redirect(BASE_URL . '/bookings/manage.php');
