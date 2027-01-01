<?php
declare(strict_types=1);

/*
 * Owner dashboard. Shows demo earnings, booking counts, shortcuts and the five
 * most recent listings belonging to this owner. Every query is filtered by the
 * logged-in owner's id so nobody sees another owner's numbers.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Owner Dashboard';
$user = require_role('owner');

// Just the ids first; they are reused to filter payments and bookings.
$stmt = $pdo->prepare(
    'SELECT l.id AS listing_id
     FROM listings l
     WHERE l.owner_id = ?'
);
$stmt->execute([$user['id']]);
$listingIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Total demo earnings = every demo payment on this owner's listings (booking and
// extra_km both count), minus anything on a cancelled booking.
// The IN (...) list is built from placeholders because the number of listings varies.
$totalEarnings = 0.00;
if (!empty($listingIds)) {
    $placeholders = implode(',', array_fill(0, count($listingIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT SUM(p.amount) AS total
         FROM payments p
         JOIN bookings b ON p.booking_id = b.id
         WHERE b.listing_id IN ($placeholders)
           AND p.status = 'demo'
           AND b.status != 'cancelled'"
    );
    $stmt->execute($listingIds);
    $totalEarnings = (float)($stmt->fetchColumn() ?? 0);
}

// All bookings across this owner's listings.
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS cnt FROM bookings b
     JOIN listings l ON b.listing_id = l.id
     WHERE l.owner_id = ?'
);
$stmt->execute([$user['id']]);
$totalBookings = (int)$stmt->fetchColumn();

// Completed ones only.
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS cnt FROM bookings b
     JOIN listings l ON b.listing_id = l.id
     WHERE l.owner_id = ? AND b.status = ?'
);
$stmt->execute([$user['id'], 'completed']);
$completedBookings = (int)$stmt->fetchColumn();

// Still waiting for the owner to accept/reject. (Loaded but not shown in the tiles yet.)
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS cnt FROM bookings b
     JOIN listings l ON b.listing_id = l.id
     WHERE l.owner_id = ? AND b.status = ?'
);
$stmt->execute([$user['id'], 'requested']);
$pendingBookings = (int)$stmt->fetchColumn();

page_header($pageTitle);
?>

<div class="row">
    <div class="col-md-8">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="card-title">Owner Dashboard</h2>
                <p class="text-muted">Welcome back, <?= e($user['name']) ?>.</p>
            </div>
        </div>

        <?php // Earnings and booking-count tiles. ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h5 class="card-title mb-3">Demo Earnings</h5>
                <div class="row">
                    <div class="col-md-4">
                        <div class="card dash-stat dash-stat-success shadow-sm">
                            <div class="card-body">
                                <h6 class="dash-label">Total Demo Earnings</h6>
                                <h2 class="mb-0">₹<?= number_format($totalEarnings, 2) ?></h2>
                                <p class="small mb-0">Includes booking + extra_km payments, excluding cancelled bookings</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card dash-stat dash-stat-info shadow-sm">
                            <div class="card-body">
                                <h6 class="dash-label">Total Bookings</h6>
                                <h2 class="mb-0"><?= $totalBookings ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card dash-stat dash-stat-primary shadow-sm">
                            <div class="card-body">
                                <h6 class="dash-label">Completed</h6>
                                <h2 class="mb-0"><?= $completedBookings ?></h2>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php // Links to the main owner pages. ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h5 class="card-title">Quick Actions</h5>
                <div class="row g-2">
                    <div class="col-6">
                        <a href="<?= BASE_URL ?>/listings/my-listings.php" class="btn btn-primary w-100">My Listings</a>
                    </div>
                    <div class="col-6">
                        <a href="<?= BASE_URL ?>/listings/create.php" class="btn btn-outline-primary w-100">Add Listing</a>
                    </div>
                    <div class="col-6">
                        <a href="<?= BASE_URL ?>/bookings/manage.php" class="btn btn-outline-primary w-100">Manage Bookings</a>
                    </div>
                    <div class="col-6">
                        <?php // Not an owner page; a real disabled button so it can't be clicked. ?>
                        <button type="button" class="btn btn-outline-secondary w-100" disabled title="Admin only">View Approvals</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm">
            <div class="card-body">
                <h5 class="card-title">Recent Listings</h5>
                <?php
                // Five newest listings for this owner, with their approval status.
                $stmt = $pdo->prepare(
                    'SELECT l.*, c.name AS city_name
                     FROM listings l
                     JOIN cities c ON l.city_id = c.id
                     WHERE l.owner_id = ?
                     ORDER BY l.created_at DESC
                     LIMIT 5'
                );
                $stmt->execute([$user['id']]);
                $ownerListings = $stmt->fetchAll();
                if (empty($ownerListings)):
                ?>
                <p class="text-muted">No listings yet. <a href="<?= BASE_URL ?>/listings/create.php">Create your first listing.</a></p>
                <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($ownerListings as $l): ?>
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h6 class="mb-1"><?= e($l['title']) ?></h6>
                                <p class="mb-1 text-muted small"><?= e($l['city_name']) ?> • <?= ucfirst($l['type']) ?></p>
                            </div>
                            <span class="badge bg-<?= $l['status'] === 'approved' ? 'success' : ($l['status'] === 'pending' ? 'warning' : 'danger') ?>">
                                <?= ucfirst($l['status']) ?>
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php page_footer(); ?>