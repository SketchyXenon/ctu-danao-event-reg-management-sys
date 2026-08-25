<?php
// ============================================================
//  admin/login.php
//  Specialized Admin Login Portal
//
//  Access requires a secret key in the URL:
//    yourdomain.com/admin/login.php?key=YOUR_ADMIN_LOGIN_KEY
//
//  Set ADMIN_LOGIN_KEY in config.php.
//  Leave empty to allow access without a key (not recommended).
// ============================================================
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/login_limiter.php';
require_once __DIR__ . '/../backend/password_helper.php';
require_once __DIR__ . '/../backend/passkey_compat.php';

// ── Admin login key gate ───────────────────────────────────
// The admin portal ALWAYS requires a key — there is no fallback.
// If ADMIN_LOGIN_KEY is empty in config.php, access is DENIED
// to everyone until a key is set. This prevents accidental
// exposure of the admin portal on a misconfigured server.
//
// Key arrives via:
//   GET  ?key=xxx        — initial URL visit
//   GET  ?key=xxx        — form action URL on every POST (most reliable)
//   POST admin_key field — hidden input backup
$key_supplied  = trim($_GET['key'] ?? $_POST['admin_key'] ?? '');
$admin_key     = defined('ADMIN_LOGIN_KEY') ? trim(ADMIN_LOGIN_KEY) : '';
$key_required  = true; // Admin login always requires the key; used in form action URLs below

// Block if: key is not configured, key not supplied, or key mismatch
if ($admin_key === '' || $key_supplied === '' || !hash_equals($admin_key, $key_supplied)) {
    http_response_code(404); // 404 not 403 — don't reveal that the page exists
    die('<!DOCTYPE html><html><head><title>Not Found</title><link rel="stylesheet" href="../assets/css/global.css"></head>
    <body class="admin-404-shell">
        <h1>404</h1><p>Page not found.</p>
        <a href="../login">Back to Login</a>
    </body></html>');
}

// Already logged in
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') { header('Location: dashboard'); exit; }
    // Non-admin session — destroy and continue
    session_unset(); session_destroy();
    session_start();
}

$error        = '';
$success      = '';
$error_type   = '';
$seconds_left = 0;
$passkey_status = passkey_compatibility_status();

if (isset($_SESSION['flash_success'])) { $success = $_SESSION['flash_success']; unset($_SESSION['flash_success']); }
if (isset($_SESSION['flash_error']))   { $error = $_SESSION['flash_error']; $error_type = $_SESSION['flash_error_type'] ?? 'info'; unset($_SESSION['flash_error'], $_SESSION['flash_error_type']); }

if (!$_POST && isset($_GET['session'])) {
    if ($_GET['session'] === 'timeout') { $_SESSION['flash_error'] = 'Your session timed out. Please sign in again.'; $_SESSION['flash_error_type'] = 'info'; }
    if ($_GET['session'] === 'expired') { $_SESSION['flash_error'] = 'Your session has expired. Please sign in again.'; $_SESSION['flash_error_type'] = 'info'; }
    $k = '?key=' . urlencode($key_supplied);
    header('Location: login' . $k); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';
    $ip       = $_SERVER['REMOTE_ADDR'];

    if (!$email || !$password) {
        $error = 'Please fill in both email and password.'; $error_type = 'validation';
    } else {
        $ip_check = is_ip_blocked($ip);
        if ($ip_check['blocked']) {
            $error = $ip_check['message']; $error_type = 'rate_limit'; $seconds_left = $ip_check['seconds_left'] ?? 0;
        } else {
            try {
                $stmt = $pdo->prepare("SELECT user_id, full_name, email, password, role, is_active, terms_version, totp_enabled, totp_secret FROM users WHERE email = ? AND role = 'admin' LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
            } catch (PDOException $colErr) {
                $stmt = $pdo->prepare("SELECT user_id, full_name, email, password, role, is_active, terms_version, totp_enabled FROM users WHERE email = ? AND role = 'admin' LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            $lock = $user ? is_account_locked($email) : ['locked'=>false,'seconds_left'=>0,'message'=>''];

            if ($lock['locked']) {
                $error = $lock['message']; $error_type = 'account_locked'; $seconds_left = $lock['seconds_left'] ?? 0;
            } elseif (!$user || !verify_password($password, $user['password'])) {
                if ($user) record_failed_attempt($email, $ip);
                // Generic message — never confirm if email exists or is admin
                $error = 'Invalid credentials.'; $error_type = 'invalid_credentials';
            } elseif (!$user['is_active']) {
                $error = 'This admin account has been deactivated. Contact your system administrator.'; $error_type = 'deactivated';
            } else {
                record_successful_login($user['email'], $ip);

                // ── 2FA check ─────────────────────────────────────────
                // Admins must pass TOTP before the full session is written.
                if (!empty($user['totp_enabled']) && !empty($user['totp_secret'])) {
                    $_SESSION['2fa_pending_user_id']   = (int)$user['user_id'];
                    $_SESSION['2fa_pending_email']     = (string)$user['email'];
                    $_SESSION['2fa_pending_full_name'] = (string)$user['full_name'];
                    $_SESSION['2fa_pending_role']      = 'admin';
                    $_SESSION['2fa_pending_redirect']  = 'admin/dashboard';
                    // Pass the admin key so verify-2fa can redirect back correctly
                    $_SESSION['2fa_pending_admin_key'] = $key_supplied;
                    session_write_close();
                    header('Location: ../verify-2fa');
                    exit;
                }

                $_SESSION['user_id']        = (int)$user['user_id'];
                $_SESSION['full_name']      = (string)$user['full_name'];
                $_SESSION['email']          = (string)$user['email'];
                $_SESSION['role']           = 'admin';
                $_SESSION['last_activity']  = time();
                $_SESSION['created_at']     = time();
                $_SESSION['terms_version']  = $user['terms_version'] ?? null;
                session_regenerate_id(false);
                session_write_close();
                header('Location: dashboard');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin Portal | ERMS</title>
  <meta name="description" content="ERMS Administrator Login — Restricted Access.">
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
  <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png">
  <link rel="stylesheet" href="../assets/css/global.css">
</head>
<body class="auth-layout mode-admin">
<button id="themeToggle" class="theme-toggle fixed" type="button" aria-label="Toggle theme"></button>

<div class="auth-wrap">

  <!-- Brand Panel -->
  <aside class="auth-brand mode-admin">
    <div class="brand-top">
      <div class="brand-crest">CTU</div>
      <h2 class="brand-title">Administrator<br><em>Access Portal</em></h2>
      <p class="brand-desc">Restricted access — authorized administrators only. All login attempts are logged and monitored.</p>
      <ul class="admin-perks">
        <li>Manage all campus events</li>
        <li>Manage users &amp; organizers</li>
        <li>Approve &amp; track registrations</li>
        <li>View reports &amp; audit logs</li>
        <li>Generate organizer invites</li>
        <li>Full system configuration</li>
      </ul>
      <div class="admin-warning">
        <strong>Restricted Access</strong>
        This portal is for authorized administrators only. Unauthorized access attempts are logged.
      </div>
    </div>
    <div class="brand-quote">
      <p>&ldquo;With great power comes great responsibility.&rdquo;</p><cite>— Stan Lee</cite>
    </div>
  </aside>

  <!-- Form Panel -->
  <div class="auth-form-panel">
    <div class="auth-form-box">

      <a href="../login" class="back-link">
        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        Back to main login
      </a>

      <div class="form-heading">
        <h1>Admin Sign In <span class="admin-badge">Admin</span></h1>
        <p>Administrator access only. Unauthorized use is prohibited.</p>
      </div>

      <div class="admin-notice visible">
        <span class="admin-notice-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 2l7 4v6c0 4.5-2.8 8.7-7 10-4.2-1.3-7-5.5-7-10V6l7-4z"/>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.5 12.2l1.9 1.9 3.8-3.8"/>
          </svg>
        </span>
        <div><strong>Administrator Portal</strong> — For admin accounts only. This session is monitored.</div>
      </div>

      <!-- Alerts -->
      <?php if ($error_type==='rate_limit'||$error_type==='account_locked'): ?>
        <div class="alert-lock" data-erms-notice data-erms-notice-mode="inline" data-erms-notice-title="<?= $error_type==='rate_limit' ? 'Login rate limited' : 'Account locked' ?>" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-subtext="<?= $seconds_left>0 ? htmlspecialchars('Try again in ' . gmdate('i:s', $seconds_left), ENT_QUOTES, 'UTF-8') : 'Please try again later.' ?>" data-erms-notice-tone="primary">
          <div class="lock-icon-wrap" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 11V8a4 4 0 118 0v3m-9 0h10a2 2 0 012 2v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6a2 2 0 012-2z"/>
            </svg>
          </div>
          <div class="lock-body">
            <div class="lock-title"><?= $error_type==='rate_limit'?'Too Many Attempts':'Account Temporarily Locked' ?></div>
            <div class="lock-msg"><?= htmlspecialchars(strip_tags($error)) ?></div>
            <?php if ($seconds_left>0): ?><div class="lock-timer"><span class="timer-label">Try again in:</span><span class="timer-count" id="countdown" data-seconds="<?= (int)$seconds_left ?>"><?= gmdate('i:s',$seconds_left) ?></span></div><div class="lock-progress"><div class="lock-progress-bar" id="lockBar"></div></div><?php endif; ?>
          </div>
        </div>
      <?php elseif ($error_type === 'deactivated'): ?>
        <div class="alert alert-error" data-erms-notice data-erms-notice-mode="inline" data-erms-notice-title="Admin account deactivated" data-erms-notice-message="This admin account has been deactivated. Contact your system administrator at admin@ctu.edu.ph." data-erms-notice-subtext="Use the email link on the page to request access." data-erms-notice-tone="primary">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
          <div>This admin account has been deactivated. Contact your system administrator at <a href="https://mail.google.com/mail/?view=cm&to=admin@ctu.edu.ph&su=Admin%20Account%20Deactivated" target="_blank" rel="noopener" class="alert-deactivated-link">admin@ctu.edu.ph</a>.</div>
        </div>
      <?php elseif ($error): ?>
        <div class="alert alert-error" data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Sign-in failed" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
          <div><?= htmlspecialchars($error) ?></div>
        </div>
      <?php endif; ?>
      <?php if ($success): ?><div class="alert alert-success" data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Admin signed in" data-erms-notice-message="<?= htmlspecialchars(strip_tags($success), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary"><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg><div><?= htmlspecialchars($success) ?></div></div><?php endif; ?>

      <!-- Form -->
      <form method="POST" action="login<?= $key_required ? '?key=' . urlencode($key_supplied) : '' ?>" id="adminLoginForm" data-csrf-name="<?= htmlspecialchars(CSRF_TOKEN_NAME, ENT_QUOTES, 'UTF-8') ?>" novalidate>
        <?= csrf_token_field() ?>
        <!-- Backup: key also in hidden input in case action URL is stripped -->
        <input type="hidden" name="admin_key" value="<?= htmlspecialchars($key_supplied, ENT_QUOTES) ?>">

        <div class="form-group">
          <label class="form-label" for="email">Admin Email</label>
          <div class="input-wrap">
            <input type="email" name="email" id="email" class="form-control"
              placeholder="admin@ctu.edu.ph"
              value="<?= htmlspecialchars($_POST['email']??'') ?>"
              required autocomplete="username">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <div class="input-wrap has-toggle">
            <input type="password" name="password" id="password" class="form-control"
              placeholder="••••••••" required autocomplete="current-password">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            <button type="button" class="pw-toggle" id="pwToggle" aria-label="Show password"><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg></button>
          </div>
        </div>

        <button type="submit" class="btn-submit admin-btn" id="submitBtn"
          <?= in_array($error_type,['rate_limit','account_locked'])&&$seconds_left>0?'disabled':'' ?>>
          Sign In as Administrator
        </button>
      </form>
      <?php if ($passkey_status['feature_enabled'] && $passkey_status['environment_ready']): ?>
        <button type="button" class="btn btn-ghost btn-block-form" id="passkeyBtn" data-context="admin" data-passkey-endpoint="../passkey_api">
          Use a Passkey
        </button>
        <div class="input-hint" id="passkeyHint">Use a registered admin passkey to sign in.</div>
      <?php endif; ?>

      <div class="divider">or</div>
      <div class="form-footer">
        <a href="../forgot-password">Forgot password?</a>
        &nbsp;·&nbsp;
        <a href="admin-register<?= $key_required ? '?key='.urlencode($key_supplied) : '' ?>">Register admin account</a>
      </div>

    </div>
  </div>
</div>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="../assets/js/passkey.js" <?= csp_nonce_attr() ?>></script>
<script src="../assets/js/admin-login.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>
