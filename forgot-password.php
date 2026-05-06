\<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/security_headers.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/turnstile.php';
require_once __DIR__ . '/backend/login_limiter.php';
require_once __DIR__ . '/backend/email_helper.php';

if (session_status() === PHP_SESSION_NONE) session_start();

if (isset($_SESSION['user_id'])) {
  $role = $_SESSION['role'];
  if ($role === 'admin')         header('Location: admin/dashboard');
  elseif ($role === 'organizer') header('Location: organizer/dashboard');
  else                           header('Location: dashboard');
  exit;
}

define('FP_EMAIL_MAX',    3);
define('FP_EMAIL_WINDOW', 3600);
define('FP_IP_MAX',       10);
define('FP_IP_WINDOW',    3600);

$success = false;
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_verify();

  $ts = turnstile_verify();
  if (!$ts['ok']) {
    $error = $ts['error'];
  }

  if (!$error) {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $ip    = get_client_ip();

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $error = 'Please enter a valid email address.';

    } elseif (_fp_is_ip_limited($pdo, $ip)) {
      $error = 'Too many requests from your network. Please wait an hour before trying again.';

    } elseif (_fp_is_email_limited($pdo, $email)) {
      $error = 'A reset link was recently sent to that address. Please check your inbox or wait an hour before requesting again.';

    } else {
      _fp_log_ip_attempt($pdo, $ip);

      $success = true;

      $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ? AND is_active = 1 LIMIT 1");
      $stmt->execute([$email]);
      $user = $stmt->fetch();

      if ($user) {
        $pdo->prepare("UPDATE password_resets SET used = 1 WHERE email = ? AND used = 0")
            ->execute([$email]);

        $token   = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

        $pdo->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)")
            ->execute([$email, $token, $expires]);

        $resetBase = _fp_app_base_url();
        if ($resetBase === '') {
          error_log('ERMS forgot-password: APP_BASE_URL is not configured; reset email not sent');
        } else {
          $resetLink = $resetBase . '/reset-password?token=' . urlencode($token);
          _erms_send_reset_email($email, $resetLink);
        }
      } else {
        error_log("ERMS forgot-password: reset requested for unknown email [{$email}] from IP [{$ip}]");
      }
    }
  }
}

function _fp_is_ip_limited(PDO $pdo, string $ip): bool {
  try {
    $window = date('Y-m-d H:i:s', time() - FP_IP_WINDOW);
    $stmt   = $pdo->prepare(
      "SELECT COUNT(*) FROM fp_attempts WHERE ip_address = ? AND attempted_at >= ?"
    );
    $stmt->execute([$ip, $window]);
    return (int)$stmt->fetchColumn() >= FP_IP_MAX;
  } catch (\Throwable $e) {
    error_log('_fp_is_ip_limited: ' . $e->getMessage());
    return false;
  }
}

function _fp_is_email_limited(PDO $pdo, string $email): bool {
  try {
    $window = date('Y-m-d H:i:s', time() - FP_EMAIL_WINDOW);
    $stmt   = $pdo->prepare(
      "SELECT COUNT(*) FROM password_resets WHERE email = ? AND created_at >= ?"
    );
    $stmt->execute([$email, $window]);
    return (int)$stmt->fetchColumn() >= FP_EMAIL_MAX;
  } catch (\Throwable $e) {
    error_log('_fp_is_email_limited: ' . $e->getMessage());
    return false;
  }
}

function _fp_log_ip_attempt(PDO $pdo, string $ip): void {
  try {
    $pdo->prepare("INSERT INTO fp_attempts (ip_address) VALUES (?)")
        ->execute([$ip]);
  } catch (\Throwable $e) {
    error_log('_fp_log_ip_attempt: ' . $e->getMessage());
  }
}

function _fp_app_base_url(): string {
  if (!defined('APP_BASE_URL')) {
    return '';
  }

  $base = trim((string)APP_BASE_URL);
  if ($base === '') {
    return '';
  }

  return rtrim($base, '/');
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Forgot Password - ERMS | CTU Danao</title>
  <meta name="description" content="Reset your CTU Danao ERMS account password.">

  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="assets/img/favicon-16x16.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">

  <!-- Font preconnect (reduces render-blocking DNS lookup) -->
  <link rel="stylesheet" href="assets/css/global.css">
  <style>
    /* ── Forgot-password page extras ── */
    .fp-steps {
      display: flex; flex-direction: column; gap: 18px; margin-top: 28px;
    }
    .fp-step {
      display: flex; align-items: flex-start; gap: 14px;
    }
    .fp-step-num {
      width: 28px; height: 28px; border-radius: 50%; flex-shrink: 0;
      background: rgba(249,168,37,0.08); border: 1px solid rgba(249,168,37,0.25);
      display: flex; align-items: center; justify-content: center;
      font-family: var(--ff-m); font-size: 0.72rem; font-weight: 600;
      color: var(--ctu-gold);
    }
    .fp-step-body { padding-top: 4px; }
    .fp-step-title { font-size: 0.83rem; font-weight: 600; color: #E8F5E9; margin-bottom: 2px; }
    .fp-step-desc  { font-size: 0.75rem; color: rgba(165,214,167,0.55); line-height: 1.5; }

    [data-theme="light"] .fp-step-title { color: #fff; }
    [data-theme="light"] .fp-step-desc  { color: rgba(255,255,255,0.6); }

    /* Success card */
    .fp-success {
      text-align: center; padding: 32px 24px;
      background: rgba(27,94,32,0.08); border: 1px solid rgba(27,94,32,0.25);
      border-radius: 12px; margin-bottom: 24px;
      animation: fadeUp 0.4s ease both;
    }
    .fp-success-icon {
      width: 56px; height: 56px; border-radius: 50%; margin: 0 auto 16px;
      background: rgba(27,94,32,0.15); border: 1px solid rgba(249,168,37,0.3);
      display: flex; align-items: center; justify-content: center;
    }
    .fp-success-title {
      font-family: var(--ff-d); font-size: 1.15rem; font-weight: 600;
      color: var(--text); margin-bottom: 10px;
    }
    .fp-success-desc {
      font-size: 0.85rem; color: var(--text-2); line-height: 1.65; max-width: 320px; margin: 0 auto;
    }
    .fp-success-note {
      display: inline-flex; align-items: center; gap: 6px;
      margin-top: 16px; font-size: 0.75rem; color: var(--text-3);
      background: var(--bg-hover); border-radius: 6px; padding: 6px 12px;
    }

    /* Expiry badge on form */
    .fp-expiry {
      display: flex; align-items: center; gap: 8px;
      padding: 9px 13px; border-radius: 8px; margin-bottom: 20px;
      background: rgba(249,168,37,0.06); border: 1px solid rgba(249,168,37,0.18);
      font-size: 0.78rem; color: rgba(249,168,37,0.75);
    }
    .fp-expiry svg { flex-shrink: 0; opacity: 0.8; }
  </style>
</head>

<body class="auth-layout">

  <button class="theme-toggle" id="themeToggle" aria-label="Toggle theme">
    
  </button>

  <div class="auth-wrap">

    <!-- ── Brand Panel ──────────────────────────────────── -->
    <aside class="auth-brand">
      <div class="brand-top">
        <div class="brand-crest">CTU</div>
        <h2 class="brand-title">Reset your<br><em>Password</em></h2>
        <p class="brand-desc">Forgot your password? No worries - we'll email you a secure reset link in seconds.</p>

        <div class="fp-steps">
          <div class="fp-step">
            <div class="fp-step-num">1</div>
            <div class="fp-step-body">
              <div class="fp-step-title">Enter your email</div>
              <div class="fp-step-desc">Use the address linked to your ERMS account.</div>
            </div>
          </div>
          <div class="fp-step">
            <div class="fp-step-num">2</div>
            <div class="fp-step-body">
              <div class="fp-step-title">Check your inbox</div>
              <div class="fp-step-desc">A secure reset link will arrive within a minute.</div>
            </div>
          </div>
          <div class="fp-step">
            <div class="fp-step-num">3</div>
            <div class="fp-step-body">
              <div class="fp-step-title">Set a new password</div>
              <div class="fp-step-desc">The link expires in 1 hour — act quickly.</div>
            </div>
          </div>
        </div>
      </div>

      <div class="brand-quote">
        <p>"Security is not a product, but a process."</p>
        <cite>— Bruce Schneier</cite>
      </div>
    </aside>

    <!-- ── Form Panel ───────────────────────────────────── -->
    <div class="auth-form-panel">
      <div class="auth-form-box">

        <a href="login" class="back-link">
          <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
          </svg>
          Back to Sign In
        </a>

        <div class="form-heading">
          <h1>Forgot Password</h1>
          <p>We'll send a reset link to your registered email.</p>
        </div>

        <?php if ($error): ?>
          <div class="alert alert-error" data-erms-notice data-erms-notice-title="Reset Error" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
            <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
            <div><?= htmlspecialchars($error) ?></div>
          </div>
        <?php endif; ?>

        <?php if ($success): ?>

          <!-- ── Success state ── -->
          <div class="fp-success" data-erms-notice data-erms-notice-title="Reset Link Sent" data-erms-notice-message="If that email is registered, a password reset link is on its way." data-erms-notice-subtext="It expires in 1 hour. Check your spam or junk folder if needed." data-erms-notice-tone="primary">
            <div class="fp-success-icon">
              <svg width="26" height="26" fill="none" stroke="#F9A825" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
              </svg>
            </div>
            <div class="fp-success-title">Check your inbox</div>
            <div class="fp-success-desc">
              If <strong><?= htmlspecialchars($_POST['email'] ?? 'that address') ?></strong> is registered,
              a password reset link is on its way. It expires in <strong>1 hour</strong>.
            </div>
            <div class="fp-success-note">
              <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
              </svg>
              Don't see it? Check your spam or junk folder.
            </div>
          </div>
          <a href="login" class="btn-submit student-btn btn-block">
            Back to Sign In
          </a>

        <?php else: ?>

          <!-- ── Form state ── -->
          <div class="fp-expiry">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            Reset links expire after <strong>&nbsp;1 hour</strong>.
          </div>

          <form method="POST" action="forgot-password" id="forgotForm" novalidate>
            <?= csrf_token_field() ?>
      <?= turnstile_widget() ?>

            <div class="form-group">
              <label class="form-label" for="email">Email Address</label>
              <div class="input-wrap">
                <input type="email" name="email" id="email" class="form-control"
                  placeholder="you@gmail.com"
                  value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                  required autofocus autocomplete="email">
                <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207" />
                </svg>
              </div>
            </div>

            <button type="submit" class="btn-submit student-btn" id="submitBtn">
              Send Reset Link
            </button>
          </form>

          <div class="form-footer">
            Remembered it? <a href="login">Sign in instead</a>
          </div>

        <?php endif; ?>

      </div>
    </div>
  </div>

  <script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
  
<script src="assets/js/forgot-password.js" <?= csp_nonce_attr() ?>></script>
</body>

</html>


