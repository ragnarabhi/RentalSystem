<?php
declare(strict_types=1);

/*
 * Admin: manage users.
 * Lists all accounts and lets the admin activate/deactivate a user or move them
 * between renter/owner and admin. Two safety rules: you can't change your own
 * account here, and the last active admin can't be deactivated or demoted.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Manage Users';
$user = require_role('admin');

// Action handler (POST + CSRF).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Invalid request.');
    } else {
        $targetId = $_POST['target_id'] ?? '';
        $action = $_POST['action'] ?? '';

        // Whitelist the action and block self-modification.
        if (!is_numeric($targetId) || !in_array($action, ['activate', 'deactivate', 'promote_admin', 'demote_admin'], true)) {
            set_flash('error', 'Invalid request.');
        } elseif ((int)$targetId === $user['id']) {
            set_flash('error', 'You cannot modify your own account from here.');
        } else {
            // Check if target is the last active admin (for deactivate/demote).
            if (in_array($action, ['deactivate', 'demote_admin'], true)) {
                $adminCount = $pdo->prepare(
                    'SELECT COUNT(*) FROM users WHERE role = ? AND is_active = 1'
                );
                $adminCount->execute(['admin']);
                $adminCount = (int)$adminCount->fetchColumn();

                $target = $pdo->prepare('SELECT role, is_active FROM users WHERE id = ? LIMIT 1');
                $target->execute([$targetId]);
                $target = $target->fetch();

                if ($target && $target['role'] === 'admin' && $adminCount <= 1) {
                    set_flash('error', 'Cannot deactivate or demote the last active admin.');
                    redirect(BASE_URL . '/admin/users.php');
                }
            }

            // Every UPDATE repeats "id != admin" as a second guard against self-edits.
            if ($action === 'activate') {
                $pdo->prepare('UPDATE users SET is_active = 1 WHERE id = ? AND id != ?')->execute([$targetId, $user['id']]);
                set_flash('success', 'User activated.');
            } elseif ($action === 'deactivate') {
                $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = ? AND id != ?')->execute([$targetId, $user['id']]);
                set_flash('success', 'User deactivated.');
            } elseif ($action === 'promote_admin') {
                $pdo->prepare('UPDATE users SET role = ? WHERE id = ? AND id != ?')->execute(['admin', $targetId, $user['id']]);
                set_flash('success', 'User promoted to admin.');
            } elseif ($action === 'demote_admin') {
                // Demotion always lands on "renter" (owner accounts keep their own role if re-registered).
                $pdo->prepare('UPDATE users SET role = ? WHERE id = ? AND id != ?')->execute(['renter', $targetId, $user['id']]);
                set_flash('success', 'Admin demoted to renter.');
            }
        }
    }
    redirect(BASE_URL . '/admin/users.php');
}

// All users, grouped by role (alphabetical) and then by name.
$stmt = $pdo->query(
    'SELECT id, name, email, role, is_active, created_at FROM users ORDER BY role DESC, name ASC'
);
$users = $stmt->fetchAll();

// Same count used for the badge and for the last-admin guard above.
$adminCount = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = ? AND is_active = 1');
$adminCount->execute(['admin']);
$adminCount = (int)$adminCount->fetchColumn();

page_header($pageTitle);
?>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card shadow-sm mb-4">
            <div class="card-header border-bottom d-flex justify-content-between align-items-center">
                <h2 class="card-title mb-0">Manage Users</h2>
                <span class="badge bg-primary"><?= $adminCount ?> active admin<?= $adminCount !== 1 ? 's' : '' ?></span>
            </div>
            <div class="card-body">
                <?php if (empty($users)): ?>
                    <div class="empty-state py-4">
                        <h3>No users</h3>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th class="text-end" style="width: 220px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $u): ?>
                                    <tr>
                                        <td><?= (int)$u['id'] ?></td>
                                        <td><?= e($u['name']) ?></td>
                                        <td><?= e($u['email']) ?></td>
                                        <td>
                                            <span class="listing-badge">
                                                <?= ucfirst(e($u['role'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-pill pill-<?= $u['is_active'] == 1 ? 'active' : 'inactive' ?>">
                                                <?= $u['is_active'] == 1 ? 'Active' : 'Inactive' ?>
                                            </span>
                                        </td>
                                        <?php // Buttons are hidden where the server would refuse anyway:
                                              // no actions on your own row, and no demote when only one admin is left. ?>
                                        <td class="text-end">
                                            <?php if ((int)$u['id'] === $user['id']): ?>
                                                <span class="text-muted small">You</span>
                                            <?php else: ?>
                                                <?php if ($u['is_active'] == 1): ?>
                                                    <form action="<?= BASE_URL ?>/admin/users.php" method="post" class="d-inline me-2" onsubmit="return confirm('Deactivate this user?');">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="target_id" value="<?= (int)$u['id'] ?>">
                                                        <input type="hidden" name="action" value="deactivate">
                                                        <button type="submit" class="btn btn-danger btn-sm">Deactivate</button>
                                                    </form>
                                                <?php else: ?>
                                                    <form action="<?= BASE_URL ?>/admin/users.php" method="post" class="d-inline me-2" onsubmit="return confirm('Activate this user?');">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="target_id" value="<?= (int)$u['id'] ?>">
                                                        <input type="hidden" name="action" value="activate">
                                                        <button type="submit" class="btn btn-success btn-sm">Activate</button>
                                                    </form>
                                                <?php endif ?>

                                                <?php if ($u['role'] !== 'admin'): ?>
                                                    <form action="<?= BASE_URL ?>/admin/users.php" method="post" class="d-inline me-2" onsubmit="return confirm('Promote this user to admin?');">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="target_id" value="<?= (int)$u['id'] ?>">
                                                        <input type="hidden" name="action" value="promote_admin">
                                                        <button type="submit" class="btn btn-outline-primary btn-sm">Promote to Admin</button>
                                                    </form>
                                                <?php else: ?>
                                                    <?php if ($adminCount > 1): ?>
                                                        <form action="<?= BASE_URL ?>/admin/users.php" method="post" class="d-inline me-2" onsubmit="return confirm('Demote this admin to renter?');">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="target_id" value="<?= (int)$u['id'] ?>">
                                                            <input type="hidden" name="action" value="demote_admin">
                                                            <button type="submit" class="btn btn-outline-danger btn-sm">Demote to Renter</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <span class="text-muted small">Last admin</span>
                                                    <?php endif ?>
                                                <?php endif ?>
                                            <?php endif ?>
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
