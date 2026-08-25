<?php
// ============================================================
//  verify-2fa.php
//  Two-Factor Verification Gate
//  ERMS — Event Registration & Management System
//
//  This page sits between the password check and session write.
//  It is only reachable when login.php sets the 2fa_pending_*
//  session keys. Direct visits with no pending login are
//  immediately bounced back to login.php.
//
//  Accepts:
//    - A 6-digit TOTP code from an authenticator app
//    - An 8-char backup code (format: ABCD-EFGH)
//
//  On success: completes the login by writing real session data.
//  On failure: shows an error and keeps the pending keys alive.
// ============================================================

require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/totp_helper.php';
require_once __DIR__ . '/backend/login_limiter.php';

// ── Guard: only reachable from login flow ─────────────────────
if (!isset($_SESSION['2fa_pending_user_id'])) {
    header('Location: login');
    exit;
}

$user_id  = (int)$_SESSION['2fa_pending_user_id'];
$redirect = $_SESSION['2fa_pending_redirect'] ?? 'dashboard';
$role     = $_SESSION['2fa_pending_role'] ?? 'student';
$error    = '';

try {
    $statusStmt = $pdo->prepare("SELECT totp_enabled, totp_secret FROM users WHERE user_id = ? LIMIT 1");
    $statusStmt->execute([$user_id]);
    $statusRow = $statusStmt->fetch(PDO::FETCH_ASSOC);

    if (!$statusRow || !totp_is_active($statusRow)) {
        $_SESSION['flash_error'] = 'Two-factor authentication is not enabled for this account. Please sign in again.';
        $_SESSION['flash_error_type'] = 'info';
        $adminKey = $_SESSION['2fa_pending_admin_key'] ?? '';
        session_write_close();

        if ($role === 'admin') {
            $back = 'admin/login' . ($adminKey !== '' ? '?key=' . urlencode((string) $adminKey) : '');
            header('Location: ' . $back);
        } elseif ($role === 'organizer') {
            header('Location: login?mode=organizer');
        } else {
            header('Location: login');
        }
        exit;
    }
} catch (PDOException $e) {
    error_log('verify-2fa status check: ' . $e->getMessage());
}

// ── Handle POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $code = trim($_POST['totp_code'] ?? '');
    $ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    // IP rate limit still applies here — prevents brute-forcing the 2FA code
    $ip_check = is_ip_blocked($ip);
    if ($ip_check['blocked']) {
        $error = $ip_check['message'];
    } else {
        $statusStmt = $pdo->prepare("SELECT totp_enabled, totp_secret FROM users WHERE user_id = ? LIMIT 1");
        $statusStmt->execute([$user_id]);
        $statusRow = $statusStmt->fetch(PDO::FETCH_ASSOC);

        if (!$statusRow || !totp_is_active($statusRow)) {
            $_SESSION['flash_error'] = 'Two-factor authentication is not enabled for this account. Please sign in again.';
            $_SESSION['flash_error_type'] = 'info';
            $adminKey = $_SESSION['2fa_pending_admin_key'] ?? '';
            session_write_close();

            if ($role === 'admin') {
                $back = 'admin/login' . ($adminKey !== '' ? '?key=' . urlencode((string) $adminKey) : '');
                header('Location: ' . $back);
            } elseif ($role === 'organizer') {
                header('Location: login?mode=organizer');
            } else {
                header('Location: login');
            }
            exit;
        }

        // Fetch the stored TOTP secret
        $stmt = $pdo->prepare("SELECT totp_secret FROM users WHERE user_id = ? LIMIT 1");
        $stmt->execute([$user_id]);
        $row  = $stmt->fetch(PDO::FETCH_ASSOC);

        // Try TOTP first, then backup code
        $valid = false;
        if ($row && $row['totp_secret']) {
            $valid = totp_verify($row['totp_secret'], $code);
        }
        if (!$valid) {
            $valid = totp_verify_backup_code($pdo, $user_id, $code);
        }

        if ($valid) {
            // ── Complete the login ──────────────────────────────
            $_SESSION['user_id']        = $user_id;
            $_SESSION['full_name']      = $_SESSION['2fa_pending_full_name'];
            $_SESSION['email']          = $_SESSION['2fa_pending_email'];
            $_SESSION['role']           = $role;
            $_SESSION['last_activity']  = time();
            $_SESSION['created_at']     = time();
            $_SESSION['totp_verified']  = true;
            $_SESSION['terms_version']  = $_SESSION['2fa_pending_terms_version'] ?? null;

            // Regenerate session ID — invalidates the pre-2FA session token
            session_regenerate_id(true);

            // Clean up all pending keys
            unset(
                $_SESSION['2fa_pending_user_id'],
                $_SESSION['2fa_pending_email'],
                $_SESSION['2fa_pending_full_name'],
                $_SESSION['2fa_pending_role'],
                $_SESSION['2fa_pending_redirect'],
                $_SESSION['2fa_pending_terms_version']
            );

            session_write_close();
            header('Location: ' . $redirect);
            exit;
        } else {
            // Record failed attempt against the account (shares the same counter)
            record_failed_attempt($_SESSION['2fa_pending_email'] ?? '', $ip);
            $error = 'Incorrect code. Try your authenticator app again, or enter a backup code.';
        }
    }
}

// Determine back link based on role
$cancel_url = ($role === 'organizer') ? 'login?mode=organizer' : 'login';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Two-Factor Verification — ERMS</title>
  <meta name="description" content="Verify your identity to complete sign-in.">
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">
  <link rel="stylesheet" href="assets/css/global.css">
  <style>
    .v2fa-wrap {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2rem 1rem;
    }
    .v2fa-box {
      width: 100%;
      max-width: 400px;
      background: var(--bg-card);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 2.5rem 2rem;
    }
    .v2fa-icon {
      width: 52px;
      height: 52px;
      border-radius: 14px;
      background: rgba(27, 94, 32, 0.12);
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 0 1.25rem;
      font-size: 24px;
      color: var(--ctu-green-l);
    }
    .v2fa-title {
      font-size: 22px;
      font-weight: 600;
      margin: 0 0 .4rem;
      color: var(--text);
    }
    .v2fa-sub {
      font-size: 14px;
      color: var(--text-2);
      margin: 0 0 1.75rem;
      line-height: 1.5;
    }
    .v2fa-input {
      width: 100%;
      padding: 14px;
      font-size: 22px;
      letter-spacing: .25em;
      text-align: center;
      background: var(--bg-input);
      border: 1.5px solid var(--border);
      border-radius: 10px;
      color: var(--text);
      margin-bottom: 1rem;
      box-sizing: border-box;
      transition: border-color .15s;
    }
    .v2fa-input:focus {
      outline: none;
      border-color: var(--ctu-gold);
    }
    .v2fa-btn {
      width: 100%;
      padding: 13px;
      font-size: 15px;
      font-weight: 600;
      background: linear-gradient(135deg, var(--ctu-green), var(--ctu-green-l));
      color: #fff;
      border: none;
      border-radius: 10px;
      cursor: pointer;
      transition: opacity .15s;
    }
    .v2fa-btn:hover { opacity: .9; }
    .v2fa-btn:disabled { opacity: .5; cursor: not-allowed; }
    .alert-err {
      background: rgba(220,38,38,.1);
      border: 1px solid rgba(220,38,38,.3);
      color: #fca5a5;
      padding: 12px 14px;
      border-radius: 8px;
      font-size: 13px;
      margin-bottom: 1rem;
      line-height: 1.4;
    }
    .v2fa-footer {
      margin-top: 1.5rem;
      text-align: center;
      font-size: 13px;
      color: var(--text-2);
    }
    .v2fa-footer a {
      color: var(--ctu-green-l);
      text-decoration: underline;
    }
    .v2fa-hint {
      font-size: 12px;
      color: var(--text-3);
      text-align: center;
      margin-top: .5rem;
    }
  </style>
</head>
<body>
<button class="theme-toggle" id="themeToggle" aria-label="Toggle theme"></button>

<div class="v2fa-wrap">
  <div class="v2fa-box">

    <div class="v2fa-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 11V8a4 4 0 118 0v3m-9 0h10a2 2 0 012 2v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6a2 2 0 012-2z"/>
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.5 15.5l1.2 1.2 2.8-2.8"/>
      </svg>
    </div>
    <h1 class="v2fa-title">Two-Factor Verification</h1>
    <p class="v2fa-sub">
      Open your authenticator app and enter the 6-digit code, or use one of your backup codes.
    </p>

    <?php if ($error): ?>
      <div class="alert-err" data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Verification failed" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="v2faForm" novalidate>
      <?= csrf_token_field() ?>
      <input
        type="text"
        name="totp_code"
        id="totpCode"
        class="v2fa-input"
        inputmode="numeric"
        maxlength="9"
        placeholder="000000"
        autocomplete="one-time-code"
        autofocus
        required
      >
      <div class="v2fa-hint">Backup code format: ABCD-EFGH</div>
      <br>
      <button type="submit" class="v2fa-btn" id="verifyBtn">Verify and Sign In</button>
    </form>

    <div class="v2fa-footer">
      Not you? <a href="<?= htmlspecialchars($cancel_url) ?>">Cancel and go back</a>
    </div>

  </div>
</div>

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>

<script src="assets/js/verify-2fa.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>
