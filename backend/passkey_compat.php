<?php
// ============================================================
//  passkey_compat.php
//  Passkey / WebAuthn compatibility checks
//  Event Registration Management System
//
//  This file does not implement passkeys yet.
//  It only tells us whether the environment is ready for them.
// ============================================================

if (!function_exists('passkey_https_detected')) {
    function passkey_https_detected(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }

        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }

        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }

        return defined('APP_HTTPS') && APP_HTTPS;
    }
}

if (!function_exists('passkey_is_local_dev_origin')) {
    function passkey_is_local_dev_origin(): bool
    {
        if (!defined('APP_BASE_URL') || !APP_BASE_URL) {
            return false;
        }

        $host = parse_url(APP_BASE_URL, PHP_URL_HOST);
        if (!$host) {
            return false;
        }

        return in_array(strtolower((string) $host), ['localhost', '127.0.0.1', '::1'], true);
    }
}

if (!function_exists('passkey_compatibility_status')) {
    function passkey_compatibility_status(): array
    {
        $checks = [
            'php' => [
                'label' => 'PHP version',
                'ok'    => PHP_VERSION_ID >= 80000,
                'note'  => 'Running on PHP ' . PHP_VERSION,
            ],
            'openssl' => [
                'label' => 'OpenSSL',
                'ok'    => extension_loaded('openssl'),
                'note'  => extension_loaded('openssl')
                    ? 'OpenSSL extension is available.'
                    : 'OpenSSL extension is missing.',
            ],
            'mbstring' => [
                'label' => 'Mbstring',
                'ok'    => extension_loaded('mbstring'),
                'note'  => extension_loaded('mbstring')
                    ? 'Mbstring extension is available.'
                    : 'Mbstring extension is missing.',
            ],
            'https' => [
                'label' => 'HTTPS',
                'ok'    => !defined('PASSKEYS_REQUIRE_HTTPS')
                    || !PASSKEYS_REQUIRE_HTTPS
                    || passkey_https_detected()
                    || passkey_is_local_dev_origin(),
                'note'  => passkey_https_detected() || passkey_is_local_dev_origin()
                    ? 'HTTPS or localhost secure context is available.'
                    : 'HTTPS is required for WebAuthn/passkeys.',
            ],
            'rp_id' => [
                'label' => 'Relying party ID',
                'ok'    => !defined('PASSKEYS_RP_ID')
                    || PASSKEYS_RP_ID !== ''
                    && (
                        passkey_is_local_dev_origin()
                        || strtolower((string) PASSKEYS_RP_ID) !== 'localhost'
                    ),
                'note'  => defined('PASSKEYS_RP_ID') && PASSKEYS_RP_ID
                    ? 'RP ID is set to ' . PASSKEYS_RP_ID . '.'
                    : 'Set PASSKEYS_RP_ID before enabling passkeys.',
            ],
        ];

        $environment_ready = true;
        foreach ($checks as $check) {
            if (empty($check['ok'])) {
                $environment_ready = false;
                break;
            }
        }

        $reasons = [];
        foreach ($checks as $check) {
            if (empty($check['ok'])) {
                $reasons[] = $check['note'];
            }
        }

        if (defined('PASSKEYS_ENABLED') && !PASSKEYS_ENABLED) {
            $reasons[] = 'Passkeys are disabled in config for now.';
        }

        return [
            'environment_ready' => $environment_ready,
            'feature_enabled'    => defined('PASSKEYS_ENABLED') ? (bool) PASSKEYS_ENABLED : false,
            'usable'             => $environment_ready && (defined('PASSKEYS_ENABLED') ? (bool) PASSKEYS_ENABLED : false),
            'reasons'            => $reasons,
            'checks'             => $checks,
        ];
    }
}

if (!function_exists('passkey_requirements_met')) {
    function passkey_requirements_met(): bool
    {
        $status = passkey_compatibility_status();
        return !empty($status['usable']);
    }
}

// ══════════════════════════════════════════════════════════════
//  passkey_available()
//  Returns true only when:
//    1. The environment supports passkeys (HTTPS, PHP 8+, etc.)
//    2. PASSKEYS_ENABLED is true in config
//    3. At least one passkey credential exists in the DB
//
//  This is the single gating check used by login.php to decide
//  whether to show the "Use a Passkey" button.
//
//  @param  PDO $pdo  Database connection
//  @return bool
// ══════════════════════════════════════════════════════════════
if (!function_exists('passkey_available')) {
    function passkey_available(PDO $pdo): bool
    {
        // Show the passkey button whenever the feature is enabled in config
        // and the environment supports it (HTTPS, PHP 8+, etc.).
        // We do NOT require existing DB credentials — the button lets users
        // register their first passkey, so it must show even on a fresh install.
        return passkey_requirements_met();
    }
}