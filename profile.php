<?php
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/session_manager.php';
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/password_helper.php';
require_once __DIR__ . '/backend/avatar_helper.php';
require_once __DIR__ . '/backend/device_history_helper.php';
require_once __DIR__ . '/backend/totp_helper.php';
require_once __DIR__ . '/backend/hibp_helper.php';
require_once __DIR__ . '/backend/passkey_compat.php';
require_once __DIR__ . '/backend/profile_name_limit.php';
require_once __DIR__ . '/backend/profile_cooldown_helper.php';
require_once __DIR__ . '/backend/student_academic_helper.php';
require_once __DIR__ . '/backend/schema_compat.php';

require_login('login');
if ($_SESSION['role'] === 'admin')     { header('Location: admin/dashboard');     exit; }
if ($_SESSION['role'] === 'organizer') { header('Location: organizer/dashboard'); exit; }

$user_id   = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];
$success   = '';
$error     = '';
$warning   = '';
$active_tab = 'info';
$password_notice = 'Use at least 8 characters and include uppercase, lowercase, a number, and a special character.';
$passkey_status = passkey_compatibility_status();
$passkey_ready = passkey_available($pdo);
$passkey_credentials = [];

// ── Fetch current user ─────────────────────────────────────
// Initialize variables before the try block so the catch path
// never crashes with undefined variable errors (which produce a 500).
$profile_has_department = schema_column_exists($pdo, 'users', 'department');
$profile_has_program = schema_column_exists($pdo, 'users', 'program');
$profile_has_name_changed_at = schema_column_exists($pdo, 'users', 'name_changed_at');
$profile_has_profile_info_updated_at = schema_column_exists($pdo, 'users', 'profile_info_updated_at');
$profile_has_password_changed_at = schema_column_exists($pdo, 'users', 'password_changed_at');
$name_change_state = profile_name_change_state('');
$profile_info_cooldown_state = profile_action_cooldown_state('', 'profile_info');
$password_cooldown_state = profile_action_cooldown_state('', 'password');
$profile_form      = ['full_name' => '', 'email' => '', 'department' => '', 'program' => ''];
$email_locked      = false;
$department_label  = '';
$program_label     = '';
$reg_stats         = ['total' => 0, 'confirmed' => 0, 'upcoming' => 0];
$user = [
    'user_id'         => $user_id,
    'full_name'       => $full_name,
    'student_id'      => '',
    'department'      => '',
    'program'         => '',
    'email'           => '',
    'google_sub'      => null,
    'password'        => '',
    'role'            => 'student',
    'is_active'       => 1,
    'name_changed_at' => null,
    'profile_info_updated_at' => null,
    'password_changed_at' => null,
    'created_at'      => date('Y-m-d H:i:s'),
];

try {
$user_select = [
    'user_id',
    'full_name',
    'student_id',
    'email',
    'password',
    'role',
    'is_active',
    'created_at',
];

if ($profile_has_department) {
    $user_select[] = 'department';
} else {
    $user_select[] = 'NULL AS department';
}

if ($profile_has_program) {
    $user_select[] = 'program';
} else {
    $user_select[] = 'NULL AS program';
}

if (schema_column_exists($pdo, 'users', 'google_sub')) {
    $user_select[] = 'google_sub';
} else {
    $user_select[] = 'NULL AS google_sub';
}

if ($profile_has_name_changed_at) {
    $user_select[] = 'name_changed_at';
} else {
    $user_select[] = 'NULL AS name_changed_at';
}

if ($profile_has_profile_info_updated_at) {
    $user_select[] = 'profile_info_updated_at';
} else {
    $user_select[] = 'NULL AS profile_info_updated_at';
}

if ($profile_has_password_changed_at) {
    $user_select[] = 'password_changed_at';
} else {
    $user_select[] = 'NULL AS password_changed_at';
}

$user = $pdo->prepare('SELECT ' . implode(', ', $user_select) . ' FROM users WHERE user_id = ?');
$user->execute([$user_id]);
$user = $user->fetch(PDO::FETCH_ASSOC) ?: [
    'user_id' => $user_id,
    'full_name' => $full_name,
    'student_id' => '',
    'department' => '',
    'program' => '',
    'email' => '',
    'google_sub' => null,
    'password' => '',
    'role' => 'student',
    'is_active' => 1,
    'name_changed_at' => null,
    'profile_info_updated_at' => null,
    'password_changed_at' => null,
    'created_at' => date('Y-m-d H:i:s'),
];
$name_change_state = profile_name_change_state((string) ($user['name_changed_at'] ?? ''));
$profile_info_cooldown_state = profile_action_cooldown_state((string) ($user['profile_info_updated_at'] ?? ''), 'profile_info');
$password_cooldown_state = profile_action_cooldown_state((string) ($user['password_changed_at'] ?? ''), 'password');
$email_locked = !empty($user['google_sub']);
$profile_form = [
    'full_name'  => (string) ($user['full_name'] ?? ''),
    'email'      => (string) ($user['email'] ?? ''),
    'department'  => (string) ($user['department'] ?? ''),
    'program'     => (string) ($user['program'] ?? ''),
];
$department_label = student_department_label((string) ($user['department'] ?? ''));
$program_label = student_program_label((string) ($user['department'] ?? ''), (string) ($user['program'] ?? ''));

// ── Fetch registration stats for profile header ────────────
$reg_stats = $pdo->prepare(
    "SELECT
       COUNT(*) AS total,
       SUM(r.status = 'confirmed') AS confirmed,
       SUM(r.status != 'cancelled' AND e.date_time >= NOW()) AS upcoming
     FROM registrations r
     JOIN events e ON e.event_id = r.event_id
     WHERE r.user_id = ?"
);
$reg_stats->execute([$user_id]);
$reg_stats = $reg_stats->fetch(PDO::FETCH_ASSOC);
$passkey_credentials = [];
if ($passkey_ready) {
    try {
        $passkey_credentials = passkey_list_credentials($pdo, $user_id);
    } catch (Throwable $e) {
        error_log('profile.php passkey list skipped: ' . $e->getMessage());
        $passkey_credentials = [];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();  // no args — reads from $_POST automatically
    $action = $_POST['action'] ?? '';

    // ── Update profile info ────────────────────────────────
    if ($action === 'update_info') {
        $active_tab = 'info';
        $new_name   = profile_normalize_name((string) ($_POST['full_name'] ?? ''));
        $new_email  = trim($_POST['email']     ?? '');
        $supports_academic = $profile_has_department && $profile_has_program;
        $new_department = (string) ($user['department'] ?? '');
        $new_program    = $supports_academic ? (string) ($user['program'] ?? '') : (string) ($user['program'] ?? '');
        $current_name = profile_normalize_name((string) ($user['full_name'] ?? ''));
        $current_email = trim((string) ($user['email'] ?? ''));
        $profile_form = [
            'full_name'  => $new_name,
            'email'      => $email_locked ? $current_email : $new_email,
            'department' => $new_department,
            'program'    => $new_program,
        ];
        $name_changed = $new_name !== '' && strcasecmp($new_name, $current_name) !== 0;
        $profile_info_has_changes = $name_changed || strcasecmp($new_email, $current_email) !== 0;
        $name_change_state = profile_name_change_state($profile_has_name_changed_at ? (string) ($user['name_changed_at'] ?? '') : '');
        $profile_info_cooldown_state = profile_action_cooldown_state((string) ($user['profile_info_updated_at'] ?? ''), 'profile_info');

        if (!$new_name) {
            $error = 'Full name is required.';
        } elseif (!$profile_info_has_changes) {
            $warning = 'No profile changes were detected.';
        } elseif (!$profile_info_cooldown_state['allowed']) {
            $warning = profile_action_cooldown_display_message($profile_info_cooldown_state);
        } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif ($email_locked && strcasecmp($new_email, $current_email) !== 0) {
            $error = 'This email is tied to your Google sign-in and cannot be changed here.';
        } elseif ($supports_academic && $new_department === '') {
            $error = 'Your department is locked. Please contact admin if it is missing.';
        } elseif ($supports_academic && !student_department_is_valid($new_department)) {
            $error = 'Your department is locked to your official record. Please contact admin if it needs to change.';
        } elseif ($supports_academic && $new_program === '') {
            $error = 'Your program is locked. Please contact admin if it is missing.';
        } elseif ($supports_academic && !student_program_is_valid($new_department, $new_program)) {
            $error = 'Your program is locked to your official record. Please contact admin if it needs to change.';
        } elseif ($name_changed && $profile_has_name_changed_at && !$name_change_state['allowed']) {
            $warning = profile_name_change_display_message($name_change_state);
        } else {
            $email_to_save = $email_locked ? $current_email : $new_email;
            if (!$email_locked) {
                $check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND user_id != ?");
                $check->execute([$email_to_save, $user_id]);
                if ($check->fetchColumn() > 0) {
                    $error = 'That email is already in use by another account.';
                }
            }
            if (!$error) {
                $update_fields = ['full_name = ?', 'email = ?'];
                $update_params = [$new_name, $email_to_save];

                if ($supports_academic) {
                    $update_fields[] = 'department = ?';
                    $update_params[] = $new_department;
                }
                if ($name_changed && $profile_has_name_changed_at) {
                    $update_fields[] = 'name_changed_at = NOW()';
                }
                if ($profile_has_profile_info_updated_at && $profile_info_has_changes) {
                    $update_fields[] = 'profile_info_updated_at = NOW()';
                }

                $update_params[] = $user_id;
                $pdo->prepare(
                    'UPDATE users SET ' . implode(', ', $update_fields) . ' WHERE user_id = ?'
                )->execute($update_params);

                $_SESSION['full_name'] = $new_name;
                $_SESSION['email']     = $email_to_save;
                $full_name = $new_name;
                $user['full_name'] = $new_name;
                $user['email'] = $email_to_save;

                if ($supports_academic) {
                    $_SESSION['department'] = $new_department;
                    $user['department'] = $new_department;
                    $user['program']    = $new_program;
                    $department_label = student_department_label($new_department);
                    $program_label = student_program_label($new_department, $new_program);
                    $profile_form['department'] = $new_department;
                    $profile_form['program'] = $new_program;
                }

                if ($name_changed && $profile_has_name_changed_at) {
                    $user['name_changed_at'] = date('Y-m-d H:i:s');
                    $name_change_state = profile_name_change_state($user['name_changed_at']);
                }
                if ($profile_has_profile_info_updated_at && $profile_info_has_changes) {
                    $user['profile_info_updated_at'] = date('Y-m-d H:i:s');
                    $profile_info_cooldown_state = profile_action_cooldown_state($user['profile_info_updated_at'], 'profile_info');
                }

                $profile_form['email'] = $email_to_save;
                $profile_form['full_name'] = $new_name;
                $success = 'Profile updated successfully.';
            }
        }
    }

    // ── Change password ────────────────────────────────────
    if ($action === 'change_password') {
        $active_tab = 'password';
        $current    = $_POST['current_password']  ?? '';
        $new_pw     = $_POST['password']           ?? '';
        $confirm    = $_POST['confirm_password']   ?? '';
        $password_cooldown_state = profile_action_cooldown_state((string) ($user['password_changed_at'] ?? ''), 'password');

        if (!verify_password($current, $user['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (!$password_cooldown_state['allowed']) {
            $error = profile_action_cooldown_display_message($password_cooldown_state);
        } elseif (!validate_password_strength($new_pw)) {
            $error = $password_notice;
        } elseif ($new_pw !== $confirm) {
            $error = 'New passwords do not match.';
        } elseif (verify_password($new_pw, $user['password'])) {
            $error = 'New password must be different from your current one.';
        } else {
            // ── HIBP breach check ─────────────────────────────────────────
            $hibp_pw = hibp_check_password($new_pw);
            if ($hibp_pw['should_block']) {
                $error = 'This password has appeared in data breaches '
                    . number_format($hibp_pw['count']) . ' times and cannot be used. '
                    . 'Please choose a unique password.';
            } else {
                $hibp_warn = $hibp_pw['breached'] ? hibp_warning_message($hibp_pw['count']) : '';
                $update_sql = "UPDATE users SET password = ?";
                $update_params = [hash_password($new_pw)];
                if ($profile_has_password_changed_at) {
                    $update_sql .= ", password_changed_at = NOW()";
                }
                $update_sql .= " WHERE user_id = ?";
                $update_params[] = $user_id;
                $pdo->prepare($update_sql)->execute($update_params);
                if ($profile_has_password_changed_at) {
                    $user['password_changed_at'] = date('Y-m-d H:i:s');
                    $password_cooldown_state = profile_action_cooldown_state($user['password_changed_at'], 'password');
                }
                $success    = $hibp_warn
                    ? 'Password changed, but note: ' . strip_tags($hibp_warn)
                    : 'Password changed successfully.';
                $active_tab = 'info';
            }
        }
    }

}
} catch (PDOException $e) {
    error_log('profile.php: ' . $e->getMessage());
    $error = 'A database error occurred. Please try again.';
}

if ($warning === '' && !$name_change_state['allowed']) {
    $warning = profile_name_change_display_message($name_change_state);
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Profile | CTU ERMS</title>
  <meta name="description" content="Manage your CTU Danao ERMS profile and account settings.">

  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="assets/img/favicon-16x16.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">

  <!-- Font preconnect (reduces render-blocking DNS lookup) -->
  <link rel="stylesheet" href="assets/css/global.css">
</head>
<body class="has-sidebar">

<!-- ── Sidebar ────────────────────────────────────────────── -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-row">
      <div class="brand-crest">CTU</div>
      <div class="brand-text">
        <h1>ERMS</h1>
        <p>Student Portal</p>
      </div>
    </div>
  </div>
  <div class="sb-clock">
    <div class="sb-clock__time" id="sbTime">--:--:--</div>
    <div class="sb-clock__date" id="sbDate">--- --, ----</div>
  </div>
  <nav class="sidebar-nav">
    <div class="nav-label">Menu</div>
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
    <div class="nav-label nav-label--section">Account</div>
    <a href="profile" class="nav-item active">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
      My Profile
    </a>
    <a href="faq" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9a4 4 0 118 0c0 2.5-3 3.5-3 5m0 4h.01"/></svg>
      FAQ
    </a>
    <a href="index" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3"/></svg>
      Homepage
    </a>
  </nav>
  <div class="sidebar-footer">
    <div class="user-card">
      <div class="av-circle"><?= avatar_img($user_id, 36, $full_name) ?></div>
      <div class="user-info">
        <div class="name"><?= htmlspecialchars($full_name) ?></div>
        <div class="role">Student</div>
      </div>
    </div>
    <a href="backend/logout" class="logout-btn">
      <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
      Sign Out
    </a>
  </div>
</aside>

<!-- Sidebar backdrop (mobile) -->
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<!-- ── Topbar ──────────────────────────────────────────────── -->
<header class="topbar">
  <button id="menuBtn" class="topbar-btn" aria-label="Toggle menu">
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
  </button>
  <div>
    <div class="topbar-title">My Profile</div>
    <div class="topbar-sub">Manage your account settings</div>
  </div>
  <div class="topbar-space"></div>
  <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
</header>

<!-- ── Main ───────────────────────────────────────────────── -->
<main class="main">
  <div class="page">

    <?php if ($success): ?>
      <div class="alert alert-success" data-auto-dismiss data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Profile updated" data-erms-notice-message="<?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        <?= htmlspecialchars($success) ?>
      </div>
    <?php endif; ?>
<?php if ($error): ?>
      <div class="alert alert-error" data-auto-dismiss data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Profile update failed" data-erms-notice-message="<?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>
    <?php if ($warning): ?>
      <div class="alert alert-warning" data-auto-dismiss data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Profile notice" data-erms-notice-message="<?= htmlspecialchars($warning, ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <?= htmlspecialchars($warning) ?>
      </div>
    <?php endif; ?>

    <!-- Profile header card -->
    <div class="profile-hero">
      <div class="profile-avatar">
        <?= avatar_img($user_id, 72, $full_name) ?>
      </div>
      <div class="profile-hero-info">
        <div class="profile-name"><?= htmlspecialchars($user['full_name']) ?></div>
        <div class="profile-email"><?= htmlspecialchars($user['email']) ?></div>
        <div class="profile-meta">
          <?php if ($user['student_id']): ?>
            <span>
              <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
              ID: <?= htmlspecialchars($user['student_id']) ?>
            </span>
          <?php endif; ?>
          <span>
            <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
            Department: <?= htmlspecialchars($department_label ?: 'Not set') ?>
          </span>
          <?php if ($program_label): ?>
            <span>
              <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.5 4.21l9 0a2.5 2.5 0 012.5 2.5v10.58a2.5 2.5 0 01-2.5 2.5h-9a2.5 2.5 0 01-2.5-2.5V6.71a2.5 2.5 0 012.5-2.5z"/></svg>
              Program: <?= htmlspecialchars($program_label) ?>
            </span>
          <?php endif; ?>
          <span>
            <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            Member since <?= date('F Y', strtotime($user['created_at'])) ?>
          </span>
        </div>
      </div>
      <!-- Mini stats -->
      <div class="profile-stats">
        <div class="pstat">
          <div class="pstat-val"><?= (int)$reg_stats['total'] ?></div>
          <div class="pstat-lbl">Registered</div>
        </div>
        <div class="pstat">
          <div class="pstat-val"><?= (int)$reg_stats['confirmed'] ?></div>
          <div class="pstat-lbl">Confirmed</div>
        </div>
        <div class="pstat">
          <div class="pstat-val"><?= (int)$reg_stats['upcoming'] ?></div>
          <div class="pstat-lbl">Upcoming</div>
        </div>
      </div>
    </div>

    <!-- Two-column forms -->
    <div class="profile-grid">

      <!-- Personal Information -->
      <div class="card">
        <div class="card-header">
          <div>
            <div class="card-title">Personal Information</div>
            <div class="card-sub">Update your name and email address. Changes require confirmation and are limited to once every 7 days.</div>
          </div>
        </div>
        <div class="card-body">
          <form method="POST" action="profile" data-confirm-form="Save these profile changes now? You can only update profile information once every 7 days.">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="update_info">

            <div class="form-group">
              <label class="form-label form-label--with-tip" for="full_name">
                <span class="form-label__text">Full Name</span>
                <button type="button" class="field-tip" data-tip="Use your legal name. Name changes are limited for account safety.">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M12 8v4m0 8a10 10 0 100-20 10 10 0 000 20z"/>
                  </svg>
                </button>
              </label>
              <div class="input-wrap">
                <input type="text" name="full_name" id="full_name" class="form-control<?= !$name_change_state['allowed'] ? ' is-readonly' : '' ?>"
                  value="<?= htmlspecialchars($profile_form['full_name']) ?>" <?= !$name_change_state['allowed'] ? 'readonly aria-readonly="true"' : '' ?> required>
                <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
              </div>
              <?php if (!$name_change_state['allowed']): ?>
                <div class="input-hint input-hint--warning"><?= htmlspecialchars(profile_name_change_display_message($name_change_state)) ?></div>
              <?php endif; ?>
            </div>

            <div class="form-group">
              <label class="form-label form-label--with-tip" for="email">
                <span class="form-label__text">Email Address</span>
                <button type="button" class="field-tip" data-tip="This email is used for login and account notifications. If linked to Google sign-in, it stays locked.">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M12 8v4m0 8a10 10 0 100-20 10 10 0 000 20z"/>
                  </svg>
                </button>
              </label>
              <div class="input-wrap">
                <input type="email" name="email" id="email" class="form-control<?= $email_locked ? ' is-readonly' : '' ?>"
                  value="<?= htmlspecialchars($profile_form['email']) ?>"
                  <?= $email_locked ? 'readonly aria-readonly="true"' : 'required' ?>>
                <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/></svg>
              </div>
            </div>

            <div class="form-row">
              <div class="form-group">
                <label class="form-label form-label--with-tip" for="department">
                  <span class="form-label__text">Department</span>
                  <button type="button" class="field-tip" data-tip="This helps keep your academic profile organized. Choose the college that matches your record.">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M12 8v4m0 8a10 10 0 100-20 10 10 0 000 20z"/>
                    </svg>
                  </button>
                </label>
                <div class="input-wrap">
                  <input type="hidden" name="department" value="<?= htmlspecialchars($profile_form['department']) ?>">
                  <input
                    type="text"
                    id="department_display"
                    class="form-control is-readonly"
                    value="<?= htmlspecialchars($department_label ?: 'Not set') ?>"
                    readonly
                    aria-readonly="true"
                  >
                </div>
              </div>

              <div class="form-group">
                <label class="form-label form-label--with-tip" for="program_display">
                  <span class="form-label__text">Program</span>
                  <button type="button" class="field-tip" data-tip="Your official program is locked to your student record. Contact admin if it needs to be corrected.">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M12 8v4m0 8a10 10 0 100-20 10 10 0 000 20z"/>
                    </svg>
                  </button>
                </label>
                <div class="input-wrap">
                  <input type="hidden" name="program" value="<?= htmlspecialchars($profile_form['program']) ?>">
                  <input
                    type="text"
                    id="program_display"
                    class="form-control is-readonly"
                    value="<?= htmlspecialchars($program_label ?: 'Not set') ?>"
                    readonly
                    aria-readonly="true"
                  >
                </div>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label form-label--with-tip" for="student_id_display">
                <span class="form-label__text">Student ID</span>
                <button type="button" class="field-tip" data-tip="This is your official student ID and cannot be edited here.">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M8 7h8M6 4h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2z"/>
                  </svg>
                </button>
              </label>
              <div class="input-wrap">
                <input type="text" id="student_id_display" class="form-control is-readonly"
                  value="<?= htmlspecialchars($user['student_id'] ?? '—') ?>"
                  readonly aria-readonly="true">
                <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h10M7 11h10M7 15h6M5 4h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z"/>
                </svg>
              </div>
            </div>

            <div class="input-hint<?= $profile_info_cooldown_state['allowed'] ? '' : ' input-hint--warning' ?>">
              <?= htmlspecialchars($profile_info_cooldown_state['allowed']
                ? 'Profile updates are confirmed before saving and limited to once every 7 days.'
                : profile_action_cooldown_display_message($profile_info_cooldown_state)) ?>
            </div>

            <button type="submit" class="btn btn-primary btn-block-form">Save Changes</button>
          </form>
        </div>
      </div>

      <!-- Change Password -->
      <div class="card">
        <div class="card-header">
          <div>
            <div class="card-title">Change Password</div>
            <div class="card-sub">Choose a strong, unique password. Password changes require confirmation and are limited to once every 7 days.</div>
          </div>
        </div>
        <div class="card-body">
          <form method="POST" action="profile" data-confirm-form="Update your password now? You can only change it again once every 7 days.">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
              <label class="form-label" for="current_password">Current Password</label>
              <div class="input-wrap">
                <input type="password" name="current_password" id="current_password" class="form-control"
                  placeholder="Enter current password" required>
                <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                <button type="button" class="pw-toggle" id="pwToggle">
                  <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                </button>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label" for="password">New Password</label>
              <div class="input-wrap">
                <input type="password" name="password" id="password" class="form-control"
                  placeholder="Min. 8 characters" required>
                <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                <button type="button" class="pw-toggle" id="pwToggle1">
                  <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                </button>
              </div>
              <div class="pw-strength"><div class="pw-strength-bar" id="strengthBar"></div></div>
              <div class="input-hint" id="strengthLabel"><?= htmlspecialchars($password_notice) ?></div>
              <div class="input-hint<?= $password_cooldown_state['allowed'] ? '' : ' input-hint--warning' ?>">
                <?= htmlspecialchars($password_cooldown_state['allowed']
                  ? 'Password changes are confirmed before saving and limited to once every 7 days.'
                  : profile_action_cooldown_display_message($password_cooldown_state)) ?>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label" for="confirm_password">Confirm New Password</label>
              <div class="input-wrap">
                <input type="password" name="confirm_password" id="confirm_password" class="form-control"
                  placeholder="Re-enter new password" required>
                <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
              </div>
              <div class="input-hint" id="confirmHint"></div>
            </div>

            <button type="submit" class="btn btn-outline btn-block-form">Update Password</button>
          </form>
        </div>
      </div>

    </div><!-- /profile-grid -->

    <!-- ── Security row: 2FA + Login History ─────────────── -->
    <div class="profile-grid profile-grid--security">

      <!-- Two-Factor Authentication card -->
      <div class="card">
        <div class="card-header">
          <div>
            <div class="card-title">Two-Factor Authentication</div>
            <div class="card-sub">Add a second layer of security at login</div>
          </div>
        </div>
        <div class="card-body">
          <?php
          $totp_status = totp_get_status($pdo, $user_id);
          $passkey_status = passkey_compatibility_status();
          if ($totp_status['enabled']): ?>
            <div class="tfa-inline-row">
              <span class="badge-2fa badge-2fa--on">Enabled</span>
              <span class="tfa-backup-hint"><?= $totp_status['backup_remaining'] ?> backup codes remaining</span>
            </div>
          <?php else: ?>
            <div class="tfa-inline-row">
              <span class="badge-2fa badge-2fa--off">Not enabled</span>
            </div>
            <p class="tfa-desc">2FA protects your account even if your password is leaked. Takes 2 minutes to set up.</p>
          <?php endif; ?>
          <div class="mr-warning" style="margin-top:0; margin-bottom:14px;">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/></svg>
            <div>
              <strong>Passkey readiness:</strong>
              <?php if ($passkey_status['environment_ready']): ?>
                This environment is compatible with passkeys.
                <?php if ($passkey_status['feature_enabled']): ?>
                  <?= $passkey_ready ? 'The feature can be used now.' : 'Install the passkey migration to activate it.' ?>
                <?php else: ?>
                  The feature is still switched off in config.
                <?php endif; ?>
              <?php else: ?>
                Passkeys are not ready yet.
                <?= htmlspecialchars(implode(' ', $passkey_status['reasons'])) ?>
              <?php endif; ?>
            </div>
          </div>
          <a href="profile_2fa" class="btn btn-outline btn-block-form">
            <?= $totp_status['enabled'] ? 'Manage Two-Factor Authentication' : 'Enable Two-Factor Authentication' ?> →
          </a>
        </div>
      </div>

      <!-- Recent Login Activity card -->
      <div class="card">
        <div class="card-header">
          <div>
            <div class="card-title">Recent Login Activity</div>
            <div class="card-sub">Last 5 sign-ins to your account</div>
          </div>
        </div>
        <div class="card-body">
          <?php $login_history = device_history_get($pdo, $user_id, 5); ?>
          <?php if (empty($login_history)): ?>
            <p class="login-history-empty">No login history recorded yet.</p>
          <?php else: ?>
            <div class="login-history-list">
              <?php foreach ($login_history as $entry): ?>
                <div class="login-history-entry">
                  <div>
                    <div class="login-entry-device">
                      <?= htmlspecialchars($entry['browser']) ?> on <?= htmlspecialchars($entry['os']) ?>
                      <?php if ($entry['is_new_ip']): ?>
                        <span class="badge-new-location">New location</span>
                      <?php endif; ?>
                    </div>
                    <div class="login-entry-meta">
                      <?= htmlspecialchars($entry['ip_address']) ?> &nbsp;·&nbsp;
                      <?= date('M j, Y g:i A', strtotime($entry['logged_at'])) ?>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div><!-- /security row -->

    <!-- Passkeys -->
    <div class="card avatar-card">
      <div class="card-header">
        <div>
          <div class="card-title">Passkeys</div>
          <div class="card-sub">Sign in with your device instead of a password</div>
        </div>
      </div>
      <div class="card-body">
        <div class="mr-warning" style="margin-top:0;">
          <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/></svg>
          <div>
            <strong>Compatibility check:</strong>
            <?php if ($passkey_status['environment_ready']): ?>
              Your environment can support passkeys.
              <?php if ($passkey_status['feature_enabled']): ?>
                <?= $passkey_ready ? 'You can enroll one now.' : 'Install the passkey migration to activate the feature.' ?>
              <?php else: ?>
                Turn on PASSKEYS_ENABLED in config.php to activate the feature.
              <?php endif; ?>
            <?php else: ?>
              Passkeys are not ready yet. <?= htmlspecialchars(implode(' ', $passkey_status['reasons'])) ?>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($passkey_ready): ?>
          <div class="form-group">
            <label class="form-label" for="passkey_label">Passkey label</label>
            <div class="input-wrap">
              <input type="text" id="passkey_label" class="form-control" placeholder="Optional name for this device">
              <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            </div>
          </div>

          <button type="button" class="btn btn-primary btn-block-form" id="addPasskeyBtn">Add Passkey</button>
          <div class="input-hint" id="passkeyStatusHint">Register a passkey on this device or sync-enabled account.</div>

          <div style="margin-top:18px;">
            <div class="card-sub" style="margin-bottom:10px;">Registered passkeys</div>
            <div class="login-history-list" id="passkeyList">
              <?php if (empty($passkey_credentials)): ?>
                <div class="login-history-empty">No passkeys saved yet.</div>
              <?php else: ?>
                <?php foreach ($passkey_credentials as $cred): ?>
                  <div class="login-history-entry" data-credential-id="<?= htmlspecialchars($cred['credential_id']) ?>">
                    <div>
                      <div class="login-entry-device">
                        <?= htmlspecialchars($cred['label'] ?: 'Passkey') ?>
                        <?php if (!empty($cred['last_used_at'])): ?>
                          <span class="badge-2fa badge-2fa--on" style="padding:2px 8px;font-size:11px;">Active</span>
                        <?php endif; ?>
                      </div>
                      <div class="login-entry-meta">
                        Added <?= date('M j, Y', strtotime($cred['created_at'])) ?>
                        <?php if (!empty($cred['last_used_at'])): ?>
                          &nbsp;·&nbsp; Last used <?= date('M j, Y g:i A', strtotime($cred['last_used_at'])) ?>
                        <?php endif; ?>
                      </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-danger passkey-delete-btn" data-credential-id="<?= htmlspecialchars($cred['credential_id']) ?>">Remove</button>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>

  </div>
</main>

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="assets/js/passkey.js" <?= csp_nonce_attr() ?>></script>
<?php if ($passkey_ready): ?>

<script src="assets/js/profile-passkeys.js" <?= csp_nonce_attr() ?>></script>
<?php endif; ?>

<?php echo session_timeout_warning_html('.'); ?>
</body>
</html>
