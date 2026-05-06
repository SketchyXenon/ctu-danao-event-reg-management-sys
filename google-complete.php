<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/password_helper.php';
require_once __DIR__ . '/backend/consent_helper.php';
require_once __DIR__ . '/backend/google_oauth.php';
require_once __DIR__ . '/backend/student_academic_helper.php';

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

$pending = google_oauth_pending_profile();
if (empty($pending['sub']) || empty($pending['email']) || empty($pending['full_name'])) {
    $_SESSION['flash_error'] = 'Your Google sign-in session expired. Please try again.';
    $_SESSION['flash_error_type'] = 'info';
    header('Location: login');
    exit;
}

$fieldErrors = [];
$form = ['student_id' => '', 'department' => '', 'program' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $studentId = trim($_POST['student_id'] ?? '');
    $department = strtoupper(trim($_POST['department'] ?? ''));
    $program = strtoupper(trim($_POST['program'] ?? ''));
    $agreeTerms = !empty($_POST['agree_terms']);
    $form['student_id'] = $studentId;
    $form['department'] = $department;
    $form['program'] = $program;

    $existing = $pdo->prepare(
        "SELECT user_id, full_name, student_id, email, google_sub, role, is_active, terms_version, totp_enabled
           FROM users
          WHERE email = ?
          LIMIT 1"
    );
    $existing->execute([strtolower((string) $pending['email'])]);
    $existingUser = $existing->fetch(PDO::FETCH_ASSOC);

    if ($existingUser) {
        if ($existingUser['role'] !== 'student') {
            $fieldErrors['_general'] = 'This email already belongs to a non-student account.';
        } elseif (!$existingUser['is_active']) {
            $fieldErrors['_general'] = 'Your account has been deactivated by an administrator.';
        } else {
            if (!empty($existingUser['google_sub']) && !hash_equals((string) $existingUser['google_sub'], (string) $pending['sub'])) {
                $fieldErrors['_general'] = 'This Google account does not match the linked student profile.';
            } else {
                if (empty($existingUser['google_sub'])) {
                    $link = $pdo->prepare("UPDATE users SET google_sub = ? WHERE user_id = ?");
                    $link->execute([(string) $pending['sub'], (int) $existingUser['user_id']]);
                    $existingUser['google_sub'] = $pending['sub'];
                }

                $_SESSION['google_oauth_pending'] = $pending;
                google_oauth_log_user_in($pdo, $existingUser, 'dashboard');
            }
        }
    } else {
        if ($studentId === '') {
            $fieldErrors['student_id'] = 'Student ID is required.';
        } elseif (!preg_match('/^\d{7}$/', $studentId)) {
            $fieldErrors['student_id'] = 'Student ID must be exactly 7 digits.';
        }

        if ($department === '') {
            $fieldErrors['department'] = 'Department is required.';
        } elseif (!student_department_is_valid($department)) {
            $fieldErrors['department'] = 'Please choose a valid CTU department.';
        }

        if ($program === '') {
            $fieldErrors['program'] = 'Program is required.';
        } elseif ($department !== '' && !student_program_is_valid($department, $program)) {
            $fieldErrors['program'] = 'Please choose a valid program for the selected department.';
        }

        if (!$agreeTerms) {
            $fieldErrors['agree_terms'] = 'You must agree to the Terms & Conditions and Privacy Policy to continue.';
        }

        if (empty($fieldErrors)) {
            try {
                $checkStudentId = $pdo->prepare("SELECT 1 FROM users WHERE student_id = ? LIMIT 1");
                $checkStudentId->execute([$studentId]);
                if ($checkStudentId->fetchColumn()) {
                    $fieldErrors['student_id'] = 'This Student ID is already registered.';
                }
            } catch (PDOException $e) {
                error_log('google-complete.php student_id check: ' . $e->getMessage());
                $fieldErrors['_general'] = 'A server error occurred. Please try again.';
            }
        }

        if (empty($fieldErrors)) {
            try {
                $randomPassword = bin2hex(random_bytes(24));
                $hashedPassword = hash_password($randomPassword);
                $fullName = trim((string) $pending['full_name']);
                $email = strtolower((string) $pending['email']);

                $insert = $pdo->prepare(
                    "INSERT INTO users (full_name, student_id, department, program, email, google_sub, password, role, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'student', 1)"
                );
                $insert->execute([$fullName, $studentId, $department, $program, $email, (string) $pending['sub'], $hashedPassword]);
                $newUserId = (int) $pdo->lastInsertId();
                consent_record($pdo, $newUserId);

                $userStmt = $pdo->prepare(
                    "SELECT user_id, full_name, student_id, email, google_sub, password, role, is_active, failed_attempts, locked_until, terms_version, totp_enabled
                       FROM users
                      WHERE user_id = ?
                      LIMIT 1"
                );
                $userStmt->execute([$newUserId]);
                $newUser = $userStmt->fetch(PDO::FETCH_ASSOC);

                $_SESSION['google_oauth_pending'] = $pending;
                google_oauth_log_user_in($pdo, $newUser, 'dashboard');
            } catch (PDOException $e) {
                error_log('google-complete.php: ' . $e->getMessage());
                $fieldErrors['_general'] = 'A server error occurred. Please try again.';
            }
        }
    }
}

function google_complete_field_cls(string $name, array $errors): string
{
    return isset($errors[$name]) ? 'form-control is-error' : 'form-control';
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Finish Google Sign-In | ERMS - CTU Danao</title>
  <meta name="description" content="Finish setting up your CTU Danao ERMS account using Google.">
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">
  <link rel="stylesheet" href="assets/css/global.css">
</head>
<body class="auth-layout">
<button class="theme-toggle" id="themeToggle" aria-label="Toggle theme"></button>

<div class="auth-wrap">
  <aside class="auth-brand mode-student">
    <div class="brand-top">
      <div class="brand-crest">CTU</div>
      <h2 class="brand-title">Finish your<br><em>Google</em> account</h2>
      <p class="brand-desc">We verified your Google identity. Add your Student ID to finish your ERMS profile and start using the portal.</p>
      <ul class="brand-perks">
        <li><div class="perk-dot"></div> Use Google to sign in faster</li>
        <li><div class="perk-dot"></div> Keep your ERMS profile linked</li>
        <li><div class="perk-dot"></div> Register for campus events</li>
        <li><div class="perk-dot"></div> No separate password required</li>
      </ul>
    </div>
    <div class="brand-quote">
      <p>&ldquo;Small steps, done well, create strong systems.&rdquo;</p>
      <cite>&mdash; ERMS</cite>
    </div>
  </aside>

  <div class="auth-form-panel">
    <div class="auth-form-box">
      <a href="login" class="back-link">
        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        Back to login
      </a>

      <div class="form-heading">
        <h1>Finish Google Sign-In</h1>
        <p><?= htmlspecialchars($pending['email']) ?> is ready. Add your Student ID, department, and program to complete the account.</p>
      </div>

      <?php if (!empty($fieldErrors['_general'])): ?>
        <div class="alert alert-error" data-erms-notice data-erms-notice-title="Profile setup failed" data-erms-notice-message="<?= htmlspecialchars(strip_tags($fieldErrors['_general']), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
          <div><?= htmlspecialchars($fieldErrors['_general']) ?></div>
        </div>
      <?php endif; ?>

      <div class="google-summary">
        <strong><?= htmlspecialchars($pending['full_name']) ?></strong>
        <span><?= htmlspecialchars($pending['email']) ?></span>
      </div>

      <form method="POST" id="googleCompleteForm" novalidate>
        <?= csrf_token_field() ?>

        <div class="form-group">
          <label class="form-label" for="student_id">Student ID</label>
          <div class="input-wrap">
            <input type="text" name="student_id" id="student_id" class="<?= google_complete_field_cls('student_id', $fieldErrors) ?>" placeholder="3240000" value="<?= htmlspecialchars($form['student_id']) ?>" maxlength="7" required autocomplete="off">
            <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2"/></svg>
          </div>
          <?php if (isset($fieldErrors['student_id'])): ?>
            <div class="field-error"><?= htmlspecialchars($fieldErrors['student_id']) ?></div>
          <?php else: ?>
            <div class="input-hint">Use the 7-digit Student ID assigned by CTU Danao.</div>
          <?php endif; ?>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="department">Department</label>
            <div class="input-wrap">
              <select
                name="department"
                id="department"
                class="<?= google_complete_field_cls('department', $fieldErrors) ?> js-academic-department"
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
            <?php if (isset($fieldErrors['department'])): ?>
              <div class="field-error"><?= htmlspecialchars($fieldErrors['department']) ?></div>
            <?php else: ?>
              <div class="input-hint">Choose your CTU college first.</div>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label class="form-label" for="program">Program</label>
            <div class="input-wrap">
              <select
                name="program"
                id="program"
                class="<?= google_complete_field_cls('program', $fieldErrors) ?> js-academic-program"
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
            <?php if (isset($fieldErrors['program'])): ?>
              <div class="field-error"><?= htmlspecialchars($fieldErrors['program']) ?></div>
            <?php else: ?>
              <div class="input-hint">Programs change based on the department you choose.</div>
            <?php endif; ?>
          </div>
        </div>

        <div class="terms-check">
          <input type="checkbox" name="agree_terms" id="agreeTerms" value="1" <?= ($_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($_POST['agree_terms'])) ? 'checked' : '' ?>>
          <label for="agreeTerms">
            I agree to the
            <a href="terms" target="_blank">Terms &amp; Conditions</a>
            and <a href="privacy" target="_blank">Privacy Policy</a>
            of CTU Danao ERMS.
          </label>
        </div>
        <?php if (isset($fieldErrors['agree_terms'])): ?>
          <div class="field-error field-error--terms"><?= htmlspecialchars($fieldErrors['agree_terms']) ?></div>
        <?php endif; ?>

        <button type="submit" class="btn-submit student-btn">Create Account and Continue</button>
      </form>
    </div>
  </div>
</div>

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>
