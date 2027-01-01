<?php
declare(strict_types=1);

/*
 * Renter dashboard landing page. Just a welcome card plus links to the pages
 * renters actually use (Explore, Search).
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Renter Dashboard';
$user = require_role('renter');

page_header($pageTitle);
?>

<div class="row">
    <div class="col-md-8">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="card-title">Renter Dashboard</h2>
                <p class="text-muted">Welcome back, <?= e($user['name']) ?>.</p>
                <p>This is your renter dashboard placeholder. Coming soon:</p>
                <ul>
                    <li>Explore cities and browse listings</li>
                    <li>Search rooms, bikes, and cars</li>
                    <li>Book and pay (demo)</li>
                    <li>View your bookings</li>
                    <li>Rate completed stays</li>
                </ul>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm">
            <div class="card-body">
                <h5 class="card-title">Quick actions</h5>
                <a href="<?= BASE_URL ?>/explore.php" class="btn btn-primary w-100 mb-2">Explore cities</a>
                <a href="<?= BASE_URL ?>/search.php" class="btn btn-outline-primary w-100">Search listings</a>
            </div>
        </div>
    </div>
</div>

<?php page_footer(); ?>
