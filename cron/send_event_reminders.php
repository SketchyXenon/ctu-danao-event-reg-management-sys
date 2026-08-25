<?php
// ============================================================
//  send_event_reminders.php
//  Daily reminder dispatcher for upcoming events.
//
//  Run this once per day via cron or Task Scheduler.
//  It sends reminder emails for events happening tomorrow and
//  records each send in the event_reminders table.
// ============================================================

require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/../backend/event_reminder_helper.php';

$stats = _erms_dispatch_event_reminders($pdo);

$output = sprintf(
    "target_date=%s events=%d inserted=%d sent=%d failed=%d skipped=%d\n",
    $stats['target_date'] ?? '',
    $stats['events_found'] ?? 0,
    $stats['rows_inserted'] ?? 0,
    $stats['emails_sent'] ?? 0,
    $stats['emails_failed'] ?? 0,
    $stats['skipped'] ?? 0
);

if (PHP_SAPI === 'cli') {
    echo $output;
} else {
    header('Content-Type: text/plain; charset=UTF-8');
    echo $output;
}
