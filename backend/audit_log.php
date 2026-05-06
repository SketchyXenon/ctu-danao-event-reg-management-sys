<?php
// ============================================================
//  audit_log.php
//  Admin Audit Trail Helper
//  Event Registration Management System
//
//  Writes a row to admin_logs whenever an admin performs a
//  create, update, or delete action. The log is preserved
//  even if the admin account is later deleted (SET NULL FK).
//
//  USAGE:
//    require_once __DIR__ . '/../backend/audit_log.php';
//    audit_log($pdo, $admin['id'], 'CREATE', 'events', $new_id, 'Created event: ' . $title);
//
//  PARAMETERS:
//    $pdo          PDO instance
//    $admin_id     int|null  — current admin's user_id
//    $action       string    — e.g. 'CREATE', 'UPDATE', 'DELETE', 'STATUS_CHANGE'
//    $target_table string    — table affected: 'events', 'users', 'registrations', 'event_categories'
//    $target_id    int|null  — primary key of the affected row (null for bulk ops)
//    $details      string    — human-readable summary of what changed
// ============================================================

function audit_log(
    PDO    $pdo,
    ?int   $admin_id,
    string $action,
    string $target_table,
    ?int   $target_id,
    string $details = ''
): void {
    try {
        $pdo->prepare(
            "INSERT INTO admin_logs (admin_id, action, target_table, target_id, details)
             VALUES (?, ?, ?, ?, ?)"
        )->execute([$admin_id, $action, $target_table, $target_id, $details]);
    } catch (PDOException $e) {
        // Audit logging must never crash the main action — log silently
        error_log('audit_log failed: ' . $e->getMessage());
    }
}
