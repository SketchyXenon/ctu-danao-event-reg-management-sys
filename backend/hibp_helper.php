<?php
// ============================================================
//  hibp_helper.php
//  HaveIBeenPwned Password Breach Check
//  ERMS — Event Registration & Management System
//
//  WHAT IT DOES:
//    Checks a password against the HIBP Pwned Passwords API
//    using the k-anonymity model:
//      1. SHA-1 hash the password
//      2. Send only the first 5 characters of the hash
//      3. HIBP returns all hashes that start with those 5 chars
//      4. We check if our full hash suffix is in the list
//      5. HIBP never learns the full password or hash — zero risk
//
//  USAGE:
//    $result = hibp_check_password($plain_password);
//    if ($result['breached']) {
//        // Show warning: "This password was found in data breaches"
//    }
//
//  INTEGRATION POINTS:
//    - register.php:    Warn (or block) on new account creation
//    - profile.php:     Warn on password change
//    - reset-password.php: Warn on password reset
//
//  FAIL-OPEN:
//    If the HIBP API is unreachable (timeout, network error),
//    the function returns ['breached' => false] — a network
//    failure NEVER blocks a legitimate user from registering.
// ============================================================

define('HIBP_API_URL',       'https://api.pwnedpasswords.com/range/');
define('HIBP_TIMEOUT',        4);    // seconds — fail-open if exceeded
define('HIBP_BLOCK_THRESHOLD', 10);  // breach count that hard-blocks (0 = warn-only)


// ══════════════════════════════════════════════════════════════
//  hibp_check_password()
//  Checks a plain-text password against the HIBP database.
//
//  @param  string $plain   The raw password (never stored/logged)
//  @return array [
//    'breached'    => bool,   — true if found in breach data
//    'count'       => int,    — how many times it appeared
//    'should_block'=> bool,   — true if count >= HIBP_BLOCK_THRESHOLD
//    'error'       => string  — non-empty if API was unreachable
//  ]
// ══════════════════════════════════════════════════════════════
function hibp_check_password(string $plain): array
{
    $default = ['breached' => false, 'count' => 0, 'should_block' => false, 'error' => ''];

    if (empty($plain)) return $default;

    // SHA-1 hash, uppercase hex
    $sha1   = strtoupper(sha1($plain));
    $prefix = substr($sha1, 0, 5);
    $suffix = substr($sha1, 5);

    // Call HIBP API with just the 5-char prefix
    $url = HIBP_API_URL . $prefix;

    if (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => HIBP_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => HIBP_TIMEOUT,
            CURLOPT_USERAGENT      => 'ERMS-HIBP-Check/1.0',
            CURLOPT_HTTPHEADER     => ['Add-Padding: true'],
        ]);
        $response = curl_exec($ch);
        $err      = curl_error($ch);
        $http     = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err || $http !== 200 || $response === false) {
            error_log("HIBP API error: $err (HTTP $http)");
            return $default + ['error' => 'HIBP API unreachable — skipping breach check.'];
        }
    } else {
        // Fallback: file_get_contents (may be disabled on some hosts)
        $ctx = stream_context_create([
            'http' => [
                'timeout'    => HIBP_TIMEOUT,
                'user_agent' => 'ERMS-HIBP-Check/1.0',
                'header'     => "Add-Padding: true\r\n",
            ]
        ]);
        $response = @file_get_contents($url, false, $ctx);
        if ($response === false) {
            return $default + ['error' => 'HIBP API unreachable — skipping breach check.'];
        }
    }

    // Parse response: each line is "SUFFIX:COUNT"
    foreach (explode("\n", $response) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        [$hash_suffix, $count] = explode(':', $line, 2) + ['', '0'];
        if (hash_equals($suffix, strtoupper(trim($hash_suffix)))) {
            $breach_count = (int)$count;
            return [
                'breached'     => true,
                'count'        => $breach_count,
                'should_block' => (HIBP_BLOCK_THRESHOLD > 0 && $breach_count >= HIBP_BLOCK_THRESHOLD),
                'error'        => '',
            ];
        }
    }

    return $default; // Not found in breaches
}


// ══════════════════════════════════════════════════════════════
//  hibp_warning_message()
//  Returns a human-readable warning string for UI display.
// ══════════════════════════════════════════════════════════════
function hibp_warning_message(int $count): string
{
    $fmt = number_format($count);
    if ($count >= 1000000) {
        return "This password has appeared in data breaches <strong>{$fmt} times</strong>. It is extremely common and must not be used.";
    }
    if ($count >= 10) {
        return "This password was found in known data breaches ({$fmt} times). Please choose a different password.";
    }
    return "This password appeared in a known data breach. We recommend choosing a different password.";
}
