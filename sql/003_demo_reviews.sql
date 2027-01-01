-- Rently demo reviews seed data.
-- Run after the schema and the main seed:
--   mysql -u root -p rently < sql/003_demo_reviews.sql
-- Adds five completed bookings (IDs 1001+, well clear of normal auto-increment ids),
-- matching demo payments, and one review per booking so listing ratings have data.
-- All dates are in the past. INSERT IGNORE makes this safe to run more than once.


-- ==========================
-- Completed bookings
-- ==========================
-- Each block lists the rate, the total, and for vehicles the extra-km working
-- in the comment above it, so the numbers can be checked by hand.
INSERT IGNORE INTO bookings (
    id, listing_id, renter_id, start_datetime, end_datetime, status,
    rate_applied, included_km_per_day, extra_km_rate,
    total_amount, paid_amount, balance_due,
    odometer_start, odometer_end, extra_km_charged,
    created_at, updated_at
) VALUES
-- 1001: Maple Leaf Room (listing 1), 3 hours @ ₹80 = ₹240
(1001, 1, 2, '2026-11-01 10:00:00', '2026-11-01 13:00:00', 'completed',
 80.00, NULL, NULL, 240.00, 240.00, 0.00,
 NULL, NULL, 0.00,
 '2026-11-01 10:00:00', '2026-11-01 13:00:00'),

-- 1002: Honda CB Shine bike (listing 8), 2 days @ ₹400 = ₹800 base
-- odometer 5000->5200 = 200km, included 2*80=160km, extra 40km @ ₹12 = ₹480
-- total = ₹1280, paid ₹800, balance ₹480
(1002, 8, 2, '2026-11-05 09:00:00', '2026-11-07 09:00:00', 'completed',
 400.00, 80, 12.00, 1280.00, 800.00, 480.00,
 5000, 5200, 480.00,
 '2026-11-05 09:00:00', '2026-11-07 09:00:00'),

-- 1003: Royal Stay Room (listing 10), 4 hours @ ₹75 = ₹300
(1003, 10, 2, '2026-11-10 14:00:00', '2026-11-10 18:00:00', 'completed',
 75.00, NULL, NULL, 300.00, 300.00, 0.00,
 NULL, NULL, 0.00,
 '2026-11-10 14:00:00', '2026-11-10 18:00:00'),

-- 1004: Hero Splendor Bike (listing 17), 1 day @ ₹350 = ₹350 base
-- odometer 3000->3100 = 100km, included 75km, extra 25km @ ₹10 = ₹250
-- total = ₹600, paid ₹350, balance ₹250
(1004, 17, 2, '2026-11-15 08:00:00', '2026-11-16 08:00:00', 'completed',
 350.00, 75, 10.00, 600.00, 350.00, 250.00,
 3000, 3100, 250.00,
 '2026-11-15 08:00:00', '2026-11-16 08:00:00'),

-- 1005: Hampi Bazaar Room (listing 28), 2 hours @ ₹65 = ₹130
(1005, 28, 2, '2026-11-20 10:00:00', '2026-11-20 12:00:00', 'completed',
 65.00, NULL, NULL, 130.00, 130.00, 0.00,
 NULL, NULL, 0.00,
 '2026-11-20 10:00:00', '2026-11-20 12:00:00');

-- ==========================
-- Demo payments
-- ==========================
-- One 'booking' payment per booking, plus an 'extra_km' payment for the two
-- vehicle bookings that went over the included kilometres.
INSERT IGNORE INTO payments (
    id, booking_id, payment_type, amount, status, paid_at, note
) VALUES
(1001, 1001, 'booking', 240.00, 'demo', '2026-11-01 13:05:00', 'Demo booking payment'),
(1002, 1002, 'booking', 800.00, 'demo', '2026-11-07 09:05:00', 'Demo booking payment'),
(1003, 1002, 'extra_km', 480.00, 'demo', '2026-11-07 10:00:00', 'Demo extra-km payment'),
(1004, 1003, 'booking', 300.00, 'demo', '2026-11-10 18:05:00', 'Demo booking payment'),
(1005, 1004, 'booking', 350.00, 'demo', '2026-11-16 08:05:00', 'Demo booking payment'),
(1006, 1004, 'extra_km', 250.00, 'demo', '2026-11-16 09:00:00', 'Demo extra-km payment'),
(1007, 1005, 'booking', 130.00, 'demo', '2026-11-20 12:05:00', 'Demo booking payment');

-- ==========================
-- Reviews
-- ==========================
-- Renter id 2 left these; ratings range 3-5 so listing averages aren't all 5.0.
INSERT IGNORE INTO reviews (
    id, booking_id, renter_id, listing_id, rating, comment, created_at
) VALUES
(1001, 1001, 2, 1, 5, 'Great room, very clean and quiet!', '2026-11-01 14:00:00'),
(1002, 1002, 2, 8, 4, 'Good bike for city rides, fuel efficient.', '2026-11-07 11:00:00'),
(1003, 1003, 2, 10, 5, 'Wonderful stay near the palace.', '2026-11-10 19:00:00'),
(1004, 1004, 2, 17, 3, 'Bike was okay but a bit old.', '2026-11-16 10:00:00'),
(1005, 1005, 2, 28, 4, 'Nice room near the bazaar.', '2026-11-20 13:00:00');
