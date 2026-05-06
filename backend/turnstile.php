<?php
// ============================================================
//  turnstile.php
//  Cloudflare Turnstile Bot Protection Helper
//  Event Registration Management System
//
//  Used on all public unauthenticated POST forms:
//    - login.php
//    - register.php
//    - forgot-password.php
//    - organizer/register.php
//
//  HOW TO USE:
//
//  1. In HTML (inside your <form>):
//       <?= turnstile_widget() 
//
//  2. In PHP POST handler (before any DB work):
//       $ts = turnstile_verify();
//       if (!$ts['ok']) {
//           $error = $ts['error'];
//       }
//
//  SHARED HOSTING NOTE:
//    Verification uses cURL first and file_get_contents() as
//    a fallback. By default, transient verification failures
//    now fail closed for security. If your hosting environment
//    cannot reliably reach Cloudflare and you need temporary
//    compatibility mode, set TURNSTILE_FAIL_OPEN = true in
//    config.php.
// ============================================================

if (!defined('TURNSTILE_ENABLED')) {
    require_once __DIR__ . '/../config.php';
}

require_once __DIR__ . '/ip_helper.php';

function turnstile_widget(array $options = []): string
{
    if (!TURNSTILE_ENABLED) {
        return '';
    }

    $site_key = htmlspecialchars(TURNSTILE_SITE_KEY, ENT_QUOTES, 'UTF-8');
    $nonce = csp_nonce();
    $attrs = [
        'data-sitekey="' . $site_key . '"',
    ];

    $map = [
        'theme' => 'data-theme',
        'size' => 'data-size',
        'execution' => 'data-execution',
        'appearance' => 'data-appearance',
        'action' => 'data-action',
        'cdata' => 'data-cdata',
        'callback' => 'data-callback',
        'error-callback' => 'data-error-callback',
        'expired-callback' => 'data-expired-callback',
        'timeout-callback' => 'data-timeout-callback',
        'before-interactive-callback' => 'data-before-interactive-callback',
        'after-interactive-callback' => 'data-after-interactive-callback',
        'unsupported-callback' => 'data-unsupported-callback',
        'tabindex' => 'data-tabindex',
        'response-field' => 'data-response-field',
        'response-field-name' => 'data-response-field-name',
    ];

    foreach ($map as $key => $attr_name) {
        if (!array_key_exists($key, $options) || $options[$key] === null || $options[$key] === '') {
            continue;
        }
        $value = $options[$key];
        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        $attrs[] = $attr_name . '="' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '"';
    }

    if (!array_key_exists('theme', $options)) {
        $attrs[] = 'data-theme="auto"';
    }

    $attrs_html = implode(' ', $attrs);

    return <<<HTML
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" nonce="{$nonce}" async defer></script>
<div class="cf-turnstile" {$attrs_html}></div>
HTML;
}

function turnstile_fail_open_enabled(): bool
{
    return defined('TURNSTILE_FAIL_OPEN') && TURNSTILE_FAIL_OPEN;
}

function turnstile_verification_failure(string $log_message, string $user_message): array
{
    error_log($log_message);

    if (turnstile_fail_open_enabled()) {
        return ['ok' => true, 'error' => ''];
    }

    return [
        'ok' => false,
        'error' => $user_message,
    ];
}

function turnstile_verify(): array
{
    if (!TURNSTILE_ENABLED) {
        return ['ok' => true, 'error' => ''];
    }

    $token = trim($_POST['cf-turnstile-response'] ?? '');
    if ($token === '') {
        error_log('Turnstile: missing cf-turnstile-response token in POST');
        return turnstile_verification_failure(
            'Turnstile: missing cf-turnstile-response token in POST',
            'Security check not completed. Please wait for the page to fully load, then try again. If this keeps happening, try disabling browser extensions or switching browsers.'
        );
    }

    $payload = [
        'secret' => TURNSTILE_SECRET_KEY,
        'response' => $token,
        'remoteip' => get_client_ip(),
    ];

    $result = false;

    if (function_exists('curl_init')) {
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($payload),
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $result = curl_exec($ch);
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($result === false || $curl_error) {
            return turnstile_verification_failure(
                'Turnstile: cURL verification error' . ($curl_error ? ' - ' . $curl_error : ''),
                'Security verification is temporarily unavailable. Please try again in a moment.'
            );
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => http_build_query($payload),
                'timeout' => 5,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $result = @file_get_contents(
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            false,
            $context
        );

        if ($result === false) {
            return turnstile_verification_failure(
                'Turnstile: file_get_contents fallback failed during verification',
                'Security verification is temporarily unavailable. Please try again in a moment.'
            );
        }
    }

    $data = json_decode($result, true);
    if (!is_array($data)) {
        return turnstile_verification_failure(
            'Turnstile: invalid JSON from siteverify',
            'Security verification returned an unexpected response. Please try again.'
        );
    }

    if (!($data['success'] ?? false)) {
        $codes = implode(', ', $data['error-codes'] ?? ['unknown']);
        error_log("Turnstile: verification failed - codes: {$codes}");
        return [
            'ok' => false,
            'error' => 'Security check failed. Please reload the page and try again.',
        ];
    }

    return ['ok' => true, 'error' => ''];
}
?>
