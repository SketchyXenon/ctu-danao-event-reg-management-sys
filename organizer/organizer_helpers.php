<?php
// ============================================================
//  organizer_helpers.php
//  Shared helpers for all organizer pages.
// ============================================================

/**
 * Check if events.created_by column exists on the live DB.
 * Returns false if migration hasn't been run yet.
 */
function org_db_ready(PDO $pdo): bool
{
    // Avoid information_schema — blocked on some shared hosts (e.g. InfinityFree).
    // Instead probe the column directly: a SELECT that references created_by
    // will throw if the column doesn't exist, and succeed (0 rows) if it does.
    try {
        $pdo->query("SELECT created_by FROM events LIMIT 0");
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Render a friendly migration-required page and halt.
 * Uses the correct organizer CSS variables.
 */
function org_migration_error(): void
{
    http_response_code(503);
    // Apply saved theme before any CSS loads so there's no flash
    echo '<!DOCTYPE html><html lang="en" data-theme="dark"><head>';
    echo '<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>Migration Required | ERMS</title>';
    echo '<link rel="stylesheet" href="../assets/css/global.css">';
    echo '<link rel="stylesheet" href="../assets/css/organizer.css">';
    echo '<script src="../assets/js/theme-init.js" ' . csp_nonce_attr() . '></script>';
    echo '<style>
.mig-wrap  { display:flex; align-items:center; justify-content:center; min-height:100vh; padding:24px; background:var(--bg); }
.mig-box   { max-width:560px; width:100%; background:var(--obg); border:1px solid var(--obdr); border-radius:var(--or3); padding:36px 40px; text-align:center; }
.mig-icon  { width:2.5rem; height:2.5rem; margin:0 auto 16px; color:var(--og); }
.mig-icon svg { width:100%; height:100%; display:block; }
.mig-title { font-family:var(--ofd); font-size:1.35rem; font-weight:600; color:var(--ot1); margin-bottom:10px; }
.mig-desc  { font-size:.87rem; color:var(--ot2); line-height:1.65; margin-bottom:22px; }
.mig-steps { background:var(--obg2); border:1px solid var(--obdr); border-radius:var(--or2); padding:18px 20px;
             text-align:left; margin-bottom:24px; font-size:.83rem; color:var(--ot2); line-height:2; }
.mig-steps strong { color:var(--ot1); }
.mig-steps code   { font-family:var(--ofm); color:var(--og); background:rgba(249,168,37,.1); padding:1px 5px; border-radius:3px; }
.mig-btn  { display:inline-block; padding:10px 24px; background:var(--og); color:#0d1117;
            border-radius:var(--or2); text-decoration:none; font-weight:700; font-size:.85rem; }
.mig-back { display:block; margin-top:14px; font-size:.78rem; color:var(--ot3); text-decoration:none; }
.mig-back:hover { color:var(--ot2); }
</style></head><body>';
    echo '<div class="mig-wrap"><div class="mig-box">';
    echo '<div class="mig-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12.5 4.2a4.3 4.3 0 00-4.1 5.6L4.4 13.8l1.8 1.8 4-3.9a4.3 4.3 0 005.6-4.1l-2.1 2.1-2-2 2.1-2.1z"/></svg></div>';
    echo '<div class="mig-title">Database Migration Required</div>';
    echo '<div class="mig-desc">The organizer feature needs a one-time database update. The <code>events.created_by</code> column is missing — this is what routes events to the right organizer. Ask your admin to run the migration below.</div>';
    echo '<div class="mig-steps"><strong>Fix in 30 seconds:</strong><br>
1. Open <strong>phpMyAdmin</strong> from your hosting panel<br>
2. Click your database name on the left<br>
3. Click the <strong>SQL</strong> tab<br>
4. Open <code>db/migrate_add_organizer.sql</code>, paste all contents, then click <strong>Go</strong><br>
5. Reload this page</div>';
    echo '<a href="../login?mode=organizer" class="mig-btn">Back to Login</a>';
    echo '<a href="dashboard" class="mig-back">← Back to Dashboard</a>';
    echo '</div></div></body></html>';
    exit;
}

/**
 * Returns the organizer.js <script> tag with the correct CSP nonce.
 * organizer.js handles: sidebar toggle, clock, modals,
 * event/category form helpers, AJAX status updates, profile tabs.
 */
function org_sidebar_js(): string
{
    $nonce = csp_nonce_attr();
    return '<script src="../assets/js/organizer.js" ' . $nonce . '></script>';
}
