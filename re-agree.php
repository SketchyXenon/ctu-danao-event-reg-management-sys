<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/security_headers.php';
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/consent_helper.php';

// Must be logged in to see this page
if (!isset($_SESSION['user_id'])) {
    header('Location: login');
    exit;
}

// If already on current version — nothing to do
if (($_SESSION['terms_version'] ?? null) === TERMS_VERSION) {
    $role = $_SESSION['role'] ?? 'student';
    header('Location: ' . ($role === 'admin' ? '/admin/dashboard' : ($role === 'organizer' ? '/organizer/dashboard' : '/dashboard')));
    exit;
}

$error     = '';
$user_id   = (int)$_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'User';
$role      = $_SESSION['role'] ?? 'student';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (empty($_POST['agree_terms'])) {
        $error = 'You must agree to the Terms & Conditions and Privacy Policy to continue.';
    } else {
        try {
            consent_record($pdo, $user_id);
        } catch (Throwable $e) {
            error_log('re-agree.php consent_record failed: ' . $e->getMessage());
            $_SESSION['terms_version'] = TERMS_VERSION;
        }
        session_write_close();
        $dest = $role === 'admin' ? '/admin/dashboard'
              : ($role === 'organizer' ? '/organizer/dashboard' : '/dashboard');
        header('Location: ' . $dest, true, 303);
        exit;
    }
}


?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Updated Terms — ERMS | CTU Danao</title>
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="stylesheet" href="assets/css/global.css">
</head>
<body class="reagree-page">
<button class="theme-toggle theme-toggle--page" id="themeToggle" aria-label="Toggle theme"></button>

<div class="reagree-wrap">
  <div class="reagree-card">

    <div class="reagree-icon">
      <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
      </svg>
    </div>

    <div class="reagree-badge">Updated · Version <?= htmlspecialchars(TERMS_VERSION) ?></div>
    <h1 class="reagree-title">Our Terms Have Been Updated</h1>
    <p class="reagree-sub">
      Hi <?= htmlspecialchars(explode(' ', $full_name)[0]) ?>, we've updated our Terms &amp; Conditions and Privacy Policy.
      Please review the changes and agree to continue using ERMS.
    </p>

    <!-- Links to read -->
    <div class="reagree-links">
      <a href="terms" target="_blank">
        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
        Read Terms &amp; Conditions (opens in new tab)
      </a>
      <a href="privacy" target="_blank">
        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
        Read Privacy Policy (opens in new tab)
      </a>
    </div>

    <?php if ($error): ?>
      <div class="reagree-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
      <?= csrf_token_field() ?>
      <div class="reagree-check">
        <input type="checkbox" name="agree_terms" id="agreeTerms" value="1" required>
        <label for="agreeTerms">
          I have read and agree to the updated
          <a href="terms" target="_blank">Terms &amp; Conditions</a>
          and <a href="privacy" target="_blank">Privacy Policy</a>
          (Version <?= htmlspecialchars(TERMS_VERSION) ?>, effective <?= htmlspecialchars(TERMS_DATE) ?>).
        </label>
      </div>
      <button type="submit" class="btn-reagree" id="reagreeBtn">
        I Agree — Continue to Dashboard
      </button>
    </form>

    <div class="reagree-logout">
      <a href="backend/logout">Not now — sign out instead</a>
    </div>

  </div>
</div>

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="assets/js/re-agree.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>
