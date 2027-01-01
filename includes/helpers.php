<?php
declare(strict_types=1);

/*
 * Shared layout pieces used by every page: the HTML head + navbar (page_header),
 * the closing scripts + theme toggle (page_footer), plus a few small helpers for
 * images and ratings. Leaves any page-specific <head> tags to the $headHtml argument.
 */

require_once __DIR__ . '/auth.php';

// -----------------------------------------------------------------------------
// Page helpers (helpers.php only)
// -----------------------------------------------------------------------------

/**
 * Prints the doctype, <head>, navbar and opens the main container.
 * $headHtml is extra markup for <head> (e.g. a page-only stylesheet).
 * $withContainer can be false for pages that render their own full-width layout (home).
 */
function page_header(string $title, string $headHtml = '', bool $withContainer = true): void {
    $flash = flash();
    $user = is_logged_in() ? current_user() : null;
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="light" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | Rently</title>
    <script>
    // Runs before the page paints so the saved light/dark choice doesn't flash.
    // Sets both our own data-theme and Bootstrap's data-bs-theme.
    (function () {
        try {
            var theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', theme);
            document.documentElement.setAttribute('data-bs-theme', theme);
        } catch (e) {}
    })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
    <?= $headHtml ?>
</head>
<body>
    <?php // Shared navbar. Links in the dropdown depend on the logged-in user's role. ?>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
        <div class="container">
            <a class="navbar-brand" href="<?= BASE_URL ?>/index.php">Rently</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="nav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/index.php">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/explore.php">Explore</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/search.php">Search</a></li>
                </ul>
                <ul class="navbar-nav">
                    <?php // Theme toggle. The moon shows in light mode, the sun in dark mode. ?>
                    <li class="nav-item">
                        <button id="theme-toggle" class="btn btn-link nav-link" aria-label="Toggle theme" title="Toggle theme" style="color: rgba(255,255,255,0.85); padding: 0.5rem 0.75rem;">
                            <svg id="theme-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                            </svg>
                            <svg id="theme-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" style="display:none">
                                <circle cx="12" cy="12" r="4" fill="currentColor" stroke="none"/>
                                <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>
                            </svg>
                        </button>
                    </li>
                    <?php if ($user): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                                <?= e($user['name']) ?> (<?= e($user['role']) ?>)
                            </a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="<?= BASE_URL ?>/dashboard/<?= e($user['role']) ?>.php">Dashboard</a></li>
                                <li><a class="dropdown-item" href="<?= BASE_URL ?>/search.php">Search</a></li>
                                <?php if ($user['role'] === 'owner'): ?>
                                    <li><a class="dropdown-item" href="<?= BASE_URL ?>/listings/my-listings.php">My Listings</a></li>
                                    <li><a class="dropdown-item" href="<?= BASE_URL ?>/listings/create.php">Add Listing</a></li>
                                    <li><a class="dropdown-item" href="<?= BASE_URL ?>/bookings/manage.php">Manage Bookings</a></li>
                                <?php elseif ($user['role'] === 'renter'): ?>
                                    <li><a class="dropdown-item" href="<?= BASE_URL ?>/bookings/my-bookings.php">My Bookings</a></li>
                                <?php elseif ($user['role'] === 'admin'): ?>
                                    <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/approvals.php">Listing Approvals</a></li>
                                    <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/users.php">Manage Users</a></li>
                                <?php endif; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li><form action="<?= BASE_URL ?>/auth/logout.php" method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="dropdown-item text-danger">Logout</button>
                                </form></li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/auth/login.php">Login</a></li>
                        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/auth/register.php">Register</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <?php // Home page opts out of the container so its hero can span the full width. ?>
    <?php if ($withContainer): ?><div class="container"><?php endif; ?>
        <?php // One-time flash message (success/error) queued before a redirect. ?>
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
<?php
}

/**
 * Closes the main container, loads Bootstrap's JS bundle and wires up the theme toggle.
 * The toggle flips between light/dark, swaps the icon, and remembers the choice in localStorage.
 */
function page_footer(bool $withContainer = true): void {
    ?>
    <?php if ($withContainer): ?></div><?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Theme toggle lives in the navbar; this script keeps the attributes, icons
    // and saved preference in sync on every page.
    (function() {
        var root = document.documentElement;
        var themeToggle = document.getElementById('theme-toggle');
        var themeIconMoon = document.getElementById('theme-icon-moon');
        var themeIconSun = document.getElementById('theme-icon-sun');

        function applyTheme(theme) {
            root.setAttribute('data-theme', theme);
            root.setAttribute('data-bs-theme', theme);
            if (themeIconMoon) themeIconMoon.style.display = theme === 'dark' ? 'none' : 'block';
            if (themeIconSun) themeIconSun.style.display = theme === 'dark' ? 'block' : 'none';
        }

        // Whatever the head script already picked is what we start with.
        applyTheme(root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');

        if (themeToggle) {
            themeToggle.addEventListener('click', function() {
                var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                applyTheme(next);
                try {
                    localStorage.setItem('theme', next);
                } catch (e) {}
            });
        }
    })();
    </script>
</body>
</html>
<?php
}

/**
 * Find an image in assets/images by base name, matching the extension/name
 * case-insensitively (works on both Windows and Linux hosts).
 * Checks webp/avif/jpg/png/svg in that order and falls back to room.svg.
 */
function imagePath(string $name): string {
    static $files = null;
    if ($files === null) {
        // Scan the folder once per request and reuse the list.
        $files = array_map('basename', glob(__DIR__ . '/../assets/images/*') ?: []);
    }
    foreach (['webp', 'avif', 'jpg', 'jpeg', 'png', 'svg'] as $ext) {
        $wanted = $name . '.' . $ext;
        foreach ($files as $file) {
            if (strcasecmp($file, $wanted) === 0) {
                return BASE_URL . '/assets/images/' . rawurlencode($file);
            }
        }
    }
    return BASE_URL . '/assets/images/room.svg';
}

/**
 * Turn a stored listing image path into a full URL.
 * Relative paths are stored as "assets/images/...", which breaks on nested pages.
 * The seed placeholder SVGs fall back to the matching category photo.
 */
function listingImage(?string $path, string $type = ''): string {
    $path = trim((string)$path);
    // Empty paths and the seed placeholder SVGs map to the category photo
    // (rooms, homestays, bikes or cars) based on the listing type.
    if ($path === '' || stripos($path, 'placeholder-') !== false) {
        $map = ['room' => 'rooms', 'homestay' => 'homestays', 'bike' => 'bikes', 'car' => 'cars'];
        return imagePath($map[$type] ?? 'rooms');
    }
    // Full URLs and root-relative paths are already usable as they are.
    if (preg_match('#^(https?:)?//#i', $path) || strpos($path, '/') === 0) {
        return $path;
    }
    return BASE_URL . '/' . ltrim($path, '/');
}

/**
 * Fetch average rating and review count for multiple listings in one query.
 * Returns an array keyed by listing_id: ['avg' => float, 'count' => int]
 */
function getListingRatings($pdo, array $listingIds): array {
    if (empty($listingIds)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($listingIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT listing_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count
         FROM reviews
         WHERE listing_id IN ($placeholders)
         GROUP BY listing_id"
    );
    $stmt->execute($listingIds);
    $result = [];
    while ($row = $stmt->fetch()) {
        $result[(int)$row['listing_id']] = [
            'avg' => (float)$row['avg_rating'],
            'count' => (int)$row['review_count'],
        ];
    }
    return $result;
}

