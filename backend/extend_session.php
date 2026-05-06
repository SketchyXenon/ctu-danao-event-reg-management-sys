<?php
// ============================================================
//  extend_session.php
//  AJAX endpoint — resets the session idle timer
//  Called by the "Stay Logged In" button in the timeout modal
//  Event Registration Management System
// ============================================================

session_start();

header('Content-Type: application/json');

// Must be a same-origin POST request from a logged-in user
// Check Origin/Referer header to prevent cross-site session extension
$request_origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$server_host    = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
                . '://' . ($_SERVER['HTTP_HOST'] ?? '');
$origin_ok = empty($request_origin) // same-origin requests may omit Origin
          || strpos($request_origin, $server_host) === 0;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['user_id']) || !$origin_ok) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

require_once 'session_manager.php';

// Reset idle timer
$_SESSION['last_activity'] = time();

echo json_encode([
    'success'          => true,
    'seconds_remaining' => SESSION_IDLE_TIMEOUT,
]);