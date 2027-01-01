<?php
declare(strict_types=1);

/*
 * Admin dashboard. Three GROUP BY queries produce the per-role, per-status
 * counts shown in the tables; the totals in the top tiles are just the sums of
 * those groups. Also totals every demo payment in the system.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Admin Dashboard';
$user = require_role('admin');

// Counts per role, keyed by role name so missing roles can default to 0 later.
$userCounts = $pdo->query(
    'SELECT role, COUNT(*) AS cnt FROM users GROUP BY role'
)->fetchAll();
$userCountsByRole = [];
foreach ($userCounts as $row) {
    $userCountsByRole[$row['role']] = (int)$row['cnt'];
}

// Counts per listing status (pending/approved/rejected).
$listingCounts = $pdo->query(
    'SELECT status, COUNT(*) AS cnt FROM listings GROUP BY status'
)->fetchAll();
$listingCountsByStatus = [];
foreach ($listingCounts as $row) {
    $listingCountsByStatus[$row['status']] = (int)$row['cnt'];
}

// Counts per booking status.
$bookingCounts = $pdo->query(
    'SELECT status, COUNT(*) AS cnt FROM bookings GROUP BY status'
)->fetchAll();
$bookingCountsByStatus = [];
foreach ($bookingCounts as $row) {
    $bookingCountsByStatus[$row['status']] = (int)$row['cnt'];
}

// COALESCE keeps the result 0 instead of NULL when there are no payments yet.
$totalPayments = $pdo->query(
    "SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE status = 'demo'"
)->fetchColumn();

page_header($pageTitle);
?>

<div class="row">
    <div class="col-md-8">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="card-title">Admin Dashboard</h2>
                <p class="text-muted">Welcome back, <?= e($user['name']) ?>.</p>
            </div>
        </div>

        <?php // Top tiles: totals are the sums of the grouped counts. ?>
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card dash-stat dash-stat-primary shadow-sm">
                    <div class="card-body">
                        <h6 class="dash-label">Total Users</h6>
                        <h2 class="mb-0"><?= array_sum($userCountsByRole) ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card dash-stat dash-stat-info shadow-sm">
                    <div class="card-body">
                        <h6 class="dash-label">Total Demo Payments</h6>
                        <h2 class="mb-0">₹<?= number_format((float)$totalPayments, 2) ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card dash-stat dash-stat-success shadow-sm">
                    <div class="card-body">
                        <h6 class="dash-label">Total Bookings</h6>
                        <h2 class="mb-0"><?= array_sum($bookingCountsByStatus) ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card dash-stat dash-stat-warning shadow-sm">
                    <div class="card-body">
                        <h6 class="dash-label">Total Listings</h6>
                        <h2 class="mb-0"><?= array_sum($listingCountsByStatus) ?></h2>
                    </div>
                </div>
            </div>
        </div>

        <?php // Users by role table. ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header border-bottom">
                <h5 class="card-title mb-0">Users by Role</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr><th>Role</th><th class="text-end">Count</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach (['admin', 'owner', 'renter'] as $role): ?>
                                <tr>
                                    <td><?= ucfirst($role) ?></td>
                                    <td class="text-end"><?= $userCountsByRole[$role] ?? 0 ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php // Listings by approval status. ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header border-bottom">
                <h5 class="card-title mb-0">Listings by Status</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr><th>Status</th><th class="text-end">Count</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach (['pending', 'approved', 'rejected'] as $status): ?>
                                <tr>
                                    <td><?= ucfirst($status) ?></td>
                                    <td class="text-end"><?= $listingCountsByStatus[$status] ?? 0 ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php // Bookings by status - every allowed status is listed, missing ones show 0. ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header border-bottom">
                <h5 class="card-title mb-0">Bookings by Status</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr><th>Status</th><th class="text-end">Count</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach (['requested', 'accepted', 'paid', 'ongoing', 'completed', 'rejected', 'cancelled'] as $status): ?>
                                <tr>
                                    <td><?= ucfirst($status) ?></td>
                                    <td class="text-end"><?= $bookingCountsByStatus[$status] ?? 0 ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card shadow-sm">
            <div class="card-body">
                <h5 class="card-title">Quick actions</h5>
                <a href="<?= BASE_URL ?>/admin/approvals.php" class="btn btn-primary w-100 mb-2">Listing approvals</a>
                <a href="<?= BASE_URL ?>/admin/users.php" class="btn btn-outline-primary w-100">Manage users</a>
            </div>
        </div>
    </div>
</div>

<?php page_footer(); ?>

