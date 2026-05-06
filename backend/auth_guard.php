<?php

require_once __DIR__ . '/security_headers.php';
require_once __DIR__ . '/csrf_helper.php';
require_once __DIR__ . '/consent_helper.php';
require_once __DIR__ . '/totp_helper.php';

// Load config if not already loaded
if (!defined('APP_HTTPS')) {
    require_once __DIR__ . '/../config.php';
}

// ── Auto-detect HTTPS — moved up so session can use it ────────
// Works on localhost and live HTTPS / reverse-proxy setups.
$_is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
          || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
          || APP_HTTPS;

// ── Configure and start session FIRST ─────────────────────────
// CRITICAL: session_start() MUST happen before any $_SESSION read,
// including the landing checkpoint check below. Previously this block
// was placed AFTER the checkpoint logic, which meant $_SESSION was
// always empty when the checkpoint ran — causing an infinite redirect
// loop between index.php ↔ cloudflare-check.php.
if (session_status() === PHP_SESSION_NONE) {
    // These ini_set calls must run BEFORE session_start()
    ini_set('session.cookie_httponly',  1);
    ini_set('session.cookie_secure',    $_is_https ? 1 : 0);
    ini_set('session.use_strict_mode',  1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_samesite',  'Lax');
    ini_set('session.cookie_lifetime',  0);
    // session_set_cookie_params as well for PHP 7.3+ compatibility
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => (bool)$_is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!defined('SESSION_IDLE_TIMEOUT')) define('SESSION_IDLE_TIMEOUT',  30 * 60);
if (!defined('SESSION_ABSOLUTE_MAX'))  define('SESSION_ABSOLUTE_MAX',  8 * 3600);

// ── Maintenance mode gate ─────────────────────────────────────
// Shows maintenance.php and exits if MAINTENANCE_MODE = true in config.php.
// Admins with the bypass cookie are let through silently.
require_once __DIR__ . '/maintenance_guard.php';

// ── Landing checkpoint gate ────────────────────────────────────
// All unauthenticated requests must pass the Cloudflare landing checkpoint
// (cloudflare-check.php) before accessing any other page, except:
//   - cloudflare-check.php itself
//   - Turnstile/captcha verification endpoints
//   - Public assets (CSS/JS/images) and API endpoints that are explicitly open
// This prevents direct access to login/register/etc. and helps mitigate
// credential stuffing/brute-force and basic DDoS by forcing a challenge page.
$basename = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
$is_checkpoint_page     = ($basename === 'cloudflare-check.php');
$is_login_page          = ($basename === 'login.php');
$is_register_page       = ($basename === 'register.php');
$is_forgot_page         = ($basename === 'forgot-password.php');
$is_org_register_page   = ($basename === 'register.php' && strpos($_SERVER['SCRIPT_FILENAME'], 'organizer' . DIRECTORY_SEPARATOR . 'register.php') !== false);
$is_verify_page         = ($basename === 'verify-email.php' || $basename === 'verify-2fa.php');
$is_public_post_endpoint = ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($basename, ['google-auth.php', 'google-complete.php']));

// Allow checkpoint + already-logged-in users
// These now read correctly because session_start() has already been called above.
$has_landing_pass         = !empty($_SESSION['landing_checkpoint_passed_at']);
$is_logged_in             = isset($_SESSION['user_id']);
$skip_landing_checkpoint  = function_exists('app_is_local_request') && app_is_local_request();

// If not checkpoint page and not logged in and no landing pass, and not a public asset,
// require landing checkpoint first.
if (!$skip_landing_checkpoint && !$is_checkpoint_page && !$is_logged_in && !$has_landing_pass) {
    if (!$is_verify_page && !$is_org_register_page && !$is_public_post_endpoint) {
        $ext      = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
        $is_asset = in_array($ext, ['css','js','png','jpg','jpeg','gif','ico','svg','woff','woff2','ttf','eot']);

        if (!$is_asset) {
            $checkpoint_url = '';

            if (defined('APP_BASE_URL') && APP_BASE_URL !== '') {
                $checkpoint_url = APP_BASE_URL . '/cloudflare-check';
            } else {
                $checkpoint_url = 'cloudflare-check';
            }

            // Verify the file exists (check the .php version)
            $file_path = __DIR__ . '/../cloudflare-check.php';

            if (file_exists($file_path)) {
                $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? '';
                header('Location: ' . $checkpoint_url);
                exit();
            } else {
                // Fallback if file is missing
                error_log("CRITICAL: cloudflare-check.php not found at " . $file_path);
                header('Location: /');
                exit();
            }
        }
    }
}


// ── Helper: get the correct login URL for a role ───────────────
// Used when kicking a user back to login on timeout/unauthorized.
function _erms_login_url_for_role(string $base_path = '..'): string
{
    $role = $_SESSION['role'] ?? '';
    if ($role === 'organizer') {
        return $base_path . '/login?mode=organizer';
    }
    // Students and unknowns go to default login
    return $base_path . '/login';
}


// ── Helper: get the correct dashboard URL for a role ──────────
function _erms_dashboard_url_for_role(string $base_path = '..'): string
{
    $role = $_SESSION['role'] ?? '';
    if ($role === 'admin')     return $base_path . '/admin/dashboard';
    if ($role === 'organizer') return $base_path . '/organizer/dashboard';
    return $base_path . '/dashboard';
}


function session_check_and_redirect(string $login_url): void
{
    if (!isset($_SESSION['user_id'])) return;

    $now = time();

    // ── Idle timeout ───────────────────────────────────────────
    if (isset($_SESSION['last_activity']) && ($now - $_SESSION['last_activity']) > SESSION_IDLE_TIMEOUT) {
        session_unset();
        session_destroy();
        header("Location: {$login_url}?session=timeout");
        exit();
    }

    // ── Absolute session max ───────────────────────────────────
    if (isset($_SESSION['created_at']) && ($now - $_SESSION['created_at']) > SESSION_ABSOLUTE_MAX) {
        session_unset();
        session_destroy();
        header("Location: {$login_url}?session=expired");
        exit();
    }

    // ── Live account-status check ──────────────────────────────
    // Check is_active in the DB on every request. This ensures that
    // when an admin deactivates an account, the user is kicked out
    // immediately on their next page load rather than staying logged
    // in until their session naturally expires.
    //
    // We throttle this to once every 60 seconds to avoid a DB query
    // on every single page load — still instant in practice.
    $last_check = $_SESSION['_active_check'] ?? 0;
    if (($now - $last_check) >= 60) {
        global $pdo;
        if (isset($pdo)) {
            try {
                // Fetch is_active; also fetch sessions_invalidated_at if the column
                // exists (added in 007_security_upgrade.sql step 1b).
                // We use a safe fallback query to avoid a fatal 500 if the DB
                // migration hasn't been run yet on an existing install.
                try {
                    $chk = $pdo->prepare(
                        "SELECT is_active, sessions_invalidated_at FROM users WHERE user_id = ? LIMIT 1"
                    );
                    $chk->execute([(int)$_SESSION['user_id']]);
                } catch (PDOException $colErr) {
                    // Column doesn't exist yet — fall back to is_active only
                    $chk = $pdo->prepare(
                        "SELECT is_active FROM users WHERE user_id = ? LIMIT 1"
                    );
                    $chk->execute([(int)$_SESSION['user_id']]);
                }
                $row = $chk->fetch();
                if ($row === false || !(bool)$row['is_active']) {
                    // Account deactivated or deleted — kill session and redirect
                    session_unset();
                    session_destroy();
                    header("Location: {$login_url}?error=deactivated");
                    exit();
                }
                // Check if all sessions were invalidated by the "Secure My Account" flow
                // (only when the column exists — otherwise skip gracefully)
                if (
                    isset($row['sessions_invalidated_at']) &&
                    !empty($row['sessions_invalidated_at']) &&
                    isset($_SESSION['created_at']) &&
                    $_SESSION['created_at'] < strtotime($row['sessions_invalidated_at'])
                ) {
                    session_unset();
                    session_destroy();
                    header("Location: {$login_url}?error=session_invalidated");
                    exit();
                }
                $_SESSION['_active_check'] = $now;
            } catch (PDOException $e) {
                // DB error — do not kick out, just skip check this request
                error_log("session_check_and_redirect is_active check failed: " . $e->getMessage());
            }
        }
    }

    $_SESSION['last_activity'] = $now;
}


function require_login(string $login_url = '../login'): void
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: {$login_url}?error=unauthorized");
        exit();
    }
    session_check_and_redirect($login_url);
    // Redirect to re-agree page if T&C version has changed
    consent_check('.');
}


function admin_only(): void
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../admin/login?error=unauthorized");
        exit();
    }
    session_check_and_redirect('../admin/login');
    consent_check('..');
    if ($_SESSION['role'] !== 'admin') {
        header("Location: " . _erms_dashboard_url_for_role() . "?error=forbidden");
        exit();
    }
    // Enforce 2FA for admins — redirect to enrollment if not yet set up
    if (empty($_SESSION['totp_verified'])) {
        global $pdo;
        if (isset($pdo)) {
            try {
                $chk2fa = $pdo->prepare("SELECT totp_enabled, totp_secret FROM users WHERE user_id = ? LIMIT 1");
                $chk2fa->execute([(int)$_SESSION['user_id']]);
                $row2fa = $chk2fa->fetch();
                if ($row2fa && !totp_is_active($row2fa)) {
                    header('Location: ../profile_2fa?required=1');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('admin_only 2FA check: ' . $e->getMessage());
            }
        }
    }
}


function organizer_only(): void
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../login?mode=organizer&error=unauthorized");
        exit();
    }
    session_check_and_redirect(_erms_login_url_for_role());
    consent_check('..');
    if (!in_array($_SESSION['role'], ['admin', 'organizer'])) {
        header("Location: ../dashboard?error=forbidden");
        exit();
    }
    // Enforce 2FA for organizers — redirect to enrollment if not yet set up
    if (empty($_SESSION['totp_verified'])) {
        global $pdo;
        if (isset($pdo)) {
            try {
                $chk2fa = $pdo->prepare("SELECT totp_enabled, totp_secret FROM users WHERE user_id = ? LIMIT 1");
                $chk2fa->execute([(int)$_SESSION['user_id']]);
                $row2fa = $chk2fa->fetch();
                if ($row2fa && !totp_is_active($row2fa)) {
                    header('Location: ../profile_2fa?required=1');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('organizer_only 2FA check: ' . $e->getMessage());
            }
        }
    }
}


function admin_or_organizer(): void
{
    organizer_only();
}


function is_admin(): bool
{
    return ($_SESSION['role'] ?? '') === 'admin';
}


function is_organizer(): bool
{
    return ($_SESSION['role'] ?? '') === 'organizer';
}


function current_user(): array
{
    return [
        'id'        => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        'full_name' => (string)($_SESSION['full_name'] ?? ''),
        'email'     => (string)($_SESSION['email']     ?? ''),
        'role'      => (string)($_SESSION['role']      ?? 'student'),
    ];
}