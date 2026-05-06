<?php
// ============================================================
//  ip_helper.php
//  Client IP helper with optional Cloudflare-aware support
//
//  Default behavior:
//    - Trust REMOTE_ADDR only
//
//  Optional behavior:
//    - If TRUST_CLOUDFLARE_HEADERS is true, prefer
//      Cloudflare-provided client IP headers.
//    - If TRUSTED_PROXY_IP is set, honor X-Forwarded-For only
//      when the request came from that proxy.
//
//  IMPORTANT:
//    Only enable TRUST_CLOUDFLARE_HEADERS when your origin is
//    locked down to Cloudflare. Otherwise any client could spoof
//    Cloudflare headers directly.
// ============================================================

if (!defined('TRUST_CLOUDFLARE_HEADERS')) {
    define('TRUST_CLOUDFLARE_HEADERS', false);
}
if (!defined('TRUSTED_PROXY_IP')) {
    define('TRUSTED_PROXY_IP', '');
}

if (!function_exists('get_client_ip')) {
    function get_client_ip(): string
    {
        $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

        if (TRUST_CLOUDFLARE_HEADERS) {
            $cloudflareHeaders = [
                'HTTP_CF_CONNECTING_IP',
                'HTTP_TRUE_CLIENT_IP',
            ];

            foreach ($cloudflareHeaders as $header) {
                $candidate = trim((string) ($_SERVER[$header] ?? ''));
                if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }

        if (TRUSTED_PROXY_IP !== '' && $remote === TRUSTED_PROXY_IP) {
            $forwarded = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
            if ($forwarded !== '') {
                $candidate = trim(explode(',', $forwarded)[0]);
                if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }

        if ($remote !== '' && filter_var($remote, FILTER_VALIDATE_IP)) {
            return $remote;
        }

        return '0.0.0.0';
    }
}
