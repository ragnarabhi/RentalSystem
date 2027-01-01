<?php
declare(strict_types=1);

/*
 * Listing search page (public).
 * Reads optional filters from the query string (keyword, city, type, sort), builds
 * one parameterised query against approved listings, then shows the filter form
 * and the matching cards.
 */

require_once __DIR__ . '/includes/helpers.php';

$pageTitle = 'Search Listings';
$user = is_logged_in() ? current_user() : null;

// Filters come straight from the URL so searches are shareable/bookmarkable.
$q = trim((string)($_GET['q'] ?? ''));
$cityFilter = $_GET['city'] ?? '';
$typeFilter = $_GET['type'] ?? '';
$sort = $_GET['sort'] ?? 'price_asc';

// Base query: approved + active listings from active owners, with each owner's
// name and the review averages joined in one go.
$sql = "
    SELECT l.*, c.name AS city_name, u.name AS owner_name,
           COALESCE(r.avg_rating, 0) AS avg_rating,
           COALESCE(r.review_count, 0) AS review_count
    FROM listings l
    JOIN cities c ON l.city_id = c.id
    JOIN users u ON l.owner_id = u.id
    LEFT JOIN (
        SELECT listing_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count
        FROM reviews
        GROUP BY listing_id
    ) r ON l.id = r.listing_id
    WHERE l.status = 'approved'
      AND l.is_active = 1
      AND u.is_active = 1
";
$params = [];

// Only add a city clause when the id is actually a number.
if ($cityFilter !== '' && is_numeric($cityFilter)) {
    $sql .= ' AND l.city_id = ?';
    $params[] = $cityFilter;
}
// Whitelist the type so a bogus value can't produce an empty condition.
if (in_array($typeFilter, ['room', 'homestay', 'bike', 'car'], true)) {
    $sql .= ' AND l.type = ?';
    $params[] = $typeFilter;
}
// Keyword search across title, description, city, type and owner name.
// % and _ are escaped first so they match literally instead of acting as wildcards.
if ($q !== '') {
    $sql .= ' AND (l.title LIKE ? OR l.description LIKE ? OR c.name LIKE ? OR l.type LIKE ? OR u.name LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

// Sorting. Stays are compared by hourly rate and vehicles by daily rate, since
// those are the prices shown on the cards. Unknown sort values fall back to price low->high.
if ($sort === 'price_desc') {
    $sql .= " ORDER BY 
        CASE 
            WHEN l.type IN ('room','homestay') THEN l.hourly_rate
            WHEN l.type IN ('bike','car') THEN l.daily_rate
        END DESC";
} elseif ($sort === 'price_asc') {
    $sql .= " ORDER BY 
        CASE 
            WHEN l.type IN ('room','homestay') THEN l.hourly_rate
            WHEN l.type IN ('bike','car') THEN l.daily_rate
        END ASC";
} elseif ($sort === 'best_rated') {
    $sql .= " ORDER BY r.avg_rating DESC, r.review_count DESC";
} else {
    $sql .= " ORDER BY 
        CASE 
            WHEN l.type IN ('room','homestay') THEN l.hourly_rate
            WHEN l.type IN ('bike','car') THEN l.daily_rate
        END ASC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listings = $stmt->fetchAll();

// Data for the filter dropdowns.
$cities = $pdo->query('SELECT id, name FROM cities ORDER BY name')->fetchAll();

// Human-readable labels for the type dropdown.
$types = ['room' => 'Room', 'homestay' => 'Homestay', 'bike' => 'Bike', 'car' => 'Car'];

page_header($pageTitle);
?>

<?php // Filter form. It submits with GET so every search ends up in the URL. ?>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="card-title mb-3">Search Listings</h2>
                <form method="get" action="<?= BASE_URL ?>/search.php" class="row g-3 align-items-end">
                    <div class="col-md-9">
                        <label class="form-label" for="search-q">Search</label>
                        <input type="search" id="search-q" name="q" class="form-control" placeholder="City, title, type..." value="<?= e($q) ?>">
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="search-city">City</label>
                        <select id="search-city" name="city" class="form-select">
                            <option value="">All cities</option>
                            <?php foreach ($cities as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= $cityFilter == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="search-type">Type</label>
                        <select id="search-type" name="type" class="form-select">
                            <option value="">All types</option>
                            <?php foreach ($types as $val => $label): ?>
                                <option value="<?= $val ?>" <?= $typeFilter === $val ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="search-sort">Sort by</label>
                        <select id="search-sort" name="sort" class="form-select">
                            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: low to high</option>
                            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: high to low</option>
                            <option value="best_rated" <?= $sort === 'best_rated' ? 'selected' : '' ?>>Best rated</option>
                        </select>
                    </div>
                </form>
            </div>
        </div>

        <?php // Empty state when the filters match nothing. ?>
        <?php if (empty($listings)): ?>
            <div class="empty-state py-4">
                <h3>No listings found</h3>
                <p class="text-muted">Try adjusting your filters.</p>
            </div>
        <?php else: ?>
            <?php // Result cards. Price is shown per hour for stays and per day for vehicles. ?>
            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
                <?php foreach ($listings as $listing): ?>
                    <div class="col">
                        <div class="card listing-card shadow-sm">
                            <img src="<?= e(listingImage($listing['image_url'], $listing['type'])) ?>" class="card-img-top" alt="Listing image">
                            <div class="card-body">
                                <div class="listing-meta">
                                    <span class="listing-badge">
                                        <?= ucfirst(e($listing['type'])) ?>
                                    </span>
                                    <span class="status-pill pill-approved">Approved</span>
                                </div>
                                <h5 class="card-title"><?= e($listing['title']) ?></h5>
                                <p class="card-text text-truncated"><?= e($listing['description']) ?></p>
                                <div class="listing-meta mt-2">
                                    <span><strong><?= e($listing['city_name']) ?></strong></span>
                                    <span>by <?= e($listing['owner_name']) ?></span>
                                </div>
                                <div class="mt-2">
                                    <?php if ($listing['type'] === 'room' || $listing['type'] === 'homestay'): ?>
                                        <span class="fs-5 text-primary fw-bold">₹<?= number_format((float)$listing['hourly_rate'], 2) ?></span> <span class="text-muted small">/ hour</span>
                                    <?php else: ?>
                                        <span class="fs-5 text-primary fw-bold">₹<?= number_format((float)$listing['daily_rate'], 2) ?></span> <span class="text-muted small">/ day</span>
                                    <?php endif; ?>
                                </div>
                                <div class="rating-badge mt-2">
                                    <?php if ((int)$listing['review_count'] > 0): ?>
                                        <span class="badge bg-warning text-dark">
                                            <span class="me-1">★</span>
                                            <?= number_format((float)$listing['avg_rating'], 1) ?>
                                            (<?= (int)$listing['review_count'] ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">No ratings yet</span>
                                    <?php endif; ?>
                                </div>
                                <a href="<?= BASE_URL ?>/listing.php?id=<?= (int)$listing['id'] ?>" class="btn btn-primary w-100 mt-2">View & Book</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php page_footer(); ?>

