<?php
declare(strict_types=1);

/*
 * "My Listings" page for owners. Lists every listing they own and lets them
 * activate/deactivate one (POST + CSRF + ownership check) or jump to edit/create.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'My Listings';
$user = require_role('owner');

// Activate/deactivate handler. Both actions set the same flag; only the value differs.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Invalid request.');
    } else {
        $listingId = $_POST['listing_id'] ?? '';
        $action = $_POST['action'] ?? '';

        // Whitelist the action and make sure the id is a number.
        if (!is_numeric($listingId) || !in_array($action, ['activate', 'deactivate'], true)) {
            set_flash('error', 'Invalid request.');
        } else {
            // Ownership check before touching the row.
            $stmt = $pdo->prepare('SELECT id, is_active FROM listings WHERE id = ? AND owner_id = ? LIMIT 1');
            $stmt->execute([$listingId, $user['id']]);
            $listing = $stmt->fetch();

            if (!$listing) {
                set_flash('error', 'Listing not found or you do not own it.');
            } else {
                $newStatus = ($action === 'activate') ? 1 : 0;
                $stmt = $pdo->prepare('UPDATE listings SET is_active = ? WHERE id = ? AND owner_id = ?');
                $stmt->execute([$newStatus, $listingId, $user['id']]);
                set_flash('success', $action === 'activate' ? 'Listing activated.' : 'Listing deactivated.');
            }
        }
    }
    // Redirect after POST so refreshing doesn't re-submit the form.
    redirect(BASE_URL . '/listings/my-listings.php');
}

// All of this owner's listings, newest first, with city names.
$stmt = $pdo->prepare(
    'SELECT l.*, c.name AS city_name
     FROM listings l
     JOIN cities c ON l.city_id = c.id
     WHERE l.owner_id = ?
     ORDER BY l.created_at DESC'
);
$stmt->execute([$user['id']]);
$listings = $stmt->fetchAll();

page_header($pageTitle);
?>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card shadow-sm mb-4">
            <div class="card-header border-bottom d-flex justify-content-between align-items-center">
                <h2 class="card-title mb-0">My Listings</h2>
                <a href="<?= BASE_URL ?>/listings/create.php" class="btn btn-primary btn-sm">+ Add Listing</a>
            </div>
            <div class="card-body">
                <?php if (empty($listings)): ?>
                    <?php // Nothing yet - nudge the owner to create a listing. ?>
                    <div class="empty-state py-4">
                        <h3>No listings yet</h3>
                        <p class="text-muted">Create your first listing to get started.</p>
                        <a href="<?= BASE_URL ?>/listings/create.php" class="btn btn-primary">Add Listing</a>
                    </div>
                <?php else: ?>
                    <?php // One row per listing: status is admin approval, Active is the owner's own on/off switch. ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>Image</th>
                                    <th>Title</th>
                                    <th>City</th>
                                    <th>Type</th>
                                    <th>Status</th>
                                    <th>Active</th>
                                    <th class="text-end" style="width: 200px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($listings as $listing): ?>
                                    <tr>
                                        <td><?= (int)$listing['id'] ?></td>
                                        <td>
                                            <img src="<?= e(listingImage($listing['image_url'], $listing['type'])) ?>" alt="Listing" style="width: 60px; height: 60px; object-fit: cover; border-radius: 6px;">
                                        </td>
                                        <td><?= e($listing['title']) ?></td>
                                        <td><?= e($listing['city_name']) ?></td>
                                        <td>
                                            <span class="listing-badge">
                                                <?= ucfirst(e($listing['type'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-pill pill-<?= e($listing['status']) ?>">
                                                <?= ucfirst(e($listing['status'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-pill pill-<?= $listing['is_active'] == 1 ? 'active' : 'inactive' ?>">
                                                <?= $listing['is_active'] == 1 ? 'Active' : 'Inactive' ?>
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <a href="<?= BASE_URL ?>/listings/edit.php?id=<?= (int)$listing['id'] ?>" class="btn btn-outline-primary btn-sm">Edit</a>
                                            <?php // Confirm dialog + hidden action value; the server only accepts activate/deactivate. ?>
                                            <form action="<?= BASE_URL ?>/listings/my-listings.php" method="post" class="d-inline" onsubmit="return confirm('Are you sure you want to <?= $listing['is_active'] == 1 ? 'deactivate' : 'activate' ?> this listing?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="listing_id" value="<?= (int)$listing['id'] ?>">
                                                <input type="hidden" name="action" value="<?= $listing['is_active'] == 1 ? 'deactivate' : 'activate' ?>">
                                                <button type="submit" class="btn btn-<?= $listing['is_active'] == 1 ? 'danger' : 'success' ?> btn-sm">
                                                    <?= $listing['is_active'] == 1 ? 'Deactivate' : 'Activate' ?>
                                                </button>
                                            </form>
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
