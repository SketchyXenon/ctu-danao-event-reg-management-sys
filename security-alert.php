<?php
// ============================================================
//  security-alert.php
//  "Secure My Account" Handler
//  ERMS — Event Registration & Management System
//
//  Called when a user clicks "Secure My Account" in the
//  suspicious login email. This page:
//    1. Validates the single-use token from the email
//    2. Destroys ALL active sessions for the user
//    3. Sends a password reset email
//    4. Shows a confirmation page
// ============================================================
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/email_helper.php';

$token   = trim($_GET['token'] ?? '');
$success = false;
$error   = '';

if (!$token || strlen($token) !== 64 || !ctype_xdigit($token)) {
    $error = 'Invalid or missing security token.';
} else {
    try {
        // Look up the alert token
        $stmt = $pdo->prepare(
            "SELECT sa.alert_id, sa.user_id, sa.used, sa.expires_at,
                    u.email, u.full_name
               FROM security_alerts sa
               JOIN users u ON u.user_id = sa.user_id
              WHERE sa.token = ? LIMIT 1"
        );
        $stmt->execute([$token]);
        $alert = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$alert) {
            $error = 'This security link is invalid or has already been used.';
        } elseif ($alert['used']) {
            $error = 'This security link has already been used. If you still have concerns, use Forgot Password on the login page.';
        } elseif (strtotime($alert['expires_at']) < time()) {
            $error = 'This security link has expired. Please use Forgot Password on the login page to reset your password.';
        } else {
            // Mark token used immediately
            $pdo->prepare("UPDATE security_alerts SET used = 1 WHERE alert_id = ?")
                ->execute([$alert['alert_id']]);

            // Invalidate all existing sessions for this user
            // (session_destroy can only kill the current session — we use a DB flag)
            // Add a sessions_invalidated_at timestamp to users so auth_guard knows to reject older sessions
            $pdo->prepare(
                "UPDATE users SET sessions_invalidated_at = NOW() WHERE user_id = ?"
            )->execute([$alert['user_id']]);

            // Generate a password reset token and send it
            $reset_token = bin2hex(random_bytes(32));
            $expires_at  = date('Y-m-d H:i:s', time() + 3600);

            $pdo->prepare(
                "UPDATE password_resets SET used = 1 WHERE email = ? AND used = 0"
            )->execute([$alert['email']]);

            $pdo->prepare(
                "INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)"
            )->execute([$alert['email'], $reset_token, $expires_at]);

            // Send reset email
            $base_url   = (defined('APP_HTTPS') && APP_HTTPS ? 'https' : 'http')
                        . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
            $reset_url  = $base_url . '/reset-password?token=' . urlencode($reset_token);

            $subject = 'Your ERMS account has been secured — please reset your password';
            $html    = "
<p>Hi {$alert['full_name']},</p>
<p>As requested, your ERMS account has been <strong>secured</strong>. All active sessions have been terminated.</p>
<p>Please set a new password using the button below (valid for 1 hour):</p>
<p><a href='{$reset_url}' style='display:inline-block;padding:12px 24px;background:#2563eb;color:#fff;text-decoration:none;border-radius:6px;font-weight:bold;'>Reset My Password</a></p>
<p>If you did not request this, your account is already secured and no further action is needed.</p>
<p style='font-size:12px;color:#999;'>ERMS will never ask for your password by email.</p>
";
            erms_send_email($alert['email'], $subject, $html);
            $success = true;
        }
    } catch (PDOException $e) {
        error_log('security-alert.php: ' . $e->getMessage());
        $error = 'An error occurred. Please try again or contact the administrator.';
    }
}

// Also kill current session if logged in
if (isset($_SESSION['user_id'])) {
    session_unset();
    session_destroy();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Account Secured — ERMS</title>
  <link rel="stylesheet" href="assets/css/global.css">
</head>
<body>
<div class="security-alert-wrap">
  <?php if ($success): ?>
    <div class="security-alert-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 11V8a4 4 0 118 0v3m-9 0h10a2 2 0 012 2v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6a2 2 0 012-2z"/>
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.5 14.5l1.8 1.8 3.7-3.7"/>
      </svg>
    </div>
    <h2>Your account is secured</h2>
    <p class="security-alert-text">All active sessions have been terminated. A password reset link has been sent to your email address.</p>
    <a href="login" class="security-alert-btn">Back to Login</a>
  <?php else: ?>
    <div class="security-alert-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M1.73 20h20.54L12 2.5 1.73 20z"/>
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v4"/>
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16.6a1 1 0 100-2 1 1 0 000 2z"/>
      </svg>
    </div>
    <h2>Unable to process request</h2>
    <p class="security-alert-text"><?= htmlspecialchars($error) ?></p>
    <a href="forgot-password" class="security-alert-btn">Forgot Password</a>
  <?php endif; ?>
</div>
</body>
</html>
