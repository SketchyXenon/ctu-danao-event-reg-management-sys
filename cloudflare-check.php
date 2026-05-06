<?php
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/turnstile.php';
require_once __DIR__ . '/backend/ip_helper.php';

$now = time();

// ── Already logged in — skip checkpoint entirely ──────────────
// Must come BEFORE the rate limiter so authenticated users don't
// burn through rate-limit slots just by visiting this page.
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? 'student';
    if ($role === 'admin') {
        header('Location: admin/dashboard');
    } elseif ($role === 'organizer') {
        header('Location: organizer/dashboard');
    } else {
        header('Location: dashboard');
    }
    exit;
}

// ── Checkpoint already passed recently — redirect to index ────
// Same early-exit logic: no point rate-limiting someone who already
// has a valid landing pass from the last 10 minutes.
if (!empty($_SESSION['landing_checkpoint_passed_at'])) {
    $last_pass = $_SESSION['landing_checkpoint_passed_at'];
    if ($now - $last_pass < 600) {
        header('Location: index');
        exit;
    }
}

// ── Rate-limit checkpoint access per IP ───────────────────────
// Allow max 5 requests per 60 seconds from the same IP to this page.
// Only unauthenticated, non-passed users reach this point.
$ip           = get_client_ip();
$rate_key     = 'cf_check_' . md5($ip);
$window       = 60;
$max_attempts = 5;

if (isset($_SESSION[$rate_key])) {
    list($first_ts, $count) = $_SESSION[$rate_key];
    if ($now - $first_ts < $window) {
        if ($count >= $max_attempts) {
            // Too many requests — hold them for the remainder of the window
            $wait = $window - ($now - $first_ts);
            header('Retry-After: ' . max(1, $wait));
            http_response_code(429);
            die('Too many requests. Please wait ' . max(1, $wait) . ' seconds and try again.');
        }
        $_SESSION[$rate_key][1] = $count + 1;
    } else {
        // Window expired — reset
        $_SESSION[$rate_key] = [$now, 1];
    }
} else {
    $_SESSION[$rate_key] = [$now, 1];
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    // Short cooldown after a failed verification from this session to slow bots
    if (!empty($_SESSION['cf_last_fail']) && ($now - $_SESSION['cf_last_fail']) < 3) {
        // Enforce a minimum pause between retries
        $error = 'Please wait before trying again.';
    } else {
        $ts = turnstile_verify();
        if ($ts['ok']) {
            $_SESSION['landing_checkpoint_passed_at'] = $now;
            unset($_SESSION['cf_last_fail']);
            session_write_close();
            header('Location: index');
            exit;
        }
        $error = $ts['error'] ?? 'Security verification failed.';
        $_SESSION['cf_last_fail'] = $now;
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Security Checkpoint | ERMS</title>
  <meta name="description" content="Security checkpoint before accessing the ERMS landing page.">
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="stylesheet" href="assets/css/global.css">
  <link rel="stylesheet" href="assets/css/cloudflare-check.css">
  <script src="assets/js/cloudflare-check.js" <?= csp_nonce_attr() ?>></script>
</head>
<body>
  <main class="cf-shell">
    <section class="cf-card" aria-label="Security checkpoint">
      <div class="cf-top">
        <div class="cf-cloud" aria-hidden="true">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none">
            <path d="M6.5 18.5h10.8a3.7 3.7 0 0 0 .7-7.33A5.2 5.2 0 0 0 7.1 9.7 3.9 3.9 0 0 0 6.5 18.5Z" fill="currentColor"/>
          </svg>
        </div>
        <div>
          <div class="cf-brand">Cloudflare Security Checkpoint</div>
          <h1 class="cf-title">Checking if the site connection is secure</h1>
        </div>
      </div>

      <p class="cf-copy">
        ERMS must verify your connection before loading the landing page.
        This step is required to continue and helps filter automated traffic
        from the public entry point.
      </p>

      <div class="cf-layout">
        <div>
          <?php if ($error): ?>
            <div class="cf-error">
              <?= htmlspecialchars($error) ?>
            </div>
          <?php endif; ?>

          <form class="cf-form" method="POST">
            <?= csrf_token_field() ?>
            <?= turnstile_widget([
              'callback' => 'ermsCheckpointContinue',
              'error-callback' => 'ermsCheckpointError',
              'expired-callback' => 'ermsCheckpointExpired',
            ]) ?>
            <p class="cf-status" id="checkpointStatus">Verifying your connection automatically. Please wait.</p>
          </form>
        </div>

        <aside class="cf-panel">
          <h2>What this does</h2>
          <p>
            This checkpoint is a lightweight anti-bot step before the homepage
            loads. It works with the Turnstile protection already used on the
            public forms.
          </p>
          <ul class="cf-checklist">
            <li><span class="cf-check">1</span><span>Confirms you are a real browser session.</span></li>
            <li><span class="cf-check">2</span><span>Reduces automated traffic hitting the landing page.</span></li>
            <li><span class="cf-check">3</span><span>Automatically continues to the ERMS homepage after verification.</span></li>
          </ul>
        </aside>
      </div>
    </section>
  </main>

  <script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>