<?php
// ============================================================
//  profile_2fa.php
//  Two-Factor Authentication Management
//  ERMS — Event Registration & Management System
//
//  FIXES vs previous version:
//    - Dead/broken double-execute on enroll_verify removed
//    - Admin and organizer roles are now ALLOWED (they need 2FA too)
//    - get_avatar_url() replaced with correct avatar_img()
//    - All CSS variables corrected to match ERMS global.css:
//        --card-bg   → --bg-card
//        --input-bg  → --bg-input
//        --primary   → --ctu-green
//        --text-muted→ --text-2
//    - Full ERMS page shell: sidebar, topbar, has-sidebar body class
//    - global.js + session_timeout_warning_html() included
//    - csp_nonce_attr() on all <script <?= csp_nonce_attr() > tags
//    - chunk_split() replaced with str_split() join (no trailing space)
//    - pending_secret hidden input removed (secret always read from DB)
//    - Role label in sidebar adapts to student / organizer / admin
// ============================================================
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/session_manager.php';
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/totp_helper.php';
require_once __DIR__ . '/backend/avatar_helper.php';

// All roles can manage their own 2FA
    require_login('login');

$user_id   = (int)$_SESSION['user_id'];
$full_name = $_SESSION['full_name'];
$email     = $_SESSION['email'];
$role      = $_SESSION['role'];

// Determine back-link and portal label based on role
$back_url = match($role) {
    'admin'     => 'admin/dashboard',
    'organizer' => 'organizer/profile',
    default     => 'profile',
};
$portal_label = match($role) {
    'admin'     => 'Admin Panel',
    'organizer' => 'Organizer Portal',
    default     => 'Student Portal',
};
$back_label = match($role) {
    'admin'     => 'Back to Admin',
    'organizer' => 'Back to Profile',
    default     => 'Back to Profile',
};

$success        = '';
$error          = '';
$show_qr        = false;
$show_backup    = false;
$backup_codes   = [];
$pending_secret = '';

// ── Fetch current 2FA status ──────────────────────────────────
$totp_status = totp_get_status($pdo, $user_id);

// ── Handle POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    // ── STEP 1: Start enrollment ──────────────────────────────
    if ($action === 'enroll_start') {
        $secret = totp_generate_secret();
        try {
            $pdo->prepare("DELETE FROM totp_pending WHERE user_id = ?")
                ->execute([$user_id]);
            $pdo->prepare("INSERT INTO totp_pending (user_id, secret) VALUES (?, ?)")
                ->execute([$user_id, $secret]);
            $pending_secret = $secret;
            $show_qr        = true;
        } catch (PDOException $e) {
            error_log('profile_2fa enroll_start: ' . $e->getMessage());
            $error = 'Could not start enrollment. Please try again.';
        }
    }

    // ── STEP 2: Verify first code and activate ────────────────
    elseif ($action === 'enroll_verify') {
        $code = trim($_POST['totp_code'] ?? '');
        $row  = null;

        try {
            $stmt = $pdo->prepare(
                "SELECT secret FROM totp_pending
                  WHERE user_id = ?
                    AND created_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
                  LIMIT 1"
            );
            $stmt->execute([$user_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('profile_2fa enroll_verify fetch: ' . $e->getMessage());
        }

        if (!$row) {
            $error = 'Enrollment session expired (30 min limit). Please start again.';
        } elseif (!totp_verify($row['secret'], $code)) {
            $pending_secret = $row['secret'];
            $show_qr        = true;
            $error          = 'Incorrect code. Check your authenticator app and try again — make sure your phone clock is accurate.';
        } else {
            try {
                $codes = totp_generate_backup_codes();
                $pdo->prepare(
                    "UPDATE users SET totp_secret = ?, totp_enabled = 1 WHERE user_id = ?"
                )->execute([$row['secret'], $user_id]);
                totp_save_backup_codes($pdo, $user_id, $codes['hashed']);
                $pdo->prepare("DELETE FROM totp_pending WHERE user_id = ?")
                    ->execute([$user_id]);
                $_SESSION['totp_verified'] = true;
                $totp_status  = totp_get_status($pdo, $user_id);
                $backup_codes = $codes['plain'];
                $show_backup  = true;
                $success      = 'Two-factor authentication is now active on your account.';
            } catch (PDOException $e) {
                error_log('profile_2fa enroll_verify save: ' . $e->getMessage());
                $error = 'Could not save 2FA settings. Please try again.';
            }
        }
    }

    // ── Disable 2FA ───────────────────────────────────────────
    elseif ($action === 'disable') {
        $code = trim($_POST['totp_code'] ?? '');
        try {
            $stmt = $pdo->prepare(
                "SELECT totp_secret FROM users WHERE user_id = ? AND totp_enabled = 1 LIMIT 1"
            );
            $stmt->execute([$user_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || !$row['totp_secret']) {
                $error = '2FA is not currently enabled on your account.';
            } elseif (!totp_verify($row['totp_secret'], $code)) {
                $error = 'Incorrect code. Enter the current 6-digit code from your authenticator app.';
            } else {
                $pdo->prepare(
                    "UPDATE users SET totp_secret = NULL, totp_enabled = 0 WHERE user_id = ?"
                )->execute([$user_id]);
                $pdo->prepare("DELETE FROM user_backup_codes WHERE user_id = ?")
                    ->execute([$user_id]);
                $totp_status = totp_get_status($pdo, $user_id);
                $success     = 'Two-factor authentication has been disabled.';
            }
        } catch (PDOException $e) {
            error_log('profile_2fa disable: ' . $e->getMessage());
            $error = 'A database error occurred. Please try again.';
        }
    }

    // ── Regenerate backup codes ───────────────────────────────
    elseif ($action === 'regen_backup') {
        try {
            $stmt = $pdo->prepare(
                "SELECT totp_secret FROM users WHERE user_id = ? AND totp_enabled = 1 LIMIT 1"
            );
            $stmt->execute([$user_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                $error = '2FA is not enabled on your account.';
            } else {
                $codes = totp_generate_backup_codes();
                totp_save_backup_codes($pdo, $user_id, $codes['hashed']);
                $backup_codes = $codes['plain'];
                $show_backup  = true;
                $success      = 'New backup codes generated. Your old codes are now invalid — save these somewhere safe.';
            }
        } catch (PDOException $e) {
            error_log('profile_2fa regen_backup: ' . $e->getMessage());
            $error = 'A database error occurred. Please try again.';
        }
    }
}

// Build QR data when showing the QR screen
if ($show_qr && $pending_secret) {
    $qr = totp_qr_url($email, $pending_secret);
}

$required = isset($_GET['required']) && $_GET['required'] === '1';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Two-Factor Authentication | CTU ERMS</title>
  <meta name="description" content="Manage two-factor authentication for your ERMS account.">
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="assets/img/favicon-16x16.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">
  <link rel="stylesheet" href="assets/css/global.css">
  <style>
    .tfa-wrap { max-width: 600px; }

    .tfa-required-banner {
      display: flex; align-items: flex-start; gap: 12px;
      background: rgba(249,168,37,0.10);
      border: 1px solid rgba(249,168,37,0.35);
      border-radius: 10px; padding: 14px 16px; margin-bottom: 1.5rem;
      color: var(--text); font-size: 14px; line-height: 1.5;
    }
    .tfa-required-banner svg { flex-shrink:0; color:var(--ctu-gold); margin-top:1px; }

    .tfa-status-row {
      display: flex; align-items: center; justify-content: space-between;
      background: var(--bg-card); border: 1px solid var(--border);
      border-radius: 10px; padding: 14px 18px; margin-bottom: 1.5rem;
    }
    .badge-on  { display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:999px;background:rgba(56,142,60,0.15);color:#66bb6a;font-size:13px;font-weight:600;border:1px solid rgba(56,142,60,0.25); }
    .badge-off { display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:999px;background:rgba(249,168,37,0.10);color:var(--ctu-gold);font-size:13px;font-weight:600;border:1px solid rgba(249,168,37,0.25); }
    .tfa-backup-count { font-size:13px; color:var(--text-2); }

    .tfa-steps { margin:1.25rem 0 1.5rem; display:flex; flex-direction:column; gap:12px; }
    .tfa-step  { display:flex; align-items:flex-start; gap:14px; }
    .tfa-step-num {
      flex-shrink:0; width:28px; height:28px; border-radius:50%;
      background:var(--ctu-green); color:#fff;
      display:flex; align-items:center; justify-content:center;
      font-size:13px; font-weight:600;
    }
    .tfa-step-text { font-size:14px; color:var(--text-2); padding-top:4px; line-height:1.5; }
    .tfa-step-text strong { color:var(--text); }

    .qr-section { text-align:center; margin:1.5rem 0; }
    .qr-section img {
      border:5px solid #fff; border-radius:12px;
      box-shadow:0 4px 20px rgba(0,0,0,0.3);
      display:block; margin:0 auto 1rem;
    }
    .qr-section p { font-size:14px; color:var(--text-2); margin-bottom:.75rem; }

    .secret-box {
      font-family:var(--ff-m); letter-spacing:.2em;
      background:var(--bg-input); border:1px solid var(--border);
      border-radius:8px; padding:12px 16px; font-size:15px;
      text-align:center; word-break:break-all;
      color:var(--text); margin:.75rem 0 1.5rem; user-select:all;
    }

    .tfa-code-input {
      width:100%; padding:14px; font-size:22px; letter-spacing:.35em;
      text-align:center; background:var(--bg-input);
      border:1.5px solid var(--border); border-radius:10px;
      color:var(--text); font-family:var(--ff-m);
      transition:border-color .15s, box-shadow .15s; box-sizing:border-box;
    }
    .tfa-code-input:focus {
      outline:none; border-color:var(--ctu-green); box-shadow:var(--input-shadow);
    }

    .backup-warning {
      background:rgba(249,168,37,0.10); border:1px solid rgba(249,168,37,0.30);
      border-radius:10px; padding:14px 16px; margin:1rem 0;
      font-size:14px; line-height:1.5;
    }
    .backup-warning strong { color:var(--ctu-gold); }

    .backup-grid { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin:1rem 0 1.25rem; }
    .backup-code-box {
      font-family:var(--ff-m); font-size:15px;
      background:var(--bg-input); border:1px solid var(--border);
      border-radius:8px; padding:10px 12px; text-align:center;
      letter-spacing:.12em; color:var(--text); user-select:all;
    }

    .tfa-divider { border:none; border-top:1px solid var(--border); margin:1.75rem 0; }

    .tfa-disable-wrap {
      background:var(--bg-card); border:1px solid var(--border); border-radius:10px; padding:16px 18px;
    }
    .tfa-disable-summary {
      display:flex; align-items:center; justify-content:space-between;
      cursor:pointer; font-size:14px; color:var(--text-2); list-style:none;
    }
    .tfa-disable-summary::-webkit-details-marker { display:none; }
    details[open] .tfa-disable-summary { color:var(--text); margin-bottom:1rem; }

    .tfa-regen-row {
      display:flex; align-items:center; justify-content:space-between;
      gap:12px; flex-wrap:wrap;
    }

    .btn-copy {
      background:transparent; color:var(--text-2); border:1px solid var(--border);
      padding:7px 14px; border-radius:8px; font-size:13px; font-weight:500;
      cursor:pointer; display:inline-flex; align-items:center; gap:6px; transition:all .15s;
    }
    .btn-copy:hover { background:var(--bg-hover); color:var(--text); }
    .btn-copy.copied { color:#66bb6a; border-color:rgba(56,142,60,0.3); }

    .form-group { margin:1rem 0; }
    .form-label { display:block; font-size:14px; font-weight:500; color:var(--text); margin-bottom:6px; }
    .form-hint  { font-size:12px; color:var(--text-3); margin-top:5px; }
    .btn-row    { display:flex; gap:10px; margin-top:1.25rem; flex-wrap:wrap; }
  </style>
</head>
<body class="has-sidebar">

<!-- ── Sidebar ──────────────────────────────────────────────── -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-row">
      <div class="brand-crest">CTU</div>
      <div class="brand-text">
        <h1>ERMS</h1>
        <p><?= htmlspecialchars($portal_label) ?></p>
      </div>
    </div>
  </div>
  <div class="sb-clock">
    <div class="sb-clock__time" id="sbTime">--:--:--</div>
    <div class="sb-clock__date" id="sbDate">--- --, ----</div>
  </div>
  <nav class="sidebar-nav">
    <div class="nav-label">Menu</div>
    <?php if ($role === 'admin'): ?>
      <a href="admin/dashboard" class="nav-item">
        <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
        Dashboard
      </a>
    <?php elseif ($role === 'organizer'): ?>
      <a href="organizer/dashboard" class="nav-item">
        <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
        Dashboard
      </a>
    <?php else: ?>
      <a href="dashboard" class="nav-item">
        <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
        Dashboard
      </a>
      <a href="events" class="nav-item">
        <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
        Browse Events
      </a>
      <a href="my-registrations" class="nav-item">
        <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
        My Registrations
      </a>
    <?php endif; ?>
    <div class="nav-label nav-label--section">Account</div>
    <a href="<?= htmlspecialchars($back_url) ?>" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
      My Profile
    </a>
    <a href="profile_2fa" class="nav-item active">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
      Two-Factor Auth
    </a>
  </nav>
  <div class="sidebar-footer">
    <div class="user-card">
      <div class="av-circle"><?= avatar_img($user_id, 36, $full_name) ?></div>
      <div class="user-info">
        <div class="name"><?= htmlspecialchars($full_name) ?></div>
        <div class="role"><?= htmlspecialchars(ucfirst($role)) ?></div>
      </div>
    </div>
    <a href="backend/logout" class="logout-btn">
      <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
      Sign Out
    </a>
  </div>
</aside>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<!-- ── Topbar ───────────────────────────────────────────────── -->
<header class="topbar">
  <button id="menuBtn" class="topbar-btn" aria-label="Toggle menu">
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
  </button>
  <div>
    <div class="topbar-title">Two-Factor Authentication</div>
    <div class="topbar-sub">Protect your account with a second verification step</div>
  </div>
  <div class="topbar-space"></div>
  <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
</header>

<!-- ── Main ─────────────────────────────────────────────────── -->
<main class="main">
  <div class="page">
    <div class="tfa-wrap">

      <!-- Back link -->
      <a href="<?= htmlspecialchars($back_url) ?>" class="back-link back-link--tfa">
        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        <?= htmlspecialchars($back_label) ?>
      </a>

      <!-- Required enrollment notice -->
      <?php if ($required && !$totp_status['enabled']): ?>
        <div class="tfa-required-banner">
          <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
          <div>
            <strong>2FA required for your role.</strong> As a <?= htmlspecialchars(ucfirst($role)) ?>,
            you must enable Two-Factor Authentication before accessing the portal. This takes about 2 minutes.
          </div>
        </div>
      <?php endif; ?>

      <!-- Alerts -->
      <?php if ($success): ?>
        <div class="alert alert-success" data-auto-dismiss data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="2FA updated" data-erms-notice-message="<?= htmlspecialchars(strip_tags($success), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
          <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
          <?= htmlspecialchars($success) ?>
        </div>
      <?php endif; ?>
      <?php if ($error): ?>
        <div class="alert alert-error" data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="2FA failed" data-erms-notice-message="<?= htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
          <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <!-- Status row -->
      <div class="tfa-status-row">
        <div>
          <div class="tfa-current-label">Current status</div>
          <?php if ($totp_status['enabled']): ?>
            <span class="badge-on">
              <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
              Enabled
            </span>
          <?php else: ?>
            <span class="badge-off">
              <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
              Not enabled
            </span>
          <?php endif; ?>
        </div>
        <?php if ($totp_status['enabled']): ?>
          <span class="tfa-backup-count">
            <?= (int)$totp_status['backup_remaining'] ?> of <?= BACKUP_CODE_COUNT ?> backup codes remaining
          </span>
        <?php endif; ?>
      </div>


      <!-- ══════════════════════════════════════════════════════
           SECTION A: Not enrolled, not in QR flow
           ══════════════════════════════════════════════════════ -->
      <?php if (!$totp_status['enabled'] && !$show_qr): ?>
        <div class="card">
          <div class="card-header">
            <div class="card-title">Enable Two-Factor Authentication</div>
            <div class="card-sub">Requires a free authenticator app on your phone</div>
          </div>
          <div class="card-body">
            <div class="tfa-steps">
              <div class="tfa-step">
                <div class="tfa-step-num">1</div>
                <div class="tfa-step-text">Install an authenticator app — <strong>Google Authenticator</strong>, <strong>Authy</strong>, or <strong>Microsoft Authenticator</strong> all work.</div>
              </div>
              <div class="tfa-step">
                <div class="tfa-step-num">2</div>
                <div class="tfa-step-text">Click <strong>Enable</strong> below to get a QR code to scan with your app.</div>
              </div>
              <div class="tfa-step">
                <div class="tfa-step-num">3</div>
                <div class="tfa-step-text">Enter the 6-digit code to confirm. You'll receive 8 backup codes — save them somewhere safe.</div>
              </div>
            </div>
            <form method="POST">
              <?= csrf_token_field() ?>
              <input type="hidden" name="action" value="enroll_start">
              <button type="submit" class="btn btn-primary">
                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                Enable Two-Factor Authentication
              </button>
            </form>
          </div>
        </div>
      <?php endif; ?>


      <!-- ══════════════════════════════════════════════════════
           SECTION B: QR code + verify form
           ══════════════════════════════════════════════════════ -->
      <?php if ($show_qr && isset($qr)): ?>
        <div class="card">
          <div class="card-header">
            <div class="card-title">Scan the QR Code</div>
            <div class="card-sub">Open your authenticator app and scan to add your account</div>
          </div>
          <div class="card-body">
            <div class="qr-section">
              <img src="<?= htmlspecialchars($qr['qr_img_url']) ?>" alt="2FA QR code" width="200" height="200" loading="eager">
              <p>Can't scan? Enter this key manually in your app:</p>
            </div>
            <div class="secret-box">
              <?= htmlspecialchars(implode(' ', str_split($pending_secret, 4))) ?>
            </div>
            <form method="POST">
              <?= csrf_token_field() ?>
              <input type="hidden" name="action" value="enroll_verify">
              <div class="form-group">
                <label class="form-label" for="totp_code">Enter the 6-digit code now shown in your app</label>
                <input type="text" name="totp_code" id="totp_code" class="tfa-code-input"
                       inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                       placeholder="000000" autocomplete="one-time-code" autofocus required>
                <div class="form-hint">The code refreshes every 30 seconds — enter it promptly after scanning.</div>
              </div>
              <div class="btn-row">
                <button type="submit" class="btn btn-primary">
                  <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                  Verify &amp; Activate 2FA
                </button>
                <a href="profile_2fa" class="btn btn-ghost">Cancel</a>
              </div>
            </form>
          </div>
        </div>
      <?php endif; ?>


      <!-- ══════════════════════════════════════════════════════
           SECTION C: Enrolled — backup codes + management
           ══════════════════════════════════════════════════════ -->
      <?php if ($totp_status['enabled']): ?>

        <!-- New backup codes (shown right after enrollment or regeneration) -->
        <?php if ($show_backup && !empty($backup_codes)): ?>
          <div class="card card--backup-highlight">
            <div class="card-body">
              <div class="backup-warning">
                <strong>Save your backup codes now</strong>
                <p class="backup-warning-desc">
                  These let you sign in if you lose your phone. Each code works <strong>once only</strong>.
                  Write them down or store them in a password manager.
                </p>
              </div>
              <div class="backup-grid">
                <?php foreach ($backup_codes as $bc): ?>
                  <div class="backup-code-box"><?= htmlspecialchars($bc) ?></div>
                <?php endforeach; ?>
              </div>
              <button type="button" class="btn-copy" id="copyCodesBtn" data-codes='<?= htmlspecialchars(json_encode($backup_codes, JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, "UTF-8") ?>'>
                <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                Copy all codes
              </button>
            </div>
          </div>
          
<script src="assets/js/profile-2fa.js" <?= csp_nonce_attr() ?>></script>
          <hr class="tfa-divider">
        <?php endif; ?>

        <!-- Regenerate backup codes -->
        <div class="card card--default-mb">
          <div class="card-body">
            <form method="POST">
              <?= csrf_token_field() ?>
              <input type="hidden" name="action" value="regen_backup">
              <div class="tfa-regen-row">
                <div>
                  <div class="tfa-regen-label">Backup codes</div>
                  <div class="tfa-regen-sub">
                    <?= (int)$totp_status['backup_remaining'] ?> of <?= BACKUP_CODE_COUNT ?> remaining
                  </div>
                </div>
                <button type="submit" class="btn btn-ghost btn-sm">
                  <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                  Regenerate
                </button>
              </div>
            </form>
          </div>
        </div>

        <!-- Disable 2FA -->
        <details class="tfa-disable-wrap">
          <summary class="tfa-disable-summary">
            <span class="tfa-disable-icon-row">
              <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>
              Disable Two-Factor Authentication
            </span>
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
          </summary>
          <form method="POST" class="tfa-disable-form">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="disable">
            <div class="form-group">
              <label class="form-label" for="totp_disable_code">Enter your current 6-digit authenticator code to confirm</label>
              <input type="text" name="totp_code" id="totp_disable_code" class="tfa-code-input tfa-code-input--narrow"
                     inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                     placeholder="000000" autocomplete="one-time-code" required>
              <div class="form-hint">This immediately removes 2FA and deletes all backup codes.</div>
            </div>
            <button type="submit" class="btn btn-danger">
              <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>
              Disable 2FA
            </button>
          </form>
        </details>

      <?php endif; ?>

    </div>
  </div>
</main>

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<?php echo session_timeout_warning_html('.'); ?>
</body>
</html>

