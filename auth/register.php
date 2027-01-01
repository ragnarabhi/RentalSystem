<?php
declare(strict_types=1);

/*
 * Registration page. New users can pick the renter or owner role (admin accounts
 * are seeded separately). Passwords are hashed with password_hash(); after signup
 * the user is sent to login, keeping a valid return_to if there was one.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Register';
// Already logged in? Go straight to the dashboard.
$user = is_logged_in() ? current_user() : null;
if ($user) {
    redirect(BASE_URL . '/dashboard/' . $user['role'] . '.php');
}

// Only internal return paths are kept; anything else is dropped.
$returnTo = $_GET['return_to'] ?? $_POST['return_to'] ?? '';
if ($returnTo !== '' && !isValidReturnUrl($returnTo)) {
    $returnTo = '';
}

// $input keeps what was typed so the form can be pre-filled after an error.
$errors = [];
$input = ['name' => '', 'email' => '', 'role' => 'renter'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
        $input['name']    = trim($_POST['name'] ?? '');
        $input['email']   = trim($_POST['email'] ?? '');
        $input['role']    = $_POST['role'] ?? 'renter';
        $password         = $_POST['password'] ?? '';
        $confirmPassword  = $_POST['confirm_password'] ?? '';
        $returnTo         = $_POST['return_to'] ?? '';

        if ($returnTo !== '' && !isValidReturnUrl($returnTo)) {
            $returnTo = '';
        }

        // Field validation. Role is a strict whitelist so nobody can self-register as admin.
        if ($input['name'] === '') {
            $errors[] = 'Name is required.';
        }
        if ($input['email'] === '' || !filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email is required.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $confirmPassword) {
            $errors[] = 'Passwords do not match.';
        }
        if (!in_array($input['role'], ['renter', 'owner'], true)) {
            $errors[] = 'Invalid role selected.';
        }

        if (empty($errors)) {
            // Emails must be unique (the DB has a UNIQUE index too).
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$input['email']]);
            if ($stmt->fetch() !== false) {
                $errors[] = 'An account with this email already exists.';
            } else {
                // Never store the plain password.
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    'INSERT INTO users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)'
                );
                $stmt->execute([$input['name'], $input['email'], $hash, $input['role']]);
                set_flash('success', 'Account created. Please log in.');
                $loginUrl = BASE_URL . '/auth/login.php';
                if ($returnTo !== '') {
                    $loginUrl .= '?return_to=' . urlencode($returnTo);
                }
                redirect($loginUrl);
            }
        }
    }
}

page_header($pageTitle);
?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="card-title text-center mb-4">Create an account</h2>
                <?php // All validation errors at once. ?>
                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <form method="post" action="<?= BASE_URL ?>/auth/register.php" novalidate>
                    <?= csrf_field() ?>
                    <?php // Keep the redirect target across the POST. ?>
                    <?php if ($returnTo !== ''): ?>
                        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label">Full name</label>
                        <input type="text" name="name" class="form-control" value="<?= e($input['name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email address</label>
                        <input type="email" name="email" class="form-control" value="<?= e($input['email']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" minlength="8" required>
                        <div class="form-text">At least 8 characters.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirm password</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Register as</label>
                        <div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="role" id="role_renter" value="renter" <?= $input['role'] === 'renter' ? 'checked' : '' ?> required>
                                <label class="form-check-label" for="role_renter">Renter</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="role" id="role_owner" value="owner" <?= $input['role'] === 'owner' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="role_owner">Owner</label>
                            </div>
                            <div class="form-text">Only renter or owner. Admin accounts are created by the system.</div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Create account</button>
                </form>
                <p class="mt-3 text-center">Already have an account? <a href="<?= BASE_URL ?>/auth/login.php<?= $returnTo !== '' ? '?return_to=' . urlencode($returnTo) : '' ?>">Log in</a></p>
            </div>
        </div>
    </div>
</div>

<?php page_footer(); ?>
