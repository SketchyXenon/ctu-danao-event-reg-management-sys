<?php
// ============================================================
//  maintenance.php
//  Maintenance Mode Page
//  ERMS — Event Registration & Management System
//  CTU Danao Campus
//
//  HOW TO ENABLE MAINTENANCE MODE:
//    In config.php, add:
//      define('MAINTENANCE_MODE',    true);
//      define('MAINTENANCE_MESSAGE', 'We are performing scheduled upgrades.');
//      define('MAINTENANCE_ETA',     'March 30, 2026 · 10:00 AM PHT');
//      define('MAINTENANCE_ADMIN_BYPASS_KEY', 'your-secret-key');
//
//  HOW TO BYPASS (admins only):
//    Visit:  yourdomain.com/maintenance.php?bypass=your-secret-key
//    This sets a cookie so the admin can browse normally while site is down.
//
//  HOW TO WIRE IT INTO THE SITE:
//    Add this block at the very top of auth_guard.php,
//    BEFORE session_start():
//
//      if (!defined('APP_HTTPS')) require_once __DIR__ . '/../config.php';
//      if (defined('MAINTENANCE_MODE') && MAINTENANCE_MODE) {
//          $bypass = $_COOKIE['erms_maintenance_bypass'] ?? '';
//          $key    = defined('MAINTENANCE_ADMIN_BYPASS_KEY')
//                         ? MAINTENANCE_ADMIN_BYPASS_KEY : '';
//          if (!$key || !hash_equals($key, $bypass)) {
//              require __DIR__ . '/../maintenance.php';
//              exit;
//          }
//      }
//
//  TO DISABLE:
//    Set MAINTENANCE_MODE to false (or remove the define).
//    The maintenance.php file itself can stay — it's inert.
// ============================================================

// Load config if not already loaded
if (!defined('APP_HTTPS') && file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

// ── Admin bypass via secret key ───────────────────────────────
// Visiting ?bypass=KEY sets a 4-hour cookie so the admin can
// browse the site normally while it shows maintenance to others.
$bypass_key     = defined('MAINTENANCE_ADMIN_BYPASS_KEY') ? MAINTENANCE_ADMIN_BYPASS_KEY : '';
$bypass_attempt = $_GET['bypass'] ?? '';

if ($bypass_key && $bypass_attempt && hash_equals($bypass_key, $bypass_attempt)) {
    setcookie('erms_maintenance_bypass', $bypass_key, [
        'expires'  => time() + 4 * 3600,
        'path'     => '/',
        'secure'   => defined('APP_HTTPS') && APP_HTTPS,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    // Redirect to homepage with bypass cookie set
    header('Location: /');
    exit;
}

// ── Page content ──────────────────────────────────────────────
$message = defined('MAINTENANCE_MESSAGE')
    ? MAINTENANCE_MESSAGE
    : 'We are performing scheduled maintenance to improve your experience.';

$eta = defined('MAINTENANCE_ETA') ? MAINTENANCE_ETA : '';

// Send proper HTTP status so search engines don't index this
http_response_code(503);
header('Retry-After: 3600');
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>System Maintenance — ERMS CTU Danao</title>
  <meta name="description" content="ERMS is currently undergoing scheduled maintenance. We'll be back shortly.">

  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">

  <!-- Global styles (required for theme toggle and design tokens) -->
  <link rel="stylesheet" href="assets/css/global.css">
  <link rel="stylesheet" href="assets/css/home.css">

  <!-- Fonts: match ERMS exactly -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;500;600;700&family=Nunito:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <style>
     /* ── Design tokens (merged from global.css + maintenance overrides) ── */
     :root {
       --ctu-green:    #1b5e20;
       --ctu-green-l:  #2e7d32;
       --ctu-gold:     #f9a825;
       --ctu-gold-l:   #ffb300;
       --ff-d: 'Cinzel', Georgia, serif;
       --ff-b: 'Nunito', sans-serif;
       /* Theme toggle icons (sun for dark, moon for light) */
       --theme-toggle-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Ccircle cx='12' cy='12' r='4.25' fill='black'/%3E%3Cg fill='black'%3E%3Cpath d='M11 2h2v3h-2zM11 19h2v3h-2zM2 11h3v2H2zM19 11h3v2h-3zM4.22 4.22l1.42-1.42 2.12 2.12-1.42 1.42zM16.24 16.24l1.42-1.42 2.12 2.12-1.42 1.42zM16.24 7.76l2.12-2.12 1.42 1.42-2.12 2.12zM4.22 19.78l2.12-2.12 1.42 1.42-2.12 2.12z'/%3E%3C/g%3E%3C/svg%3E");
     }

    [data-theme="dark"] {
      --bg:         #071a07;
      --bg-card:    #0d230d;
      --bg-inner:   #112611;
      --border:     rgba(255,255,255,0.07);
      --border-g:   rgba(27,94,32,0.35);
      --text:       #e8f5e9;
      --text-2:     #81c784;
      --text-3:     #4a7a4e;
      --gold:       #f9a825;
      --gold-glow:  rgba(249,168,37,0.18);
      --green-glow: rgba(27,94,32,0.35);
    }

    [data-theme="light"] {
      --bg:         #f1f8e9;
      --bg-card:    #ffffff;
      --bg-inner:   #f9fbe7;
      --border:     rgba(27,94,32,0.10);
      --border-g:   rgba(27,94,32,0.20);
      --text:       #1b3a1c;
      --text-2:     #2e7d32;
      --text-3:     #81c784;
      --gold:       #e65100;
      --gold-glow:  rgba(249,168,37,0.12);
      --green-glow: rgba(27,94,32,0.08);
      /* Light theme uses moon icon */
      --theme-toggle-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath fill='black' d='M20.2 14.6A8.5 8.5 0 0 1 9.4 3.8a9 9 0 1 0 10.8 10.8Z'/%3E%3C/svg%3E");
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    html, body {
      height: 100%;
      font-family: var(--ff-b);
      background: var(--bg);
      color: var(--text);
      transition: background .35s, color .35s;
      overflow-x: hidden;
    }

    /* ── Animated background grid ── */
    body::before {
      content: '';
      position: fixed;
      inset: 0;
      background-image:
        linear-gradient(rgba(27,94,32,0.04) 1px, transparent 1px),
        linear-gradient(90deg, rgba(27,94,32,0.04) 1px, transparent 1px);
      background-size: 48px 48px;
      animation: gridDrift 18s linear infinite;
      pointer-events: none;
      z-index: 0;
    }

    @keyframes gridDrift {
      0%   { background-position: 0 0,    0 0; }
      100% { background-position: 48px 48px, 48px 48px; }
    }

    /* ── Ambient glow blobs ── */
    .blob {
      position: fixed;
      border-radius: 50%;
      filter: blur(90px);
      pointer-events: none;
      z-index: 0;
      animation: blobFloat 8s ease-in-out infinite alternate;
    }
    .blob-1 {
      width: 480px; height: 480px;
      top: -120px; left: -120px;
      background: radial-gradient(circle, rgba(27,94,32,0.22) 0%, transparent 70%);
      animation-delay: 0s;
    }
    .blob-2 {
      width: 360px; height: 360px;
      bottom: -80px; right: -80px;
      background: radial-gradient(circle, rgba(249,168,37,0.14) 0%, transparent 70%);
      animation-delay: -4s;
    }
    .blob-3 {
      width: 260px; height: 260px;
      top: 40%; left: 60%;
      background: radial-gradient(circle, rgba(27,94,32,0.12) 0%, transparent 70%);
      animation-delay: -2s;
    }

    @keyframes blobFloat {
      from { transform: translate(0, 0) scale(1); }
      to   { transform: translate(24px, 16px) scale(1.08); }
    }

    /* ── Layout ── */
    .page {
      position: relative;
      z-index: 1;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 2rem 1.25rem;
    }

    /* ── Theme toggle ── */
    .theme-toggle-btn {
      position: fixed;
      top: 1.25rem;
      right: 1.25rem;
      z-index: 10;
      width: 40px; height: 40px;
      border-radius: 50%;
      background: var(--bg-card);
      border: 1px solid var(--border-g);
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 0;
      transition: background .3s, border-color .3s, transform .15s, box-shadow .3s;
      box-shadow: 0 2px 12px rgba(0,0,0,.25);
    }
    .theme-toggle-btn:hover {
      transform: scale(1.1);
      border-color: var(--gold);
    }
    .theme-toggle-btn::before {
      content: '';
      display: block;
      width: 16px;
      height: 16px;
      background-color: currentColor;
      -webkit-mask: var(--theme-toggle-icon) center / contain no-repeat;
      mask: var(--theme-toggle-icon) center / contain no-repeat;
      pointer-events: none;
    }
    .theme-toggle-btn > * {
      display: none !important;
    }
    [data-theme="dark"] .theme-toggle-btn {
      color: var(--gold);
    }
    [data-theme="light"] .theme-toggle-btn {
      color: var(--blue-l);
    }
    .theme-toggle-btn:focus-visible,
    .contact a:focus-visible {
      outline: 2px solid var(--gold);
      outline-offset: 3px;
    }

    /* ── Main card ── */
    .card {
      width: 100%;
      max-width: 580px;
      background: var(--bg-card);
      border: 1px solid var(--border-g);
      border-radius: 20px;
      padding: 3rem 2.5rem;
      text-align: center;
      box-shadow:
        0 0 0 1px rgba(27,94,32,0.08),
        0 24px 64px rgba(0,0,0,0.35),
        0 0 80px var(--green-glow);
      animation: cardIn .6s cubic-bezier(.22,.68,0,1.2) both;
    }

    @keyframes cardIn {
      from { opacity: 0; transform: translateY(28px) scale(.97); }
      to   { opacity: 1; transform: translateY(0)    scale(1); }
    }

    /* ── CTU Crest ── */
    .crest {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 72px; height: 72px;
      border-radius: 50%;
      background: linear-gradient(135deg, var(--ctu-green) 0%, var(--ctu-green-l) 100%);
      font-family: var(--ff-d);
      font-size: 22px;
      font-weight: 700;
      color: #fff;
      letter-spacing: .06em;
      margin: 0 auto 1.75rem;
      box-shadow:
        0 0 0 4px rgba(27,94,32,0.15),
        0 0 32px rgba(27,94,32,0.3);
      animation: crestPulse 3s ease-in-out infinite;
    }

    @keyframes crestPulse {
      0%, 100% { box-shadow: 0 0 0 4px rgba(27,94,32,0.15), 0 0 32px rgba(27,94,32,0.3); }
      50%       { box-shadow: 0 0 0 8px rgba(27,94,32,0.08), 0 0 48px rgba(27,94,32,0.45); }
    }

    /* ── Gear icon ── */
    .gear-wrap {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      margin-bottom: 1.5rem;
    }

    .gear {
      display: inline-block;
      font-size: 2rem;
      line-height: 1;
      animation: spinGear 5s linear infinite;
      filter: drop-shadow(0 0 8px rgba(249,168,37,0.5));
    }
    .gear svg {
      display: block;
      width: 1em;
      height: 1em;
    }
    .gear.reverse {
      animation-direction: reverse;
      animation-duration: 4s;
      font-size: 1.5rem;
    }

    @keyframes spinGear {
      from { transform: rotate(0deg); }
      to   { transform: rotate(360deg); }
    }

    /* ── Typography ── */
    .label-maintenance {
      font-family: var(--ff-b);
      font-size: 11px;
      font-weight: 700;
      letter-spacing: .18em;
      text-transform: uppercase;
      color: var(--gold);
      margin-bottom: .75rem;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
    }

    .label-maintenance::before,
    .label-maintenance::after {
      content: '';
      display: block;
      width: 28px;
      height: 1px;
      background: var(--gold);
      opacity: .5;
    }

    h1 {
      font-family: var(--ff-d);
      font-size: clamp(1.6rem, 5vw, 2.2rem);
      font-weight: 600;
      color: var(--text);
      line-height: 1.2;
      margin-bottom: .75rem;
      letter-spacing: .02em;
    }

    .subtitle {
      font-size: 15px;
      color: var(--text-2);
      line-height: 1.65;
      margin-bottom: 2rem;
      font-weight: 400;
    }

    /* ── Divider ── */
    .divider {
      width: 48px;
      height: 2px;
      background: linear-gradient(90deg, transparent, var(--ctu-gold), transparent);
      margin: 0 auto 2rem;
      border-radius: 2px;
    }

    /* ── ETA pill ── */
    .eta-wrap {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      background: var(--bg-inner);
      border: 1px solid var(--border-g);
      border-radius: 99px;
      padding: 10px 20px;
      font-size: 13px;
      font-weight: 600;
      color: var(--text-2);
      margin-bottom: 2rem;
    }

    .eta-dot {
      width: 8px; height: 8px;
      border-radius: 50%;
      background: var(--gold);
      animation: etaBlink 1.4s ease-in-out infinite;
      flex-shrink: 0;
    }

    @keyframes etaBlink {
      0%, 100% { opacity: 1; }
      50%       { opacity: .2; }
    }

    /* ── Progress bar ── */
    .progress-wrap {
      background: var(--bg-inner);
      border: 1px solid var(--border);
      border-radius: 99px;
      height: 6px;
      overflow: hidden;
      margin-bottom: 2.5rem;
    }

    .progress-bar {
      height: 100%;
      width: 65%;
      border-radius: 99px;
      background: linear-gradient(90deg, var(--ctu-green), var(--ctu-gold));
      animation: progressPulse 2.5s ease-in-out infinite alternate;
      position: relative;
    }

    .progress-bar::after {
      content: '';
      position: absolute;
      right: 0; top: 0; bottom: 0;
      width: 40px;
      background: linear-gradient(90deg, transparent, rgba(255,255,255,.4));
      border-radius: 99px;
      animation: shimmer 1.8s linear infinite;
    }

    @keyframes progressPulse {
      from { width: 55%; }
      to   { width: 75%; }
    }

    @keyframes shimmer {
      from { transform: translateX(-40px); opacity: 0; }
      50%  { opacity: 1; }
      to   { transform: translateX(40px);  opacity: 0; }
    }

    /* ── Info pills row ── */
    .info-row {
      display: flex;
      gap: 10px;
      justify-content: center;
      flex-wrap: wrap;
      margin-bottom: 2.5rem;
    }

    .info-pill {
      display: flex;
      align-items: center;
      gap: 6px;
      background: var(--bg-inner);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 10px 14px;
      font-size: 12px;
      color: var(--text-2);
      font-weight: 500;
      flex: 1;
      min-width: 140px;
      justify-content: center;
    }
    .info-pill svg {
      width: 18px;
      height: 18px;
      display: block;
      flex-shrink: 0;
    }

    .info-pill-icon {
      font-size: 16px;
      line-height: 1;
    }

    /* ── Contact section ── */
    .contact {
      border-top: 1px solid var(--border);
      padding-top: 1.75rem;
      font-size: 13px;
      color: var(--text-3);
      line-height: 1.6;
    }

    .contact a {
      color: var(--text-2);
      font-weight: 600;
      text-decoration: none;
      border-bottom: 1px solid transparent;
      transition: border-color .2s, color .2s;
    }
    .contact a:hover {
      color: var(--gold);
      border-bottom-color: var(--gold);
    }

    /* ── Brand footer ── */
    .brand-footer {
      margin-top: 2.5rem;
      font-family: var(--ff-d);
      font-size: 11px;
      letter-spacing: .12em;
      color: var(--text-3);
      text-transform: uppercase;
      opacity: .7;
    }

    /* ── Countdown timer (optional) ── */
    .countdown {
      display: flex;
      gap: 12px;
      justify-content: center;
      margin-bottom: 2rem;
      flex-wrap: wrap;
    }

    .countdown-unit {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 4px;
      min-width: 60px;
    }

    .countdown-num {
      font-family: var(--ff-d);
      font-size: 1.9rem;
      font-weight: 700;
      color: var(--text);
      background: var(--bg-inner);
      border: 1px solid var(--border-g);
      border-radius: 10px;
      width: 60px; height: 58px;
      display: flex;
      align-items: center;
      justify-content: center;
      letter-spacing: .04em;
    }

    .countdown-label {
      font-size: 10px;
      letter-spacing: .12em;
      text-transform: uppercase;
      color: var(--text-3);
      font-weight: 600;
    }

    .countdown-sep {
      font-family: var(--ff-d);
      font-size: 1.8rem;
      color: var(--gold);
      line-height: 58px;
      opacity: .7;
      animation: sepBlink 1s step-end infinite;
    }

    @keyframes sepBlink {
      0%, 100% { opacity: .7; }
      50%       { opacity: 0; }
    }

    /* ── Responsive ── */
    @media (max-width: 480px) {
      .card { padding: 2rem 1.5rem; border-radius: 16px; }
      h1 { font-size: 1.5rem; }
      .info-pill { min-width: 120px; font-size: 11px; }
      .countdown-num { width: 52px; height: 52px; font-size: 1.6rem; }
    }
  </style>
</head>
<body>

<div class="blob blob-1"></div>
<div class="blob blob-2"></div>
<div class="blob blob-3"></div>

<button class="theme-toggle-btn" id="themeBtn" aria-label="Toggle theme" title="Toggle theme"></button>

<div class="page">
  <div class="card">

    <!-- CTU crest -->
    <div class="crest">CTU</div>

    <!-- Spinning gears -->
    <div class="gear-wrap">
      <span class="gear reverse" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 8a4 4 0 100 8 4 4 0 000-8z"/>
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M4.5 12h2.1m10.8 0h2.1M12 4.5v2.1m0 10.8v2.1M6.8 6.8l1.5 1.5m7.4 7.4l1.5 1.5M17.2 6.8l-1.5 1.5M8.3 15.7l-1.5 1.5"/>
        </svg>
      </span>
      <span class="gear" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 8a4 4 0 100 8 4 4 0 000-8z"/>
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M4.5 12h2.1m10.8 0h2.1M12 4.5v2.1m0 10.8v2.1M6.8 6.8l1.5 1.5m7.4 7.4l1.5 1.5M17.2 6.8l-1.5 1.5M8.3 15.7l-1.5 1.5"/>
        </svg>
      </span>
      <span class="gear reverse gear--sm" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 8a4 4 0 100 8 4 4 0 000-8z"/>
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M4.5 12h2.1m10.8 0h2.1M12 4.5v2.1m0 10.8v2.1M6.8 6.8l1.5 1.5m7.4 7.4l1.5 1.5M17.2 6.8l-1.5 1.5M8.3 15.7l-1.5 1.5"/>
        </svg>
      </span>
    </div>

    <!-- Badge -->
    <div class="label-maintenance">Scheduled Maintenance</div>

    <!-- Headline -->
    <h1>ERMS is Under<br>Maintenance</h1>

    <!-- Message from config -->
    <p class="subtitle"><?= htmlspecialchars($message) ?></p>

    <div class="divider"></div>

    <?php if ($eta): ?>
    <!-- ETA pill -->
    <div class="eta-wrap">
      <div class="eta-dot"></div>
      <span>Estimated back online: <strong><?= htmlspecialchars($eta) ?></strong></span>
    </div>

    <!-- Live countdown (if ETA is parseable) -->
    <?php
      $eta_ts = strtotime($eta);
      if ($eta_ts && $eta_ts > time()):
    ?>
    <div class="countdown" id="countdown" data-target="<?= $eta_ts ?>">
      <div class="countdown-unit">
        <div class="countdown-num" id="cd-h">--</div>
        <div class="countdown-label">Hours</div>
      </div>
      <div class="countdown-sep">:</div>
      <div class="countdown-unit">
        <div class="countdown-num" id="cd-m">--</div>
        <div class="countdown-label">Minutes</div>
      </div>
      <div class="countdown-sep">:</div>
      <div class="countdown-unit">
        <div class="countdown-num" id="cd-s">--</div>
        <div class="countdown-label">Seconds</div>
      </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <!-- Progress bar -->
    <div class="progress-wrap">
      <div class="progress-bar"></div>
    </div>

    <!-- Info pills -->
    <div class="info-row">
      <div class="info-pill">
        <span class="info-pill-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 11V8a4 4 0 118 0v3m-9 0h10a2 2 0 012 2v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6a2 2 0 012-2z"/>
          </svg>
        </span>
        <span>Your data is safe</span>
      </div>
      <div class="info-pill">
        <span class="info-pill-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 2L4 14h6l-1 8 9-12h-6l1-8z"/>
          </svg>
        </span>
        <span>Performance upgrades</span>
      </div>
      <div class="info-pill">
        <span class="info-pill-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17H5l1.2-1.2A2 2 0 007 14.4V11a5 5 0 0110 0v3.4a2 2 0 00.8 1.6L19 17h-4"/>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10 19a2 2 0 004 0"/>
          </svg>
        </span>
        <span>Back soon</span>
      </div>
    </div>

    <!-- Contact -->
    <div class="contact">
      Need urgent assistance? Contact the system <br>
      <a href="https://portfolio-virid-omega-15.vercel.app/">Administrator</a>
    
    </div>

    <!-- Brand -->
    <div class="brand-footer">
      ERMS &nbsp;&middot;&nbsp; Cebu Technological University &mdash; Danao Campus
    </div>

  </div>
</div>

<script <?= csp_nonce_attr() ?>>
  // ── Theme toggle ─────────────────────────────────────────────
  (function() {
    var btn  = document.getElementById('themeBtn');
    var root = document.documentElement;

    function readTheme() {
      try {
        return localStorage.getItem('erms-theme') || 'dark';
      } catch (err) {
        return 'dark';
      }
    }

    function saveTheme(theme) {
      try {
        localStorage.setItem('erms-theme', theme);
      } catch (err) {}
    }

    var saved = readTheme();
    root.setAttribute('data-theme', saved);

    btn.addEventListener('click', function() {
      var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      saveTheme(next);
    });
  })();
</script>
</body>
</html>