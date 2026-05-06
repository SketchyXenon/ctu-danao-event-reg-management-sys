<?php
// ============================================================
//  error.php
//  Friendly fallback error page for 500, 403, and 404 errors.
//  Linked from .htaccess ErrorDocument directives.
//  Must not require any backend files — it must work even when
//  the database or session layer is broken.
// ============================================================

$code    = (int) ($_SERVER['REDIRECT_STATUS'] ?? http_response_code());
$is_500  = $code === 500 || $code === 0;
$is_403  = $code === 403;

if ($is_500) {
    http_response_code(500);
    $iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M1.73 20h20.54L12 2.5 1.73 20z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v4"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16.6a1 1 0 100-2 1 1 0 000 2z"/></svg>';
    $heading = 'Something went wrong';
    $message = 'The server ran into an unexpected problem. This has been logged and will be looked into.';
    $sub     = 'Please try again in a moment. If the problem persists, contact your system administrator.';
} elseif ($is_403) {
    http_response_code(403);
    $iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 11V8a4 4 0 118 0v3m-9 0h10a2 2 0 012 2v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6a2 2 0 012-2z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10 14.5l4 4 6-7"/></svg>';
    $heading = 'Access denied';
    $message = 'You do not have permission to access this page.';
    $sub     = 'If you believe this is a mistake, please sign in or contact your administrator.';
} else {
    http_response_code(404);
    $iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="11" cy="11" r="6.5" stroke-width="1.8"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16.2 16.2L20 20"/></svg>';
    $heading = 'Page not found';
    $message = 'The page you were looking for doesn\'t exist or has been moved.';
    $sub     = 'Check the URL or head back to the homepage.';
}

$app_name = 'CTU ERMS';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $code ?> — <?= htmlspecialchars($heading) ?> | <?= $app_name ?></title>
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="stylesheet" href="assets/css/global.css">
  <style>
    body { display: flex; align-items: center; justify-content: center;
           min-height: 100dvh; margin: 0; padding: 24px; box-sizing: border-box; }
    .err-card {
      max-width: 460px; width: 100%;
      background: var(--bg-panel);
      border: 1px solid var(--border);
      border-radius: 20px;
      padding: 40px 36px 36px;
      text-align: center;
    }
    .err-icon { font-size: 3rem; line-height: 1; margin-bottom: 18px; }
    .err-icon svg { display: block; width: 3rem; height: 3rem; margin: 0 auto; }
    .err-code {
      display: inline-block;
      font-size: 0.7rem; font-weight: 700;
      letter-spacing: 0.14em; text-transform: uppercase;
      color: var(--ctu-gold);
      background: rgba(249,168,37,0.1);
      border: 1px solid rgba(249,168,37,0.2);
      border-radius: 999px;
      padding: 4px 14px;
      margin-bottom: 16px;
    }
    .err-heading {
      font-size: 1.4rem; font-weight: 700;
      color: var(--text-1);
      margin: 0 0 12px;
    }
    .err-message {
      font-size: 0.92rem; color: var(--text-2);
      line-height: 1.6; margin: 0 0 8px;
    }
    .err-sub {
      font-size: 0.82rem; color: var(--text-3);
      line-height: 1.6; margin: 0 0 28px;
    }
    .err-actions { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }
    .err-btn {
      display: inline-block; padding: 11px 24px;
      font-size: 0.86rem; font-weight: 600;
      border-radius: 999px; text-decoration: none;
      transition: opacity 0.15s;
    }
    .err-btn:hover { opacity: 0.85; }
    .err-btn--primary {
      background: linear-gradient(135deg, var(--ctu-gold), #f57f17);
      color: #071a07;
    }
    .err-btn--ghost {
      border: 1px solid var(--border);
      color: var(--text-2);
    }
  </style>
</head>
<body>
  <div class="err-card">
    <div class="err-icon"><?= $iconSvg ?></div>
    <div class="err-code">Error <?= $code ?: '500' ?></div>
    <h1 class="err-heading"><?= htmlspecialchars($heading) ?></h1>
    <p class="err-message"><?= htmlspecialchars($message) ?></p>
    <p class="err-sub"><?= htmlspecialchars($sub) ?></p>
    <div class="err-actions">
      <a href="index" class="err-btn err-btn--primary">Go to Homepage</a>
      <a href="javascript:history.back()" class="err-btn err-btn--ghost">Go Back</a>
    </div>
  </div>
  <script src="assets/js/global.js"></script>
</body>
</html>
