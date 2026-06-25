<?php
// config/database.php
// Ganti nilai di bawah sesuai pengaturan hosting Anda

define('DB_HOST', 'localhost');
define('DB_NAME', 'sikue_db');
define('DB_USER', 'root');       // ganti dengan username database Anda
define('DB_PASS', '');           // ganti dengan password database Anda
define('DB_CHAR', 'utf8mb4');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHAR;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
