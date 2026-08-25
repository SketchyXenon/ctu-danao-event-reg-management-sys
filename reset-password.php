<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/security_headers.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/password_helper.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'];
    if ($role === 'admin')         header('Location: admin/dashboard');
    elseif ($role === 'organizer') header('Location: organizer/dashboard');
    else                           header('Location: dashboard');
    exit;
}

$token   = trim($_GET['token'] ?? '');
$valid   = false;
$email   = '';
$success = false;
$error   = '';

try {
    if ($token) {
        $stmt = $pdo->prepare(
            "SELECT * FROM password_resets WHERE token = ? AND expires_at > NOW() AND used = 0 LIMIT 1"
        );
        $stmt->execute([$token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $valid = true;
            $email = $row['email'];
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid) {
        csrf_verify();
        $password = $_POST['password']         ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';

        if (!validate_password_strength($password)) {
            $error = 'Password must be at least 8 characters and include an uppercase letter, lowercase letter, number, and special character.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $hashed = hash_password($password);
            $pdo->prepare("UPDATE users SET password = ?, failed_attempts = 0 WHERE email = ?")
                ->execute([$hashed, $email]);
            $pdo->prepare("UPDATE password_resets SET used = 1 WHERE token = ?")
                ->execute([$token]);
            session_regenerate_id(true);
            $_SESSION['flash_success'] = 'Password updated successfully. You can now sign in with your new password.';
            header('Location: login');
            exit;
        }
    }
} catch (PDOException $e) {
    error_log('reset-password.php: ' . $e->getMessage());
    $error = 'A database error occurred. Please try again.';
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reset Password - ERMS | CTU Danao</title>
  <meta name="description" content="Set a new password for your CTU Danao ERMS account.">

  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="assets/img/favicon-16x16.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">

  <!-- Font preconnect (reduces render-blocking DNS lookup) -->
  <link rel="stylesheet" href="assets/css/global.css">
  <style>
    /* ── Reset-password page extras ── */
    .rp-rules {
      display: flex; flex-direction: column; gap: 10px; margin-top: 24px;
    }
    .rp-rule {
      display: flex; align-items: center; gap: 10px;
      font-size: 0.8rem; color: var(--text-2);
    }
    .rp-rule-dot {
      width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0;
      background: rgba(249,168,37,0.3); border: 1px solid rgba(249,168,37,0.4);
    }


    .rp-state {
      text-align: center; padding: 36px 24px;
      animation: fadeUp 0.4s ease both;
    }
    .rp-state-icon {
      width: 60px; height: 60px; border-radius: 50%;
      margin: 0 auto 20px;
      display: flex; align-items: center; justify-content: center;
    }
    .rp-state-icon--warn {
      background: rgba(196,92,92,0.1); border: 1px solid rgba(196,92,92,0.3);
    }
    .rp-state-icon--ok {
      background: rgba(27,94,32,0.12); border: 1px solid rgba(249,168,37,0.3);
    }
    .rp-state-title {
      font-family: var(--ff-d); font-size: 1.25rem; font-weight: 600;
      color: var(--text); margin-bottom: 10px;
    }
    .rp-state-desc {
      font-size: 0.87rem; color: var(--text-2);
      line-height: 1.65; max-width: 300px; margin: 0 auto 28px;
    }
  </style>
</head>
<body class="auth-layout">

<button class="theme-toggle" id="themeToggle" aria-label="Toggle theme"></button>

<div class="auth-wrap">

  <!-- ── Brand Panel ──────────────────────────────────── -->
  <aside class="auth-brand">
    <div class="brand-top">
      <div class="brand-crest">CTU</div>
      <h2 class="brand-title">Set a new<br><em>Password</em></h2>
      <p class="brand-desc">Choose a strong password to protect your ERMS account.</p>

      <div class="rp-rules">
        <div class="rp-rule"><div class="rp-rule-dot"></div> At least 8 characters</div>
        <div class="rp-rule"><div class="rp-rule-dot"></div> One uppercase letter (A–Z)</div>
        <div class="rp-rule"><div class="rp-rule-dot"></div> One lowercase letter (a–z)</div>
        <div class="rp-rule"><div class="rp-rule-dot"></div> One number (0–9)</div>
        <div class="rp-rule"><div class="rp-rule-dot"></div> One special character (!@#$%…)</div>
      </div>
    </div>

    <div class="brand-quote">
      <p>"Every new beginning comes from some other beginning's end."</p>
      <cite>- Seneca</cite>
    </div>
  </aside>

  <!-- ── Form Panel ───────────────────────────────────── -->
  <div class="auth-form-panel">
    <div class="auth-form-box">

      <?php if (!$token || !$valid): ?>

        <!-- ── Invalid / Expired state ── -->
        <div class="rp-state">
          <div class="rp-state-icon rp-state-icon--warn">
            <svg width="28" height="28" fill="none" stroke="#c45c5c" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
          </div>
          <div class="rp-state-title"><?= !$token ? 'Invalid Link' : 'Link Expired' ?></div>
          <div class="rp-state-desc">
            <?= !$token
              ? 'This reset link is missing or malformed.'
              : 'This reset link has expired or has already been used. Reset links are valid for 1 hour.' ?>
          </div>
          <a href="forgot-password" class="btn-submit student-btn btn-submit--block-link">
            Request a New Link
          </a>
        </div>

      <?php else: ?>

        <!-- ── Active form state ── -->
        <a href="login" class="back-link">
          <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
          </svg>
          Back to Sign In
        </a>

        <div class="form-heading">
          <h1>Reset Password</h1>
          <p>Setting a new password for <strong><?= htmlspecialchars($email) ?></strong></p>
        </div>

        <?php if ($error): ?>
          <div class="alert alert-error" data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Reset failed" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
            <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
            <div><?= htmlspecialchars($error) ?></div>
          </div>
        <?php endif; ?>

        <form method="POST" action="reset-password?token=<?= urlencode($token) ?>"
              id="resetForm" novalidate>
          <?= csrf_token_field() ?>

          <div class="form-group">
            <label class="form-label" for="password">New Password</label>
            <div class="input-wrap has-toggle">
              <input type="password" name="password" id="password" class="form-control"
                placeholder="Min. 8 characters" required autofocus autocomplete="new-password">
              <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
              </svg>
              <button type="button" class="pw-toggle" id="pwToggle1" aria-label="Show password">
                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                </svg>
              </button>
            </div>
            <div class="pw-strength"><div class="pw-strength-bar" id="strengthBar"></div></div>
            <div class="input-hint" id="strengthLabel">Enter a password</div>
          </div>

          <div class="form-group">
            <label class="form-label" for="confirm_password">Confirm New Password</label>
            <div class="input-wrap">
              <input type="password" name="confirm_password" id="confirm_password" class="form-control"
                placeholder="Re-enter your new password" required autocomplete="new-password">
              <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
              </svg>
            </div>
            <div class="input-hint" id="confirmHint"></div>
          </div>

          <button type="submit" class="btn-submit student-btn" id="submitBtn">
            Update Password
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
<script <?= csp_nonce_attr() ?>>
document.getElementById('resetForm')?.addEventListener('submit', function () {
  var btn = document.getElementById('submitBtn');
  if (btn) { btn.disabled = true; btn.textContent = 'Updating…'; }
});
</script>
</body>
</html>
