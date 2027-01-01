<?php
declare(strict_types=1);

/*
 * Home page.
 * Loads the city list, per-city listing counts and the highest-rated listings,
 * then renders the hero, city stat cards, category tiles, "how it works" and footer.
 * Guests can view everything; only the navbar changes once logged in.
 */

require_once __DIR__ . '/includes/helpers.php';

$pageTitle = 'Rently — Rooms, Homestays, Bikes & Cars';
$user = is_logged_in() ? current_user() : null;

// All cities, alphabetical. The first row also supplies the default hero photo.
$cities = $pdo->query('SELECT id, name, slug, latitude, longitude, description FROM cities ORDER BY name')->fetchAll();

// Count stays and vehicles per city. Only approved, active listings from active
// owners count; the LEFT JOIN keeps cities that have zero listings.
$cityStats = [];
$stmt = $pdo->query(
    'SELECT c.id,
            COUNT(CASE WHEN l.type IN ("room","homestay") AND l.status = "approved" AND l.is_active = 1 AND u.is_active = 1 THEN 1 END) AS stays_count,
            COUNT(CASE WHEN l.type IN ("bike","car") AND l.status = "approved" AND l.is_active = 1 AND u.is_active = 1 THEN 1 END) AS vehicles_count
     FROM cities c
     LEFT JOIN listings l ON l.city_id = c.id
     LEFT JOIN users u ON l.owner_id = u.id
     GROUP BY c.id'
);
while ($row = $stmt->fetch()) {
    $cityStats[(int)$row['id']] = [
        'stays' => (int)$row['stays_count'],
        'vehicles' => (int)$row['vehicles_count'],
    ];
}

// Top 6 listings by average review rating, ties broken by review count.
// Listings with no reviews still appear (COALESCE turns NULL into 0) but rank last.
$topListings = $pdo->query(
    'SELECT l.*, c.name AS city_name, u.name AS owner_name,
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
     WHERE l.status = "approved" AND l.is_active = 1 AND u.is_active = 1
     ORDER BY r.avg_rating DESC, r.review_count DESC
     LIMIT 6'
)->fetchAll();

// Credits are kept in a separate editable file so they can be filled in later.
$photoCredits = [];
$creditsFile = __DIR__ . '/assets/images/photo-credits.php';
if (file_exists($creditsFile)) {
    $photoCredits = include $creditsFile;
}

page_header($pageTitle, '<link href="' . BASE_URL . '/assets/css/home.css" rel="stylesheet">', false);
?>

<?php // Hero: full-width photo banner with the quick search box. ?>
<header class="hero" id="hero">
    <div class="hero-overlay"></div>
    <div class="hero-content">
        <div class="hero-text">
            <h1 class="hero-title">Rent Anything,<br><span class="text-gradient">Anywhere</span></h1>
            <p class="hero-subtitle">Rooms, homestays, bikes and cars across Karnataka's most beautiful cities.</p>
            <div class="hero-search">
                <div class="search-box">
                    <input type="text" id="hero-search" placeholder="Search by city, type..." class="search-input">
                    <button class="btn btn-primary btn-lg" onclick="doSearch()">Search</button>
                </div>
            </div>
        </div>
    </div>
    <div class="hero-visual">
        <img id="hero-image"
             src="<?= imagePath($cities[0]['slug']) ?>"
             alt="<?= e($cities[0]['name']) ?> city view"
             class="hero-image">
    </div>
</header>

<?php // City cards. Clicking one opens explore.php for that city. ?>
<div class="city-stats" id="city-stats">
    <div class="container">
        <div class="row g-3 justify-content-center">
            <?php foreach ($cities as $city): ?>
                <?php
                $stats = $cityStats[(int)$city['id']] ?? ['stays' => 0, 'vehicles' => 0];
                $total = $stats['stays'] + $stats['vehicles'];
                $icons = [
                    'bengaluru' => '🏙️',
                    'mysuru' => '🏰',
                    'mangaluru' => '🏖️',
                    'hampi' => '🏛️',
                    'chikkamagaluru' => '☕',
                ];
                $icon = $icons[$city['slug']] ?? '📍';
                ?>
                <div class="col-6 col-sm-4 col-lg-2">
                    <div class="city-stat-card" data-city="<?= (int)$city['id'] ?>" onclick="exploreCity(<?= (int)$city['id'] ?>)">
                        <div class="stat-icon"><span><?= $icon ?></span></div>
                        <h3 class="stat-number" data-value="<?= $total ?>">0</h3>
                        <p class="stat-label"><?= e($city['name']) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php // Category shortcuts - each tile opens search filtered to one listing type. ?>
<section class="services py-5">
    <div class="container">
        <h2 class="section-title">What do you need?</h2>
        <p class="section-subtitle">Pick a category to start exploring</p>
        <div class="services-grid">
            <div class="service-card stays" onclick="location.href='<?= BASE_URL ?>/search.php?type=room'">
                <div class="service-image">
                    <img src="<?= imagePath('rooms') ?>" alt="Rooms">
                    <div class="service-overlay"></div>
                </div>
                <div class="service-info">
                    <h3>Rooms</h3>
                    <p>Hourly stays for short trips</p>
                    <span class="arrow">→</span>
                </div>
            </div>
            <div class="service-card homestays" onclick="location.href='<?= BASE_URL ?>/search.php?type=homestay'">
                <div class="service-image">
                    <img src="<?= imagePath('homestays') ?>" alt="Homestays">
                    <div class="service-overlay"></div>
                </div>
                <div class="service-info">
                    <h3>Homestays</h3>
                    <p>Family-run stays with local charm</p>
                    <span class="arrow">→</span>
                </div>
            </div>
            <div class="service-card bikes" onclick="location.href='<?= BASE_URL ?>/search.php?type=bike'">
                <div class="service-image">
                    <img src="<?= imagePath('bikes') ?>" alt="Bikes">
                    <div class="service-overlay"></div>
                </div>
                <div class="service-info">
                    <h3>Bikes</h3>
                    <p>Daily rentals for city rides</p>
                    <span class="arrow">→</span>
                </div>
            </div>
            <div class="service-card cars" onclick="location.href='<?= BASE_URL ?>/search.php?type=car'">
                <div class="service-image">
                    <img src="<?= imagePath('cars') ?>" alt="Cars">
                    <div class="service-overlay"></div>
                </div>
                <div class="service-info">
                    <h3>Cars</h3>
                    <p>Daily rentals for outstation trips</p>
                    <span class="arrow">→</span>
                </div>
            </div>
        </div>
    </div>
</section>

<?php // Top-rated listings. Only shown when at least one approved listing exists. ?>
<?php if (!empty($topListings)): ?>
<section class="top-listings py-5">
    <div class="container">
        <div class="row justify-content-between align-items-center mb-4">
            <div class="col-auto">
                <h2 class="section-title mb-0">Top Rated Stays</h2>
            </div>
            <div class="col-auto">
                <a href="<?= BASE_URL ?>/search.php" class="btn btn-outline-primary">View All →</a>
            </div>
        </div>
        <div class="row row-cols-1 row-cols-md-3 row-cols-lg-4 g-4">
            <?php // Listing type -> image base name, so each card shows its own category photo. ?>
            <?php $typeImages = ['room' => 'rooms', 'homestay' => 'homestays', 'bike' => 'bikes', 'car' => 'cars']; ?>
            <?php foreach ($topListings as $listing): ?>
                <div class="col">
                    <div class="card listing-card h-100">
                        <img src="<?= imagePath($typeImages[$listing['type']] ?? 'rooms') ?>" class="card-img-top" alt="<?= e($listing['title']) ?>">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <span class="listing-badge">
                                    <?= ucfirst(e($listing['type'])) ?>
                                </span>
                                <?php if ((int)$listing['review_count'] > 0): ?>
                                    <span class="badge bg-warning text-dark">
                                        ★ <?= number_format((float)$listing['avg_rating'], 1) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <h5 class="card-title"><?= e($listing['title']) ?></h5>
                            <p class="card-text text-truncated text-muted small"><?= e($listing['description']) ?></p>
                            <div class="d-flex justify-content-between align-items-center mt-3">
                                <span class="fs-5 text-primary fw-bold">
                                    <?php if ($listing['type'] === 'room' || $listing['type'] === 'homestay'): ?>
                                        ₹<?= number_format((float)$listing['hourly_rate'], 2) ?>/hr
                                    <?php else: ?>
                                        ₹<?= number_format((float)$listing['daily_rate'], 2) ?>/day
                                    <?php endif; ?>
                                </span>
                                <a href="<?= BASE_URL ?>/listing.php?id=<?= (int)$listing['id'] ?>" class="btn btn-sm btn-outline-primary">View</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php // Static three-step explainer (search, request, pay). ?>
<section class="how-it-works py-5">
    <div class="container">
        <h2 class="section-title text-center mb-2">How It Works</h2>
        <p class="section-subtitle text-center mb-5">Three simple steps to book anything</p>
        <div class="row g-4">
            <div class="col-md-4">
                <div class="step-card text-center p-4">
                    <div class="step-number">1</div>
                    <h3>Search</h3>
                    <p class="text-muted">Browse rooms, homestays, bikes and cars by city, price and rating.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="step-card text-center p-4">
                    <div class="step-number">2</div>
                    <h3>Request</h3>
                    <p class="text-muted">Pick your dates and send a booking request to the owner.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="step-card text-center p-4">
                    <div class="step-number">3</div>
                    <h3>Pay & Enjoy</h3>
                    <p class="text-muted">Pay the demo amount only after the owner accepts your booking.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<?php // Home page footer: short blurb on the left, photo credits on the right. ?>
<footer class="py-5">
    <div class="container">
        <div class="row">
            <div class="col-md-6">
                <h5>Rently</h5>
                <p class="text-muted small">Online Rental System — rooms, homestays, bikes and cars across Karnataka.</p>
            </div>
            <div class="col-md-6">
                <h6 class="text-light">Photo credits</h6>
                <ul class="list-unstyled small text-muted">
                    <?php foreach ($photoCredits as $file => $credit): ?>
                        <li><?= e($file) ?>: <?= e($credit) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</footer>

<script>
// Send the hero search box to search.php. Empty box just opens the full listing page.
function doSearch() {
    const q = document.getElementById('hero-search').value.trim();
    if (q) {
        window.location.href = '<?= BASE_URL ?>/search.php?q=' + encodeURIComponent(q);
    } else {
        window.location.href = '<?= BASE_URL ?>/search.php';
    }
}

// City card click -> explore page for that city.
function exploreCity(cityId) {
    window.location.href = '<?= BASE_URL ?>/explore.php?city=' + cityId;
}

document.addEventListener('DOMContentLoaded', function() {
    // City stat animations (skip when the user prefers reduced motion)
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const statNumbers = document.querySelectorAll('.stat-number');
    statNumbers.forEach(stat => {
        const target = parseInt(stat.getAttribute('data-value'), 10) || 0;
        if (reduceMotion || target === 0) {
            stat.textContent = target;
            return;
        }
        let current = 0;
        const increment = Math.max(1, target / 50);
        const timer = setInterval(() => {
            current += increment;
            if (current >= target) {
                stat.textContent = target;
                clearInterval(timer);
            } else {
                stat.textContent = Math.floor(current);
            }
        }, 20);
    });

    // Search on Enter key
    const searchInput = document.getElementById('hero-search');
    if (searchInput) {
        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') doSearch();
        });
    }
});
</script>

<?php page_footer(false); ?>