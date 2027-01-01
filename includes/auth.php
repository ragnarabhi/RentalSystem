<?php
declare(strict_types=1);

/*
 * Session, authentication, CSRF and flash-message helpers.
 * Included by helpers.php, so every page gets a started session and the DB connection.
 * Login state is just $_SESSION['user_id']; the user row is re-read from the DB when needed.
 */

// Session security: set cookie parameters BEFORE session_start.
// HttpOnly keeps JS from reading the cookie; SameSite=Lax blocks cross-site POSTs.
// 'secure' stays false for local XAMPP over HTTP — set it to true on HTTPS.
$cookieParams = session_get_cookie_params();
session_set_cookie_params([
    'lifetime'   => $cookieParams['lifetime'],
    'path'       => $cookieParams['path'],
    'domain'     => $cookieParams['domain'],
    'secure'     => false,   // Set to true when served over HTTPS
    'httponly'   => true,    // HttpOnly: JS cannot read the cookie
    'samesite'   => 'Lax',   // SameSite=Lax: sent on same-site navigations only
]);
session_start();

// Require the shared DB connection.
require_once __DIR__ . '/../config/db.php';

// -----------------------------------------------------------------------------
// Authentication helpers (auth.php only)
// -----------------------------------------------------------------------------

// Escape helper for anything printed into HTML (ENT_QUOTES covers both quote styles).
function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Logged in simply means the session holds a user id.
function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

// Fresh row from the database for the logged-in user, or null if not logged in/deleted.
function current_user(): ?array {
    global $pdo;
    if (!is_logged_in()) {
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT id, name, email, role, is_active FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if ($user === false || $user === null) {
        return null;
    }
    return $user;
}

// Gate for protected pages: must be logged in AND have an active account.
// Otherwise the session is wiped, a flash is queued and the user lands on login.
function require_login(): array {
    $user = current_user();
    if ($user === null) {
        logout_user();
        session_start();
        session_regenerate_id(true);
        set_flash('error', 'Please log in to continue.');
        redirect(BASE_URL . '/auth/login.php');
    }
    if (!empty($user['is_active']) && $user['is_active'] == 1) {
        return $user;
    }
    // User exists in DB but is inactive — force logout.
    logout_user();
    session_start();
    session_regenerate_id(true);
    set_flash('error', 'Your account is inactive. Please contact support.');
    redirect(BASE_URL . '/auth/login.php');
}

// Same as require_login(), then checks the role. A wrong-role user is sent
// back to their own dashboard instead of seeing the page.
function require_role(string $role): array {
    $user = require_login();
    if ($user['role'] !== $role) {
        set_flash('error', 'You do not have permission to view that page.');
        redirect(BASE_URL . '/dashboard/' . $user['role'] . '.php');
    }
    return $user;
}

// Wipe the session data and expire the session cookie on the browser.
function logout_user(): void {
    session_unset();
    session_destroy();
    // Clear the session cookie.
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        true // httponly
    );
}

// One random token per session, created on first use and reused after that.
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Hidden input to drop inside every POST form.
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

// Constant-time comparison of the posted token against the session token.
function validate_csrf(mixed $provided): bool {
    if (!is_string($provided)) {
        return false;
    }
    $expected = $_SESSION['csrf_token'] ?? '';
    if ($expected === '') {
        return false;
    }
    return hash_equals($expected, $provided);
}

// -----------------------------------------------------------------------------
// Flash messages and redirect (auth.php only)
// -----------------------------------------------------------------------------

// Flash = a one-time message stored in the session and removed when read.
function flash(string $key = 'flash'): ?array {
    if (empty($_SESSION[$key])) {
        return null;
    }
    $value = $_SESSION[$key];
    unset($_SESSION[$key]);
    return $value;
}

// Queue a flash message for the next page load ('success' or 'error' map to Bootstrap alerts).
function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

// 302 redirect and stop the script.
function redirect(string $url): void {
    http_response_code(302);
    header('Location: ' . $url);
    exit;
}

/**
 * Get first name only for displaying reviewers (privacy).
 */
function getFirstName(string $fullName): string {
    $parts = explode(' ', trim($fullName));
    return $parts[0] ?? $fullName;
}

/**
 * Validate that a return URL is internal to this site.
 * Accepts paths starting with /rently/ or relative paths starting with /.
 * Rejects absolute URLs with hosts to prevent open redirect.
 */
function isValidReturnUrl(string $url): bool {
    if ($url === '') {
        return false;
    }
    // Must start with / and not contain a scheme or host
    if (!str_starts_with($url, '/')) {
        return false;
    }
    // Must be under /rently/ to stay within this app
    if (!str_starts_with($url, '/rently/') && $url !== '/rently/' && $url !== '/rently') {
        return false;
    }
    // Reject path traversal (.. segments)
    if (str_contains($url, '..')) {
        return false;
    }
    // Reject any scheme or protocol
    if (preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $url)) {
        return false;
    }
    // Reject protocol-relative URLs starting with //
    if (str_starts_with($url, '//')) {
        return false;
    }
    return true;
}
