<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/turnstile.php';
require_once __DIR__ . '/backend/password_helper.php';
require_once __DIR__ . '/backend/login_limiter.php';
require_once __DIR__ . '/backend/consent_helper.php';
require_once __DIR__ . '/backend/student_academic_helper.php';
require_once __DIR__ . '/backend/email_verification_helper.php';

if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'];
    if ($role === 'admin')         header('Location: admin/dashboard');
    elseif ($role === 'organizer') header('Location: organizer/dashboard');
    else                           header('Location: dashboard');
    exit;
}

$field_errors = [];
$form = ['full_name' => '', 'student_id' => '', 'email' => '', 'department' => '', 'program' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    // Bot protection
    $ts = turnstile_verify();
    if (!$ts['ok']) {
        $field_errors['_ratelimit'] = $ts['error'];
    }

    // IP rate limit
    $reg_ip   = get_client_ip();
    $ip_check = is_ip_blocked($reg_ip);
    if ($ip_check['blocked']) {
        $field_errors['_ratelimit'] = 'Too many requests from your network. Please wait before trying again.';
    }

    if (empty($field_errors)) {
        $full_name  = trim($_POST['full_name']  ?? '');
        $student_id = trim($_POST['student_id'] ?? '');
        $email      = strtolower(trim($_POST['email'] ?? ''));
        $department = strtoupper(trim($_POST['department'] ?? ''));
        $program    = strtoupper(trim($_POST['program'] ?? ''));
        $password   = $_POST['password']         ?? '';
        $confirm    = $_POST['confirm_password'] ?? '';

        $form = compact('full_name', 'student_id', 'email', 'department', 'program');

        // ── Validation ─────────────────────────────────────────
        if (!$full_name)
            $field_errors['full_name'] = 'Full name is required.';
        elseif (strlen($full_name) < 2)
            $field_errors['full_name'] = 'Name must be at least 2 characters.';
        elseif (strlen($full_name) > 100)
            $field_errors['full_name'] = 'Name must not exceed 100 characters.';

        if (!$student_id)
            $field_errors['student_id'] = 'Student ID is required.';
        elseif (!preg_match('/^\d{7}$/', $student_id))
            $field_errors['student_id'] = 'Student ID must be exactly 7 digits (e.g. 3240000).';

        if (!$email)
            $field_errors['email'] = 'Email address is required.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL))
            $field_errors['email'] = 'Please enter a valid email address.';

        if (!$department)
            $field_errors['department'] = 'Department is required.';
        elseif (!student_department_is_valid($department))
            $field_errors['department'] = 'Please choose a valid CTU department.';

        if (!$program)
            $field_errors['program'] = 'Program is required.';
        elseif ($department && !student_program_is_valid($department, $program))
            $field_errors['program'] = 'Please choose a valid program for the selected department.';

        if (!$password)
            $field_errors['password'] = 'Password is required.';
        elseif (!validate_password_strength($password))
            $field_errors['password'] = 'Password must be at least 8 characters and include an uppercase letter, lowercase letter, number, and special character.';
        elseif (empty($field_errors['password'])) {
            // ── HIBP breach check ───────────────────────────────────────────
            // k-anonymity: only first 5 chars of SHA-1 sent to HIBP—
            // the full password is never transmitted to the API.
            require_once __DIR__ . '/backend/hibp_helper.php';
            $hibp = hibp_check_password($password);
            if ($hibp['should_block']) {
                $field_errors['password'] = 'This password has appeared in known data breaches '
                    . number_format($hibp['count']) . ' times and cannot be used. '
                    . 'Please choose a unique password.';
            } elseif ($hibp['breached']) {
                // Warn but allow — breach count is below blocking threshold
                $_SESSION['hibp_warning'] = hibp_warning_message($hibp['count']);
            }
        }

        if (!$confirm)
            $field_errors['confirm_password'] = 'Please confirm your password.';
        elseif ($password && $confirm !== $password)
            $field_errors['confirm_password'] = 'Passwords do not match.';

        if (empty($_POST['agree_terms']))
            $field_errors['agree_terms'] = 'You must agree to the Terms & Conditions and Privacy Policy to register.';

        // ── DB duplicate checks + insert ───────────────────────
        if (empty($field_errors)) {
            try {
                // Email duplicate check
                $chk = $pdo->prepare("SELECT 1 FROM users WHERE email = ? LIMIT 1");
                $chk->execute([$email]);
                if ($chk->fetch()) {
                    $field_errors['email'] = 'This email is already registered. Try signing in instead.';
                }

                // Student ID duplicate check
                if (empty($field_errors['student_id'])) {
                    $chk2 = $pdo->prepare("SELECT 1 FROM users WHERE student_id = ? LIMIT 1");
                    $chk2->execute([$student_id]);
                    if ($chk2->fetch()) {
                        $field_errors['student_id'] = 'This Student ID is already registered.';
                    }
                }

                // Insert if all clear
                if (empty($field_errors)) {
                    $hashed = hash_password($password);
                    $stmt   = $pdo->prepare(
                        "INSERT INTO users (full_name, student_id, department, program, email, password, role, is_active)
                         VALUES (?, ?, ?, ?, ?, ?, 'student', 1)"
                    );
                    $stmt->execute([$full_name, $student_id, $department, $program, $email, $hashed]);
                    $new_user_id = (int)$pdo->lastInsertId();
                    consent_record($pdo, $new_user_id);

                    // ── Welcome email ───────────────────────────────────────
                    // Wrapped in try/catch — a mail failure must never block
                    // the student from completing registration.
                    // Verification email helper is loaded at the top of the file.
                    $email_verification_supported = _erms_email_verification_is_supported($pdo);
                    if ($email_verification_supported) {
                        try {
                            $verification_token = _erms_generate_email_verification_token();
                            _erms_store_email_verification_token($pdo, $new_user_id, $verification_token, 24);
                            _erms_send_email_verification_email($email, $full_name, $verification_token);
                        } catch (Throwable $mailErr) {
                            error_log('register.php verification email failed: ' . $mailErr->getMessage());
                        }
                    } else {
                        try {
                            _erms_send_welcome_email($email, $full_name, $student_id, $department, $program);
                        } catch (Throwable $mailErr) {
                            error_log('register.php welcome email failed: ' . $mailErr->getMessage());
                        }
                    }

                    // Redirect to the success screen (same page, ?registered=1)
                    // so the student sees a confirmation instead of a bare
                    // flash message on the login page.
                    $_SESSION['reg_success_name']  = $full_name;
                    $_SESSION['reg_success_email'] = $email;
                    $_SESSION['reg_email_flow']    = $email_verification_supported ? 'verification' : 'welcome';
                    // Release the session lock before redirecting so the
                    // next request can read the flash data immediately.
                    session_write_close();
                    header('Location: register?registered=1', true, 303);
                    exit;
                }
            } catch (PDOException $e) {
                $sql_state   = $e->errorInfo[0] ?? $e->getCode();
                $driver_code = isset($e->errorInfo[1]) ? (int)$e->errorInfo[1] : null;
                $error_msg   = $e->getMessage();

                // MySQL duplicate key errors can still happen between the
                // pre-check and the insert, so translate them into field
                // errors instead of showing a generic server failure.
                if ($sql_state === '23000' && $driver_code === 1062) {
                    if (stripos($error_msg, 'uq_student_id') !== false || stripos($error_msg, 'student_id') !== false) {
                        $field_errors['student_id'] = 'This Student ID is already registered.';
                    } elseif (stripos($error_msg, 'uq_email') !== false || stripos($error_msg, 'email') !== false) {
                        $field_errors['email'] = 'This email is already registered. Try signing in instead.';
                    } else {
                        $field_errors['_db'] = 'That registration already exists.';
                    }
                } else {
                    error_log('register.php: ' . $error_msg);
                    $field_errors['_db'] = 'A server error occurred. Please try again.';
                }
            }
        }
    }
}

// Helper: field CSS class
function field_cls($name, $errors) {
    return isset($errors[$name]) ? 'form-control is-error' : 'form-control';
}
?>
<?php
// ── Registration success screen ────────────────────────────
// Show a dedicated confirmation page instead of redirecting to
// login with a flash. The session vars are cleared after render.
if (isset($_GET['registered'], $_SESSION['reg_success_name'])): ?>
<?php $reg_email_flow = $_SESSION['reg_email_flow'] ?? 'verification'; ?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Account Created - ERMS | CTU Danao</title>
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="stylesheet" href="assets/css/global.css">
</head>
<body class="auth-layout">

<button class="theme-toggle" id="themeToggle" aria-label="Toggle theme"></button>

<div class="auth-wrap" style="align-items:center;justify-content:center;min-height:100dvh;">
  <div class="auth-form-panel" style="display:flex;align-items:center;justify-content:center;width:100%;">
    <div class="auth-form-box" style="max-width:480px;width:100%;text-align:center;">

      <!-- Success icon -->
      <div style="width:72px;height:72px;border-radius:50%;
                  background:linear-gradient(135deg,rgba(27,94,32,0.25),rgba(46,125,50,0.15));
                  border:2px solid rgba(46,125,50,0.4);
                  display:flex;align-items:center;justify-content:center;
                  margin:0 auto 20px;color:#66bb6a;">
        <svg viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/>
        </svg>
      </div>

      <h1 style="margin:0 0 8px;font-size:1.5rem;">Account Created!</h1>
      <p style="margin:0 0 6px;color:var(--text-2);font-size:0.95rem;">
        Welcome to CTU ERMS,
        <strong><?= htmlspecialchars($_SESSION['reg_success_name'], ENT_QUOTES, 'UTF-8') ?></strong>.
      </p>
      <p style="margin:0 0 28px;font-size:0.85rem;color:var(--text-3);line-height:1.6;">
        <?php if ($reg_email_flow === 'verification'): ?>
          A verification email has been sent to<br>
          <strong style="color:var(--ctu-gold);">
            <?= htmlspecialchars($_SESSION['reg_success_email'], ENT_QUOTES, 'UTF-8') ?>
          </strong>.<br>
          Open your inbox and click the verification link to activate your account.
          Check your spam or junk folder too.
        <?php else: ?>
          A welcome email has been sent to<br>
          <strong style="color:var(--ctu-gold);">
            <?= htmlspecialchars($_SESSION['reg_success_email'], ENT_QUOTES, 'UTF-8') ?>
          </strong>.<br>
          Check your inbox (and spam folder) for your account details.
        <?php endif; ?>
      </p>

      <!-- Next steps -->
      <div style="background:var(--bg-panel);border:1px solid var(--border);border-radius:14px;
                  padding:18px 20px;margin-bottom:28px;text-align:left;">
        <div style="font-size:0.7rem;font-weight:600;letter-spacing:0.1em;text-transform:uppercase;
                    color:var(--text-3);margin-bottom:12px;">What's next?</div>
        <ul style="margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:10px;">
          <?php if ($reg_email_flow === 'verification'): ?>
            <li style="display:flex;align-items:flex-start;gap:10px;font-size:0.85rem;color:var(--text-2);">
              <span style="color:var(--ctu-gold);font-size:1rem;line-height:1.3;">1.</span>
              Open the verification email in your inbox
            </li>
            <li style="display:flex;align-items:flex-start;gap:10px;font-size:0.85rem;color:var(--text-2);">
              <span style="color:var(--ctu-gold);font-size:1rem;line-height:1.3;">2.</span>
              Confirm your email address
            </li>
            <li style="display:flex;align-items:flex-start;gap:10px;font-size:0.85rem;color:var(--text-2);">
              <span style="color:var(--ctu-gold);font-size:1rem;line-height:1.3;">3.</span>
              Return to sign in after verification
            </li>
          <?php else: ?>
            <li style="display:flex;align-items:flex-start;gap:10px;font-size:0.85rem;color:var(--text-2);">
              <span style="color:var(--ctu-gold);font-size:1rem;line-height:1.3;">1.</span>
              Sign in with your email and password
            </li>
            <li style="display:flex;align-items:flex-start;gap:10px;font-size:0.85rem;color:var(--text-2);">
              <span style="color:var(--ctu-gold);font-size:1rem;line-height:1.3;">2.</span>
              Browse upcoming campus events
            </li>
            <li style="display:flex;align-items:flex-start;gap:10px;font-size:0.85rem;color:var(--text-2);">
              <span style="color:var(--ctu-gold);font-size:1rem;line-height:1.3;">3.</span>
              Register and manage your schedule
            </li>
          <?php endif; ?>
        </ul>
      </div>

      <a href="login" class="btn-submit student-btn"
         style="display:block;text-align:center;text-decoration:none;margin-bottom:14px;">
        Go to Sign In
      </a>
      <a href="index" style="font-size:0.83rem;color:var(--text-3);text-decoration:none;">
        ← Back to homepage
      </a>

    </div>
  </div>
</div>

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<?php
  // Clear the one-time session vars after rendering
  unset($_SESSION['reg_success_name'], $_SESSION['reg_success_email'], $_SESSION['reg_email_flow']);
?>
</body>
</html>
<?php
  exit;
endif;
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Create Account - ERMS | CTU Danao</title>
  <meta name="description" content="Create your free CTU Danao student account and start registering for academic events, seminars, and workshops.">

  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="assets/img/favicon-16x16.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">

  <!-- Font preconnect (reduces render-blocking DNS lookup) -->
  <link rel="stylesheet" href="assets/css/global.css">
</head>
<body class="auth-layout">

<button class="theme-toggle" id="themeToggle" aria-label="Toggle theme"></button>

<div class="auth-wrap">

  <!-- ── Brand Panel ──────────────────────────────────── -->
  <aside class="auth-brand">
    <div class="brand-top">
      <div class="brand-crest">CTU</div>
      <h2 class="brand-title">Join <em>CTU ERMS</em><br>Today</h2>
      <p class="brand-desc">Create your free student account and start registering for academic events, seminars, and campus activities.</p>
      <ul class="brand-perks">
        <li><div class="perk-dot"></div> Instant access to all campus events</li>
        <li><div class="perk-dot"></div> Track your registrations in one place</li>
        <li><div class="perk-dot"></div> Get notified of new opportunities</li>
        <li><div class="perk-dot"></div> Manage your academic schedule</li>
      </ul>
    </div>
    <div class="brand-quote">
      <p>"The beautiful thing about learning is that nobody can take it away from you."</p>
      <cite>- B.B. King</cite>
    </div>
  </aside>

  <div class="auth-form-panel">
    <div class="auth-form-box">

      <a href="index" class="back-link">
        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        Back to homepage
      </a>

      <div class="form-heading">
        <h1>Create Account</h1>
        <p>Already have one? <a href="login">Sign in </a></p>
      </div>

      <!-- HIBP breach warning (shown on page load after successful register if hibp_warning was set) -->
      <?php if (isset($_SESSION['hibp_warning'])): ?>
        <div class="alert alert-warning" data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Password risk warning" data-erms-notice-message="<?= htmlspecialchars(strip_tags($_SESSION['hibp_warning']), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
          <div><?= htmlspecialchars($_SESSION['hibp_warning']) ?></div>
        </div>
        <?php unset($_SESSION['hibp_warning']); ?>
      <?php endif; ?>

      <!-- Rate-limit banner -->
      <?php if (isset($field_errors['_ratelimit'])): ?>
        <div class="alert alert-error" data-erms-notice data-erms-notice-mode="inline" data-erms-notice-title="Registration limited" data-erms-notice-message="<?= htmlspecialchars($field_errors['_ratelimit'], ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
          <div><?= htmlspecialchars($field_errors['_ratelimit']) ?></div>
        </div>
      <?php endif; ?>

      <!-- Summary banner (only when validation errors exist) -->
      <?php $display_errors = array_diff_key($field_errors, ['_ratelimit' => '']); ?>
      <?php if (!empty($display_errors)): ?>
        <?php $ec = count($display_errors); ?>
        <div class="alert-summary" data-erms-notice data-erms-notice-mode="inline" data-erms-notice-title="Registration needs attention" data-erms-notice-message="<?= $ec === 1 ? 'Please fix 1 issue below before continuing.' : "Please fix {$ec} issues below before continuing." ?>" data-erms-notice-tone="primary">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
          <div>
            <?= $ec === 1 ? 'Please fix 1 issue' : "Please fix {$ec} issues" ?> below before continuing.
          </div>
        </div>
      <?php endif; ?>

      <form method="POST" id="registerForm" novalidate>
        <?= csrf_token_field() ?>
            <?= turnstile_widget() ?>

        <!-- Row: Full Name + Student ID -->
        <div class="form-row">
          <div class="form-group">
            <label class="form-label form-label--with-tip" for="full_name">
              <span class="form-label__text">Full Name</span>
              <button
                type="button"
                class="field-tip"
                data-tip="<?= htmlspecialchars('Enter your complete legal name as you want it displayed in ERMS.', ENT_QUOTES) ?>"
                aria-label="Full name help"
              >
                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <path d="M7 3h10l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                  <path d="M14 3v5h5" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                  <path d="M12 10h1v7h-1m0 3h1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
              </button>
            </label>
            <div class="input-wrap">
              <input type="text" name="full_name" id="full_name"
                class="<?= field_cls('full_name', $field_errors) ?>"
                placeholder="Juan dela Cruz"
                value="<?= htmlspecialchars($form['full_name']) ?>"
                required autocomplete="name">
              <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
              </svg>
            </div>
            <?php if (isset($field_errors['full_name'])): ?>
              <div class="field-error"><?= htmlspecialchars($field_errors['full_name']) ?></div>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label class="form-label form-label--with-tip" for="student_id">
              <span class="form-label__text">Student ID</span>
              <button
                type="button"
                class="field-tip"
                data-tip="<?= htmlspecialchars('Use the 7-digit student number assigned by CTU Danao. Example: 3240000.', ENT_QUOTES) ?>"
                aria-label="Student ID help"
              >
                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <path d="M7 3h10l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                  <path d="M14 3v5h5" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                  <path d="M12 10h1v7h-1m0 3h1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
              </button>
            </label>
            <div class="input-wrap">
              <input type="text" name="student_id" id="student_id"
                class="<?= field_cls('student_id', $field_errors) ?>"
                placeholder="3240000"
                value="<?= htmlspecialchars($form['student_id']) ?>"
                required maxlength="7">
              <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2"/>
              </svg>
            </div>
            <?php if (isset($field_errors['student_id'])): ?>
              <?php if (strpos($field_errors['student_id'], 'already') !== false): ?>
                <div class="dup-alert">
                  <?= htmlspecialchars($field_errors['student_id']) ?>
                </div>
              <?php else: ?>
                <div class="field-error"><?= htmlspecialchars($field_errors['student_id']) ?></div>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label form-label--with-tip" for="department">
              <span class="form-label__text">Department</span>
              <button
                type="button"
                class="field-tip"
                data-tip="<?= htmlspecialchars('Choose your CTU college first. The program list updates automatically.', ENT_QUOTES) ?>"
                aria-label="Department help"
              >
                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <path d="M7 3h10l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                  <path d="M14 3v5h5" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                  <path d="M12 10h1v7h-1m0 3h1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
              </button>
            </label>
            <div class="input-wrap">
              <select
                name="department"
                id="department"
                class="<?= field_cls('department', $field_errors) ?> js-academic-department"
                data-academic-map="<?= htmlspecialchars(student_academic_catalog_json(), ENT_QUOTES, 'UTF-8') ?>"
                required
              >
                <option value="">Select department</option>
                <?php foreach (student_department_options() as $deptCode => $deptLabel): ?>
                  <option value="<?= htmlspecialchars($deptCode) ?>" <?= $form['department'] === $deptCode ? 'selected' : '' ?>>
                    <?= htmlspecialchars($deptLabel) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php if (isset($field_errors['department'])): ?>
              <div class="field-error"><?= htmlspecialchars($field_errors['department']) ?></div>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label class="form-label form-label--with-tip" for="program">
              <span class="form-label__text">Program</span>
              <button
                type="button"
                class="field-tip"
                data-tip="<?= htmlspecialchars('Pick the program under your selected department.', ENT_QUOTES) ?>"
                aria-label="Program help"
              >
                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <path d="M7 3h10l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                  <path d="M14 3v5h5" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                  <path d="M12 10h1v7h-1m0 3h1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
              </button>
            </label>
            <div class="input-wrap">
              <select
                name="program"
                id="program"
                class="<?= field_cls('program', $field_errors) ?> js-academic-program"
                data-placeholder="Select department first"
                data-selected="<?= htmlspecialchars($form['program']) ?>"
                <?= empty($form['department']) ? 'disabled' : '' ?>
                required
              >
                <option value="">
                  <?= empty($form['department']) ? 'Select department first' : 'Select program' ?>
                </option>
                <?php foreach (student_program_options((string) $form['department']) as $progCode => $progLabel): ?>
                  <option value="<?= htmlspecialchars($progCode) ?>" <?= $form['program'] === $progCode ? 'selected' : '' ?>>
                    <?= htmlspecialchars($progLabel) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php if (isset($field_errors['program'])): ?>
              <div class="field-error"><?= htmlspecialchars($field_errors['program']) ?></div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Email -->
        <div class="form-group">
          <label class="form-label form-label--with-tip" for="email">
            <span class="form-label__text">Email Address</span>
              <button
                type="button"
                class="field-tip"
                data-tip="<?= htmlspecialchars('Use an active email address you can access for ERMS notifications and account recovery.', ENT_QUOTES) ?>"
                aria-label="Email help"
            >
              <svg width="10" height="10" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M7 3h10l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                <path d="M14 3v5h5" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                <path d="M12 10h1v7h-1m0 3h1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
              </svg>
            </button>
          </label>
          <div class="input-wrap">
            <input type="email" name="email" id="email"
              class="<?= field_cls('email', $field_errors) ?>"
              placeholder="you@gmail.com"
              value="<?= htmlspecialchars($form['email']) ?>"
              required autocomplete="email">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/>
            </svg>
          </div>
            <?php if (isset($field_errors['email'])): ?>
              <?php if (strpos($field_errors['email'], 'already registered') !== false): ?>
                <div class="dup-alert">
                <?= htmlspecialchars($field_errors['email']) ?>
                &nbsp;<a href="login">Sign in instead</a>
              </div>
            <?php else: ?>
              <div class="field-error"><?= htmlspecialchars($field_errors['email']) ?></div>
            <?php endif; ?>
          <?php endif; ?>
        </div>

        <!-- Password -->
        <div class="form-group">
          <label class="form-label form-label--with-tip" for="password">
            <span class="form-label__text">Password</span>
              <button
                type="button"
                class="field-tip"
                data-tip="<?= htmlspecialchars('Use at least 8 characters with uppercase, lowercase, a number, and a special character.', ENT_QUOTES) ?>"
                aria-label="Password help"
            >
              <svg width="10" height="10" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M7 3h10l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                <path d="M14 3v5h5" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                <path d="M12 10h1v7h-1m0 3h1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
              </svg>
            </button>
          </label>
          <div class="input-wrap has-toggle">
            <input type="password" name="password" id="password"
              class="<?= field_cls('password', $field_errors) ?>"
              placeholder="At least 8 characters"
              minlength="8"
              required autocomplete="new-password">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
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
          <?php if (isset($field_errors['password'])): ?>
            <div class="field-error"><?= htmlspecialchars($field_errors['password']) ?></div>
          <?php endif; ?>
        </div>

        <!-- Confirm Password -->
        <div class="form-group">
          <label class="form-label form-label--with-tip" for="confirm_password">
            <span class="form-label__text">Confirm Password</span>
              <button
                type="button"
                class="field-tip"
                data-tip="<?= htmlspecialchars('Type the same password again to make sure there are no mistakes.', ENT_QUOTES) ?>"
                aria-label="Confirm password help"
            >
              <svg width="10" height="10" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M7 3h10l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                <path d="M14 3v5h5" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                <path d="M12 10h1v7h-1m0 3h1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
              </svg>
            </button>
          </label>
          <div class="input-wrap">
            <input type="password" name="confirm_password" id="confirm_password"
              class="<?= field_cls('confirm_password', $field_errors) ?>"
              placeholder="Repeat your password"
              required autocomplete="new-password">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
            </svg>
          </div>
          <?php if (isset($field_errors['confirm_password'])): ?>
            <div class="field-error"><?= htmlspecialchars($field_errors['confirm_password']) ?></div>
          <?php endif; ?>
        </div>

        <!-- Terms & Privacy consent -->
        <div class="terms-check">
          <input type="checkbox" name="agree_terms" id="agreeTerms" value="1"
            <?= !empty($_POST['agree_terms']) ? 'checked' : '' ?>>
          <label for="agreeTerms">
            I have read and agree to the
            <a href="terms" target="_blank">Terms &amp; Conditions</a>
            and <a href="privacy" target="_blank">Privacy Policy</a>
            of CTU Danao ERMS.
          </label>
        </div>
        <?php if (isset($field_errors['agree_terms'])): ?>
          <div class="field-error field-error--terms">
            <?= htmlspecialchars($field_errors['agree_terms']) ?>
          </div>
        <?php endif; ?>

        <button type="submit" class="btn-submit student-btn" id="submitBtn">Create My Account</button>
      </form>

      <div class="divider">or</div>
      <div class="social-auth social-auth--bottom">
        <a href="google-auth?flow=register" class="btn-google">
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
          We will use your Google account to start your ERMS profile, then ask for your Student ID to finish setup.
        </div>
      </div>

      <div class="form-footer">
        Already have an account? <a href="login">Sign in</a>
      </div>

    </div>
  </div>
</div>


<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>
