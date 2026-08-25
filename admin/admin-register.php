<?php
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/password_helper.php';

// ── Admin registration key gate ────────────────────────────
// ADMIN_REGISTER_KEY is set in config.php.
// If left empty, admin self-registration is fully disabled.
// If set, the user must supply it in the URL: ?key=YourKey
// ── Admin registration key gate ────────────────────────────
// ALWAYS requires a non-empty ADMIN_REGISTER_KEY.
// Empty key = registration fully disabled (returns 404).
// After creating your admin account, set key back to '' to lock it.
$reg_key_supplied = trim($_GET['key'] ?? $_POST['reg_key'] ?? '');
$reg_admin_key    = defined('ADMIN_REGISTER_KEY') ? trim(ADMIN_REGISTER_KEY) : '';
$reg_key_required = true; // Used in form action URL below

if ($reg_admin_key === '' || $reg_key_supplied === '' || !hash_equals($reg_admin_key, $reg_key_supplied)) {
    http_response_code(404);
    die('<!DOCTYPE html><html><head><title>Not Found</title><link rel="stylesheet" href="../assets/css/global.css"></head>
    <body class="admin-404-shell">
        <h1>404</h1><p>Page not found.</p>
        <a href="../login">Back to Login</a>
    </body></html>');
}

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard'); // admin-register is always admin-context
    exit;
}

$error   = '';
$success = '';
$form    = ['full_name' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $full_name = trim($_POST['full_name'] ?? '');
    $email     = strtolower(trim($_POST['email'] ?? ''));
    $password  = $_POST['password'] ?? '';
    $confirm   = $_POST['confirm_password'] ?? '';

    $form = compact('full_name', 'email');

    if (!$full_name || !$email || !$password || !$confirm) {
        $error = 'Please fill in all fields.';
    } elseif (strlen($full_name) < 2 || strlen($full_name) > 100) {
        $error = 'Full name must be between 2 and 100 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (!validate_password_strength($password)) {
        $error = 'Password must be at least 8 characters with uppercase, lowercase, number, and special character.';
    } else {
        $check = $pdo->prepare("SELECT 1 FROM users WHERE email = ? LIMIT 1");
        $check->execute([$email]);
        if ($check->fetch()) {
            $error = 'An account with that email already exists.';
        } else {
            $hashed = hash_password($password);
            // Admin accounts use a placeholder student_id
            $admin_sid = 'ADM' . strtoupper(substr(md5($email . time()), 0, 4));
            $stmt = $pdo->prepare(
                "INSERT INTO users (full_name, student_id, email, password, role, is_active)
                 VALUES (?, ?, ?, ?, 'admin', 1)"
            );
            $stmt->execute([$full_name, $admin_sid, $email, $hashed]);

            $_SESSION['flash_success'] = "Admin account created! Welcome, {$full_name}. You can now sign in.";
            header('Location: ../login?mode=admin');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin Registration - ERMS | CTU Danao</title>
  <meta name="description" content="Create an administrator account for the CTU Danao ERMS system.">

  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="../assets/img/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="../assets/img/favicon-16x16.png">
  <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png">
  <link rel="manifest" href="../assets/img/site.webmanifest">

  <!-- Font preconnect (reduces render-blocking DNS lookup) -->
  <link rel="stylesheet" href="../assets/css/global.css">
</head>
<body class="auth-layout mode-admin">

<button id="themeToggle" class="theme-toggle fixed" type="button" aria-label="Toggle theme"></button>

<div class="auth-wrap">

  <!-- ── Brand Panel ──────────────────────────────────── -->
  <aside class="auth-brand mode-admin">
    <div class="brand-top">
      <div class="brand-crest">CTU</div>
      <h2 class="brand-title">Create an<br><em>Admin Account</em></h2>
      <p class="brand-desc">Set up your administrator profile to gain full access to the ERMS control panel.</p>
      <ul class="admin-perks">
        <li><div class="perk-dot"></div> Create &amp; manage all events</li>
        <li><div class="perk-dot"></div> Full student account management</li>
        <li><div class="perk-dot"></div> Approve &amp; cancel registrations</li>
        <li><div class="perk-dot"></div> View analytics &amp; reports</li>
        <li><div class="perk-dot"></div> System-wide configuration</li>
      </ul>
      <div class="admin-warning">
        <strong>Restricted Access</strong>
        Admin accounts have full system control. Only create one if you are an authorized system administrator.
      </div>
    </div>
    <div class="brand-quote">
      <p>"The secret of getting ahead is getting started."</p>
      <cite>- Mark Twain</cite>
    </div>
  </aside>

  <!-- ── Form Panel ───────────────────────────────────── -->
  <div class="auth-form-panel">
    <div class="auth-form-box">

      <a href="../login?mode=admin" class="back-link">
        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        Back to Admin Login
      </a>

      <!-- Admin strip -->
      <div class="admin-strip">
        <span class="admin-strip-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 2l7 4v6c0 4.5-2.8 8.7-7 10-4.2-1.3-7-5.5-7-10V6l7-4z"/>
          </svg>
        </span>
        <div class="admin-strip-text">
          You are creating an <strong>Administrator Account</strong>. This grants full system access.
        </div>
      </div>

      <div class="form-heading">
        <h1>Admin Registration <span class="admin-badge">Admin</span></h1>
        <p>Already have an account? <a href="../login?mode=admin">Sign in</a></p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-error" data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Registration failed" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="danger">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="admin-register<?= $reg_key_required ? '?key=' . urlencode($reg_key_supplied) : '' ?>" id="regForm" novalidate>
        <?= csrf_token_field() ?>
        <input type="hidden" name="reg_key" value="<?= htmlspecialchars($reg_key_supplied, ENT_QUOTES, 'UTF-8') ?>">

        <div class="form-group">
          <label class="form-label" for="full_name">Full Name</label>
          <div class="input-wrap">
            <input type="text" name="full_name" id="full_name" class="form-control"
              placeholder="e.g. Juan dela Cruz"
              value="<?= htmlspecialchars($form['full_name']) ?>" required autocomplete="name">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="email">Email Address</label>
          <div class="input-wrap">
            <input type="email" name="email" id="email" class="form-control"
              placeholder="admin@erms.com"
              value="<?= htmlspecialchars($form['email']) ?>" required autocomplete="email">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/></svg>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <div class="input-wrap has-toggle">
            <input type="password" name="password" id="password" class="form-control"
              placeholder="Min. 8 characters" required autocomplete="new-password">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            <button type="button" class="pw-toggle" id="pwToggle1" aria-label="Show password">
              <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
            </button>
          </div>
          <div class="pw-strength"><div class="pw-strength-bar" id="strengthBar"></div></div>
          <div class="input-hint" id="strengthLabel">Enter a password</div>
        </div>

        <div class="form-group">
          <label class="form-label" for="confirm_password">Confirm Password</label>
          <div class="input-wrap">
            <input type="password" name="confirm_password" id="confirm_password" class="form-control"
              placeholder="Re-enter password" required autocomplete="new-password">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
          </div>
          <div class="input-hint" id="confirmHint"></div>
        </div>

        <button type="submit" class="btn-submit admin-btn" id="submitBtn">
          Create Administrator Account
        </button>
      </form>

      <div class="form-footer">
        Student? <a href="../register">Create a student account instead →</a>
      </div>

    </div>
  </div>
</div>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>
