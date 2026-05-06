<?php
// ============================================================
//  consent_helper.php — Terms & Privacy Consent Enforcement
//
//  HOW VERSIONING WORKS
//  ────────────────────
//  TERMS_VERSION is the current live version of the T&C.
//  Every user stores the version they agreed to in users.terms_version.
//
//  On every protected page load (via auth_guard.php), we call
//  consent_check(). If the user's stored version doesn't match
//  TERMS_VERSION, they are redirected to re-agree before they
//  can access anything else.
//
//  TO PUBLISH A NEW VERSION OF THE T&C:
//    1. Update terms.php / privacy.php with the new content
//    2. Bump TERMS_VERSION below (e.g. '1.0' → '1.1')
//    3. All existing users will be prompted to re-agree on
//       their next page load — no manual DB update needed.
//
//  EFFECTIVE DATE
//  ──────────────
//  Update TERMS_DATE when you bump TERMS_VERSION.
// ============================================================

if (!defined('TERMS_VERSION')) {
    define('TERMS_VERSION', '1.0');
}
if (!defined('TERMS_DATE')) {
    define('TERMS_DATE', 'March 22, 2026');
}


// ══════════════════════════════════════════════════════════
//  consent_check()
//  Called from auth_guard.php on every protected page.
//  Redirects to re-agree page if the stored version is stale.
//
//  @param string $base  Path prefix to root ('' or '..' etc.)
// ══════════════════════════════════════════════════════════
function consent_check(string $base = ''): void
{
    if (!isset($_SESSION['user_id'])) return;

    $stored = $_SESSION['terms_version'] ?? null;
    if ($stored === TERMS_VERSION) return;

    // Either never agreed (NULL) or agreed to an older version

    // Don't redirect if we're already on the re-agree page
    $current = basename($_SERVER['PHP_SELF']);
    if ($current === 're-agree.php') return;

    header('Location: ' . ($base ? $base . '/' : '') . 're-agree');
    exit;
}


// ══════════════════════════════════════════════════════════
//  consent_record()
//  Writes the agreement to the DB and refreshes the session.
//  Call this after a successful registration or re-agree POST.
//
//  @param PDO $pdo
//  @param int $user_id
// ══════════════════════════════════════════════════════════
function consent_record(PDO $pdo, int $user_id): void
{
    $now     = date('Y-m-d H:i:s');
    $version = TERMS_VERSION;

    $pdo->prepare(
        "UPDATE users
            SET terms_agreed_at = ?,
                terms_version   = ?
          WHERE user_id = ?"
    )->execute([$now, $version, $user_id]);

    // Keep session in sync so consent_check() passes on the next request
    $_SESSION['terms_version'] = $version;
}
