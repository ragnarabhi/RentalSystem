<?php
declare(strict_types=1);

/*
 * Logout endpoint. Accepts POST only (with a CSRF token) so a random link or
 * image on another site can't log the user out. Always redirects to the login page.
 */

require_once __DIR__ . '/../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (validate_csrf($_POST['csrf_token'] ?? '')) {
        logout_user();
        // logout_user() destroyed the session, so open a fresh one just to hold the flash message.
        session_start();
        session_regenerate_id(true);
        set_flash('success', 'You have been logged out.');
    } else {
        set_flash('error', 'Invalid request.');
    }
}

redirect(BASE_URL . '/auth/login.php');
