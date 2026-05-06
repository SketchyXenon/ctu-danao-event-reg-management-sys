<?php
// ============================================================
//  backend/maintenance_guard.php
//  Maintenance Mode Gate
//  ERMS — Event Registration & Management System
//
//  DROP-IN USAGE — add ONE line at the top of auth_guard.php,
//  right after the config.php include block:
//
//      require_once __DIR__ . '/maintenance_guard.php';
//
//  That's it. This file checks the flag and handles everything.
//
//  ENABLING MAINTENANCE MODE:
//    Open config.php and add:
//
//      // ── Maintenance Mode ────────────────────────────────
//      define('MAINTENANCE_MODE',              true);
//      define('MAINTENANCE_MESSAGE',           'We are performing scheduled upgrades to improve system performance and security.');
//      define('MAINTENANCE_ETA',               'March 30, 2026 · 10:00 AM PHT');  // or '' to hide
//      define('MAINTENANCE_ADMIN_BYPASS_KEY',  'change-this-to-a-strong-random-string');
//
//  ADMIN BYPASS:
//    Visit  yourdomain.com/maintenance?bypass=YOUR_KEY
//    This sets a 4-hour cookie so you can browse the live site
//    while everyone else sees the maintenance page.
//
//  DISABLING:
//    Set MAINTENANCE_MODE to false in config.php, or remove the define.
//
//  NOTES:
//    - Returns HTTP 503 Service Unavailable with Retry-After: 3600
//    - Auto-refreshes every 5 minutes for visitors
//    - The bypass cookie is HttpOnly + Secure on HTTPS
//    - Direct visits to maintenance?bypass=KEY still work
//      independently of this guard
// ============================================================

// Only act when maintenance mode is explicitly enabled
if (!defined('MAINTENANCE_MODE') || !MAINTENANCE_MODE) {
    return; // maintenance off — continue normal execution
}

// Check for admin bypass cookie
$bypass_key     = defined('MAINTENANCE_ADMIN_BYPASS_KEY') ? MAINTENANCE_ADMIN_BYPASS_KEY : '';
$bypass_cookie  = $_COOKIE['erms_maintenance_bypass'] ?? '';

if ($bypass_key && hash_equals($bypass_key, $bypass_cookie)) {
    return; // valid bypass cookie — let admin through
}

// Maintenance is active and this visitor has no bypass — show the page
require __DIR__ . '/../maintenance.php';
exit;
