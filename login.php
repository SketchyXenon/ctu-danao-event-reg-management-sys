<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/turnstile.php';
require_once __DIR__ . '/backend/login_limiter.php';
require_once __DIR__ . '/backend/password_helper.php';
require_once __DIR__ . '/backend/passkey_compat.php';
require_once __DIR__ . '/backend/email_verification_helper.php';

if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'];
    if ($role === 'admin')         header('Location: admin/dashboard');
    elseif ($role === 'organizer') header('Location: organizer/dashboard');
    else                           header('Location: dashboard');
    exit;
}

$error = $success = $error_type = '';
$seconds_left = $attempts_left = 0;
$passkey_status = passkey_compatibility_status();
$passkey_ready = passkey_available($pdo);

if (isset($_SESSION['flash_success'])) { $success = $_SESSION['flash_success']; unset($_SESSION['flash_success']); }
if (isset($_SESSION['flash_error']))   { $error = $_SESSION['flash_error']; $error_type = $_SESSION['flash_error_type'] ?? 'info'; unset($_SESSION['flash_error'], $_SESSION['flash_error_type']); }

if (!$_POST && (isset($_GET['session']) || isset($_GET['logout']) || isset($_GET['error']))) {
    if (isset($_GET['session'])) {
        if ($_GET['session'] === 'timeout') { $_SESSION['flash_error'] = 'Your session timed out. Please sign in again.'; $_SESSION['flash_error_type'] = 'info'; }
        if ($_GET['session'] === 'expired') { $_SESSION['flash_error'] = 'Your session has expired. Please sign in again.'; $_SESSION['flash_error_type'] = 'info'; }
    }
    if (isset($_GET['error']) && $_GET['error'] === 'deactivated') {
        $_SESSION['flash_error'] = 'Your account has been deactivated. Please contact Administrator for assistance.';
        $_SESSION['flash_error_type'] = 'deactivated';
    }
    if (isset($_GET['logout'])) $_SESSION['flash_success'] = 'You have been signed out successfully.';
    $mode = $_GET['mode'] ?? 'student';
    header('Location: /login' . ($mode !== 'student' ? '?mode=' . urlencode($mode) : ''));
    exit;
}

$login_mode = $_POST['login_mode'] ?? $_GET['mode'] ?? 'student';
if (!in_array($login_mode, ['student','organizer'])) $login_mode = 'student';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $ts = turnstile_verify();
    if (!$ts['ok']) { $error = $ts['error']; $error_type = 'bot'; }
    if (!$error) {
    $email      = trim($_POST['email'] ?? '');
    $password   = $_POST['password'] ?? '';
    $login_mode = $_POST['login_mode'] ?? 'student';
    if (!in_array($login_mode, ['student','organizer'])) $login_mode = 'student';
    $ip = $_SERVER['REMOTE_ADDR'];

    if (!$email || !$password) {
        $error = 'Please fill in both email and password.'; $error_type = 'validation';
    } else {
        $ip_check = is_ip_blocked($ip);
        if ($ip_check['blocked']) {
            $error = $ip_check['message']; $error_type = 'rate_limit'; $seconds_left = $ip_check['seconds_left'] ?? 0;
        } else {
            $email_verification_supported = _erms_email_verification_is_supported($pdo);
            try {
                if ($email_verification_supported) {
                    $stmt = $pdo->prepare("SELECT user_id, full_name, email, password, role, is_active, email_verified_at, failed_attempts, locked_until, terms_version, totp_enabled, totp_secret FROM users WHERE email = ? LIMIT 1");
                    $stmt->execute([$email]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);
                } else {
                    $stmt = $pdo->prepare("SELECT user_id, full_name, email, password, role, is_active, failed_attempts, locked_until, terms_version, totp_enabled, totp_secret FROM users WHERE email = ? LIMIT 1");
                    $stmt->execute([$email]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($user) {
                        $user['email_verified_at'] = date('Y-m-d H:i:s');
                    }
                }
            } catch (PDOException $colErr) {
                $stmt = $pdo->prepare("SELECT user_id, full_name, email, password, role, is_active, failed_attempts, locked_until, terms_version, totp_enabled FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($user) {
                    $user['email_verified_at'] = date('Y-m-d H:i:s');
                }
                $email_verification_supported = false;
            }
            $lock = $user ? is_account_locked($email) : ['locked'=>false,'seconds_left'=>0,'message'=>''];

            if ($lock['locked']) {
                $error = $lock['message']; $error_type = 'account_locked'; $seconds_left = $lock['seconds_left'] ?? 0;
            } elseif (!$user || !verify_password($password, $user['password'])) {
                if (!$user) {
                    $error = 'Invalid email or password.'; $error_type = 'invalid_credentials';
                } else {
                    record_failed_attempt($email, $ip);
                    $recheck = is_account_locked($email);
                    if ($recheck['locked']) {
                        $error = $recheck['message']; $error_type = 'account_locked'; $seconds_left = $recheck['seconds_left'] ?? 0;
                    } else {
                        $ua = $pdo->prepare("SELECT failed_attempts FROM users WHERE email = ? LIMIT 1");
                        $ua->execute([$email]);
                        $ua_row = $ua->fetch(); $done = $ua_row ? (int)$ua_row['failed_attempts'] : 1;
                        $attempts_left = max(0, 5 - $done);
                        $error = $attempts_left > 0
                            ? "Invalid email or password. {$attempts_left} attempt" . ($attempts_left===1?'':'s') . " remaining before your account is temporarily locked."
                            : 'Invalid email or password.';
                        $error_type = 'invalid_credentials';
                    }
                }
            } elseif (!$user['is_active']) {
                $error = 'Your account has been deactivated. Please contact Administrator for assistance.'; $error_type = 'deactivated';

            } elseif ($email_verification_supported && $user['role'] === 'student' && empty($user['email_verified_at'])) {
                $error = 'Please verify your email address before signing in. Check the inbox where we sent your verification link.'; $error_type = 'verification_required';

            } elseif ($user['role'] === 'admin') {
                // Admin accounts must always use the dedicated admin portal
                record_failed_attempt($email, $ip);
                $error = 'Administrator accounts must use the admin portal.';
                $error_type = 'access_denied';

            } elseif ($login_mode === 'student' && $user['role'] === 'organizer') {
                // Organizer on the wrong tab — tell them which tab to use
                // Do NOT record a failed attempt — this is a UX hint, not a security failure
                $error = 'Please use the Organizer tab to sign in.';
                $error_type = 'access_denied';

            } elseif ($login_mode === 'organizer' && $user['role'] === 'student') {
                // Student on the wrong tab — redirect them
                $error = 'This account is a student account. Please use the Student tab.';
                $error_type = 'access_denied';

            } else {
                // ── Successful login ──────────────────────────────────
                record_successful_login($user['email'], $ip);

                // Determine redirect BEFORE touching the session.
                // Use $user['role'] directly from the DB row — never
                // trust $_SESSION here because it may not be written yet.
                $role     = (string)$user['role'];
                $redirect = ($role === 'organizer') ? 'organizer/dashboard' : 'dashboard';

                // ── Device history + suspicious login detection ───────
                // Records this login (IP, browser, OS) and sends an alert
                // email if this IP has never been seen for this account before.
                // Wrapped in try/catch: if 007_security_upgrade.sql hasn't been
                // run yet and user_login_history doesn't exist, login still works.
                require_once __DIR__ . '/backend/device_history_helper.php';
                try {
                    $is_new_ip = device_history_record($pdo, (int)$user['user_id'], $user['email']);
                    if ($is_new_ip && defined('MAIL_METHOD') && MAIL_METHOD !== 'none') {
                        send_new_ip_alert($pdo, (int)$user['user_id'], $user['email'], $user['full_name']);
                    }
                } catch (PDOException $histErr) {
                    // Table not yet created — log and continue; login still succeeds
                    error_log('device_history_record skipped (table missing?): ' . $histErr->getMessage());
                }

                // ── 2FA check ─────────────────────────────────────────
                // If 2FA is enabled on this account, redirect to the
                // verification page BEFORE writing real session data.
                // Pending login data is stored in temporary session keys.
                if (!empty($user['totp_enabled']) && !empty($user['totp_secret'])) {
                    $_SESSION['2fa_pending_user_id']   = (int)$user['user_id'];
                    $_SESSION['2fa_pending_email']     = (string)$user['email'];
                    $_SESSION['2fa_pending_full_name'] = (string)$user['full_name'];
                    $_SESSION['2fa_pending_role']      = $role;
                    $_SESSION['2fa_pending_redirect']  = $redirect;
                    session_write_close();
                    header('Location: verify-2fa');
                    exit;
                }

                // Write all session data
                $_SESSION['user_id']        = (int)$user['user_id'];
                $_SESSION['full_name']      = (string)$user['full_name'];
                $_SESSION['email']          = (string)$user['email'];
                $_SESSION['role']           = $role;
                $_SESSION['last_activity']  = time();
                $_SESSION['created_at']     = time();
                $_SESSION['terms_version']  = $user['terms_version'] ?? null;

                // ── Bcrypt rehash on cost change ───────────────────────
                // If BCRYPT_COST was increased in password_helper.php,
                // transparently upgrade the stored hash on next login.
                if (needs_rehash($user['password'])) {
                    try {
                        $rh = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                        $rh->execute([hash_password($password), (int)$user['user_id']]);
                    } catch (PDOException $rhErr) {
                        error_log('login rehash failed: ' . $rhErr->getMessage());
                    }
                }

                // Regenerate session ID — false keeps old file briefly
                // to avoid race conditions on shared hosting
                session_regenerate_id(false);

                // Force PHP to write the session to disk NOW.
                // Without this, on shared/slow hosting the browser
                // follows the redirect before the session file is
                // written, causing the next page to see an empty session.
                session_write_close();

                header('Location: ' . $redirect);
                exit;
            }
        }
    }
    } // end turnstile check
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In | ERMS — CTU Danao</title>
  <meta name="description" content="Sign in to your CTU Danao ERMS account.">
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">
  <link rel="stylesheet" href="assets/css/global.css">
</head>
<body
  class="auth-layout mode-<?= htmlspecialchars($login_mode) ?>"
  data-login-mode="<?= htmlspecialchars($login_mode, ENT_QUOTES, 'UTF-8') ?>"
  data-login-error-type="<?= htmlspecialchars($error_type, ENT_QUOTES, 'UTF-8') ?>"
  data-login-error-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>"
  data-login-seconds-left="<?= (int)$seconds_left ?>"
  data-login-attempts-left="<?= (int)$attempts_left ?>"
>
<button class="theme-toggle" id="themeToggle" aria-label="Toggle theme"></button>
<div class="auth-wrap">
  <aside class="auth-brand mode-<?= htmlspecialchars($login_mode) ?>" id="brandPanel">
    <div class="brand-top">
      <div class="brand-crest">CTU</div>
      <h2 class="brand-title" id="brandTitle">
        <?php if ($login_mode==='organizer'): ?>Event <em>Organizer</em><br>Portal<?php else: ?>Welcome back to<br>CTU <em>ERMS</em><?php endif; ?>
      </h2>
      <p class="brand-desc" id="brandDesc">
        <?= $login_mode==='organizer' ? 'Manage your campus events, track registrations, and oversee event capacity.' : 'Your academic event hub. Sign in to discover and register for campus events.' ?>
      </p>
      <ul class="brand-perks brand-perks--student<?= $login_mode==='organizer'?' brand-perks-hidden':'' ?>" id="studentPerks">
        <li>Browse upcoming campus events</li>
        <li>Register in a few quick taps</li>
        <li>Stay updated on new opportunities</li>
        <li>Manage your event schedule in one place</li>
      </ul>
      <ul class="org-perks<?= $login_mode!=='organizer'?' org-perks-hidden':'' ?>" id="orgPerks">
        <li>Create and manage your events</li>
        <li>View registrations for your events</li>
        <li>Track event capacity in real time</li>
        <li>Export your event data</li>
      </ul>
    </div>
    <div class="brand-quote" id="brandQuote">
      <?php if ($login_mode==='organizer'): ?>
        <p>&ldquo;A great event doesn&rsquo;t happen by accident — it&rsquo;s organized with purpose.&rdquo;</p><cite>— CTU ERMS</cite>
      <?php else: ?>
        <p>&ldquo;Every campus event is a chance to learn, connect, and grow.&rdquo;</p><cite>— CTU ERMS</cite>
      <?php endif; ?>
    </div>
  </aside>

  <div class="auth-form-panel">
    <div class="auth-form-box">
      <a href="index" class="back-link">
        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        Back to homepage
      </a>

      <div class="mode-toggle">
        <button type="button" class="mode-tab <?= $login_mode==='student'?'active-student':'' ?>" id="tabStudent" data-mode="student">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
          Student
        </button>
        <button type="button" class="mode-tab <?= $login_mode==='organizer'?'active-organizer':'' ?>" id="tabOrganizer" data-mode="organizer">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
          Organizer
        </button>
      </div>

      <!-- Mobile organizer mode indicator (only visible <=1024px when brand panel is hidden) -->
      <div class="mobile-org-banner" id="mobileOrgBanner" style="display:none;">
        <span>Organizer Portal</span>
        <span>Invite-only access</span>
      </div>

      <div class="form-heading">
        <h1 id="formTitle"><?= $login_mode==='organizer'?'Organizer Sign In':'Sign In' ?></h1>
        <p id="formSub">
          <?php if ($login_mode==='student'): ?>Don&rsquo;t have an account? <a href="register">Create one free</a>
          <?php else: ?>Organizer access only. <a href="https://portfolio-virid-omega-15.vercel.app">Contact admin</a> for access.<?php endif; ?>
        </p>
      </div>

      <?php if ($error_type==='rate_limit'||$error_type==='account_locked'): ?>
        <div class="alert-lock" data-erms-notice data-erms-notice-title="<?= $error_type==='rate_limit' ? 'Login rate limited' : 'Account locked' ?>" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-subtext="<?= $seconds_left>0 ? htmlspecialchars('Try again in ' . gmdate('i:s', $seconds_left), ENT_QUOTES, 'UTF-8') : 'Please try again later.' ?>" data-erms-notice-tone="primary">
          <div class="lock-icon-wrap" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 11V8a4 4 0 118 0v3m-9 0h10a2 2 0 012 2v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6a2 2 0 012-2z"/>
            </svg>
          </div>
          <div class="lock-body">
            <div class="lock-title"><?= $error_type==='rate_limit'?'Too Many Attempts — IP Temporarily Blocked':'Account Temporarily Locked' ?></div>
            <div class="lock-msg"><?= htmlspecialchars(strip_tags($error)) ?></div>
            <?php if ($seconds_left>0): ?><div class="lock-timer"><span class="timer-label">Try again in:</span><span class="timer-count" id="countdown" data-seconds="<?= (int)$seconds_left ?>"><?= gmdate('i:s',$seconds_left) ?></span></div><div class="lock-progress"><div class="lock-progress-bar" id="lockBar"></div></div><?php endif; ?>
          </div>
        </div>
      <?php elseif ($error_type==='invalid_credentials'): ?>
        <div class="alert-attempts" data-erms-notice data-erms-notice-title="Invalid credentials" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
          <span class="att-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
          </span>
          <div class="att-body"><div class="att-msg"><?= htmlspecialchars($error) ?></div><?php if($attempts_left>0): ?><div class="att-pips"><?php $used=5-$attempts_left; for($i=0;$i<5;$i++): ?><div class="att-pip <?= $i<$used?'used':'left' ?>"></div><?php endfor; ?></div><?php endif; ?></div>
        </div>
      <?php elseif ($error_type === 'deactivated'): ?>
        <div class="alert-warning" data-erms-notice data-erms-notice-title="Account deactivated" data-erms-notice-message="Your account has been deactivated. Please contact Administrator for assistance." data-erms-notice-subtext="Use the email link on the page to request access." data-erms-notice-tone="primary"><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg><div>Your account has been deactivated by an administrator. Please contact <a href="https://portfolio-virid-omega-15.vercel.app" target="_blank" rel="noopener" class="alert-deactivated-link">Administrator</a> for assistance.</div></div>
      <?php elseif (in_array($error_type, ['access_denied','inactive'])): ?>
        <div class="alert-warning" data-erms-notice data-erms-notice-title="Access restricted" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary"><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg><div><?= htmlspecialchars($error) ?></div></div>
      <?php elseif ($error_type==='info'): ?>
        <div class="alert-info" data-erms-notice data-erms-notice-title="Information" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary"><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg><div><?= htmlspecialchars($error) ?></div></div>
      <?php elseif ($error): ?>
        <div class="alert alert-error" data-erms-notice data-erms-notice-title="Sign-in failed" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary"><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg><div><?= htmlspecialchars($error) ?></div></div>
      <?php endif; ?>
      <?php if ($success): ?><div class="alert alert-success" data-erms-notice data-erms-notice-title="Signed in" data-erms-notice-message="<?= htmlspecialchars(strip_tags($success), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary"><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg><div><?= htmlspecialchars($success) ?></div></div><?php endif; ?>

      <form method="POST" id="loginForm" novalidate>
        <?= csrf_token_field() ?>
        <?= turnstile_widget() ?>
        <input type="hidden" name="login_mode" id="loginModeInput" value="<?= htmlspecialchars($login_mode) ?>">
        <div class="form-group">
          <label class="form-label" for="email">Email Address</label>
          <div class="input-wrap">
            <input type="email" name="email" id="email" class="form-control" placeholder="<?= $login_mode==='organizer'?'organizer@gmail.com':'you@gmail.com' ?>" value="<?= htmlspecialchars($_POST['email']??'') ?>" required autocomplete="email">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/></svg>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <div class="input-wrap has-toggle">
            <input type="password" name="password" id="password" class="form-control" placeholder="••••••••" required autocomplete="current-password">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            <button type="button" class="pw-toggle" id="pwToggle" aria-label="Show password"><svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg></button>
          </div>
        </div>
      <button type="submit" class="btn-submit <?= $login_mode==='organizer'?'gold-btn':'student-btn' ?>" id="submitBtn" <?= in_array($error_type,['rate_limit','account_locked'])&&$seconds_left>0?'disabled':'' ?>>
          <?= $login_mode==='organizer'?'Sign In as Organizer':'Sign In' ?>
        </button>
      </form>
      <?php if ($passkey_ready): ?>
        <button type="button" class="btn btn-ghost btn-block-form" id="passkeyBtn" data-context="<?= htmlspecialchars($login_mode) ?>">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M14 10a4 4 0 1 0-1.04 2.7l1.99 1.99h1.51v1.5h1.5V18h1.5v1.5H21V21h-3.5l-1.5-1.5H14.5V18H13l-1.54-1.54A4 4 0 0 0 14 10Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
          <span>Use a Passkey</span>
        </button>
        <div class="input-hint" id="passkeyHint">
          Sign in with a saved passkey, Face ID, Touch ID, or device PIN.
        </div>
      <?php endif; ?>
      <div class="divider <?= $login_mode==='organizer'?'hidden':'' ?>" id="googleAuthDivider">or</div>
      <div class="social-auth social-auth--bottom <?= $login_mode==='organizer'?'hidden':'' ?>" id="googleAuthBlock">
        <a href="google-auth?flow=login" class="btn-google">
          <span class="btn-google__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" role="img" focusable="false" aria-hidden="true">
              <path fill="#4285F4" d="M21.35 11.1H12v2.9h5.36c-.23 1.39-1.01 2.57-2.17 3.36v2.79h3.51c2.05-1.89 3.23-4.67 3.23-8.02 0-.74-.07-1.46-.19-2.03z"/>
              <path fill="#34A853" d="M12 22c2.93 0 5.39-.97 7.19-2.64l-3.51-2.79c-.97.65-2.21 1.04-3.68 1.04-2.83 0-5.23-1.91-6.09-4.48H2.29v2.88A9.99 9.99 0 0 0 12 22z"/>
              <path fill="#FBBC05" d="M5.91 13.13A5.99 5.99 0 0 1 5.66 12c0-.39.04-.77.11-1.13V8H2.29A10 10 0 0 0 2 12c0 1.61.38 3.13 1.05 4.47l2.86-2.34z"/>
              <path fill="#EA4335" d="M12 5.88c1.59 0 3.02.55 4.15 1.62l3.12-3.12A9.99 9.99 0 0 0 12 2C8.1 2 4.71 4.24 2.95 7.53l3.62 2.82C6.77 7.8 9.08 5.88 12 5.88z"/>
            </svg>
          </span>
          <span>Continue with Google</span>
        </a>
        <div class="social-auth__note">
          Use your Google account to sign in or create your student profile automatically.
        </div>
      </div>
      <div class="form-footer <?= $login_mode==='organizer'?'hidden':'' ?>" id="formFooter">
        New to ERMS? <a href="register">Create your account</a> &nbsp;·&nbsp; <a href="forgot-password">Forgot password?</a>
      </div>
      <div class="form-footer <?= $login_mode!=='organizer'?'hidden':'' ?>" id="orgFooter">
        <a href="forgot-password">Forgot password?</a> &nbsp;·&nbsp; Need access? <a href="https://portfolio-virid-omega-15.vercel.app">Contact admin</a>
      </div>
    </div>
  </div>
</div>
<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="assets/js/passkey.js" <?= csp_nonce_attr() ?>></script>
<script src="assets/js/login.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>
