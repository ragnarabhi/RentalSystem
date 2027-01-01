<?php
declare(strict_types=1);

/*
 * Admin: listing approvals.
 * Shows every listing waiting in "pending" and lets the admin approve or reject it.
 * Approve/reject only applies to pending rows - already handled listings are left alone.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Listing Approvals';
$user = require_role('admin');

// Approve/reject handler (POST + CSRF).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Invalid request.');
    } else {
        $listingId = $_POST['listing_id'] ?? '';
        $action = $_POST['action'] ?? '';

        if (!is_numeric($listingId) || !in_array($action, ['approve', 'reject'], true)) {
            set_flash('error', 'Invalid request.');
        } else {
            $newStatus = ($action === 'approve') ? 'approved' : 'rejected';
            // The status = 'pending' condition stops a stale page or crafted request
            // from re-approving or rejecting a listing that was already decided.
            $stmt = $pdo->prepare("UPDATE listings SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'pending'");
            $stmt->execute([$newStatus, $listingId]);
            if ($stmt->rowCount() === 0) {
                set_flash('error', 'Listing not found or already reviewed.');
            } else {
                set_flash('success', 'Listing ' . $newStatus . '.');
            }
        }
    }
    // Redirect after POST so a refresh doesn't repeat the action.
    redirect(BASE_URL . '/admin/approvals.php');
}

// Pending listings, oldest first, with city and owner details for context.
$stmt = $pdo->prepare(
    'SELECT l.*, c.name AS city_name, u.name AS owner_name, u.email AS owner_email
     FROM listings l
     JOIN cities c ON l.city_id = c.id
     JOIN users u ON l.owner_id = u.id
     WHERE l.status = ?
     ORDER BY l.created_at ASC'
);
$stmt->execute(['pending']);
$pending = $stmt->fetchAll();

page_header($pageTitle);
?>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card shadow-sm">
            <div class="card-header border-bottom d-flex justify-content-between align-items-center">
                <h2 class="card-title mb-0">Listing Approvals</h2>
                <span class="badge bg-primary"><?= count($pending) ?> pending</span>
            </div>
            <div class="card-body">
                <?php if (empty($pending)): ?>
                    <?php // Queue is clear. ?>
                    <div class="empty-state py-4">
                        <h3>No pending listings</h3>
                        <p class="text-muted">All caught up — no listings awaiting approval.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>Image</th>
                                    <th>Title</th>
                                    <th>City</th>
                                    <th>Type</th>
                                    <th>Owner</th>
                                    <th>Submitted</th>
                                    <th class="text-end" style="width: 180px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pending as $listing): ?>
                                    <tr>
                                        <td><?= (int)$listing['id'] ?></td>
                                        <td>
                                            <img src="<?= e(listingImage($listing['image_url'], $listing['type'])) ?>" alt="Listing" style="width: 50px; height: 50px; object-fit: cover; border-radius: 6px;">
                                        </td>
                                        <td><?= e($listing['title']) ?></td>
                                        <td><?= e($listing['city_name']) ?></td>
                                        <td><?= ucfirst(e($listing['type'])) ?></td>
                                        <td>
                                            <div><?= e($listing['owner_name']) ?></div>
                                            <div class="small text-muted"><?= e($listing['owner_email']) ?></div>
                                        </td>
                                        <td><?= date('M d, Y', strtotime($listing['created_at'])) ?></td>
                                        <?php // Each button posts the listing id + action; the handler above does the rest. ?>
                                        <td class="text-end">
                                            <form action="<?= BASE_URL ?>/admin/approvals.php" method="post" class="d-inline me-2" onsubmit="return confirm('Approve this listing?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="listing_id" value="<?= (int)$listing['id'] ?>">
                                                <input type="hidden" name="action" value="approve">
                                                <button type="submit" class="btn btn-success btn-sm">Approve</button>
                                            </form>
                                            <form action="<?= BASE_URL ?>/admin/approvals.php" method="post" class="d-inline" onsubmit="return confirm('Reject this listing?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="listing_id" value="<?= (int)$listing['id'] ?>">
                                                <input type="hidden" name="action" value="reject">
                                                <button type="submit" class="btn btn-danger btn-sm">Reject</button>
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
