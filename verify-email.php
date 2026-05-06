<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/email_verification_helper.php';

$token = trim($_GET['token'] ?? '');

if (!_erms_email_verification_is_supported($pdo)) {
    $_SESSION['flash_error'] = 'Email verification is not yet enabled on this database. Please ask an administrator to run the latest migration.';
    $_SESSION['flash_error_type'] = 'verification_required';
    session_write_close();
    header('Location: login');
    exit;
}

if ($token === '') {
    $_SESSION['flash_error'] = 'This verification link is missing its token. Please open the latest email we sent you.';
    $_SESSION['flash_error_type'] = 'verification_required';
    session_write_close();
    header('Location: login');
    exit;
}

try {
    $user = _erms_find_email_verification_user($pdo, $token);
    if (!$user) {
        $_SESSION['flash_error'] = 'This verification link is invalid or has expired. Please register again or contact support if you still need help.';
        $_SESSION['flash_error_type'] = 'verification_required';
        session_write_close();
        header('Location: login');
        exit;
    }

    _erms_mark_email_verified($pdo, (int) $user['user_id']);

    $_SESSION['flash_success'] = 'Your email address has been verified. You can now sign in.';
    session_write_close();
    header('Location: login');
    exit;
} catch (Throwable $e) {
    error_log('verify-email.php: ' . $e->getMessage());
    $_SESSION['flash_error'] = 'We could not verify your email right now. Please try again in a moment.';
    $_SESSION['flash_error_type'] = 'verification_required';
    session_write_close();
    header('Location: login');
    exit;
}
