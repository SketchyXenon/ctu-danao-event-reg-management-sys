<?php
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/turnstile.php';
require_once __DIR__ . '/../backend/password_helper.php';
require_once __DIR__ . '/../backend/consent_helper.php';

if (isset($_SESSION['user_id'])) {
    $r = $_SESSION['role'];
    header('Location: ' . ($r==='organizer' ? 'dashboard' : ($r==='admin' ? '../admin/dashboard' : '../dashboard')));
    exit;
}

// ── Validate invite token ──────────────────────────────────
// Token can come from GET (initial link) or POST (form submission).
// The form includes a hidden input so the token survives the POST.
$token = trim($_POST['token'] ?? $_GET['token'] ?? '');
$invite = null;
$token_error = '';

if (!$token) {
    $token_error = 'No invite token provided. Please use the link sent to you by the administrator.';
} else {
    $stmt = $pdo->prepare("SELECT * FROM organizer_invites WHERE token = ? AND used = 0 AND expires_at > NOW() LIMIT 1");
    $stmt->execute([$token]);
    $invite = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$invite) $token_error = 'This invite link is invalid, has already been used, or has expired. Please request a new one from the administrator.';
}

$error  = '';
$success = false;
$form   = ['full_name' => '', 'email' => $invite['email'] ?? ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $invite) {
    csrf_verify();
    $ts = turnstile_verify();
    if (!$ts['ok']) { $error = $ts['error']; }

    if (!$error) {
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = strtolower(trim($_POST['email'] ?? ''));
    $password  = $_POST['password'] ?? '';
    $confirm   = $_POST['confirm_password'] ?? '';

    $form = compact('full_name', 'email');

    if (!$full_name || strlen($full_name) < 2)
        $error = 'Please enter your full name (at least 2 characters).';
    elseif (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL))
        $error = 'Please enter a valid email address.';
    elseif ($password !== $confirm)
        $error = 'Passwords do not match.';

    // ── Terms & Privacy consent ────────────────────────────────────
    if (!$error && empty($_POST['agree_terms'])) {
        $error = 'You must agree to the Terms & Conditions and Privacy Policy to register.';
    }
    elseif (!validate_password_strength($password))
        $error = 'Password must be at least 8 characters with uppercase, lowercase, number, and special character.';
    else {
        $chk = $pdo->prepare("SELECT 1 FROM users WHERE email = ? LIMIT 1");
        $chk->execute([$email]);
        if ($chk->fetch()) {
            $error = 'This email is already registered. Please use a different email or sign in.';
        } else {
            // Create organizer account
            $hashed     = hash_password($password);
            $student_id = 'ORG-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));

            $pdo->prepare("INSERT INTO users (full_name, student_id, email, password, role, is_active) VALUES (?, ?, ?, ?, 'organizer', 1)")
                ->execute([$full_name, $student_id, $email, $hashed]);
            $new_user_id = (int)$pdo->lastInsertId();
            consent_record($pdo, $new_user_id);

            // ── Safety check: verify the role was actually stored as 'organizer' ──
            // If the live DB still has ENUM('student','admin') without 'organizer',
            // MySQL silently stores '' instead of 'organizer'. Detect and fix this.
            if ($new_user_id > 0) {
                $role_check = $pdo->prepare("SELECT role FROM users WHERE user_id = ? LIMIT 1");
                $role_check->execute([$new_user_id]);
                $stored_role = (string)$role_check->fetchColumn();

                if ($stored_role !== 'organizer') {
                    // The DB ENUM is outdated — run the ALTER and retry
                    try {
                        $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `role` ENUM('student','admin','organizer') NOT NULL DEFAULT 'student'");
                        $pdo->prepare("UPDATE users SET role = 'organizer' WHERE user_id = ?")->execute([$new_user_id]);
                        error_log("ERMS: Auto-migrated users.role ENUM to include 'organizer' — DB was outdated.");
                    } catch (PDOException $e) {
                        // ALTER failed (permission issue on shared hosting).
                        // Delete the broken account and show a helpful error.
                        $pdo->prepare("DELETE FROM users WHERE user_id = ?")->execute([$new_user_id]);
                        $error = 'Registration failed: the database schema is outdated and does not support the organizer role yet. '
                               . 'Please ask the administrator to run db/migrate_add_organizer.sql in phpMyAdmin, then try again.';
                        error_log("ERMS: users.role ENUM missing 'organizer' — manual migration required. " . $e->getMessage());
                        goto skip_success;
                    }
                }
            }

            // Mark invite as used
            $pdo->prepare("UPDATE organizer_invites SET used = 1, used_by = ? WHERE invite_id = ?")
                ->execute([$new_user_id, $invite['invite_id']]);

            $_SESSION['flash_success'] = "Welcome, {$full_name}! Your organizer account has been created. Please sign in.";
            session_write_close();
            header('Location: ../login?mode=organizer');
            exit;

            skip_success:; // jumped here when auto-migration failed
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
  <title>Organizer Registration | ERMS — CTU Danao</title>
  <meta name="description" content="Create your organizer account for CTU Danao ERMS.">
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
  <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png">
  <link rel="stylesheet" href="../assets/css/global.css">
</head>
<body class="auth-layout">
<button class="theme-toggle" id="themeToggle" aria-label="Toggle theme"></button>

<div class="auth-wrap">
  <aside class="auth-brand">
    <div class="brand-top">
      <div class="brand-crest">CTU</div>
      <h2 class="brand-title">Become an<br><em>Event Organizer</em></h2>
      <p class="brand-desc">You've been invited to join CTU Danao ERMS as an event organizer. Create your account to start managing campus events.</p>
      <ul class="brand-perks">
        <li><div class="perk-dot"></div> Create and publish campus events</li>
        <li><div class="perk-dot"></div> Track registrations in real time</li>
        <li><div class="perk-dot"></div> Manage event capacity</li>
        <li><div class="perk-dot"></div> Export event reports</li>
      </ul>
    </div>
    <div class="brand-quote">
      <p>&ldquo;A great event doesn&rsquo;t happen by accident — it&rsquo;s organized with purpose.&rdquo;</p>
      <cite>— CTU ERMS</cite>
    </div>
  </aside>

  <div class="auth-form-panel">
    <div class="auth-form-box">
      <a href="../login" class="back-link">
        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        Back to login
      </a>

      <div class="form-heading">
        <h1>Create Organizer Account</h1>
        <p>Already have one? <a href="../login?mode=organizer">Sign in as Organizer</a></p>
      </div>

      <?php if ($token_error): ?>
        <div class="rp-state">
          <div class="rp-state-icon rp-state-icon--warn">
            <svg width="28" height="28" fill="none" stroke="#c45c5c" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
          </div>
          <div class="rp-state-title">Invalid Invite Link</div>
          <div class="rp-state-desc"><?= htmlspecialchars($token_error) ?></div>
          <a href="../login" class="btn-submit student-btn btn-submit--block-link">Back to Login</a>
        </div>
      <?php else: ?>

        <?php if ($error): ?>
          <div class="alert alert-error" data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Registration failed" data-erms-notice-message="<?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="danger">
            <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <div><?= htmlspecialchars($error) ?></div>
          </div>
        <?php endif; ?>

        <!-- Invite badge -->
        <div class="admin-notice admin-notice--mb visible">
          <span class="admin-notice-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10 14a4 4 0 010-6l2-2a4 4 0 016 6l-1 1"/>
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14 10a4 4 0 010 6l-2 2a4 4 0 11-6-6l1-1"/>
            </svg>
          </span>
          <div><strong>Invite verified</strong> — This link expires <?= date('M j, Y \a\t g:i A', strtotime($invite['expires_at'])) ?>.</div>
        </div>

        <form method="POST" id="orgRegForm" novalidate>
          <?= csrf_token_field() ?>
      <?= turnstile_widget() ?>
          <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES) ?>">

          <div class="form-group">
            <label class="form-label" for="full_name">Full Name</label>
            <div class="input-wrap">
              <input type="text" name="full_name" id="full_name" class="form-control"
                placeholder="Juan dela Cruz"
                value="<?= htmlspecialchars($form['full_name']) ?>"
                required autocomplete="name">
              <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="email">Email Address</label>
            <div class="input-wrap">
              <input type="email" name="email" id="email" class="form-control"
                placeholder="organizer@ctu.edu.ph"
                value="<?= htmlspecialchars($form['email']) ?>"
                <?= $invite['email'] ? 'readonly' : '' ?>
                required autocomplete="email">
              <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/></svg>
            </div>
            <?php if ($invite['email']): ?>
              <div class="input-hint">This email was pre-set by the administrator.</div>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label class="form-label" for="password">Password</label>
            <div class="input-wrap has-toggle">
              <input type="password" name="password" id="password" class="form-control"
                placeholder="At least 8 characters" minlength="8" required autocomplete="new-password">
              <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
              <button type="button" class="pw-toggle" id="pwToggle1" aria-label="Show password"><svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg></button>
            </div>
            <div class="pw-strength"><div class="pw-strength-bar" id="strengthBar"></div></div>
            <div class="input-hint" id="strengthLabel">Enter a password</div>
          </div>

          <div class="form-group">
            <label class="form-label" for="confirm_password">Confirm Password</label>
            <div class="input-wrap">
              <input type="password" name="confirm_password" id="confirm_password" class="form-control"
                placeholder="Repeat your password" required autocomplete="new-password">
              <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
            </div>
            <div class="input-hint" id="confirmHint"></div>
          </div>

          <!-- Terms & Privacy consent -->
          <div class="terms-check">
            <input type="checkbox" name="agree_terms" id="agreeTerms" value="1">
            <label for="agreeTerms">
              I have read and agree to the
              <a href="../terms" target="_blank">Terms &amp; Conditions</a>
              and <a href="../privacy" target="_blank">Privacy Policy</a>
              of CTU Danao ERMS.
            </label>
          </div>

          <button type="submit" class="btn-submit gold-btn" id="submitBtn">Create Organizer Account</button>
        </form>

      <?php endif; ?>
    </div>
  </div>
</div>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>
