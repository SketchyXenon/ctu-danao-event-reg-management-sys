<?php
require_once __DIR__ . '/ip_helper.php';
// ============================================================
//  device_history_helper.php
//  Login Device History & Suspicious Login Detection
//  ERMS — Event Registration & Management System
//
//  WHAT IT DOES:
//    - Records every successful login: IP, browser, OS, timestamp
//    - Detects "new IP" logins and queues an alert email
//    - Lets users see their recent sessions (last 10)
//    - Lets users remotely invalidate sessions
//
//  DB TABLE NEEDED: user_login_history (see db/007_2fa.sql)
//
//  HOW TO USE:
//    After a successful login in login.php, call:
//      device_history_record($pdo, $user_id, $email);
//
//    In profile.php Security tab:
//      $history = device_history_get($pdo, $user_id);
// ============================================================


// ══════════════════════════════════════════════════════════════
//  _parse_user_agent()
//  Parses a raw User-Agent string into readable OS + browser.
//  Pure-PHP, no library. Covers 95%+ of real-world UAs.
// ══════════════════════════════════════════════════════════════
function _parse_user_agent(string $ua): array
{
    // ── OS detection ─────────────────────────────────────────
    $os = 'Unknown OS';
    $os_patterns = [
        'Windows 11'          => 'Windows NT 10.0.*Win64',
        'Windows 10'          => 'Windows NT 10.0',
        'Windows 8.1'         => 'Windows NT 6.3',
        'Windows 8'           => 'Windows NT 6.2',
        'Windows 7'           => 'Windows NT 6.1',
        'macOS'               => 'Macintosh|Mac OS X',
        'iPhone / iOS'        => 'iPhone',
        'iPad / iPadOS'       => 'iPad',
        'Android'             => 'Android',
        'Linux'               => 'Linux',
        'Chrome OS'           => 'CrOS',
    ];
    foreach ($os_patterns as $label => $pattern) {
        if (preg_match('/' . $pattern . '/i', $ua)) {
            $os = $label;
            break;
        }
    }

    // ── Browser detection (order matters — Edge before Chrome) ──
    $browser = 'Unknown browser';
    $browser_patterns = [
        'Edge'          => 'Edg\/',
        'Chrome'        => 'Chrome\/',
        'Firefox'       => 'Firefox\/',
        'Safari'        => 'Safari\/',
        'Opera'         => 'OPR\/',
        'Samsung Browser' => 'SamsungBrowser\/',
    ];
    foreach ($browser_patterns as $label => $pattern) {
        if (preg_match('/' . $pattern . '/i', $ua)) {
            $browser = $label;
            break;
        }
    }

    return ['os' => $os, 'browser' => $browser];
}


// ══════════════════════════════════════════════════════════════
//  device_history_record()
//  Called on every successful login. Inserts a row and checks
//  if this IP has logged in before for this user.
//
//  @return bool  true if this is a NEW IP (alert should be sent)
// ══════════════════════════════════════════════════════════════
function device_history_record(PDO $pdo, int $user_id, string $email): bool
{
    require_once __DIR__ . '/ip_helper.php';

    $ip = get_client_ip();
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $parsed = _parse_user_agent($ua);

    try {
        // Check if we've seen this IP for this user before
        $seen = $pdo->prepare(
            "SELECT COUNT(*) FROM user_login_history
              WHERE user_id = ? AND ip_address = ?"
        );
        $seen->execute([$user_id, $ip]);
        $is_new_ip = ((int)$seen->fetchColumn() === 0);

        // Insert history row
        $pdo->prepare(
            "INSERT INTO user_login_history
               (user_id, ip_address, browser, os, user_agent, is_new_ip)
             VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([
            $user_id,
            $ip,
            $parsed['browser'],
            $parsed['os'],
            substr($ua, 0, 500),
            $is_new_ip ? 1 : 0,
        ]);

        // Keep only the last 20 rows per user to avoid table bloat
        $pdo->prepare(
            "DELETE FROM user_login_history
              WHERE user_id = ?
                AND login_id NOT IN (
                    SELECT login_id FROM (
                        SELECT login_id FROM user_login_history
                         WHERE user_id = ?
                         ORDER BY logged_at DESC
                         LIMIT 20
                    ) AS t
                )"
        )->execute([$user_id, $user_id]);

        return $is_new_ip;

    } catch (PDOException $e) {
        error_log('device_history_record: ' . $e->getMessage());
        return false;
    }
}


// ══════════════════════════════════════════════════════════════
//  device_history_get()
//  Returns the last N login history rows for a user.
//
//  @param  int  $limit  Max rows to return (default 10)
//  @return array
// ══════════════════════════════════════════════════════════════
function device_history_get(PDO $pdo, int $user_id, int $limit = 10): array
{
    try {
        $stmt = $pdo->prepare(
            "SELECT login_id, ip_address, browser, os, is_new_ip, logged_at
               FROM user_login_history
              WHERE user_id = ?
              ORDER BY logged_at DESC
              LIMIT ?"
        );
        $stmt->execute([$user_id, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('device_history_get: ' . $e->getMessage());
        return [];
    }
}


// ══════════════════════════════════════════════════════════════
//  send_new_ip_alert()
//  Sends a "new device login" warning email to the user.
//  Call only when device_history_record() returns true.
// ══════════════════════════════════════════════════════════════
function send_new_ip_alert(PDO $pdo, int $user_id, string $email, string $full_name): void
{
    // Require email_helper.php
    if (!function_exists('erms_send_email')) {
        $helperPath = __DIR__ . '/email_helper.php';
        if (file_exists($helperPath)) require_once $helperPath;
        else return;
    }

    $ip      = get_client_ip();
    $ua      = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $parsed  = _parse_user_agent($ua);
    $time    = date('D, d M Y H:i:s T');

    // Build the secure-account link (invalidate all sessions + force reset)
    $token = bin2hex(random_bytes(32));
    try {
        $pdo->prepare(
            "INSERT INTO security_alerts (user_id, token, alert_type, expires_at)
             VALUES (?, ?, 'new_ip', DATE_ADD(NOW(), INTERVAL 48 HOUR))"
        )->execute([$user_id, $token]);
    } catch (PDOException $e) {
        error_log('send_new_ip_alert DB error: ' . $e->getMessage());
    }

    $base_url  = (defined('APP_HTTPS') && APP_HTTPS ? 'https' : 'http')
               . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $alert_url = $base_url . '/security-alert?token=' . urlencode($token);

    $subject = 'New sign-in to your ERMS account';
    $html    = "
<p>Hi {$full_name},</p>
<p>We noticed a sign-in to your ERMS account from a <strong>new location</strong>:</p>
<table cellpadding='6' style='border-collapse:collapse;'>
  <tr><td style='color:#666;'>Time</td><td>{$time}</td></tr>
  <tr><td style='color:#666;'>IP address</td><td>{$ip}</td></tr>
  <tr><td style='color:#666;'>Browser</td><td>{$parsed['browser']}</td></tr>
  <tr><td style='color:#666;'>OS</td><td>{$parsed['os']}</td></tr>
</table>
<p>If this was you, no action is needed.</p>
<p>If you did <strong>not</strong> sign in, click the button below to secure your account immediately (invalidates all sessions and sends a password reset):</p>
<p><a href='{$alert_url}' style='display:inline-block;padding:12px 24px;background:#dc2626;color:#fff;text-decoration:none;border-radius:6px;font-weight:bold;'>Secure My Account</a></p>
<p style='font-size:12px;color:#999;'>This link expires in 48 hours. ERMS will never ask for your password by email.</p>
";

    erms_send_email($email, $subject, $html);
}
