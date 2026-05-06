<?php
// ============================================================
//  db_connect.php
//  Database connection using PDO
//  Event Registration Management System
//
//  Credentials are loaded from config.php — never hardcoded here.
//  Edit config.php to change DB settings for your environment.
// ============================================================

// Load environment config (DB credentials, HTTPS flag, etc.)
require_once __DIR__ . '/../config.php';

// ── Timezone ────────────────────────────────────────────────
// Philippines Standard Time = UTC+8, no daylight saving.
date_default_timezone_set('Asia/Manila');

$dsn = 'mysql:host=' . DB_HOST
     . ';dbname='    . DB_NAME
     . ';charset='   . DB_CHARSET;

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // Throw exceptions on error
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // Fetch as associative array
    PDO::ATTR_EMULATE_PREPARES   => false,                    // Use real prepared statements
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    // Sync timezone to Philippine Standard Time (UTC+8)
    $pdo->exec("SET time_zone = '+08:00'");

    // Remove ONLY_FULL_GROUP_BY from the session SQL mode.
    //
    // XAMPP ships with MariaDB 10.4+ which enables ONLY_FULL_GROUP_BY
    // by default. This rejects queries that GROUP BY a primary key but
    // SELECT other columns from the same table — even though those
    // columns are functionally dependent on the PK and the query is
    // logically correct.
    //
    // This SET is session-scoped: it only affects this connection and
    // does not change the server's global configuration.
    $pdo->exec("SET SESSION sql_mode = (
        SELECT REPLACE(
            REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY,', ''),
            ',ONLY_FULL_GROUP_BY', ''
        )
    )");
} catch (PDOException $e) {
    // Do NOT expose raw error in production — log it instead
    error_log("Database connection failed: " . $e->getMessage());
    http_response_code(500);
    die(json_encode([
        'success' => false,
        'message' => 'Database connection failed. Please try again later.'
    ]));
}