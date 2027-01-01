<?php
// Template for config/db.php. Copy this file to config/db.php and fill in your own values.
// Never commit config/db.php to Git.
// Note: the example uses MySQL's default port 3306. Change it to 3307 if your
// local MariaDB runs on that port (as in the XAMPP setup for this project).

// Every link in the app is built with this URL prefix.
define('BASE_URL', '/rently');

$host = '127.0.0.1';
$port = 3306;
$dbname = 'rently';
$username = 'root';
$password = ''; // XAMPP default is usually blank

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die('Database connection failed.');
}
