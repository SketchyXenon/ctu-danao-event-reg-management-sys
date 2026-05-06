<?php
// Capture role before destroying session
$role = '';
session_start();
if (isset($_SESSION['role'])) $role = $_SESSION['role'];

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']);
}
session_destroy();

// Redirect to the appropriate login page
if ($role === 'admin') {
    // Admin logs out → goes to main login (they need the key URL to get back to admin login)
    header('Location: ../login?logout=1');
} elseif ($role === 'organizer') {
    header('Location: ../login?logout=1&mode=organizer');
} else {
    header('Location: ../login?logout=1');
}
exit();
