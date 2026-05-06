<?php
// ============================================================
//  session_manager.php
//  Session Timeout & Security Configuration
//  Event Registration Management System
//
//  HOW SESSION TIMEOUT WORKS:
//  - Tracks the last time the user did something (last_activity)
//  - On every page load, checks if too much time has passed
//  - If idle for longer than the timeout, the session is destroyed
//    and the user is redirected to the login page
//
//  INCLUDE THIS FILE in auth_guard.php so it runs on
//  every protected page automatically.
// ============================================================


// ── Timeout Settings ───────────────────────────────────────────
// Use defined() guards so these constants are safe to include
// alongside auth_guard.php without triggering a redefinition error.
if (!defined('SESSION_IDLE_TIMEOUT')) {
    define('SESSION_IDLE_TIMEOUT',  1800);   // 30 minutes of inactivity
}
if (!defined('SESSION_ABSOLUTE_MAX')) {
    define('SESSION_ABSOLUTE_MAX',  28800);  // 8 hours max regardless of activity
}
if (!defined('SESSION_WARN_BEFORE')) {
    define('SESSION_WARN_BEFORE',   300);    // Warn user 5 minutes before timeout
}





// ══════════════════════════════════════════════════════════════
//  FUNCTION: session_check_timeout()
//  NOTE: This function is superseded by session_check_and_redirect()
//  in auth_guard.php, which is called automatically via require_login(),
//  admin_only(), and organizer_only() on every protected page.
//  Do NOT call this function directly — it uses a different session key
//  (session_start_time) than auth_guard (created_at) and will conflict.
//  It is retained here only for reference.
// ══════════════════════════════════════════════════════════════
function session_check_timeout(string $login_url = 'backend/login'): void
{
    $now = time();

    // ── Absolute session max ───────────────────────────────────
    // Force logout after 8 hours no matter what (even if active)
    if (isset($_SESSION['session_start_time'])) {
        if (($now - $_SESSION['session_start_time']) > SESSION_ABSOLUTE_MAX) {
            session_destroy_and_redirect($login_url, 'expired');
        }
    } else {
        $_SESSION['session_start_time'] = $now;
    }

    // ── Idle timeout ───────────────────────────────────────────
    if (isset($_SESSION['last_activity'])) {
        $idle_time = $now - $_SESSION['last_activity'];

        if ($idle_time > SESSION_IDLE_TIMEOUT) {
            session_destroy_and_redirect($login_url, 'timeout');
        }
    }

    // Update last activity timestamp
    $_SESSION['last_activity'] = $now;
}


// ══════════════════════════════════════════════════════════════
//  FUNCTION: session_seconds_remaining()
//  Returns how many seconds are left before idle timeout.
//  Used to show a countdown warning on the frontend.
//
//  @return int  Seconds remaining (0 if already expired)
// ══════════════════════════════════════════════════════════════
function session_seconds_remaining(): int
{
    if (!isset($_SESSION['last_activity'])) return SESSION_IDLE_TIMEOUT;

    $idle    = time() - $_SESSION['last_activity'];
    $remaining = SESSION_IDLE_TIMEOUT - $idle;

    return max(0, $remaining);
}


// ══════════════════════════════════════════════════════════════
//  FUNCTION: session_should_warn()
//  Returns true when the session is close to timing out
//  (within SESSION_WARN_BEFORE seconds)
//
//  @return bool
// ══════════════════════════════════════════════════════════════
function session_should_warn(): bool
{
    return session_seconds_remaining() <= SESSION_WARN_BEFORE;
}


// ══════════════════════════════════════════════════════════════
//  FUNCTION: session_destroy_and_redirect()
//  Safely clears all session data and redirects to login.
//
//  @param  string $login_url  Login page URL
//  @param  string $reason     'timeout' | 'expired' | 'logout'
//  @return void
// ══════════════════════════════════════════════════════════════
function session_destroy_and_redirect(string $login_url, string $reason = 'timeout'): void
{
    // Clear session data
    $_SESSION = [];

    // Destroy session cookie
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(), '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();

    header("Location: {$login_url}?session={$reason}");
    exit();
}


// ══════════════════════════════════════════════════════════════
//  FUNCTION: session_timeout_warning_html()
//  Returns an HTML + JS snippet that shows a countdown modal
//  warning the user before their session expires.
//  Include this at the bottom of your layout/template file.
//
//  @return string  HTML modal + JavaScript
// ══════════════════════════════════════════════════════════════
function session_timeout_warning_html(string $base = '..'): string
{
    $seconds_left  = session_seconds_remaining();
    $warn_at       = SESSION_WARN_BEFORE;
    // Determine login URL based on user role
    $user_role = $_SESSION['role'] ?? 'student';
    if ($user_role === 'organizer') {
        $login_url = $base . '/login?session=timeout&mode=organizer';
    } elseif ($user_role === 'admin') {
        // Admin session timeout goes to public login — they will need to
        // navigate to their admin login URL manually (can't auto-redirect
        // to admin/login because it requires the secret key in the URL)
        $login_url = $base . '/login?session=timeout';
    } else {
        $login_url = $base . '/login?session=timeout';
    }

    $nonce = csp_nonce();
    return <<<HTML
<!-- Session Timeout Warning Modal -->
<div
  id="sessionModal"
  class="session-modal"
  data-seconds-left="{$seconds_left}"
  data-warn-at="{$warn_at}"
  data-login-url="{$login_url}"
>
  <div class="session-modal__box">
    <h3 class="session-modal__title">&#9201; Session Expiring</h3>
    <p class="session-modal__body">
      Your session will expire in <strong id="sessionCountdown">5:00</strong>.<br>
      Do you want to stay logged in?
    </p>
    <button type="button" class="session-modal__extend" id="sessionExtendBtn">
      Stay Logged In
    </button>
    <a href="{$login_url}" class="session-modal__logout">
      Log Out
    </a>
  </div>
</div>

<script src="{$base}/assets/js/session-timeout.js" nonce="{$nonce}" defer></script>
HTML;
}
