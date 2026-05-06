<?php
// ============================================================
//  security_headers.php  (v2 — nonce-based CSP restored)
//  HTTP Security Headers
//  ERMS — Event Registration & Management System
//
//  CURRENT MODEL:
//    - A per-request cryptographic nonce is generated for CSP.
//    - Every inline and external <script> tag must carry
//      <?= csp_nonce_attr()  to execute.
//    - Legacy inline event handlers are not allowed.
//
//  HOW NONCES WORK:
//    1. A random 128-bit nonce is generated per HTTP request.
//    2. The nonce is included in the CSP header.
//    3. Every <script> tag on that page must have the matching nonce.
//    4. Scripts without the correct nonce are blocked, including
//       injected scripts from XSS attempts.
//
//  TEMPLATE USAGE:
//    <script src="..." <?= csp_nonce_attr() ></script>
//    <script <?= csp_nonce_attr() >>...</script>
// ============================================================


// ── Generate nonce once per request ───────────────────────────
// Done at file-include time so csp_nonce() works before and
// after send_security_headers() is called.
// Guard uses if(!defined) so including this file a second time
// (e.g. via a stray require) never regenerates the nonce mid-request,
// which would cause a CSP mismatch between the header and the page tags.
if (!defined('_CSP_NONCE')) {
    define('_CSP_NONCE', base64_encode(random_bytes(16)));
}

// Sanity-check: the nonce must be a non-empty string. If random_bytes()
// ever fails (extremely unlikely but possible on misconfigured systems)
// base64_encode returns '' and every <script> tag would be blocked by CSP.
if (_CSP_NONCE === '') {
    // Fallback: use a weaker but always-available source.
    // Log the failure so it is visible in server error logs.
    error_log('ERMS WARNING: random_bytes() returned empty; falling back to uniqid nonce.');
    define('_CSP_NONCE_FALLBACK', base64_encode(uniqid('', true)));
}


// ══════════════════════════════════════════════════════════════
//  csp_nonce()
//  Returns the current request's CSP nonce value.
//  Use in every <script> and <style> tag on the page.
// ══════════════════════════════════════════════════════════════
function csp_nonce(): string
{
    // Use the fallback nonce if the primary one is somehow empty.
    if (_CSP_NONCE === '' && defined('_CSP_NONCE_FALLBACK')) {
        return _CSP_NONCE_FALLBACK;
    }
    return _CSP_NONCE;
}


// ══════════════════════════════════════════════════════════════
//  csp_nonce_attr()
//  Returns a ready-to-embed nonce attribute string.
//  Example output: nonce="a3bK9mXzQ..."
// ══════════════════════════════════════════════════════════════
function csp_nonce_attr(): string
{
    return 'nonce="' . htmlspecialchars(_CSP_NONCE, ENT_QUOTES, 'UTF-8') . '"';
}


// ══════════════════════════════════════════════════════════════
//  send_security_headers()
//  Sends all HTTP security headers for the current response.
//  Must be called BEFORE any HTML output.
// ══════════════════════════════════════════════════════════════
function send_security_headers(): void
{
    $nonce = _CSP_NONCE;

    // ── 1. Content Security Policy ────────────────────────────
    // Strict script policy: only same-origin scripts with the current
    // per-request nonce may execute. Legacy inline handlers are blocked.
    header("Content-Security-Policy: " . implode('; ', [
        "default-src 'self'",

        "script-src 'self' 'nonce-{$nonce}' https://challenges.cloudflare.com",

        // Inline styles still allowed (required for theme toggle, Turnstile widget)
        // If you can move all inline styles to .css files, replace with 'nonce-{$nonce}'
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",

        "font-src 'self' https://fonts.gstatic.com",

        // Images: self + data URIs (fallback avatars) + DiceBear CDN
        "img-src 'self' data: https://api.dicebear.com https://api.qrserver.com",

        // Turnstile verification + HIBP API are server-side — no connect-src needed
        "connect-src 'self' https://challenges.cloudflare.com",

        // Turnstile renders inside a Cloudflare iframe
        "frame-src 'self' https://challenges.cloudflare.com",

        // Clickjacking protection (belt + suspenders with X-Frame-Options)
        "frame-ancestors 'none'",

        // Forms can only POST to your own domain
        "form-action 'self'",

        // Prevents <base href="..."> injection
        "base-uri 'self'",

        // Blocks object/embed/applet tags
        "object-src 'none'",
    ]));

    // ── 2. X-Frame-Options ────────────────────────────────────
    header("X-Frame-Options: DENY");

    // ── 3. X-Content-Type-Options ─────────────────────────────
    header("X-Content-Type-Options: nosniff");

    // ── 4. Referrer-Policy ────────────────────────────────────
    header("Referrer-Policy: strict-origin-when-cross-origin");

    // ── 5. Permissions-Policy ─────────────────────────────────
    header("Permissions-Policy: " . implode(', ', [
        "camera=()",
        "microphone=()",
        "geolocation=()",
        "payment=()",
        "usb=()",
        "interest-cohort=()",   // Opt out of FLoC / Topics API
    ]));

    // ── 6. Legacy XSS filter (IE / old Edge) ──────────────────
    header("X-XSS-Protection: 1; mode=block");

    // ── 7. HSTS — only on HTTPS ───────────────────────────────
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
             || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
             || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
             || (defined('APP_HTTPS') && APP_HTTPS);
    if ($is_https) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    // ── 8. Cache-Control ──────────────────────────────────────
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Pragma: no-cache");
    header("Expires: 0");

    // ── 9. Remove server fingerprint ──────────────────────────
    header_remove("X-Powered-By");
    header("Server: ");
}

// Auto-apply when included
send_security_headers();