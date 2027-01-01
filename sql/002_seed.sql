-- Rently seed data.
-- Run after the schema: mysql -u root -p rently < sql/002_seed.sql
-- Fixture accounts have demo-only passwords, stored here as password_hash() output.
-- The plain-text passwords are not written in this file on purpose; check the
-- project notes if you need to log in as one of the seeded users.


-- ==========================
-- 1. Users
-- ==========================
-- Five accounts: one admin, two owners, two renters. All are active.
INSERT INTO users (name, email, password_hash, role, is_active) VALUES
('System Admin', 'admin@rently.demo', '$2y$10$Y7EkunlDr6HQaornO89Z2.6RcCsEcMLajRmvL0C1rgmf96iSXwaWa', 'admin', 1),
('Demo Renter', 'renter@rently.demo', '$2y$10$OF7vKauxD/X3Ph3aIwtTheKw3yf/urUH.K5PqJaAUmKzl1Qpp1GBG', 'renter', 1),
('Demo Owner', 'owner@rently.demo', '$2y$10$XLWJU8.2nUVriDPOEgsP2O2D2wvWXQUrOwIM0VPmo4eTGgcSmCCKe', 'owner', 1),
('Second Owner', 'owner2@rently.demo', '$2y$10$XLWJU8.2nUVriDPOEgsP2O2D2wvWXQUrOwIM0VPmo4eTGgcSmCCKe', 'owner', 1),
('Second Renter', 'renter2@rently.demo', '$2y$10$OF7vKauxD/X3Ph3aIwtTheKw3yf/urUH.K5PqJaAUmKzl1Qpp1GBG', 'renter', 1);

-- ==========================
-- 2. Cities
-- ==========================
-- The five cities with rough centre coordinates.
INSERT INTO cities (name, slug, latitude, longitude, description) VALUES
('Bengaluru', 'bengaluru', 12.9716, 77.5946, 'Garden City of India.'),
('Mysuru', 'mysuru', 12.2958, 76.6394, 'Cultural capital of Karnataka.'),
('Mangaluru', 'mangaluru', 12.9141, 74.8560, 'Coastal city and port town.'),
('Hampi', 'hampi', 15.3350, 76.4600, 'UNESCO World Heritage ruins.'),
('Chikkamagaluru', 'chikkamagaluru', 13.3187, 75.7721, 'Coffee land of Karnataka.');

-- ==========================
-- 3. Tourist spots & airports
-- ==========================
-- Each city gets one airport plus a few spots. Chikkamagaluru points at the
-- Mangaluru airport as its nearest one, which is accurate enough for demo data.
INSERT INTO tourist_spots (city_id, name, type, latitude, longitude, description) VALUES
-- Bengaluru (city_id = 1)
(1, 'Kempegowda International Airport', 'airport', 13.1986, 77.7066, 'Main airport serving Bengaluru.'),
(1, 'Lalbagh Botanical Garden', 'tourist_spot', 12.9516, 77.5825, 'Historic botanical garden with glass house.'),
(1, 'Cubbon Park', 'tourist_spot', 12.9759, 77.5944, 'Green lung in the city centre.'),
(1, 'Bangalore Palace', 'tourist_spot', 13.0037, 77.5642, 'Tudor-style palace and grounds.'),
-- Mysuru (city_id = 2)
(2, 'Mysore Airport', 'airport', 12.2301, 76.6555, 'Domestic airport serving Mysuru.'),
(2, 'Mysore Palace', 'tourist_spot', 12.3051, 76.6551, 'Official residence of the Wadiyar dynasty.'),
(2, 'Chamundi Hills', 'tourist_spot', 12.2735, 76.6585, 'Hill with Chamundeshwari temple and city views.'),
(2, 'Brindavan Gardens', 'tourist_spot', 12.4213, 76.5842, 'Terrace garden with musical fountain.'),
-- Mangaluru (city_id = 3)
(3, 'Mangalore International Airport', 'airport', 12.9613, 74.8905, 'International airport serving Mangaluru.'),
(3, 'Panambur Beach', 'tourist_spot', 12.9139, 74.8116, 'Clean beach with water sports.'),
(3, "St. Aloysius Chapel", 'tourist_spot', 12.8687, 74.8400, 'Chapel known for its frescoes.'),
(3, 'Kadri Hill Park', 'tourist_spot', 12.8865, 74.8326, 'Hilltop park and temple complex.'),
-- Hampi (city_id = 4)
(4, 'Jindal Vijayanagar Airport', 'airport', 15.1631, 76.5283, 'Nearest airport to Hampi at Toranagallu.'),
(4, 'Virupaksha Temple', 'tourist_spot', 15.3358, 76.4640, 'Ancient temple in Hampi bazaar.'),
(4, 'Vittala Temple', 'tourist_spot', 15.3413, 76.4646, 'Famous for its stone chariot and musical pillars.'),
(4, 'Hampi Bazaar', 'tourist_spot', 15.3360, 76.4630, 'Historic street beside Virupaksha Temple.'),
-- Chikkamagaluru (city_id = 5)
(5, 'Mangalore International Airport', 'airport', 12.9613, 74.8905, 'Nearest major airport to Chikkamagaluru (~100 km).'),
(5, 'Mullayanagiri', 'tourist_spot', 13.4167, 75.8333, 'Highest peak in Karnataka.'),
(5, "Baba Budangiri", 'tourist_spot', 13.4167, 75.7500, 'Mountain range and pilgrimage site.'),
(5, 'Hebbe Falls', 'tourist_spot', 13.4833, 75.7167, 'Scenic waterfall amidst coffee estates.');

-- ==========================
-- 4. Listings
-- ==========================
-- Prices follow the same rule as the schema:
--   rooms & homestays  -> hourly_rate only (vehicle fields NULL)
--   bikes & cars       -> daily_rate + included km + extra km only (hourly_rate NULL)
-- Each city has at least 5 approved stays, plus vehicle listings.
-- status = 'approved' is searchable/bookable; the extra pending and rejected rows
-- exist so the admin approval screen has something to show.
-- image_url points at the local placeholder SVGs in assets/images/.
-- ==========================

-- Bengaluru (city_id = 1)
INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active) VALUES
(3, 1, 'Maple Leaf Room', '1st Main Road, MG Road, Bengaluru - 560001', 12.9750, 77.5900, 'room', 'Quiet room with attached bath, walking distance to MG Road.', 80.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(3, 1, 'Oak Tree Homestay', '12th Main, Indiranagar, Bengaluru - 560038', 12.9650, 77.6000, 'homestay', 'Family-run homestay with home-cooked meals on request.', 95.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'approved', 1),
(3, 1, 'Pine View Studio', '4th Block, Koramangala, Bengaluru - 560034', 12.9350, 77.6200, 'room', 'Compact studio with kitchenette and Wi-Fi.', 100.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(4, 1, 'Cedar Heritage Homestay', 'Bugle Rock Road, Basavanagudi, Bengaluru - 560004', 12.9300, 77.5700, 'homestay', 'Old-world charm homestay near Bull Temple.', 110.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'approved', 1),
(4, 1, 'Birch Budget Room', 'Whitefield Main Road, Bengaluru - 560066', 12.9690, 77.7500, 'room', 'Simple room ideal for short business stays.', 60.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(4, 1, 'Willow Luxury Villa', 'North Bengaluru, Bengaluru - 560064', 13.0500, 77.5300, 'homestay', 'Spacious villa with garden and parking.', 150.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'pending', 1),
(4, 1, 'Scouted-Out Room', 'Rejected address, Bengaluru - 560001', 12.9800, 77.5800, 'room', 'This listing was rejected by admin.', 70.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'rejected', 1)
;

-- Vehicles Bengaluru
INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active) VALUES
(3, 1, 'Commuter Honda CB Shine', 'MG Road, Bengaluru - 560001', 12.9750, 77.5900, 'bike', 'Fuel-efficient bike for city rides.', NULL, 400.00, 80, 12.00, 'assets/images/placeholder-bike.svg', 'approved', 1),
(4, 1, 'Swift Dzire Sedan', 'Residency Road, Bengaluru - 560025', 12.9800, 77.6000, 'car', 'Comfortable sedan for outstation trips.', NULL, 1800.00, 150, 14.00, 'assets/images/placeholder-car.svg', 'approved', 1)
;

-- Mysuru (city_id = 2)
INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active) VALUES
(3, 2, 'Royal Stay Room', 'Sayyaji Rao Road, Mysuru - 570001', 12.3050, 76.6550, 'room', 'Clean room close to the palace and main market.', 75.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(3, 2, 'Hillside Homestay', 'Chamundi Hill Road, Mysuru - 570010', 12.2735, 76.6585, 'homestay', 'Hillside homestay with valley views.', 85.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'approved', 1),
(3, 2, 'Garden View Room', 'Krishnaraja Boulevard, Mysuru - 570004', 12.3100, 76.6400, 'room', 'Restored heritage room in city centre.', 90.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(4, 2, 'Palace View Homestay', 'Agrahara, Mysuru - 570004', 12.3000, 76.6600, 'homestay', 'Homestay with palace view balcony.', 105.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'approved', 1),
(4, 2, 'Gokulam Budget Room', 'Gokulam 3rd Stage, Mysuru - 570002', 12.2800, 76.6200, 'room', 'No-frills room for students and travellers.', 55.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(4, 2, 'Royal Guesthouse Pending', 'Kuvempunagar, Mysuru - 570023', 12.2900, 76.6300, 'homestay', 'Awaiting admin approval.', 120.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'pending', 1),
(4, 2, 'Rejected Lodge Mysuru', 'Old Town, Mysuru - 570001', 12.2950, 76.6400, 'room', 'Rejected by admin.', 65.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'rejected', 1)
;

-- Vehicles Mysuru
INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active) VALUES
(3, 2, 'Hero Splendor Bike', 'Devaraja Market, Mysuru - 570001', 12.3050, 76.6550, 'bike', 'Reliable bike for heritage city rides.', NULL, 350.00, 75, 10.00, 'assets/images/placeholder-bike.svg', 'approved', 1),
(4, 2, 'Ertiga MPV Mysuru', 'Alanahalli, Mysuru - 570028', 12.2700, 76.6300, 'car', '7-seater for family tours.', NULL, 2200.00, 160, 15.00, 'assets/images/placeholder-car.svg', 'approved', 1)
;

-- Mangaluru (city_id = 3)
INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active) VALUES
(3, 3, 'Sea Breeze Room', 'Panambur Beach Road, Mangaluru - 575002', 12.9140, 74.8120, 'room', 'Room with sea breeze near Panambur Beach.', 85.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(3, 3, 'Coastal Homestay', 'Ullal Beach Road, Mangaluru - 575020', 12.8700, 74.8400, 'homestay', 'Homestay near the coast with fresh seafood.', 95.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'approved', 1),
(3, 3, 'City Centre Room', 'M G Road, Mangaluru - 575001', 12.9150, 74.8550, 'room', 'Central room close to shops and transport.', 70.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(4, 3, 'Hill Homestay', 'Kadri Hill Road, Mangaluru - 575004', 12.8860, 74.8320, 'homestay', 'Quiet homestay on Kadri Hill.', 100.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'approved', 1),
(4, 3, 'Backpacker Room', 'Bendoor, Mangaluru - 575002', 12.9200, 74.8500, 'room', 'Dorm-style room for backpackers.', 45.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(4, 3, 'Beachfront Villa Pending', 'Somwarpet, Mangaluru - 575002', 12.9000, 74.8200, 'homestay', 'Pending admin review.', 130.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'pending', 1),
(4, 3, 'Rejected Cottage Mangaluru', 'Kankanadi, Mangaluru - 575002', 12.9100, 74.8600, 'room', 'Rejected by admin.', 50.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'rejected', 1)
;

-- Vehicles Mangaluru
INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active) VALUES
(3, 3, 'Activa Scooter Mangalore', 'KSRTC Bus Stand, Mangaluru - 575001', 12.9140, 74.8560, 'bike', 'Easy scooter for coastal rides.', NULL, 300.00, 60, 8.00, 'assets/images/placeholder-bike.svg', 'approved', 1),
(4, 3, 'Innova Crysta Mangalore', 'Kuloor, Mangaluru - 575019', 12.8900, 74.8300, 'car', 'Spacious SUV for ghats and coast.', NULL, 2500.00, 180, 16.00, 'assets/images/placeholder-car.svg', 'approved', 1)
;

-- Hampi (city_id = 4)
INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active) VALUES
(3, 4, 'Hampi Bazaar Room', 'Hampi Bazaar Road, Hampi - 583239', 15.3360, 76.4630, 'room', 'Room steps away from Hampi Bazaar.', 65.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(3, 4, 'Ruins View Homestay', 'Vittala Temple Road, Hampi - 583239', 15.3410, 76.4640, 'homestay', 'Homestay with views of the Hampi ruins.', 80.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'approved', 1),
(3, 4, 'Temple View Room', 'Virupaksha Temple Street, Hampi - 583239', 15.3355, 76.4645, 'room', 'Stone-cottage style room near Virupaksha Temple.', 75.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(4, 4, 'Hippie Homestay', 'Hippie Hill, Hampi - 583239', 15.3300, 76.4550, 'homestay', 'Relaxed homestay popular with backpackers.', 70.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'approved', 1),
(4, 4, 'Tungabhadra View Room', 'Tungabhadra Riverbank, Hampi - 583239', 15.3330, 76.4610, 'room', 'Room overlooking the river.', 60.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(4, 4, 'Riverside Villa Pending', 'Kamalapur, Hampi - 583239', 15.3200, 76.4700, 'homestay', 'Pending admin approval.', 140.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'pending', 1),
(4, 4, 'Rejected Hut Hampi', 'Sanapur Road, Hampi - 583239', 15.3450, 76.4700, 'room', 'Rejected by admin.', 55.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'rejected', 1)
;

-- Vehicles Hampi (scooter + car, replacing bicycle + auto rickshaw)
INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active) VALUES
(3, 4, 'Honda Activa Scooter', 'Hampi Bazaar, Hampi - 583239', 15.3360, 76.4630, 'bike', 'Easy scooter to explore ruins at your pace.', NULL, 250.00, 40, 7.00, 'assets/images/placeholder-bike.svg', 'approved', 1),
(4, 4, 'Swift Dzire Hampi', 'Hospet Road, Hampi - 583239', 15.3400, 76.4650, 'car', 'Comfortable sedan for short heritage circuits.', NULL, 1600.00, 120, 13.00, 'assets/images/placeholder-car.svg', 'approved', 1)
;

-- Chikkamagaluru (city_id = 5)
INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active) VALUES
(3, 5, 'Estate Room', 'Town Centre, Chikkamagaluru - 577101', 13.3200, 75.7700, 'room', 'Room inside a working coffee estate.', 70.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(3, 5, 'Plantation Homestay', 'Coffee Estate Road, Chikkamagaluru - 577101', 13.3300, 75.7800, 'homestay', 'Homestay surrounded by coffee plantations.', 90.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'approved', 1),
(3, 5, 'Mountain View Room', 'Mullayanagiri Road, Chikkamagaluru - 577134', 13.4160, 75.8330, 'room', 'Room with morning mountain views.', 80.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(4, 5, 'Garden Homestay', 'Baba Budangiri Road, Chikkamagaluru - 577101', 13.3100, 75.7600, 'homestay', 'Quiet plantation homestay with trekking guides.', 100.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'approved', 1),
(4, 5, 'Town Room Chikkamagaluru', 'Market Road, Chikkamagaluru - 577101', 13.3180, 75.7750, 'room', 'Central room close to town market.', 55.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'approved', 1),
(4, 5, 'Peak View Villa Pending', 'Mullayanagiri Estate, Chikkamagaluru - 577134', 13.4200, 75.8200, 'homestay', 'Pending admin review.', 125.00, NULL, NULL, NULL, 'assets/images/placeholder-homestay.svg', 'pending', 1),
(4, 5, 'Rejected Cabin Cmg', 'Kadur Road, Chikkamagaluru - 577101', 13.3200, 75.7900, 'room', 'Rejected by admin.', 65.00, NULL, NULL, NULL, 'assets/images/placeholder-room.svg', 'rejected', 1)
;

-- Vehicles Chikkamagaluru
INSERT INTO listings (owner_id, city_id, title, address, latitude, longitude, type, description, hourly_rate, daily_rate, included_km_per_day, extra_km_rate, image_url, status, is_active) VALUES
(3, 5, 'Mountain Bike Chikkamagaluru', 'Town Centre, Chikkamagaluru - 577101', 13.3200, 75.7700, 'bike', 'Geared bike for ghats and estate roads.', NULL, 450.00, 70, 11.00, 'assets/images/placeholder-bike.svg', 'approved', 1),
(4, 5, 'SUV for Ghats Chikkamagaluru', 'Estate Road, Chikkamagaluru - 577101', 13.3100, 75.7600, 'car', '4x2 SUV suited for ghat roads.', NULL, 2400.00, 150, 15.00, 'assets/images/placeholder-car.svg', 'approved', 1)
;
