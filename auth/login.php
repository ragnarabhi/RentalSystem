<?php
declare(strict_types=1);

/*
 * Login page. Checks email + hashed password, refuses inactive accounts, and on
 * success regenerates the session id before sending the user to their dashboard
 * (or back to the page they came from via a validated return_to).
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Login';
// Already logged in? Skip the form.
$user = is_logged_in() ? current_user() : null;
if ($user) {
    redirect(BASE_URL . '/dashboard/' . $user['role'] . '.php');
}

// return_to is remembered in a hidden field across the failed attempt.
// Only internal paths under /rently/ are accepted.
$returnTo = $_GET['return_to'] ?? $_POST['return_to'] ?? '';
if ($returnTo !== '' && !isValidReturnUrl($returnTo)) {
    $returnTo = '';
}

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $returnTo = $_POST['return_to'] ?? '';

        if ($returnTo !== '' && !isValidReturnUrl($returnTo)) {
            $returnTo = '';
        }

        // Look the user up by email, then verify the hash. One generic error
        // message for both wrong email and wrong password so we don't reveal which.
        $stmt = $pdo->prepare(
            'SELECT id, name, email, password_hash, role, is_active FROM users WHERE email = ? LIMIT 1'
        );
        $stmt->execute([$email]);
        $row = $stmt->fetch();

        $valid = false;
        if ($row !== false && $row !== null && password_verify($password, $row['password_hash'])) {
            if (!empty($row['is_active']) && $row['is_active'] == 1) {
                $valid = true;
            }
        }

        if (!$valid) {
            $errors[] = 'Invalid email or password.';
        } else {
            // New session id on login to prevent session fixation.
            session_regenerate_id(true);
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['role'] = $row['role'];
            $_SESSION['name'] = $row['name'];
            // Stored raw here; the header escapes it when it is printed.
            set_flash('success', 'Welcome back, ' . $row['name'] . '!');
            // Go back to where the user was headed, otherwise their role dashboard.
            $redirectUrl = $returnTo !== '' ? $returnTo : BASE_URL . '/dashboard/' . $row['role'] . '.php';
            redirect($redirectUrl);
        }
    }
}

page_header($pageTitle);
?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="card-title text-center mb-4">Log in</h2>
                <?php // First error is enough on a login form. ?>
                <?php if ($errors): ?>
                    <div class="alert alert-danger"><?= e($errors[0]) ?></div>
                <?php endif; ?>
                <form method="post" action="<?= BASE_URL ?>/auth/login.php" novalidate>
                    <?= csrf_field() ?>
                    <?php // Hidden return_to keeps the redirect target across the POST. ?>
                    <?php if ($returnTo !== ''): ?>
                        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label">Email address</label>
                        <input type="email" name="email" class="form-control" value="<?= e($email) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Log in</button>
                </form>
                <p class="mt-3 text-center">Don't have an account? <a href="<?= BASE_URL ?>/auth/register.php<?= $returnTo !== '' ? '?return_to=' . urlencode($returnTo) : '' ?>">Register</a></p>
            </div>
        </div>
    </div>
</div>

<?php page_footer(); ?>
