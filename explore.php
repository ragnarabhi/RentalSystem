<?php
declare(strict_types=1);

/*
 * Explore page (public).
 * Shows one city at a time: a Leaflet map with the city centre / chosen tourist
 * spot or airport, plus approved stays or vehicles sorted by price, distance or rating.
 * Distance is the straight-line (Haversine) distance, labelled "approx." everywhere.
 */

require_once __DIR__ . '/includes/helpers.php';

$pageTitle = 'Explore Cities';
$user = is_logged_in() ? current_user() : null;

// All cities for the dropdown, alphabetical.
$cities = $pdo->query('SELECT id, name, slug, latitude, longitude FROM cities ORDER BY name')->fetchAll();

// City comes from the URL; anything missing or unknown falls back to the first city.
$cityId = $_GET['city'] ?? '';
if ($cityId === '' || !is_numeric($cityId)) {
    $cityId = $cities[0]['id'] ?? 1;
}
$cityId = (int)$cityId;

$selectedCity = null;
foreach ($cities as $c) {
    if ((int)$c['id'] === $cityId) {
        $selectedCity = $c;
        break;
    }
}
if (!$selectedCity) {
    $cityId = (int)$cities[0]['id'];
    $selectedCity = $cities[0];
}

// Tourist spots and airports in this city. They double as the "measure from" origins.
$spots = $pdo->prepare(
    'SELECT id, name, type, latitude, longitude FROM tourist_spots WHERE city_id = ? ORDER BY type, name'
);
$spots->execute([$cityId]);
$spots = $spots->fetchAll();

// Default measuring point is the city centre. A ?spot= id switches it to that spot,
// but only if the spot actually belongs to the chosen city.
$spotId = $_GET['spot'] ?? '';
$originLat = (float)$selectedCity['latitude'];
$originLng = (float)$selectedCity['longitude'];
$originName = $selectedCity['name'] . ' (city centre)';
$selectedSpot = null;

if ($spotId !== '' && is_numeric($spotId)) {
    $spotStmt = $pdo->prepare(
        'SELECT id, name, type, latitude, longitude, city_id FROM tourist_spots WHERE id = ? AND city_id = ? LIMIT 1'
    );
    $spotStmt->execute([(int)$spotId, $cityId]);
    $selectedSpot = $spotStmt->fetch();
    if ($selectedSpot) {
        $originLat = (float)$selectedSpot['latitude'];
        $originLng = (float)$selectedSpot['longitude'];
        $originName = $selectedSpot['name'] . ' (' . $selectedSpot['type'] . ')';
    }
}
// Keep only a clean numeric id (or empty) so it is safe to echo back in URLs.
$spotId = $selectedSpot ? (int)$selectedSpot['id'] : '';

// Stays tab shows rooms + homestays; vehicles tab shows bikes + cars. Anything else defaults to stays.
$tab = $_GET['tab'] ?? 'stays';
if (!in_array($tab, ['stays', 'vehicles'], true)) {
    $tab = 'stays';
}

// Whitelisted sort options; unknown values fall back to cheapest first.
$sort = $_GET['sort'] ?? 'price_asc';
if (!in_array($sort, ['price_asc', 'price_desc', 'distance_asc', 'distance_desc', 'best_rated'], true)) {
    $sort = 'price_asc';
}

// Straight-line distance between two lat/lng points, in kilometres (Haversine formula).
function haversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float {
    $R = 6371;
    $lat1Rad = deg2rad($lat1);
    $lat2Rad = deg2rad($lat2);
    $deltaLat = deg2rad($lat2 - $lat1);
    $deltaLon = deg2rad($lon2 - $lon1);
    $a = sin($deltaLat / 2) ** 2 + cos($lat1Rad) * cos($lat2Rad) * sin($deltaLon / 2) ** 2;
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return round($R * $c, 2);
}

// Approved, active listings in this city for the selected tab. The type list is a
// fixed string built here (never user input), so it is safe to put straight in the SQL.
$typePlaceholders = $tab === 'stays' ? "'room','homestay'" : "'bike','car'";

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
      AND l.city_id = ?
      AND l.type IN ($typePlaceholders)
";
$stmt = $pdo->prepare($sql);
$stmt->execute([$cityId]);
$listings = $stmt->fetchAll();

// Attach the distance from the chosen origin to each listing.
foreach ($listings as &$listing) {
    $listing['distance'] = haversineDistance($originLat, $originLng, (float)$listing['latitude'], (float)$listing['longitude']);
    $listing['safe_title'] = json_encode($listing['title'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS);
}
unset($listing);

// Sort in PHP because distance is calculated here, not in SQL.
// Stays compare on hourly rate, vehicles on daily rate.
usort($listings, function ($a, $b) use ($sort): int {
    if ($sort === 'price_asc') {
        $pa = ($a['type'] === 'bike' || $a['type'] === 'car') ? (float)$a['daily_rate'] : (float)$a['hourly_rate'];
        $pb = ($b['type'] === 'bike' || $b['type'] === 'car') ? (float)$b['daily_rate'] : (float)$b['hourly_rate'];
        return $pa <=> $pb;
    }
    if ($sort === 'price_desc') {
        $pa = ($a['type'] === 'bike' || $a['type'] === 'car') ? (float)$a['daily_rate'] : (float)$a['hourly_rate'];
        $pb = ($b['type'] === 'bike' || $b['type'] === 'car') ? (float)$b['daily_rate'] : (float)$b['hourly_rate'];
        return $pb <=> $pa;
    }
    if ($sort === 'distance_asc') {
        return $a['distance'] <=> $b['distance'];
    }
    if ($sort === 'distance_desc') {
        return $b['distance'] <=> $a['distance'];
    }
    if ($sort === 'best_rated') {
        $ra = (float)($a['avg_rating'] ?? 0);
        $rb = (float)($b['avg_rating'] ?? 0);
        if ($ra !== $rb) {
            return $rb <=> $ra;
        }
        $ca = (int)($a['review_count'] ?? 0);
        $cb = (int)($b['review_count'] ?? 0);
        return $cb <=> $ca;
    }
    return 0;
});

// "₹60.00 / hour" for stays, "₹800.00 / day" for vehicles.
function rateDisplay(array $listing): string {
    if ($listing['type'] === 'room' || $listing['type'] === 'homestay') {
        return '₹' . number_format((float)$listing['hourly_rate'], 2) . ' / hour';
    }
    return '₹' . number_format((float)$listing['daily_rate'], 2) . ' / day';
}

page_header($pageTitle, '<link href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">');
?>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <?php // City, measuring point and sort pickers. Each dropdown submits as soon as it changes. ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <form method="get" action="<?= BASE_URL ?>/explore.php" class="row g-3 align-items-end">
                    <input type="hidden" name="tab" value="<?= e($tab) ?>">
                    <input type="hidden" name="sort" value="<?= e($sort) ?>">

                    <div class="col-md-3">
                        <label class="form-label">City</label>
                        <select name="city" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($cities as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= $cityId == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Measure distance from</label>
                        <select name="spot" class="form-select" onchange="this.form.submit()">
                            <option value=""><?= e($selectedCity['name']) ?> (city centre)</option>
                            <?php foreach ($spots as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= ($selectedSpot && $s['id'] == $selectedSpot['id']) ? 'selected' : '' ?>>
                                    <?= e($s['name']) ?> (<?= e($s['type']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Sort by</label>
                        <select name="sort" class="form-select" onchange="this.form.submit()">
                            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: low to high</option>
                            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: high to low</option>
                            <option value="distance_asc" <?= $sort === 'distance_asc' ? 'selected' : '' ?>>Distance: near to far</option>
                            <option value="distance_desc" <?= $sort === 'distance_desc' ? 'selected' : '' ?>>Distance: far to near</option>
                            <option value="best_rated" <?= $sort === 'best_rated' ? 'selected' : '' ?>>Best rated</option>
                        </select>
                    </div>

                    <div class="col-md-2 d-flex align-items-end">
                        <a href="<?= BASE_URL ?>/explore.php?city=<?= $cityId ?>" class="btn btn-outline-secondary w-100">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <?php // Stays / Vehicles tabs. The chosen spot and sort carry over in the links. ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header border-bottom">
                <ul class="nav nav-tabs card-header-tabs">
                    <li class="nav-item">
                        <a class="nav-link <?= $tab === 'stays' ? 'active' : '' ?>" href="<?= BASE_URL ?>/explore.php?city=<?= $cityId ?>&spot=<?= $spotId ?>&tab=stays&sort=<?= $sort ?>">Stays</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $tab === 'vehicles' ? 'active' : '' ?>" href="<?= BASE_URL ?>/explore.php?city=<?= $cityId ?>&spot=<?= $spotId ?>&tab=vehicles&sort=<?= $sort ?>">Vehicles</a>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">Distances are approx. straight-line from <strong><?= e($originName) ?></strong>.</p>

                <?php // Leaflet map. explore-map.js draws the city, spot and listing pins into this div. ?>
                <div id="map" class="mb-3" style="height: 400px; border-radius: 12px;"></div>

                <?php // Listing cards. data-* attributes are read by the script below to place map pins. ?>
                <?php if (empty($listings)): ?>
                    <div class="empty-state py-4 text-center">
                        <h3>No <?php echo $tab === 'stays' ? 'stays' : 'vehicles'; ?> found</h3>
                        <p class="text-muted">Try another city or sort option.</p>
                    </div>
                <?php else: ?>
                    <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
                        <?php foreach ($listings as $listing): ?>
                            <div class="col">
                                <div class="card listing-card shadow-sm h-100"
                                     data-lat="<?= (float)$listing['latitude'] ?>"
                                     data-lng="<?= (float)$listing['longitude'] ?>"
                                     data-id="<?= (int)$listing['id'] ?>"
                                     data-type="<?= e($listing['type']) ?>"
                                     data-title="<?= e($listing['title']) ?>">
                                    <img src="<?= e(listingImage($listing['image_url'], $listing['type'])) ?>" class="card-img-top" alt="Listing image">
                                    <div class="card-body d-flex flex-column">
                                        <div class="listing-meta mb-2">
                                            <span class="listing-badge">
                                                <?= ucfirst(e($listing['type'])) ?>
                                            </span>
                                            <span class="badge bg-info text-dark">approx. <?= number_format($listing['distance'], 2) ?> km</span>
                                        </div>
                                        <h5 class="card-title"><?= e($listing['title']) ?></h5>
                                        <p class="card-text text-truncated flex-fill"><?= e($listing['description']) ?></p>
                                        <div class="listing-meta mt-2">
                                            <span><strong><?= e($listing['city_name']) ?></strong></span>
                                            <span>by <?= e($listing['owner_name']) ?></span>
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
                                        <div class="mt-auto">
                                            <span class="fs-5 text-primary fw-bold d-block"><?= rateDisplay($listing) ?></span>
                                            <a href="<?= BASE_URL ?>/listing.php?id=<?= (int)$listing['id'] ?>" class="btn btn-primary w-100">View & Book</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= BASE_URL ?>/assets/js/explore-map.js"></script>
<script>
// Collect the card coordinates plus the PHP-side spot/origin data, then hand
// everything to initExploreMap() from explore-map.js.
document.addEventListener('DOMContentLoaded', function() {
    const listings = [];
    document.querySelectorAll('.listing-card').forEach(function(card) {
        const lat = parseFloat(card.dataset.lat);
        const lng = parseFloat(card.dataset.lng);
        if (!isNaN(lat) && !isNaN(lng)) {
            listings.push({
                lat: lat,
                lng: lng,
                title: card.dataset.title || '',
                id: card.dataset.id || '',
                type: card.dataset.type || ''
            });
        }
    });

    const spots = <?= json_encode(array_map(function($s) use ($selectedSpot) {
        return [
            'lat' => (float)$s['latitude'],
            'lng' => (float)$s['longitude'],
            'name' => $s['name'],
            'type' => $s['type'],
            'id' => (int)$s['id'],
            'selected' => ($selectedSpot && $s['id'] == $selectedSpot['id'])
        ];
    }, $spots ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS) ?>;

    const originLat = <?= $originLat ?>;
    const originLng = <?= $originLng ?>;

    initExploreMap('map', listings, spots, originLat, originLng, <?= (int)$cityId ?>);
});
</script>

<?php page_footer(); ?>
