<?php
declare(strict_types=1);

/*
 * Add listing page (owners only).
 * The form collects title, city, type, address, a map-picked lat/lng, description,
 * a placeholder image and the price fields. Everything is validated here; new
 * listings are always saved as "pending" so an admin has to approve them first.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Add Listing';
$user = require_role('owner');

// $input holds the form values. It starts from these defaults and is overwritten
// with the POSTed values so the form can be re-filled after a validation error.
$errors = [];
$input = [
    'title' => '',
    'city_id' => '',
    'type' => 'room',
    'address' => '',
    'latitude' => '',
    'longitude' => '',
    'description' => '',
    'image_url' => 'assets/images/placeholder-room.svg',
    'hourly_rate' => '',
    'daily_rate' => '',
    'included_km_per_day' => '',
    'extra_km_rate' => '',
];

// Cities for the dropdown.
$cities = $pdo->query('SELECT id, name FROM cities ORDER BY name')->fetchAll();

// Starting centre for the map picker (Bengaluru). Moves to the chosen point after a failed POST.
$mapLat = 12.9716;
$mapLng = 77.5946;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
        // Read everything as strings first; numbers are validated and cast below.
        $input['title']         = trim($_POST['title'] ?? '');
        $input['city_id']       = $_POST['city_id'] ?? '';
        $input['type']          = $_POST['type'] ?? 'room';
        $input['address']       = trim($_POST['address'] ?? '');
        $input['latitude']      = trim($_POST['latitude'] ?? '');
        $input['longitude']     = trim($_POST['longitude'] ?? '');
        $input['description']   = trim($_POST['description'] ?? '');
        $input['image_url']     = $_POST['image_url'] ?? '';
        $input['hourly_rate']   = $_POST['hourly_rate'] ?? '';
        $input['daily_rate']    = $_POST['daily_rate'] ?? '';
        $input['included_km_per_day'] = $_POST['included_km_per_day'] ?? '';
        $input['extra_km_rate'] = $_POST['extra_km_rate'] ?? '';

        // Text fields and the city / type whitelists.
        if ($input['title'] === '') {
            $errors[] = 'Title is required.';
        }
        if ($input['city_id'] === '' || !is_numeric($input['city_id'])) {
            $errors[] = 'Please select a city.';
        } else {
            $stmt = $pdo->prepare('SELECT id FROM cities WHERE id = ? LIMIT 1');
            $stmt->execute([$input['city_id']]);
            if ($stmt->fetch() === false) {
                $errors[] = 'Invalid city selected.';
            }
        }
        if (!in_array($input['type'], ['room', 'homestay', 'bike', 'car'], true)) {
            $errors[] = 'Invalid listing type.';
        }
        if ($input['address'] === '') {
            $errors[] = 'Address is required.';
        }
        if ($input['latitude'] === '' || !is_numeric($input['latitude'])) {
            $errors[] = 'Valid latitude is required.';
        } elseif (abs($input['latitude']) > 90) {
            $errors[] = 'Latitude must be between -90 and 90.';
        }
        if ($input['longitude'] === '' || !is_numeric($input['longitude'])) {
            $errors[] = 'Valid longitude is required.';
        } elseif (abs($input['longitude']) > 180) {
            $errors[] = 'Longitude must be between -180 and 180.';
        }
        if ($input['description'] === '') {
            $errors[] = 'Description is required.';
        }
        // Only the bundled placeholder images are accepted (there is no upload feature).
        if (!in_array($input['image_url'], [
            'assets/images/placeholder-room.svg',
            'assets/images/placeholder-homestay.svg',
            'assets/images/placeholder-bike.svg',
            'assets/images/placeholder-car.svg',
        ], true)) {
            $errors[] = 'Invalid image selected.';
        }

        // Price rules depend on the type: stays use hourly_rate only, vehicles use
        // daily_rate + included km + extra km rate only. The unused fields must be empty.
        if ($input['type'] === 'room' || $input['type'] === 'homestay') {
            if ($input['hourly_rate'] === '' || !is_numeric($input['hourly_rate']) || (float)$input['hourly_rate'] <= 0) {
                $errors[] = 'Hourly rate is required and must be greater than 0.';
            }
            if ($input['daily_rate'] !== '' || $input['included_km_per_day'] !== '' || $input['extra_km_rate'] !== '') {
                $errors[] = 'Rooms and homestays are hourly only — daily rate and km fields should be empty.';
            }
        } else {
            // bike or car
            if ($input['daily_rate'] === '' || !is_numeric($input['daily_rate']) || (float)$input['daily_rate'] <= 0) {
                $errors[] = 'Daily rate is required and must be greater than 0.';
            }
            if ($input['included_km_per_day'] === '' || !is_numeric($input['included_km_per_day']) || (float)$input['included_km_per_day'] < 0) {
                $errors[] = 'Included km per day is required and must be 0 or more.';
            }
            if ($input['extra_km_rate'] === '' || !is_numeric($input['extra_km_rate']) || (float)$input['extra_km_rate'] <= 0) {
                $errors[] = 'Extra km rate is required and must be greater than 0.';
            }
            if ($input['hourly_rate'] !== '') {
                $errors[] = 'Vehicles are daily only — hourly rate should be empty.';
            }
        }

        if (empty($errors)) {
            // Empty price fields are stored as NULL, not 0 or ''.
            // New listings go in as pending and active, awaiting admin approval.
            $stmt = $pdo->prepare(
                'INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
            );
            $stmt->execute([
                $user['id'],
                $input['city_id'],
                $input['title'],
                $input['address'],
                $input['latitude'],
                $input['longitude'],
                $input['type'],
                $input['description'],
                $input['hourly_rate'] === '' ? null : (float)$input['hourly_rate'],
                $input['daily_rate'] === '' ? null : (float)$input['daily_rate'],
                $input['included_km_per_day'] === '' ? null : (int)$input['included_km_per_day'],
                $input['extra_km_rate'] === '' ? null : (float)$input['extra_km_rate'],
                $input['image_url'],
                'pending',
            ]);
            set_flash('success', 'Listing created and submitted for admin approval.');
            redirect(BASE_URL . '/listings/my-listings.php');
        }
    }

    // Keep the map centred on where the owner just clicked, if the coordinates are sane.
    if ($input['latitude'] !== '' && is_numeric($input['latitude']) && abs($input['latitude']) <= 90) {
        $mapLat = (float)$input['latitude'];
    }
    if ($input['longitude'] !== '' && is_numeric($input['longitude']) && abs($input['longitude']) <= 180) {
        $mapLng = (float)$input['longitude'];
    }
}

// Leaflet's stylesheet only on this page; page_header accepts extra <head> markup.
page_header($pageTitle, '<link href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">');
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header border-bottom d-flex justify-content-between align-items-center">
                <h2 class="card-title mb-0">Add New Listing</h2>
                <a href="<?= BASE_URL ?>/listings/my-listings.php" class="btn btn-outline-secondary btn-sm">Back to My Listings</a>
            </div>
            <div class="card-body">
                <?php // Every validation problem is listed here. ?>
                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php // Listing form. The hidden CSRF token is checked before anything is saved. ?>
                <form method="post" action="<?= BASE_URL ?>/listings/create.php" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Title</label>
                            <input type="text" name="title" class="form-control" value="<?= e($input['title']) ?>" required placeholder="e.g. Maple Leaf Room">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">City</label>
                            <select name="city_id" class="form-select" required>
                                <option value="">Select city</option>
                                <?php foreach ($cities as $city): ?>
                                    <option value="<?= $city['id'] ?>" <?= $input['city_id'] == $city['id'] ? 'selected' : '' ?>><?= e($city['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Type</label>
                            <select name="type" class="form-select" id="typeSelect" required>
                                <option value="room" <?= $input['type'] === 'room' ? 'selected' : '' ?>>Room</option>
                                <option value="homestay" <?= $input['type'] === 'homestay' ? 'selected' : '' ?>>Homestay</option>
                                <option value="bike" <?= $input['type'] === 'bike' ? 'selected' : '' ?>>Bike</option>
                                <option value="car" <?= $input['type'] === 'car' ? 'selected' : '' ?>>Car</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Address</label>
                            <input type="text" name="address" class="form-control" value="<?= e($input['address']) ?>" required placeholder="Street, area, pincode">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" required><?= e($input['description']) ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Image</label>
                            <select name="image_url" class="form-select">
                                <option value="assets/images/placeholder-room.svg" <?= $input['image_url'] === 'assets/images/placeholder-room.svg' ? 'selected' : '' ?>>Room / Homestay</option>
                                <option value="assets/images/placeholder-bike.svg" <?= $input['image_url'] === 'assets/images/placeholder-bike.svg' ? 'selected' : '' ?>>Bike / Scooter</option>
                                <option value="assets/images/placeholder-car.svg" <?= $input['image_url'] === 'assets/images/placeholder-car.svg' ? 'selected' : '' ?>>Car</option>
                            </select>
                            <div class="form-text">No file uploads — choose from placeholder images.</div>
                        </div>

                        <hr>

                        <?php // Location is set by clicking the map; the lat/lng inputs are read-only. ?>
                        <h6 class="text-muted mb-3">Location</h6>
                        <div id="map"></div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Latitude</label>
                                <input type="text" name="latitude" class="form-control" id="latInput" value="<?= e($input['latitude']) ?>" required readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Longitude</label>
                                <input type="text" name="longitude" class="form-control" id="lngInput" value="<?= e($input['longitude']) ?>" required readonly>
                            </div>
                            <div class="col-12">
                                <div class="form-text small">Click anywhere on the map to set the location.</div>
                            </div>
                        </div>

                        <hr>

                        <?php // Pricing rows are shown/hidden by the script below depending on the selected type. ?>
                        <h6 class="text-muted mb-3">Pricing</h6>
                        <div class="row g-3" id="rateFields">
                            <div class="col-md-6">
                                <label class="form-label">Hourly Rate (₹)</label>
                                <input type="number" name="hourly_rate" class="form-control" id="hourlyRate" step="0.01" min="0" value="<?= e($input['hourly_rate']) ?>">
                                <div class="form-text">For rooms and homestays only.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Daily Rate (₹)</label>
                                <input type="number" name="daily_rate" class="form-control" id="dailyRate" step="0.01" min="0" value="<?= e($input['daily_rate']) ?>">
                                <div class="form-text">For bikes and cars only.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Included km/day</label>
                                <input type="number" name="included_km_per_day" class="form-control" id="includedKm" min="0" value="<?= e($input['included_km_per_day']) ?>">
                                <div class="form-text">Free km per day.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Extra km Rate (₹)</label>
                                <input type="number" name="extra_km_rate" class="form-control" id="extraKmRate" step="0.01" min="0" value="<?= e($input['extra_km_rate']) ?>">
                                <div class="form-text">Rate per km beyond included.</div>
                            </div>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary px-4">Submit for Approval</button>
                            <a href="<?= BASE_URL ?>/listings/my-listings.php" class="btn btn-outline-secondary px-4">Cancel</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= BASE_URL ?>/assets/js/map-picker.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Show only the price fields that fit the chosen type.
    // Clearing the hidden inputs keeps the server-side "must be empty" rule happy.
    const typeSelect = document.getElementById('typeSelect');
    const hourlyGroup = document.getElementById('hourlyRate').closest('.col-md-6');
    const dailyGroup = document.getElementById('dailyRate').closest('.col-md-6');
    const kmGroup = document.getElementById('includedKm').closest('.col-md-4');
    const extraKmGroup = document.getElementById('extraKmRate').closest('.col-md-4');

    function updateRateFields() {
        const type = typeSelect.value;
        const isStay = type === 'room' || type === 'homestay';
        const isVehicle = type === 'bike' || type === 'car';

        hourlyGroup.style.display = isStay ? 'block' : 'none';
        dailyGroup.style.display = isVehicle ? 'block' : 'none';
        kmGroup.style.display = isVehicle ? 'block' : 'none';
        extraKmGroup.style.display = isVehicle ? 'block' : 'none';

        // Clear hidden fields
        if (!isStay) document.getElementById('hourlyRate').value = '';
        if (!isVehicle) {
            document.getElementById('dailyRate').value = '';
            document.getElementById('includedKm').value = '';
            document.getElementById('extraKmRate').value = '';
        }
    }

    typeSelect.addEventListener('change', updateRateFields);
    updateRateFields();

    // Clickable map that writes the chosen point into the lat/lng inputs.
    initMapPicker('latInput', 'lngInput', <?= $mapLat ?>, <?= $mapLng ?>);
});
</script>

<?php page_footer(); ?>
