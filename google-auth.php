<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/google_oauth.php';

if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? 'student';
    if ($role === 'admin') {
        header('Location: admin/dashboard');
    } elseif ($role === 'organizer') {
        header('Location: organizer/dashboard');
    } else {
        header('Location: dashboard');
    }
    exit;
}

$flow = $_GET['flow'] ?? ($_SESSION['google_oauth_flow'] ?? 'login');
$flow = $flow === 'register' ? 'register' : 'login';

function google_auth_redirect_back(string $flow, string $message, string $type = 'info'): void
{
    $_SESSION['flash_error'] = $message;
    $_SESSION['flash_error_type'] = $type;
    header('Location: ' . google_oauth_redirect_target($flow));
    exit;
}

if (!google_oauth_is_enabled()) {
    google_auth_redirect_back($flow, 'Google sign-in is not configured yet. Please contact the site administrator.', 'info');
}

if (isset($_GET['error'])) {
    $message = 'Google sign-in was cancelled.';
    if (!empty($_GET['error_description'])) {
        $message = (string) $_GET['error_description'];
    }
    google_auth_redirect_back($flow, $message, 'info');
}

if (!isset($_GET['code'])) {
    $state = bin2hex(random_bytes(16));
    $nonce = bin2hex(random_bytes(16));

    $_SESSION['google_oauth_flow'] = $flow;
    $_SESSION['google_oauth_state'] = $state;
    $_SESSION['google_oauth_nonce'] = $nonce;
    unset($_SESSION['google_oauth_pending']);
    session_write_close();

    header('Location: ' . google_oauth_build_authorization_url($flow, $state, $nonce));
    exit;
}

$sessionState = $_SESSION['google_oauth_state'] ?? '';
$requestState = $_GET['state'] ?? '';
if ($sessionState === '' || $requestState === '' || !hash_equals((string) $sessionState, (string) $requestState)) {
    google_auth_redirect_back($flow, 'Google sign-in state check failed. Please try again.', 'info');
}

try {
    $tokenData = google_oauth_exchange_code((string) $_GET['code']);
    $claims = google_oauth_verify_id_token((string) ($tokenData['id_token'] ?? ''), (string) ($_SESSION['google_oauth_nonce'] ?? ''));
} catch (Throwable $e) {
    error_log('google-auth.php: ' . $e->getMessage());
    google_auth_redirect_back($flow, 'Google sign-in could not be completed. Please try again.', 'info');
}

$sub = trim((string) ($claims['sub'] ?? ''));
$email = strtolower(trim((string) ($claims['email'] ?? '')));
$fullName = trim((string) ($claims['name'] ?? ''));
if ($fullName === '') {
    $fullName = trim((string) ($claims['given_name'] ?? ''));
}
if ($fullName === '') {
    $fullName = $email;
}

try {
    try {
        $stmt = $pdo->prepare(
            "SELECT user_id, full_name, student_id, email, google_sub, password, role, is_active, failed_attempts, locked_until, terms_version, totp_enabled, totp_secret
               FROM users
              WHERE google_sub = ? OR email = ?
              ORDER BY (google_sub = ?) DESC
              LIMIT 1"
        );
        $stmt->execute([$sub, $email, $sub]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $colErr) {
        $stmt = $pdo->prepare(
            "SELECT user_id, full_name, student_id, email, google_sub, password, role, is_active, failed_attempts, locked_until, terms_version, totp_enabled
               FROM users
              WHERE google_sub = ? OR email = ?
              ORDER BY (google_sub = ?) DESC
              LIMIT 1"
        );
        $stmt->execute([$sub, $email, $sub]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if ($user) {
        if (!$user['is_active']) {
            google_auth_redirect_back($flow, 'Your account has been deactivated by an administrator. Please contact admin@ctu.edu.ph for assistance.', 'deactivated');
        }

        if ($user['role'] !== 'student') {
            google_auth_redirect_back($flow, 'This Google account is linked to a non-student account. Please sign in using the correct portal.', 'access_denied');
        }

        if (!empty($user['google_sub']) && !hash_equals((string) $user['google_sub'], $sub)) {
            google_auth_redirect_back($flow, 'This Google account does not match the linked student profile. Please contact support.', 'access_denied');
        }

        if (empty($user['google_sub'])) {
            $link = $pdo->prepare("UPDATE users SET google_sub = ? WHERE user_id = ? AND (google_sub IS NULL OR google_sub = '')");
            $link->execute([$sub, (int) $user['user_id']]);
            $user['google_sub'] = $sub;
        }

        google_oauth_log_user_in($pdo, $user, 'dashboard');
    }

    $_SESSION['google_oauth_pending'] = [
        'sub' => $sub,
        'email' => $email,
        'full_name' => $fullName,
        'flow' => $flow,
    ];
    unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_nonce']);
    session_write_close();
    header('Location: google-complete');
    exit;
} catch (Throwable $e) {
    error_log('google-auth.php user lookup: ' . $e->getMessage());
    google_auth_redirect_back($flow, 'We could not finish linking your Google account. Please try again.', 'info');
}
