<?php
declare(strict_types=1);

/*
 * Edit listing page (owners only, own listings only).
 * Loads the listing by id + owner id, validates the submitted fields, and saves.
 * If the listing was already approved, saving sends it back to "pending" so an
 * admin re-approves the changed details.
 */

require_once __DIR__ . '/../includes/helpers.php';

$pageTitle = 'Edit Listing';
$user = require_role('owner');

// Basic id check; the real access check is the owner_id condition in the query below.
$listingId = $_GET['id'] ?? '';
if (!is_numeric($listingId)) {
    set_flash('error', 'Invalid listing ID.');
    redirect(BASE_URL . '/listings/my-listings.php');
}

// Ownership check: a listing only loads if it belongs to the logged-in owner.
$stmt = $pdo->prepare(
    'SELECT * FROM listings WHERE id = ? AND owner_id = ? LIMIT 1'
);
$stmt->execute([$listingId, $user['id']]);
$listing = $stmt->fetch();

if (!$listing) {
    set_flash('error', 'Listing not found or you do not own it.');
    redirect(BASE_URL . '/listings/my-listings.php');
}

// Pre-fill the form from the saved row; POST values overwrite this on submit.
$errors = [];
$input = [
    'title' => $listing['title'],
    'city_id' => $listing['city_id'],
    'type' => $listing['type'],
    'address' => $listing['address'],
    'latitude' => $listing['latitude'],
    'longitude' => $listing['longitude'],
    'description' => $listing['description'],
    'image_url' => $listing['image_url'],
    'hourly_rate' => $listing['hourly_rate'] ?? '',
    'daily_rate' => $listing['daily_rate'] ?? '',
    'included_km_per_day' => $listing['included_km_per_day'] ?? '',
    'extra_km_rate' => $listing['extra_km_rate'] ?? '',
];

// Cities for the dropdown; map starts at the listing's current position.
$cities = $pdo->query('SELECT id, name FROM cities ORDER BY name')->fetchAll();

$mapLat = (float)$listing['latitude'];
$mapLng = (float)$listing['longitude'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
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

        // Same field and price rules as listings/create.php.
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
        if (!in_array($input['image_url'], [
            'assets/images/placeholder-room.svg',
            'assets/images/placeholder-homestay.svg',
            'assets/images/placeholder-bike.svg',
            'assets/images/placeholder-car.svg',
        ], true)) {
            $errors[] = 'Invalid image selected.';
        }

        // Rate validation by type
        if ($input['type'] === 'room' || $input['type'] === 'homestay') {
            if ($input['hourly_rate'] === '' || !is_numeric($input['hourly_rate']) || (float)$input['hourly_rate'] <= 0) {
                $errors[] = 'Hourly rate is required and must be greater than 0.';
            }
            if ($input['daily_rate'] !== '' || $input['included_km_per_day'] !== '' || $input['extra_km_rate'] !== '') {
                $errors[] = 'Rooms and homestays are hourly only — daily rate and km fields should be empty.';
            }
        } else {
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
            // Editing an approved listing sends it back to pending so an admin
            // can look at the new details. Pending/rejected listings keep their status.
            $newStatus = ($listing['status'] === 'approved') ? 'pending' : $listing['status'];

            // The WHERE clause repeats owner_id as an extra safety check.
            $stmt = $pdo->prepare(
                'UPDATE listings SET
                    city_id = ?, title = ?, address = ?, latitude = ?, longitude = ?,
                    type = ?, description = ?, hourly_rate = ?, daily_rate = ?,
                    included_km_per_day = ?, extra_km_rate = ?, image_url = ?,
                    status = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND owner_id = ?'
            );
            $stmt->execute([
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
                $newStatus,
                $listingId,
                $user['id'],
            ]);
            set_flash('success', 'Listing updated. ' . ($newStatus === 'pending' ? 'It is pending admin approval.' : 'Changes saved.'));
            redirect(BASE_URL . '/listings/my-listings.php');
        }
    }

    // After a failed POST, keep the map on the coordinates that were submitted.
    $mapLat = (float)($input['latitude'] ?? $listing['latitude']);
    $mapLng = (float)($input['longitude'] ?? $listing['longitude']);
}

// Leaflet stylesheet goes in <head> via page_header.
page_header($pageTitle, '<link href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">');
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header border-bottom d-flex justify-content-between align-items-center">
                <h2 class="card-title mb-0">Edit Listing</h2>
                <a href="<?= BASE_URL ?>/listings/my-listings.php" class="btn btn-outline-secondary btn-sm">Back to My Listings</a>
            </div>
            <div class="card-body">
                <?php // Validation errors, if any. ?>
                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php // Current saved status; approved listings warn that saving re-submits for approval. ?>
                <div class="mb-3">
                    <label class="form-label">Current Status</label>
                    <span class="status-pill pill-<?= e($listing['status']) ?>">
                        <?= ucfirst(e($listing['status'])) ?>
                    </span>
                    <?php if ($listing['status'] === 'approved'): ?>
                        <span class="badge bg-warning text-dark ms-2">Re-submitting sends to pending</span>
                    <?php endif; ?>
                </div>

                <?php // Edit form. Posts back to this same page with the listing id in the URL. ?>
                <form method="post" action="<?= BASE_URL ?>/listings/edit.php?id=<?= (int)$listingId ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Title</label>
                            <input type="text" name="title" class="form-control" value="<?= e($input['title']) ?>" required>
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
                            <input type="text" name="address" class="form-control" value="<?= e($input['address']) ?>" required>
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
                        </div>

                        <hr>

                        <?php // Location comes from clicking the map; the inputs are read-only. ?>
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

                        <?php // Price rows are toggled by the script below, same as on the create page. ?>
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
                            <button type="submit" class="btn btn-primary px-4">Save Changes</button>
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
    // Show only the pricing fields for the selected type and clear the hidden ones.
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

        if (!isStay) document.getElementById('hourlyRate').value = '';
        if (!isVehicle) {
            document.getElementById('dailyRate').value = '';
            document.getElementById('includedKm').value = '';
            document.getElementById('extraKmRate').value = '';
        }
    }

    typeSelect.addEventListener('change', updateRateFields);
    updateRateFields();

    // Map starts at the listing's saved point.
    initMapPicker('latInput', 'lngInput', <?= $mapLat ?>, <?= $mapLng ?>);
});
</script>

<?php page_footer(); ?>
