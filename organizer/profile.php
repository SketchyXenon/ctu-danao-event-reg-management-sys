<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/organizer_helpers.php';
require_once __DIR__ . '/../backend/session_manager.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/password_helper.php';
require_once __DIR__ . '/../backend/avatar_helper.php';
require_once __DIR__ . '/../backend/hibp_helper.php';
require_once __DIR__ . '/../backend/student_academic_helper.php';
require_once __DIR__ . '/../backend/profile_name_limit.php';
require_once __DIR__ . '/../backend/profile_cooldown_helper.php';
require_once __DIR__ . '/../backend/schema_compat.php';
organizer_only();

$organizer = current_user();
$org_id    = $organizer['id'];
$success   = '';
$error     = '';
$warning   = '';
$password_notice = 'Use at least 8 characters and include uppercase, lowercase, a number, and a special character.';
$profile_has_department = schema_column_exists($pdo, 'users', 'department');
$profile_has_profile_info_updated_at = schema_column_exists($pdo, 'users', 'profile_info_updated_at');
$profile_has_password_changed_at = schema_column_exists($pdo, 'users', 'password_changed_at');

$user_select = [
    'user_id',
    'full_name',
    'email',
    'google_sub',
    'role',
    'name_changed_at',
    'created_at',
];
if ($profile_has_department) {
    $user_select[] = 'department';
} else {
    $user_select[] = 'NULL AS department';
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

$user = $pdo->prepare(
    'SELECT ' . implode(', ', $user_select) . ' FROM users WHERE user_id = ?'
);
$user->execute([$org_id]);
$user = $user->fetch(PDO::FETCH_ASSOC);
$name_change_state = profile_name_change_state((string) ($user['name_changed_at'] ?? ''));
$profile_info_cooldown_state = profile_action_cooldown_state((string) ($user['profile_info_updated_at'] ?? ''), 'profile_info');
$password_cooldown_state = profile_action_cooldown_state((string) ($user['password_changed_at'] ?? ''), 'password');
$email_locked = true;
$department_label = student_department_label((string) ($user['department'] ?? ''));

/* Stats */
$stat_events = $stat_regs = 0;
try {
    $se = $pdo->prepare("SELECT COUNT(*) FROM events WHERE created_by = ?");
    $se->execute([$org_id]);
    $stat_events = (int)$se->fetchColumn();

    $sr = $pdo->prepare(
        "SELECT COUNT(*) FROM registrations r
         JOIN events e ON e.event_id = r.event_id WHERE e.created_by = ?"
    );
    $sr->execute([$org_id]);
    $stat_regs = (int)$sr->fetchColumn();
} catch (PDOException $e) { /* non-fatal */ }

/* Which tab to show after a POST */
$active_tab = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_info') {
        $new_name  = profile_normalize_name((string) ($_POST['full_name'] ?? ''));
        $new_email = trim($_POST['email']     ?? '');
        $new_department = $profile_has_department ? student_department_code((string) ($_POST['department'] ?? '')) : '';
        $current_name = profile_normalize_name((string) ($user['full_name'] ?? ''));
        $current_email = trim((string) ($user['email'] ?? ''));
        $current_department = student_department_code((string) ($user['department'] ?? ''));
        $name_changed = $new_name !== '' && strcasecmp($new_name, $current_name) !== 0;
        $department_changed = $profile_has_department && strcasecmp($new_department, $current_department) !== 0;
        $profile_info_has_changes = $name_changed || $department_changed || strcasecmp($new_email, $current_email) !== 0;
        $name_change_state = profile_name_change_state((string) ($user['name_changed_at'] ?? ''));
        $profile_info_cooldown_state = profile_action_cooldown_state((string) ($user['profile_info_updated_at'] ?? ''), 'profile_info');
        if (!$new_name) {
            $error = 'Full name is required.';
        } elseif ($profile_has_department && $new_department === '') {
            $error = 'Department is required.';
        } elseif ($profile_has_department && !student_department_is_valid($new_department)) {
            $error = 'Please choose a valid department.';
        } elseif (!$profile_info_has_changes) {
            $warning = 'No profile changes were detected.';
        } elseif (!$profile_info_cooldown_state['allowed']) {
            $warning = profile_action_cooldown_display_message($profile_info_cooldown_state);
        } elseif (strcasecmp($new_email, $current_email) !== 0) {
            $error = 'Email address changes are disabled for organizer accounts.';
        } elseif ($name_changed && !$name_change_state['allowed']) {
            $warning = profile_name_change_display_message($name_change_state);
        } else {
            if (!$error) {
                $update_fields = [];
                $update_params = [];
                if ($name_changed) {
                    $update_fields[] = 'full_name = ?';
                    $update_params[] = $new_name;
                    $update_fields[] = 'name_changed_at = NOW()';
                    $user['name_changed_at'] = date('Y-m-d H:i:s');
                }
                if ($profile_has_department && $department_changed) {
                    $update_fields[] = 'department = ?';
                    $update_params[] = $new_department;
                }
                if ($profile_has_profile_info_updated_at && $profile_info_has_changes) {
                    $update_fields[] = 'profile_info_updated_at = NOW()';
                }
                $update_params[] = $org_id;
                $pdo->prepare(
                    'UPDATE users SET ' . implode(', ', $update_fields) . ' WHERE user_id = ?'
                )->execute($update_params);
                $_SESSION['full_name'] = $new_name;
                $_SESSION['email']     = $current_email;
                if ($profile_has_department && $department_changed) {
                    $_SESSION['department'] = $new_department;
                }
                $user['full_name']     = $new_name;
                $user['email']         = $current_email;
                if ($profile_has_department && $department_changed) {
                    $user['department'] = $new_department;
                    $department_label = student_department_label($new_department);
                }
                $name_change_state = profile_name_change_state((string) ($user['name_changed_at'] ?? ''));
                if ($profile_has_profile_info_updated_at && $profile_info_has_changes) {
                    $user['profile_info_updated_at'] = date('Y-m-d H:i:s');
                    $profile_info_cooldown_state = profile_action_cooldown_state($user['profile_info_updated_at'], 'profile_info');
                }
                $success = 'Profile updated successfully.';
            }
        }
    }

    if ($action === 'change_password') {
        $active_tab = 'password';
        $current    = $_POST['current_password'] ?? '';
        $new_pw     = $_POST['password']         ?? '';
        $confirm    = $_POST['confirm_password'] ?? '';
        $password_cooldown_state = profile_action_cooldown_state((string) ($user['password_changed_at'] ?? ''), 'password');
        $fu = $pdo->prepare("SELECT password FROM users WHERE user_id = ?");
        $fu->execute([$org_id]);
        $fu = $fu->fetch();
        if (!verify_password($current, $fu['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (!$password_cooldown_state['allowed']) {
            $error = profile_action_cooldown_display_message($password_cooldown_state);
        } elseif (!validate_password_strength($new_pw)) {
            $error = $password_notice;
        } elseif ($new_pw !== $confirm) {
            $error = 'New passwords do not match.';
        } elseif (verify_password($new_pw, $fu['password'])) {
            $error = 'New password must be different from your current one.';
        } else {
            $hibp_pw = hibp_check_password($new_pw);
            if ($hibp_pw['should_block']) {
                $error = 'This password has appeared in data breaches '
                    . number_format($hibp_pw['count']) . ' times and cannot be used. '
                    . 'Please choose a unique password.';
            } else {
                $update_sql = "UPDATE users SET password = ?";
                $update_params = [hash_password($new_pw)];
                if ($profile_has_password_changed_at) {
                    $update_sql .= ", password_changed_at = NOW()";
                }
                $update_sql .= " WHERE user_id = ?";
                $update_params[] = $org_id;
                $pdo->prepare($update_sql)->execute($update_params);
                if ($profile_has_password_changed_at) {
                    $user['password_changed_at'] = date('Y-m-d H:i:s');
                    $password_cooldown_state = profile_action_cooldown_state($user['password_changed_at'], 'password');
                }
                $success = $hibp_pw['breached']
                    ? 'Password changed, but this password is still risky. '
                        . trim(strip_tags(hibp_warning_message($hibp_pw['count'])))
                    : 'Password changed successfully.';
            }
        }
    }

    // ── Remove custom avatar ───────────────────────────────
}

if ($warning === '' && !$name_change_state['allowed']) {
    $warning = profile_name_change_display_message($name_change_state);
}

// org_avatar_lg: used in the profile card (.org-profile-avatar--lg wrapper sizes it)
$org_avatar_lg = avatar_img($org_id, 72, $user['full_name']);
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Profile | ERMS Organizer</title>
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
  <link rel="stylesheet" href="../assets/css/global.css">
  <link rel="stylesheet" href="../assets/css/organizer.css">
</head>
<body class="has-org-sidebar">
<?php include 'partials/sidebar.php'; ?>

<header class="topbar">
  <button id="orgMenuToggle" class="topbar-btn">
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
    </svg>
  </button>
  <div>
    <div class="topbar-title">My Profile</div>
    <div class="topbar-subtitle">Manage your account details and password</div>
  </div>
  <div class="topbar-spacer"></div>
  <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
</header>

<main class="main">
  <div class="org-page org-page--profile">

    <!-- ── Identity sidebar ── -->
    <aside class="org-profile-aside">
      <div class="org-card">
        <div class="org-profile-aside-body">
          <div class="org-profile-avatar org-profile-avatar--lg">
            <?= $org_avatar_lg ?>
          </div>
          <div class="org-profile-name"><?= htmlspecialchars($user['full_name']) ?></div>
          <div class="org-profile-email"><?= htmlspecialchars($user['email']) ?></div>
          <span class="org-profile-role">Organizer</span>
          <div class="org-profile-department">Department: <?= htmlspecialchars($department_label ?: 'Not set') ?></div>
          <div class="org-profile-since">Member since <?= date('F Y', strtotime($user['created_at'])) ?></div>

          <div class="org-profile-stat-row">
            <a href="events" class="org-profile-stat-box">
              <span class="org-profile-stat-val"><?= number_format($stat_events) ?></span>
              <span class="org-profile-stat-lbl">Events</span>
            </a>
            <a href="registrations" class="org-profile-stat-box">
              <span class="org-profile-stat-val"><?= number_format($stat_regs) ?></span>
              <span class="org-profile-stat-lbl">Registrations</span>
            </a>
          </div>
        </div>
      </div>
    </aside>

    <!-- ── Forms column ── -->
    <div class="org-profile-forms">

      <?php if ($success): ?>
        <div class="org-alert org-alert--success">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
          </svg>
          <?= htmlspecialchars($success) ?>
        </div>
      <?php endif; ?>
      <?php if ($error): ?>
        <div class="org-alert org-alert--error">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>
      <?php if ($warning): ?>
        <div class="org-alert org-alert--warning">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
          </svg>
          <?= htmlspecialchars($warning) ?>
        </div>
      <?php endif; ?>

      <!-- Personal Information -->
      <div class="org-card org-card--mb">
        <div class="org-card-header">
          <div>
            <div class="org-card-title">Personal Information</div>
            <div class="org-card-sub">Update your name and department. Email stays locked, and confirmed changes are limited to once every 7 days.</div>
          </div>
        </div>
        <div class="org-card-body">
          <form method="POST"
                id="orgProfileInfoForm"
                data-org-confirm="Save these profile changes now?"
                data-org-confirm-title="Save profile updates"
                data-org-confirm-subtext="This will update your name or department and keep your email address locked. Changes are limited to once every 7 days.">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="update_info">
            <div class="org-modal-2col">
              <div class="org-field">
                <label class="org-label org-label--with-tip">
                  <span class="org-label__text">Full Name <span class="org-req">*</span></span>
                  <button type="button" class="org-tip" data-tip="Use your display name. Name changes are limited to once every 7 days.">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M12 8v4m0 8a10 10 0 100-20 10 10 0 000 20z"/>
                    </svg>
                  </button>
                </label>
                <input type="text" name="full_name" class="org-input<?= !$name_change_state['allowed'] ? ' is-readonly' : '' ?>"
                       value="<?= htmlspecialchars($user['full_name']) ?>"
                       <?= !$name_change_state['allowed'] ? 'readonly aria-readonly="true"' : '' ?> required autocomplete="name">
              </div>
              <?php if ($profile_has_department): ?>
                <div class="org-field">
                  <label class="org-label org-label--with-tip">
                    <span class="org-label__text">Department <span class="org-req">*</span></span>
                    <button type="button" class="org-tip" data-tip="Choose the department that matches your faculty assignment.">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M12 8v4m0 8a10 10 0 100-20 10 10 0 000 20z"/>
                      </svg>
                    </button>
                  </label>
                  <div class="org-select-wrap<?= !$profile_info_cooldown_state['allowed'] ? ' is-readonly' : '' ?>">
                    <select name="department" class="org-input" <?= !$profile_info_cooldown_state['allowed'] ? 'disabled aria-disabled="true"' : '' ?> required>
                      <option value="">Select department</option>
                      <?php foreach (student_department_options() as $dept_code => $dept_label): ?>
                        <option value="<?= htmlspecialchars($dept_code) ?>" <?= (string) ($user['department'] ?? '') === $dept_code ? 'selected' : '' ?>>
                          <?= htmlspecialchars($dept_label) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <?php if (!$profile_info_cooldown_state['allowed']): ?>
                    <input type="hidden" name="department" value="<?= htmlspecialchars((string) ($user['department'] ?? '')) ?>">
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
            <div class="org-field">
              <label class="org-label org-label--with-tip">
                <span class="org-label__text">Email Address <span class="org-req">*</span></span>
                <button type="button" class="org-tip" data-tip="Organizer email addresses are locked. Contact support if it needs updating.">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M12 8v4m0 8a10 10 0 100-20 10 10 0 000 20z"/>
                  </svg>
                </button>
              </label>
              <input type="email" name="email" class="org-input is-readonly"
                     value="<?= htmlspecialchars($user['email']) ?>"
                     readonly aria-readonly="true" autocomplete="email">
            </div>
            <div class="org-help<?= $profile_info_cooldown_state['allowed'] ? '' : ' org-help--warning' ?>">
              <?= htmlspecialchars($profile_info_cooldown_state['allowed']
                ? 'Profile updates are confirmed before saving and limited to once every 7 days.'
                : profile_action_cooldown_display_message($profile_info_cooldown_state)) ?>
            </div>
            <div class="org-form-footer">
              <button type="submit" class="org-btn org-btn--primary">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                Save Changes
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Change Password -->
      <div class="org-card">
        <div class="org-card-header">
          <div>
            <div class="org-card-title">Change Password</div>
            <div class="org-card-sub">Choose a strong password you don't use elsewhere. Password changes require confirmation and are limited to once every 7 days.</div>
          </div>
        </div>
        <div class="org-card-body">
          <form method="POST"
                data-org-confirm="Update your password now?"
                data-org-confirm-title="Change password"
                data-org-confirm-subtext="Enter your current password and choose a new one. Password changes are limited to once every 7 days.">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="org-field">
                <label class="org-label org-label--with-tip">
                  <span class="org-label__text">Current Password <span class="org-req">*</span></span>
                  <button type="button" class="org-tip" data-tip="Enter your existing password to confirm the change.">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M12 8v4m0 8a10 10 0 100-20 10 10 0 000 20z"/>
                  </svg>
                </button>
              </label>
              <div class="org-input-wrap">
                <input type="password" name="current_password" id="currentPw"
                       class="org-input" required autocomplete="current-password" placeholder="">
                <button type="button" class="org-pw-toggle js-org-pw-toggle"
                        data-toggle-input="currentPw" aria-label="Show password">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                  </svg>
                </button>
              </div>
            </div>

            <div class="org-modal-2col">
              <div class="org-field">
              <label class="org-label org-label--with-tip">
                  <span class="org-label__text">New Password <span class="org-req">*</span></span>
                  <button type="button" class="org-tip" data-tip="Use at least 8 characters with uppercase, lowercase, a number, and a special character.">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M12 8v4m0 8a10 10 0 100-20 10 10 0 000 20z"/>
                    </svg>
                  </button>
                </label>
                <div class="org-input-wrap">
                  <input type="password" name="password" id="newPw"
                         class="org-input js-org-pw-strength" required autocomplete="new-password"
                         placeholder="Min. 8 characters">
                  <button type="button" class="org-pw-toggle js-org-pw-toggle"
                          data-toggle-input="newPw" aria-label="Show password">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                    </svg>
                  </button>
                </div>
                <div class="org-pw-strength" id="pwStrength">
                  <div class="org-pw-bars">
                    <div class="org-pw-bar" id="bar0"></div>
                    <div class="org-pw-bar" id="bar1"></div>
                    <div class="org-pw-bar" id="bar2"></div>
                    <div class="org-pw-bar" id="bar3"></div>
                  </div>
                  <div class="org-pw-label" id="pwLabel">Weak</div>
                </div>
                <div class="org-help<?= $password_cooldown_state['allowed'] ? '' : ' org-help--warning' ?>">
                  <?= htmlspecialchars($password_cooldown_state['allowed']
                    ? 'Password changes are confirmed before saving and limited to once every 7 days.'
                    : profile_action_cooldown_display_message($password_cooldown_state)) ?>
                </div>
              </div>
              <div class="org-field">
                <label class="org-label org-label--with-tip">
                  <span class="org-label__text">Confirm New Password <span class="org-req">*</span></span>
                  <button type="button" class="org-tip" data-tip="Re-enter the new password exactly as typed above.">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16h.01M12 8v4m0 8a10 10 0 100-20 10 10 0 000 20z"/>
                    </svg>
                  </button>
                </label>
                <div class="org-input-wrap">
                  <input type="password" name="confirm_password" id="confirmPw"
                         class="org-input" required autocomplete="new-password" placeholder="Re-enter new password">
                </div>
              </div>
            </div>

            <div class="org-form-footer">
              <button type="submit" class="org-btn org-btn--primary">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
                Update Password
              </button>
            </div>
          </form>
        </div>
      </div>

    </div><!-- /org-profile-forms -->


  </div><!-- /org-page -->
</main>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<?= org_sidebar_js() ?>
<script src="../assets/js/organizer-profile.js" <?= csp_nonce_attr() ?>></script>
<?php echo session_timeout_warning_html(); ?>
</body>
</html>
