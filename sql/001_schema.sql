-- Rently database schema.
-- Run first: mysql -u root -p < sql/001_schema.sql
-- Drops and recreates every table, so any existing data in this database is lost.

-- Drop in reverse dependency order (children before parents) so foreign keys
-- don't block the drops.
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS listings;
DROP TABLE IF EXISTS tourist_spots;
DROP TABLE IF EXISTS cities;
DROP TABLE IF EXISTS users;

-- Users: one row per account. role decides which dashboard/actions are allowed;
-- is_active = 0 blocks login.
CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('renter','owner','admin') NOT NULL DEFAULT 'renter',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_role (role)
) ENGINE=InnoDB;

-- Cities: the five places the app covers. lat/lng is the default distance origin.
CREATE TABLE cities (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  slug VARCHAR(100) NOT NULL UNIQUE,
  latitude DECIMAL(10,7) NOT NULL COMMENT 'City centre - default distance origin',
  longitude DECIMAL(10,7) NOT NULL COMMENT 'City centre - default distance origin',
  description TEXT,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_slug (slug)
) ENGINE=InnoDB;

-- Tourist spots and airports shown on the Explore map.
CREATE TABLE tourist_spots (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  city_id INT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  type ENUM('tourist_spot','airport') NOT NULL DEFAULT 'tourist_spot',
  latitude DECIMAL(10,7) NOT NULL,
  longitude DECIMAL(10,7) NOT NULL,
  description TEXT,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_city (city_id),
  INDEX idx_type (type),
  CONSTRAINT fk_spots_city FOREIGN KEY (city_id) REFERENCES cities(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Listings: rooms/homestays use hourly_rate only, bikes/cars use daily_rate +
-- km fields only. The CHECK constraint enforces that split even if app code slips.
-- status starts as pending until an admin approves or rejects it.
CREATE TABLE listings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  owner_id INT UNSIGNED NOT NULL,
  city_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  address VARCHAR(255) NOT NULL,
  latitude DECIMAL(10,7) NOT NULL,
  longitude DECIMAL(10,7) NOT NULL,
  type ENUM('room','homestay','bike','car') NOT NULL,
  description TEXT,
  hourly_rate DECIMAL(10,2) DEFAULT NULL,
  daily_rate DECIMAL(10,2) DEFAULT NULL,
  included_km_per_day INT UNSIGNED DEFAULT NULL,
  extra_km_rate DECIMAL(10,2) DEFAULT NULL,
  image_url VARCHAR(500) DEFAULT NULL COMMENT 'Placeholder URL; no file uploads in v1',
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_status (status),
  INDEX idx_city (city_id),
  INDEX idx_type (type),
  CONSTRAINT fk_listings_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_listings_city FOREIGN KEY (city_id) REFERENCES cities(id) ON DELETE RESTRICT,
  CONSTRAINT chk_listing_rates CHECK (
    (type IN ('room','homestay') AND hourly_rate IS NOT NULL AND hourly_rate > 0
                 AND daily_rate IS NULL AND included_km_per_day IS NULL AND extra_km_rate IS NULL)
    OR
    (type IN ('bike','car') AND daily_rate IS NOT NULL AND daily_rate > 0
                 AND included_km_per_day IS NOT NULL AND included_km_per_day >= 0
                 AND extra_km_rate IS NOT NULL AND extra_km_rate > 0
                 AND hourly_rate IS NULL)
  )
) ENGINE=InnoDB;

-- Bookings: one row per request. Rate/km values are copied from the listing at
-- booking time so later listing edits don't change the price of an old booking.
-- idx_overlap helps the overlap check on (listing_id, start/end).
CREATE TABLE bookings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  listing_id INT UNSIGNED NOT NULL,
  renter_id INT UNSIGNED NOT NULL,
  start_datetime DATETIME NOT NULL,
  end_datetime DATETIME NOT NULL,
  status ENUM('requested','accepted','paid','ongoing','completed','rejected','cancelled') NOT NULL DEFAULT 'requested',
  rate_applied DECIMAL(10,2) NOT NULL COMMENT 'Hourly or daily rate copied from listing at booking time',
  included_km_per_day INT UNSIGNED DEFAULT NULL COMMENT 'Copied from listing at booking time',
  extra_km_rate DECIMAL(10,2) DEFAULT NULL COMMENT 'Copied from listing at booking time',
  total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Server-calculated total',
  paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  balance_due DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  odometer_start INT UNSIGNED DEFAULT NULL COMMENT 'Vehicles: start reading',
  odometer_end INT UNSIGNED DEFAULT NULL COMMENT 'Vehicles: end reading, set at completion',
  extra_km_charged DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Server-calculated extra-km amount',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_listing (listing_id),
  INDEX idx_renter (renter_id),
  INDEX idx_status (status),
  INDEX idx_overlap (listing_id, start_datetime, end_datetime),
  CONSTRAINT fk_bookings_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE RESTRICT,
  CONSTRAINT fk_bookings_renter FOREIGN KEY (renter_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT chk_dates CHECK (end_datetime > start_datetime)
) ENGINE=InnoDB;

-- Payments: simulated only (status 'demo'). payment_type says whether it paid the
-- booking total or the extra-km balance.
CREATE TABLE payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  payment_type ENUM('booking','extra_km') NOT NULL DEFAULT 'booking',
  amount DECIMAL(10,2) NOT NULL,
  status ENUM('demo','completed') NOT NULL DEFAULT 'demo',
  paid_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  note VARCHAR(255) DEFAULT NULL,
  INDEX idx_booking (booking_id),
  CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Reviews: one per completed booking (booking_id is UNIQUE). listing_id is stored
-- alongside so averages don't need a join back through bookings.
CREATE TABLE reviews (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL UNIQUE,
  renter_id INT UNSIGNED NOT NULL,
  listing_id INT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  comment TEXT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_listing (listing_id),
  CONSTRAINT fk_reviews_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
  CONSTRAINT fk_reviews_renter FOREIGN KEY (renter_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_reviews_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE RESTRICT,
  CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;
