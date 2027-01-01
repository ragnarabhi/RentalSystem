# Rently

Online Rental System — BCA Semester VI mini project. Rooms/homestays, bikes and cars across five Karnataka cities.

## Stack
HTML, CSS, JavaScript, Bootstrap, PHP, MySQL, Leaflet + OpenStreetMap, XAMPP. No frameworks.

## Setup

1. Place this folder inside XAMPP's `htdocs/` (e.g. `C:\xampp\htdocs\rently\`).
2. Start Apache and MySQL in XAMPP Control Panel.
3. Create a database (e.g. `rently`) and import the SQL files in order:
   - Open phpMyAdmin → New database → name it `rently` → Import → `sql/001_schema.sql`
   - Then import seed data: `sql/002_seed.sql`
   - Then import demo reviews: `sql/003_demo_reviews.sql`
   - Or from the command line:
     ```
     mysql -u root --port=3307 -e "CREATE DATABASE rently CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
     mysql -u root --port=3307 rently < sql/001_schema.sql
     mysql -u root --port=3307 rently < sql/002_seed.sql
     mysql -u root --port=3307 rently < sql/003_demo_reviews.sql
     ```
   Note: XAMPP's MariaDB runs on port 3307 by default. If your XAMPP uses a different port, update `config/db.php` accordingly.
4. Copy `config/db.local.example.php` to `config/db.php` and set your local credentials (XAMPP defaults: user `root`, blank password, port 3307).
5. Visit `http://localhost/rently/`

## Admin account

The seed file creates one starter admin. The password is a demo-only value stored hashed.

To set/reset the admin password, run:

```bash
php -r "echo password_hash('your-chosen-password', PASSWORD_DEFAULT);"
```

Then update `users.password_hash` for the admin row in phpMyAdmin, or run an UPDATE statement with the generated hash.

## Test accounts seeded

- Admin: `admin@rently.local`  (demo-only hashed password)
- Renter: `renter@rently.local`
- Owner:  `owner@rently.local`

See `sql/002_seed.sql` for passwords (all demo-only, hashed).
